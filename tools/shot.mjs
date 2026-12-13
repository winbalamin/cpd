// Screenshots a page of the local admin using Edge headless over CDP.
//
//   node tools/shot.mjs <url> <out.png> [cookieHeaderFile]
//
// The cookie file is a plain "name=value; name2=value2" string, which lets the
// script capture pages behind the admin login without touching the app.
import { spawn } from 'node:child_process';
import fs from 'node:fs';

const [url, out, cookieFile] = process.argv.slice(2);
if (!url || !out) {
  console.error('usage: node shot.mjs <url> <out.png> [cookies.txt]');
  process.exit(1);
}

const EDGE = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const PORT = 9333;

const child = spawn(EDGE, [
  '--headless=new',
  `--remote-debugging-port=${PORT}`,
  '--user-data-dir=C:/Users/DELL/AppData/Local/Temp/edge-shot-profile',
  '--no-first-run',
  '--disable-gpu',
  '--hide-scrollbars',
  '--window-size=1400,1000',
  'about:blank',
], { stdio: 'ignore' });

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function endpoint() {
  for (let i = 0; i < 40; i++) {
    try {
      const r = await fetch(`http://127.0.0.1:${PORT}/json/version`);
      return (await r.json()).webSocketDebuggerUrl;
    } catch {
      await sleep(250);
    }
  }
  throw new Error('Edge did not expose a debugging endpoint');
}

const wsUrl = await endpoint();
const ws = new WebSocket(wsUrl);
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });

let id = 0;
const pending = new Map();
ws.onmessage = (ev) => {
  const msg = JSON.parse(ev.data);
  if (msg.id && pending.has(msg.id)) {
    pending.get(msg.id)(msg);
    pending.delete(msg.id);
  }
};

function send(method, params = {}, sessionId) {
  const mid = ++id;
  return new Promise((res) => {
    pending.set(mid, res);
    ws.send(JSON.stringify({ id: mid, method, params, sessionId }));
  });
}

// one tab
const { result: target } = await send('Target.createTarget', { url: 'about:blank' });
const { result: attached } = await send('Target.attachToTarget', { targetId: target.targetId, flatten: true });
const s = attached.sessionId;

await send('Page.enable', {}, s);
await send('Network.enable', {}, s);

if (cookieFile) {
  const raw = fs.readFileSync(cookieFile, 'utf8').trim();
  for (const pair of raw.split(';')) {
    const i = pair.indexOf('=');
    if (i < 0) continue;
    await send('Network.setCookie', {
      name: pair.slice(0, i).trim(),
      value: pair.slice(i + 1).trim(),
      domain: '127.0.0.1',
      path: '/',
    }, s);
  }
}

await send('Page.navigate', { url }, s);
await sleep(1800); // let Tailwind's runtime generate styles

const { result: shot } = await send('Page.captureScreenshot', {
  format: 'png',
  captureBeyondViewport: process.env.BEYOND !== '0',
}, s);
fs.writeFileSync(out, Buffer.from(shot.data, 'base64'));
console.log(`saved ${out}`);

ws.close();
child.kill();
process.exit(0);
