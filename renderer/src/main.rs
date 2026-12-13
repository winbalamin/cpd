//! cpd-render — writes certificate fields onto a station PDF.
//!
//! Pipeline per job:
//!   1. strip the station's *variable* text (anything drawn inside a field's
//!      cover box) so no ghost name survives underneath the new one,
//!   2. embed the TTF as Type0 / Identity-H,
//!   3. draw every glyph at the position the shaper computed.
//!
//! Text is drawn inside `q … Q` with an identity CTM, because station files
//! often leave a page-level flip in effect and appended content would inherit it.

use lopdf::content::{Content, Operation};
use lopdf::{Dictionary, Document, Object, ObjectId, Stream};
use serde::Deserialize;
use std::collections::HashMap;
use std::error::Error;
use std::fs;
use std::io::Read;

type Res<T> = Result<T, Box<dyn Error>>;

#[derive(Deserialize)]
struct Job {
    station: String,
    output: String,
    #[serde(default)]
    page: usize,
    fonts: Fonts,
    fields: Vec<Field>,
}

#[derive(Deserialize)]
struct Fonts {
    regular: String,
    bold: String,
}

#[derive(Deserialize)]
struct Field {
    text: String,
    #[serde(default)]
    x: f64,
    #[serde(default)]
    cx: f64,
    y: f64,
    size: f64,
    #[serde(default)]
    bold: bool,
    #[serde(default = "left")]
    align: String,
    #[serde(default)]
    max_width: Option<f64>,
    /// Optional [x0, y0, x1, y1] in top-left page coordinates. Text the station
    /// already draws inside this box is removed before the new value is drawn.
    #[serde(default)]
    cover: Option<[f64; 4]>,
}

fn left() -> String {
    "left".to_string()
}

// ---------------------------------------------------------------- font/shaper

struct Glyph {
    gid: u16,
    adv: i32,
    xo: i32,
    yo: i32,
}

struct Shaped {
    glyphs: Vec<Glyph>,
    width: f64,
}

struct Face {
    data: Vec<u8>,
    upem: f64,
    rb: rustybuzz::Face<'static>,
    tt: ttf_parser::Face<'static>,
}

impl Face {
    fn load(path: &str) -> Res<Face> {
        let data = fs::read(path)?;
        let leaked: &'static [u8] = Box::leak(data.clone().into_boxed_slice());
        let tt = ttf_parser::Face::parse(leaked, 0)?;
        let rb = rustybuzz::Face::from_slice(leaked, 0)
            .ok_or_else(|| format!("rustybuzz could not load {path}"))?;
        Ok(Face { data, upem: tt.units_per_em() as f64, rb, tt })
    }

    fn shape(&self, text: &str) -> Shaped {
        let mut buf = rustybuzz::UnicodeBuffer::new();
        buf.push_str(text);
        let out = rustybuzz::shape(&self.rb, &[], buf);
        let infos = out.glyph_infos();
        let pos = out.glyph_positions();
        let mut glyphs = Vec::with_capacity(infos.len());
        let mut width = 0.0;
        for (i, p) in pos.iter().enumerate() {
            glyphs.push(Glyph {
                gid: infos[i].glyph_id as u16,
                adv: p.x_advance,
                xo: p.x_offset,
                yo: p.y_offset,
            });
            width += p.x_advance as f64;
        }
        Shaped { glyphs, width }
    }

    fn width_pt(&self, sh: &Shaped, size: f64) -> f64 {
        sh.width * size / self.upem
    }

    fn unicode_map(&self, text: &str, sh: &Shaped) -> HashMap<u16, u16> {
        let mut map = HashMap::new();
        for ch in text.chars() {
            if let Some(g) = self.tt.glyph_index(ch) {
                map.insert(g.0, ch as u32 as u16);
            }
        }
        for g in &sh.glyphs {
            map.entry(g.gid).or_insert(0x20);
        }
        map
    }
}

// ------------------------------------------------------------- pdf primitives

fn nm(s: &str) -> Object {
    Object::Name(s.as_bytes().to_vec())
}

fn int(v: i64) -> Object {
    Object::Integer(v)
}

fn real(v: f64) -> Object {
    Object::Real(v)
}

fn arr(items: Vec<Object>) -> Object {
    Object::Array(items)
}

fn num(o: &Object) -> f64 {
    match o {
        Object::Integer(i) => *i as f64,
        Object::Real(f) => *f,
        _ => 0.0,
    }
}

type M = [f64; 6];
const IDENT: M = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

