# CPD Certificate Manager

Certificate register for the Commerce Graduates' Association (CGA) CPD seminars —
**Laravel 12** (management UI + MySQL) and a **Rust** renderer that writes the PDFs.

ဒီစနစ်က လက်ရှိ certificate ထုတ်နည်းကို အစားထိုးတာပါ — seminar တစ်ခုဖန်တီး၊ attendee စာရင်း import လုပ်၊
certificate အားလုံးကို တစ်ချက်နှိပ်တာနဲ့ ထုတ်ပေးမယ်။ ထုတ်ပြီးသား PDF တွေကို ZIP နဲ့ဖြစ်စေ၊
SQL export (distribution site အတွက်) ဖြစ်စေ ယူနိုင်ပါတယ်။

---

## Why two languages

| Layer | Tech | Job |
|---|---|---|
| Web / data | Laravel 12 + MySQL | seminars, attendees, serials, audit trail, verification page, exports |
| PDF engine | Rust (`renderer/`) | overlays serial / name / PA / NRC / seminar block onto a station PDF |

The PDF step is deliberately **not** in PHP. It needs exact glyph positioning for
Myanmar text, and the Rust binary does that with `rustybuzz` (shaping) + `lopdf`
(PDF surgery) in ~40 ms per certificate — fast enough to render 196 in one go.

---

## Requirements

- PHP 8.2+ with `zip`, `pdo_mysql`
- Composer 2
- MySQL 5.7+ / MariaDB 10.4+
- Rust 1.80+ (only to build the renderer)
- Windows: Arial at `C:/Windows/Fonts/arial.ttf` (configurable)

## Setup

```bash
# 1. dependencies
composer install

# 2. build the renderer  →  renderer/target/release/cpd-render.exe
cd renderer && cargo build --release && cd ..

# 3. database
mysql -u root -e "CREATE DATABASE cpd_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -e "CREATE DATABASE cpd_manager_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
cp .env.example .env
php artisan key:generate

# 4. schema + the two certificate templates (station PDFs ship in storage/app/templates)
php artisan migrate
php artisan db:seed

# 5. run
php artisan serve
```

Sign in at `/login` with `CPD_ADMIN_EMAIL` / `CPD_ADMIN_PASSWORD` (default
`admin@cga.local` / `password` — **change this**).

The admin UI uses Tailwind from `public/vendor/tailwind.js` (a vendored copy of
the Play CDN), so it works with no internet connection.

---

## Daily use

1. **Seminars → New seminar** — pick a template, set the `YYYYMM` code, date, time,
   CPD hours, and one *Title / Speaker* pair per seminar in that month
   (a double-seminar month like Dec 2026 simply has two pairs).
2. **Import** the attendee `.xlsx` (columns `Name`, `NRC`, `PA`, `Email`).
   Serials are allocated automatically: `202612001`, `202612002`, …
3. **Generate** — renders every pending certificate.
4. **Download ZIP** for the whole batch, or **Export SQL** for the distribution site
   (`INSERT INTO user_management …` statements).

Corrections: edit an attendee (name / NRC / PA / email) — the record is marked
`pending` again so the next *Generate* re-renders it with the same serial, and the
change is written to `certificate_events`.

Public verification lives at `/verify` — anyone can type a serial and see the
name, seminar and date.

## Find / download a certificate

Attendees can retrieve their own certificate at `/certificates` by entering any
one of:

- name
- NRC (with or without slashes, e.g. `10/KaHtaNa(N)028903` or `10kahtanan028903`)
- PA number (with or without the `PAPP-` / `P-` prefix)
- email address

The page lists matching issued certificates and provides a **Download PDF**
button for each. Download links are signed and expire after 30 minutes — a link
cannot be guessed or reused after expiry.

### Cached PDFs vs on-demand rendering

`cpd:issue` writes every PDF to `storage/app/certificates/<code>/` so a normal
download is a straight file send. If a file is missing — pruned to save space, or
the row was issued by hand — `CertificateController::send()` re-renders it with the
Rust binary, saves it back, and serves it. The lookup page never shows
"not ready yet" for an issued row.

Old files can be dropped safely; the row stays `issued` and rebuilds on demand:

```bash
php artisan cpd:prune-pdfs --months=6 --dry-run   # list what would go
php artisan cpd:prune-pdfs --months=6             # delete, keep rows issued
```

Run it from cron monthly if disk matters. A month is roughly 120 MB (640 KB per
PDF), so 6 months of retention keeps about 700 MB on disk.

---

## Public registration (outside attendees)

Each seminar has its own registration link, `/register/<slug>` (e.g.
`/register/2026-dec`). `/register` lists every seminar currently open.

1. On the seminar page the **Public registration** card shows the link and a
   single **Open registration / Close registration** button.
2. Opening it creates the slug on first use (`2026-dec`, or `2026-dec-202612` if
   a month already has one).
3. The form mirrors the old CGA page: *U / Daw* + name, NRC in four parts
   (state → township → type → 6-digit number), phone, email, PA/ACCA and
   transaction id.
4. A successful entry is stored as an attendee with `source = public`,
   `status = pending`, and the next serial — it then flows through
   **Generate** exactly like an imported row.

Guards:

- the township dropdown only offers townships that belong to the chosen state,
  and the server re-checks it;
- the same NRC cannot register twice for the same seminar (unique index plus a
  friendly error);
- `registration_opens_at` / `registration_closes_at` and `capacity` are enforced
  server-side, so a saved link stops working when the window closes or the
  seminar is full;
- the POST route is rate limited to 30 requests per minute.

The township catalogue is `storage/app/data/nrcdb.json` (state number → township
codes, 429 townships). Replace that file to change the list — nothing else needs
to know.

Opening a seminar without the UI (useful in a script):

```bash
php artisan tinker --execute="
\$s = App\Models\Seminar::where('code','202612')->first();
\$s->openRegistration(capacity: 250, closesAt: '2026-12-10 18:00');
echo \$s->registrationUrl();
"
```

`openRegistration()` creates the slug if needed and returns the public URL;
`closeRegistration()` flips the flag off. Both are on the `Seminar` model, so the
button in the UI and any script take the same path.

### CLI

```bash
# import a month straight from the master workbook
php artisan cpd:import "C:/path/cpd_12_2026.xlsx" \
  --code=202612 --date=2026-12-13 --month=2026-DEC \
  --time="From 8:30 AM to 12:30 PM" --hours="4 Hours" \
  --template=letter-double \
  --entry="IFRS For SME Part-2|U Moe Kyaw (Secretary-CGA)" \
  --entry="Geopolitics and Geoeconomics ; implication for Myanmar|Dr. Maung Aung"

# render everything pending (works without a queue worker)
php artisan cpd:issue 202612

# re-render every certificate of a month, e.g. after fixing an NRC
php artisan cpd:issue 202612 --force
```

The import picks the worksheet called **`cpd`** when the workbook has one (the
registration exports also carry a raw `Worksheet` sheet), otherwise the first
sheet. Header row must contain at least `Name` and `NRC`; `PA` and `Email` are
used when present. A `PA` of `-` is stored as empty.

Serials always come from the database, never from the workbook — the December
list's `Serial` column starts on a `SEQUENCE()` formula with no cached value, and
re-importing must not duplicate numbers.

---

## Email campaigns (AWS SES)

**Admin → Emails** sends CPD notices through the AWS SES v2 API. There is no AWS
SDK dependency: `App\Services\SesClient` signs the JSON requests with Signature
Version 4 and `SesMailer` builds the MIME message.

### Configure

```dotenv
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=ap-southeast-1

CPD_EMAIL_FROM="cpd@yourdomain.com"     # must be a verified SES identity
CPD_EMAIL_FROM_NAME="CGA CPD"
CPD_EMAIL_REPLY_TO="info@yourdomain.com"
CPD_EMAIL_LINK_DAYS=30
CPD_EMAIL_MAX_RECIPIENTS=2000
CPD_EMAIL_RATE_PER_SECOND=10            # match the SES account rate
```