fn mul(m1: M, m2: M) -> M {
    [
        m1[0] * m2[0] + m1[1] * m2[2],
        m1[0] * m2[1] + m1[1] * m2[3],
        m1[2] * m2[0] + m1[3] * m2[2],
        m1[2] * m2[1] + m1[3] * m2[3],
        m1[4] * m2[0] + m1[5] * m2[2] + m2[4],
        m1[4] * m2[1] + m1[5] * m2[3] + m2[5],
    ]
}

fn apply(m: M, x: f64, y: f64) -> (f64, f64) {
    (m[0] * x + m[2] * y + m[4], m[1] * x + m[3] * y + m[5])
}

fn page_id(doc: &Document, page: usize) -> Res<ObjectId> {
    doc.get_pages()
        .get(&(page as u32 + 1))
        .copied()
        .ok_or_else(|| format!("page {} not found", page + 1).into())
}

fn page_height(doc: &Document, page: usize) -> f64 {
    let id = match page_id(doc, page) {
        Ok(id) => id,
        Err(_) => return 792.0,
    };
    let media = doc
        .get_object(id)
        .ok()
        .and_then(|o| o.as_dict().ok())
        .and_then(|d| d.get(b"MediaBox").ok().cloned());

    if let Some(Object::Array(a)) = media {
        if a.len() == 4 {
            return num(&a[3]) - num(&a[1]);
        }
    }
    792.0
}

/// Removes text-showing operators whose origin falls inside one of `rects`
/// (given in PDF space, y up). Labels outside the boxes are left untouched.
fn strip_text_in_rects(doc: &mut Document, page: usize, rects: &[[f64; 4]]) -> Res<(usize, M)> {
    if rects.is_empty() {
        return Ok((0, IDENT));
    }

    let id = page_id(doc, page)?;
    let pd = doc.get_object(id)?.as_dict()?.clone();

    // gather existing content bytes
    let mut bytes: Vec<u8> = Vec::new();
    match pd.get(b"Contents").ok().cloned() {
        Some(Object::Reference(r)) => bytes.extend(stream_bytes(doc, r)?),
        Some(Object::Array(a)) => {
            for item in a {
                if let Object::Reference(r) = item {
                    bytes.extend(stream_bytes(doc, r)?);
                    bytes.push(b'\n');
                }
            }
        }
        _ => {}
    }

    if bytes.is_empty() {
        return Ok((0, IDENT));
    }

    let content = Content::decode(&bytes)?;
    let debug = std::env::var("CPD_DEBUG").is_ok();
    if debug {
        eprintln!("ops={} bytes={} rects={:?}", content.operations.len(), bytes.len(), rects);
    }

    let mut out: Vec<Operation> = Vec::new();
    let mut ctm = IDENT;
    let mut stack: Vec<M> = Vec::new();
    let mut tm = IDENT;
    let mut tlm = IDENT;
    let mut leading = 0.0f64;
    let mut removed = 0usize;

    for op in content.operations {
        match op.operator.as_str() {
            "q" => stack.push(ctm),
            "Q" => ctm = stack.pop().unwrap_or(IDENT),
            "cm" => {
                if op.operands.len() >= 6 {
                    let m: M = [
                        num(&op.operands[0]),
                        num(&op.operands[1]),
                        num(&op.operands[2]),
                        num(&op.operands[3]),
                        num(&op.operands[4]),
                        num(&op.operands[5]),
                    ];
                    ctm = mul(m, ctm);
                }
            }
            "BT" => {
                tm = IDENT;
                tlm = IDENT;
            }
            "Tm" => {
                if op.operands.len() >= 6 {
                    tm = [
                        num(&op.operands[0]),
                        num(&op.operands[1]),
                        num(&op.operands[2]),
                        num(&op.operands[3]),
                        num(&op.operands[4]),
                        num(&op.operands[5]),
                    ];
                    tlm = tm;
                }
            }
            "Td" | "TD" => {
                if op.operands.len() >= 2 {
                    let tx = num(&op.operands[0]);
                    let ty = num(&op.operands[1]);
                    if op.operator == "TD" {
                        leading = -ty;
                    }
                    tlm = mul([1.0, 0.0, 0.0, 1.0, tx, ty], tlm);
                    tm = tlm;
                }
            }
            "T*" => {
                tlm = mul([1.0, 0.0, 0.0, 1.0, 0.0, -leading], tlm);
                tm = tlm;
            }
            "TL" => {
                if !op.operands.is_empty() {
                    leading = num(&op.operands[0]);
                }
            }
            "Tj" | "TJ" | "'" | "\"" => {
                let (dx, dy) = apply(mul(tm, ctm), 0.0, 0.0);
                let inside = rects
                    .iter()
                    .any(|r| dx >= r[0] && dx <= r[2] && dy >= r[1] && dy <= r[3]);
                if debug {
                    eprintln!("TEXT at ({:.1},{:.1}) inside={}", dx, dy, inside);
                }
                if inside {
                    removed += 1;
                    continue;
                }
            }
            _ => {}
        }
        out.push(op);
    }

    if removed == 0 {
        return Ok((0, ctm));
    }

    let new_bytes = Content { operations: out }.encode()?;
    let cs = doc.add_object(Stream::new(Dictionary::new(), new_bytes));

    let mut pd2 = doc.get_object(id)?.as_dict()?.clone();
    pd2.set("Contents", Object::Reference(cs));
    doc.objects.insert(id, Object::Dictionary(pd2));

    Ok((removed, ctm))
}