Set `APP_URL` to the public admin URL (for example
`https://cpd.cgamyanmar.org`). Queued mail builds the signed certificate link
from it, so a `localhost` value would put unusable links in real emails. On a
Windows PHP zip without `curl.cainfo`, point `CPD_EMAIL_CA_BUNDLE` at a CA file
(Git for Windows ships one).

The IAM user needs `ses:SendEmail`, `ses:GetAccount`,
`ses:ListEmailIdentities`, and `ses:CreateEmailIdentity`.

Open **Admin → SES** to see the account region, daily quota, sending rate and
verified identities. The same page can request verification for a new address or
domain and send a test message. A brand-new AWS account is usually in the SES
**sandbox**: verify each recipient address, or request production access in the
AWS console.

### Send a campaign

1. **Emails → New campaign** (or **Email attendees** on a seminar page, which
   preselects that seminar).
2. Pick an audience: issued certificates, all attendees with an email, online
   registrations, or a pasted address list. The recipient count updates live.
3. Write the message. `{{name}}`, `{{serial}}`, `{{month_label}}`,
   `{{seminar_title}}`, `{{seminar_date}}`, `{{cpd_hours}}`,
   `{{certificate_url}}`, `{{nrc}}`, `{{pa}}` and `{{email}}` are filled per
   recipient. A signed download link is inserted for attendees, and the PDF can be
   attached (rendered on demand if it is not on disk).
4. Save the draft, open it, **send a test copy**, then **Send**.
5. The campaign page tracks `sent` / `failed` / `pending` per address, stores the
   SES message id, and offers **Retry failed**.

`QUEUE_CONNECTION=sync` sends inside the web request. For a large list set it to
`database` and keep `php artisan queue:work` running; the jobs are spaced by
`CPD_EMAIL_RATE_PER_SECOND` to stay inside the SES rate limit.

### Contact lists

**Admin → Contacts** keeps reusable mailing lists that are not tied to a
seminar. Each list accepts a CSV or XLSX upload with a header row:

```csv
Email,Name,Phone,Organization
daw.me@example.com,DAW ME ME THAN,,CGA
```

Only `Email` is required. Addresses are lower-cased, invalid rows are skipped,
and re-uploading the same file updates matching contacts instead of duplicating
them. A one-column address list without a header also works. Individual contacts
can be added, edited or removed, and the list can be exported back to CSV.

In a campaign choose **A saved contact list** and pick the list. Contact
campaigns have no certificate link or PDF attachment (those need an attendee
record); `{{name}}` and `{{email}}` are filled from the contact.

---

## How the layout works

A certificate is a **station PDF** (the real CGA artwork, already carrying the logo,
signatures and labels) plus text drawn on top. Coordinates live in the template's
`layout` JSON, not in code — so a new station only needs a new row in `templates`.

```jsonc
{
  "serial": { "x": 45.7,  "y": 194.5, "size": 10.4, "bold": false, "align": "left",
              "cover": [38.9, 184.5, 139.8, 198.5] },
  "name":   { "cx": 246.5, "y": 288.5, "size": 13.2, "bold": true,  "align": "center",
              "max_width": 208, "cover": [140, 274, 354, 293] },
  "pa":     { "cx": 464.2, "y": 288.5, "size": 13.2, "bold": true,  "align": "center",
              "cover": [430, 274, 500, 293] },
  "nrc":    { "cx": 310.5, "y": 341.9, "size": 13.2, "bold": true,  "align": "center",
              "cover": [187, 328, 448, 347] },

  "entry_x": 226.3,
  "entry_y": [431.4, 454.6, 475.0, 498.1],   // Title, Speaker, Title, Speaker
  "entry_size": 9.3, "entry_bold": true, "entry_pitch": 23.2,
  "entry_cover": { "x1": 222, "x2": 585, "top": 10, "bottom": 4 },

  "meta": [
    { "key": "time",  "x": 226.3, "y": 525.6, "size": 11.3, "cover": [222, 514.6, 585, 529.6] },
    { "key": "hours", "x": 226.3, "y": 548.9, "size": 11.3, "cover": [222, 537.9, 585, 552.9] },
    { "key": "date",  "x": 226.3, "y": 569.2, "size": 11.3, "cover": [222, 558.2, 585, 573.2] }
  ]
}
```