/// Inverse of a 2-D affine matrix.
fn invert(m: M) -> M {
    let det = m[0] * m[3] - m[1] * m[2];
    if det.abs() < 1e-9 {
        return IDENT;
    }
    [
        m[3] / det,
        -m[1] / det,
        -m[2] / det,
        m[0] / det,
        (m[2] * m[5] - m[3] * m[4]) / det,
        (m[1] * m[4] - m[0] * m[5]) / det,
    ]
}

fn stream_bytes(doc: &Document, id: ObjectId) -> Res<Vec<u8>> {
    match doc.get_object(id)? {
        Object::Stream(s) => Ok(s.decompressed_content().unwrap_or_else(|_| s.content.clone())),
        _ => Ok(Vec::new()),
    }
}

// ------------------------------------------------------------ font embedding

/// Embeds a font containing only the glyphs this job draws.
///
/// `subsetter` renumbers glyphs (they must stay consecutive), so the caller
/// gets back an old-gid → new-gid table and must draw with the *new* ids.
fn embed_font(
    doc: &mut Document,
    face: &Face,
    used: &HashMap<u16, u16>,
    tag: &str,
) -> Res<(ObjectId, HashMap<u16, u16>)> {
    let s = 1000.0 / face.upem;
    let bbox = face.tt.global_bounding_box();
    let asc = face.tt.ascender() as f64 * s;
    let desc = face.tt.descender() as f64 * s;
    let cap = face.tt.capital_height().unwrap_or(face.tt.ascender()) as f64 * s;

    // Subset first: a full Arial adds ~1 MB per certificate, a subset ~30 KB.
    let mut gids: Vec<u16> = used.keys().copied().collect();
    gids.sort_unstable();

    let mut remapper = subsetter::GlyphRemapper::new();
    remapper.remap(0);
    for gid in &gids {
        remapper.remap(*gid);
    }
    let mut gid_map: HashMap<u16, u16> = HashMap::new();
    for gid in &gids {
        if let Some(new) = remapper.get(*gid) {
            gid_map.insert(*gid, new);
        }
    }

    let font_data =
        subsetter::subset(&face.data, 0, &remapper).unwrap_or_else(|_| face.data.clone());

    let mut ff_dict = Dictionary::new();
    ff_dict.set("Length1", int(font_data.len() as i64));
    let ff_id = doc.add_object(Stream::new(ff_dict, font_data));

    let mut fd = Dictionary::new();
    fd.set("Type", nm("FontDescriptor"));
    fd.set("FontName", nm(tag));
    fd.set("Flags", int(4));
    fd.set(
        "FontBBox",
        arr(vec![
            real(bbox.x_min as f64 * s),
            real(bbox.y_min as f64 * s),
            real(bbox.x_max as f64 * s),
            real(bbox.y_max as f64 * s),
        ]),
    );
    fd.set("ItalicAngle", int(0));
    fd.set("Ascent", real(asc));
    fd.set("Descent", real(desc));
    fd.set("CapHeight", real(cap));
    fd.set("StemV", int(80));
    fd.set("FontFile2", Object::Reference(ff_id));
    let fd_id = doc.add_object(fd);

    // /W and ToUnicode are keyed by the *subset* ids, matching what we draw.
    let mut w: Vec<Object> = Vec::new();
    for gid in &gids {
        let adv = face
            .tt
            .glyph_hor_advance(ttf_parser::GlyphId(*gid))
            .unwrap_or(0) as f64
            * s;
        let new = gid_map.get(gid).copied().unwrap_or(*gid);
        w.push(int(new as i64));
        w.push(arr(vec![real(adv)]));
    }

    let mut cmap = String::from(
        "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n\
         /CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n\
         /CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n\
         1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n",
    );
    let mut entries: Vec<(u16, u16)> = used
        .iter()
        .map(|(g, u)| (gid_map.get(g).copied().unwrap_or(*g), *u))
        .collect();
    entries.sort_unstable();
    for chunk in entries.chunks(100) {
        cmap.push_str(&format!("{} beginbfchar\n", chunk.len()));
        for (g, u) in chunk {
            cmap.push_str(&format!("<{:04X}> <{:04X}>\n", g, u));
        }
        cmap.push_str("endbfchar\n");
    }
    cmap.push_str("endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n");
    let tu_id = doc.add_object(Stream::new(Dictionary::new(), cmap.into_bytes()));

    let mut cid = Dictionary::new();
    cid.set("Type", nm("Font"));
    cid.set("Subtype", nm("CIDFontType2"));
    cid.set("BaseFont", nm(tag));
    let mut csi = Dictionary::new();
    csi.set("Registry", Object::string_literal("Adobe"));
    csi.set("Ordering", Object::string_literal("Identity"));
    csi.set("Supplement", int(0));
    cid.set("CIDSystemInfo", Object::Dictionary(csi));
    cid.set("FontDescriptor", Object::Reference(fd_id));
    cid.set("DW", int(1000));
    cid.set("W", arr(w));
    cid.set("CIDToGIDMap", nm("Identity"));
    let cid_id = doc.add_object(cid);

    let mut f = Dictionary::new();
    f.set("Type", nm("Font"));
    f.set("Subtype", nm("Type0"));
    f.set("BaseFont", nm(tag));
    f.set("Encoding", nm("Identity-H"));
    f.set("DescendantFonts", arr(vec![Object::Reference(cid_id)]));
    f.set("ToUnicode", Object::Reference(tu_id));
    Ok((doc.add_object(f), gid_map))
}