`cover` is the rectangle painted white over the station's own value before the
new text goes down (`x1, y1, x2, y2` in top-left page points). Keep it inside the
row: it must stop short of the printed labels and of the underlines — the name
underline sits at y = 295.8 and the NRC underline at y = 350, which is why those
covers stop at 293 and 347. Without a `cover`, the layout service derives one
from the anchor, which is good enough to get a new station started.

`align: "center"` uses `cx` as the centre line; `max_width` shrinks the font until
the text fits (that is what keeps a 27-character name clear of the `PA No.` label).
Seminar entries fill `entry_y` in order and spill past the last slot at `entry_pitch`.

### Renderer protocol

`cpd-render job.json` → one PDF. The job is built by `App\Services\CertificateLayout`:

```json
{
  "station": "storage/app/templates/station_letter_double.pdf",
  "output": "storage/app/certificates/202612/cpd_202612_001.pdf",
  "page": 0,
  "fonts": { "regular": "C:/Windows/Fonts/arial.ttf", "bold": "C:/Windows/Fonts/arialbd.ttf" },
  "fields": [
    { "text": "202612001", "x": 45.7, "y": 194.5, "size": 10.4, "align": "left" },
    { "text": "DAW ME ME THAN", "cx": 246.5, "y": 288.5, "size": 13.2, "bold": true, "align": "center", "max_width": 208 }
  ]
}
```

The renderer embeds the TTF as a Type0 / Identity-H font and places **every glyph
individually** from the shaper's output. That is why Myanmar titles (e.g. the
March/April seminars) render correctly instead of as broken clusters.

Two details that make it work on a real station:

- **Only used glyphs are embedded.** A full Arial adds ~1.7 MB per certificate;
  subsetting (`subsetter` crate, glyph ids remapped, `/W` and `ToUnicode` keyed by
  the new ids) brings a certificate down to ~640 KB — basically the station's own
  size.
- **The station's leftover transform is cancelled.** Word-printed stations leave
  `0.75 0 0 -0.75 0 792 cm` in effect; the renderer tracks the final CTM while it
  strips text and prepends its inverse, so layout coordinates stay plain
  top-left page points.

---

## Data model

```
templates ──< seminars ──< seminar_entries      (1..n Title/Speaker pairs)
                  └──────< attendees ──< certificate_events
```

- `attendees.serial` is unique across the whole system (`202612001`).
- `attendees.status`: `pending` → `issued` (or `failed`, with `error` kept for diagnosis).
- `certificate_events` is append-only: `issued`, `reissued`, `failed`.

## Tests & checks

```bash
php artisan test          # feature tests: serials, layout, covers, verify, renderer, email campaigns
```

The suite runs against a throw-away MySQL database (`cpd_manager_test`) because
`nextSequence()` uses MySQL string functions; the renderer test skips itself when
`renderer/target/release/cpd-render.exe` has not been built.

For a quick visual check of a page without a browser:

```bash
php artisan serve --port=8123
node tools/shot.mjs http://127.0.0.1:8123/seminars/1 shot.png "cpd-certificates-session=…"
```

## Deployment notes

- Run `php artisan queue:work` and set `QUEUE_CONNECTION=database` for large
  batches; the default `sync` driver renders inline (196 certificates took
  1 m 40 s on this machine).
- Point `CPD_PUBLIC_URL` at wherever the PDFs are published; it only feeds the
  exported SQL, the files themselves live in `storage/app/certificates/<code>/`.
- Set `CPD_MIRROR_PATH` to have every rendered PDF copied into a second folder —
  e.g. the OneDrive `2026/12.DEC/certificates` directory the uploader watches.
- `CPD_RENDERER` overrides the binary path if you deploy it outside the project.