/// Registers `font_id` under a name that cannot clash with the station's own
/// resources (stations already use F1…F6).
fn register_font(doc: &mut Document, page: usize, preferred: &str, font_id: ObjectId) -> Res<String> {
    let id = page_id(doc, page)?;
    let mut pd = doc.get_object(id)?.as_dict()?.clone();

    let mut res_dict = match pd.get(b"Resources").ok().cloned() {
        Some(Object::Reference(r)) => doc.get_object(r)?.as_dict()?.clone(),
        Some(Object::Dictionary(d)) => d,
        _ => Dictionary::new(),
    };

    let mut font_dict = match res_dict.get(b"Font").ok().cloned() {
        Some(Object::Reference(r)) => doc.get_object(r)?.as_dict()?.clone(),
        Some(Object::Dictionary(d)) => d,
        _ => Dictionary::new(),
    };

    let mut name = preferred.to_string();
    let mut n = 0;
    while font_dict.get(name.as_bytes()).is_ok() {
        n += 1;
        name = format!("{preferred}{n}");
    }

    font_dict.set(name.clone(), Object::Reference(font_id));
    res_dict.set("Font", Object::Dictionary(font_dict));
    pd.set("Resources", Object::Dictionary(res_dict));
    doc.objects.insert(id, Object::Dictionary(pd));

    Ok(name)
}

fn append_content(doc: &mut Document, page: usize, bytes: Vec<u8>) -> Res<()> {
    let id = page_id(doc, page)?;
    let mut pd = doc.get_object(id)?.as_dict()?.clone();

    let cs_id = doc.add_object(Stream::new(Dictionary::new(), bytes));

    let new_contents = match pd.get(b"Contents").ok().cloned() {
        Some(Object::Reference(r)) => arr(vec![Object::Reference(r), Object::Reference(cs_id)]),
        Some(Object::Array(mut a)) => {
            a.push(Object::Reference(cs_id));
            Object::Array(a)
        }
        _ => Object::Reference(cs_id),
    };
    pd.set("Contents", new_contents);
    doc.objects.insert(id, Object::Dictionary(pd));
    Ok(())
}

fn esc_num(v: f64) -> String {
    format!("{:.3}", v)
}

fn main() -> Res<()> {
    let raw = match std::env::args().nth(1) {
        Some(p) => fs::read_to_string(p)?,
        None => {
            let mut s = String::new();
            std::io::stdin().read_to_string(&mut s)?;
            s
        }
    };
    let job: Job = serde_json::from_str(&raw)?;

    let regular = Face::load(&job.fonts.regular)?;
    let bold = Face::load(&job.fonts.bold)?;

    let mut shaped: Vec<(Shaped, f64)> = Vec::new();
    let mut reg_used: HashMap<u16, u16> = HashMap::new();
    let mut bold_used: HashMap<u16, u16> = HashMap::new();

    for f in &job.fields {
        let face = if f.bold { &bold } else { &regular };
        let sh = face.shape(&f.text);
        let mut size = f.size;
        if let Some(maxw) = f.max_width {
            let w = face.width_pt(&sh, size);
            if w > maxw && w > 0.0 {
                size = (size * maxw / w).max(6.0);
            }
        }
        let um = face.unicode_map(&f.text, &sh);
        let bucket = if f.bold { &mut bold_used } else { &mut reg_used };
        for (k, v) in &um {
            bucket.insert(*k, *v);
        }
        shaped.push((sh, size));
    }

    let mut doc = Document::load(&job.station)?;
    let h = page_height(&doc, job.page);

    // cover boxes, converted from top-left coords to PDF coords (y up)
    let covers: Vec<[f64; 4]> = job
        .fields
        .iter()
        .filter_map(|f| f.cover)
        .map(|c| [c[0], h - c[3], c[2], h - c[1]])
        .collect();

    let (removed, station_ctm) = strip_text_in_rects(&mut doc, job.page, &covers)?;
    let inv = invert(station_ctm);

    let (f0, map0) = embed_font(&mut doc, &regular, &reg_used, "CPDRegular")?;
    let (f1, map1) = embed_font(&mut doc, &bold, &bold_used, "CPDBold")?;
    let n0 = register_font(&mut doc, job.page, "CpR", f0)?;
    let n1 = register_font(&mut doc, job.page, "CpB", f1)?;

    // Cancel whatever transform the station left in effect, so our coordinates
    // are plain top-left page points.
    let mut content = format!(
        "q\n{} {} {} {} {} {} cm\n",
        esc_num(inv[0]), esc_num(inv[1]), esc_num(inv[2]),
        esc_num(inv[3]), esc_num(inv[4]), esc_num(inv[5])
    );

    // Paint the cover boxes white. Stripping above handles text in the page
    // stream; this also hides any value the station keeps inside a Form XObject.
    for r in &covers {
        content.push_str(&format!(
            "q 1 1 1 rg {} {} {} {} re f Q\n",
            esc_num(r[0]),
            esc_num(r[1]),
            esc_num(r[2] - r[0]),
            esc_num(r[3] - r[1])
        ));
    }
    content.push_str("BT\n");
    let mut last_font = String::new();
    let mut last_size = -1.0f64;

    for (i, f) in job.fields.iter().enumerate() {
        let (sh, size) = &shaped[i];
        let face = if f.bold { &bold } else { &regular };
        let font_name = format!("/{}", if f.bold { &n1 } else { &n0 });

        if font_name != last_font || (*size - last_size).abs() > 1e-9 {
            content.push_str(&format!("{} {} Tf\n", font_name, esc_num(*size)));
            last_font = font_name.clone();
            last_size = *size;
        }

        let total = face.width_pt(sh, *size);
        let mut pen = if f.align == "center" { f.cx - total / 2.0 } else { f.x };
        let gmap = if f.bold { &map1 } else { &map0 };

        for g in &sh.glyphs {
            let gx = pen + (g.xo as f64) * size / face.upem;
            let gy = (h - f.y) + (g.yo as f64) * size / face.upem;
            let cid = gmap.get(&g.gid).copied().unwrap_or(g.gid);
            content.push_str(&format!(
                "1 0 0 1 {} {} Tm\n<{:04X}> Tj\n",
                esc_num(gx),
                esc_num(gy),
                cid
            ));
            pen += (g.adv as f64) * size / face.upem;
        }
    }
    content.push_str("ET\nQ\n");

    append_content(&mut doc, job.page, content.into_bytes())?;
    doc.compress();
    doc.save(&job.output)?;

    println!(
        "{}",
        serde_json::json!({
            "ok": true,
            "output": job.output,
            "fields": job.fields.len(),
            "removed": removed,
            "bytes": fs::metadata(&job.output).map(|m| m.len()).unwrap_or(0)
        })
    );
    Ok(())
}
