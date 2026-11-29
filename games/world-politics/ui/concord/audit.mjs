import { createServer } from "node:http";
import { readFileSync, mkdirSync, writeFileSync } from "node:fs";
import { dirname, extname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { inflateSync } from "node:zlib";
import { chromium } from "playwright";

const root = dirname(fileURLToPath(import.meta.url));
const outDir = join(root, "audit-out");
const types = { ".html": "text/html; charset=utf-8", ".css": "text/css", ".js": "text/javascript", ".png": "image/png" };

function paeth(a, b, c) {
  const p = a + b - c;
  const pa = Math.abs(p - a);
  const pb = Math.abs(p - b);
  const pc = Math.abs(p - c);
  if (pa <= pb && pa <= pc) return a;
  if (pb <= pc) return b;
  return c;
}

function decodePng(buf) {
  const sig = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
  if (!buf.subarray(0, 8).equals(sig)) throw new Error("not a png");
  let o = 8;
  let width = 0;
  let height = 0;
  let bitDepth = 0;
  let colorType = 0;
  const idats = [];
  while (o < buf.length) {
    const len = buf.readUInt32BE(o);
    o += 4;
    const type = buf.subarray(o, o + 4).toString("ascii");
    o += 4;
    const data = buf.subarray(o, o + len);
    o += len + 4;
    if (type === "IHDR") {
      width = data.readUInt32BE(0);
      height = data.readUInt32BE(4);
      bitDepth = data[8];
      colorType = data[9];
    } else if (type === "IDAT") idats.push(data);
    else if (type === "IEND") break;
  }
  if (bitDepth !== 8 || (colorType !== 6 && colorType !== 2)) throw new Error("unsupported png");
  const bpp = colorType === 6 ? 4 : 3;
  const raw = inflateSync(Buffer.concat(idats));
  const stride = width * bpp;
  const out = Buffer.alloc(height * stride);
  let i = 0;
  for (let y = 0; y < height; y++) {
    const filter = raw[i++];
    for (let x = 0; x < stride; x++) {
      const v = raw[i++];
      const left = x >= bpp ? out[y * stride + x - bpp] : 0;
      const up = y > 0 ? out[(y - 1) * stride + x] : 0;
      const ul = y > 0 && x >= bpp ? out[(y - 1) * stride + x - bpp] : 0;
      let r = v;
      if (filter === 1) r = (v + left) & 255;
      else if (filter === 2) r = (v + up) & 255;
      else if (filter === 3) r = (v + Math.floor((left + up) / 2)) & 255;
      else if (filter === 4) r = (v + paeth(left, up, ul)) & 255;
      else if (filter !== 0) throw new Error("bad filter");
      out[y * stride + x] = r;
    }
  }
  return { width, height, bpp, data: out };
}

function pixel(img, x, y) {
  const xi = Math.max(0, Math.min(img.width - 1, Math.round(x)));
  const yi = Math.max(0, Math.min(img.height - 1, Math.round(y)));
  const i = (yi * img.width + xi) * img.bpp;
  return [img.data[i], img.data[i + 1], img.data[i + 2]];
}

function near(got, want, tol) {
  return Math.abs(got[0] - want[0]) <= tol && Math.abs(got[1] - want[1]) <= tol && Math.abs(got[2] - want[2]) <= tol;
}

const expect = {
  doctrine: [26, 23, 20],
  window: [141, 98, 48],
  concord: [156, 47, 43],
  shaken: [26, 23, 20],
};

function serve() {
  return new Promise((resolveListen) => {
    const server = createServer((req, res) => {
      const urlPath = decodeURIComponent((req.url || "/").split("?")[0]);
      const rel = urlPath === "/" ? "index.html" : urlPath.replace(/^\/+/, "");
      const file = resolve(root, rel);
      if (!file.startsWith(root)) {
        res.writeHead(403);
        res.end();
        return;
      }
      try {
        const body = readFileSync(file);
        res.writeHead(200, { "content-type": types[extname(file)] || "application/octet-stream" });
        res.end(body);
      } catch {
        res.writeHead(404);
        res.end();
      }
    });
    server.listen(0, "127.0.0.1", () => resolveListen(server));
  });
}

const failures = [];
function check(ok, msg) {
  if (!ok) failures.push(msg);
}

mkdirSync(outDir, { recursive: true });
const server = await serve();
const port = server.address().port;
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 860 }, deviceScaleFactor: 1 });
await page.goto(`http://127.0.0.1:${port}/`, { waitUntil: "domcontentloaded" });

async function shot(name, state) {
  const buf = await page.screenshot({ path: join(outDir, `${name}.png`) });
  const img = decodePng(buf);
  check(img.width >= 1200 && img.height >= 700, `${name}: frame ${img.width}x${img.height}`);
  const colors = new Set();
  for (let y = 0; y < img.height; y += 24) {
    for (let x = 0; x < img.width; x += 24) {
      const p = pixel(img, x, y);
      colors.add(p.join(","));
    }
  }
  check(colors.size >= 8, `${name}: blank capture`);
  const box = await page.locator("[data-seal]").boundingBox();
  check(box !== null, `${name}: seal missing`);
  if (box) {
    const sample = pixel(img, box.x + box.width / 2, box.y + box.height / 2);
    check(near(sample, expect[state], 28), `${name}: seal ${sample.join(",")} is not ${state}`);
  }
  check(buf.length > 12000, `${name}: capture too small`);
}

async function notice() {
  return page.locator("[data-notice]").innerText();
}
async function click(label) {
  await page.locator(`[data-command="${label}"]`).click();
}
async function fact(name) {
  await page.locator(`[data-world="${name}"]`).click();
}

await shot("01-doctrine", "doctrine");
check((await notice()).includes("aucun office"), "doctrine notice");
await click("Constater la fenêtre");
await shot("02-window-refused", "doctrine");
check((await notice()).includes("Le régime tient encore"), "refusal notice");
await fact("bankruptcy");
await fact("chaos");
await fact("regimeHolds");
await click("Constater la fenêtre");
await shot("03-window-open", "window");
check((await page.locator("[data-office]").innerText()) === "Aucun office", "crisis grants no office");
check((await notice()).includes("ne confère pas"), "window notice");
await click("Recevoir l’office");
await shot("04-office-too-soon", "window");
check((await notice()).includes("trop courte"), "short concord");
await click("Tenir 90 jours");
await click("Recevoir l’office");
await shot("05-office", "concord");
check((await page.locator("[data-office]").innerText()) === "Gouvernement de concorde", "office title");
check((await page.locator("[data-fact=assemblies]").innerText()) === "non requises", "assemblies");
check((await page.locator("[data-fact=election]").innerText()) === "non", "election");
check((await page.locator("[data-fact=rank]").innerText()) === "aucun", "rank");
await page.locator("[data-regalian=diplomacy]").click();
await shot("06-regalian", "concord");
check((await notice()).includes("non soumis"), "regalian act");
check((await page.locator("[data-regalian=neutralize]").count()) === 0, "no neutralize control");
await click("Ébranler la concorde");
await shot("07-shaken", "shaken");
check((await page.locator("[data-office]").innerText()) === "Aucun office", "lapse");
check((await notice()).includes("Aucun score"), "rupture unscored");
await click("Restaurer");
await shot("08-restored", "concord");
check((await notice()).includes("rétablie"), "restricted restore");

await browser.close();
server.close();
const report = { ok: failures.length === 0, failures, captures: 8 };
writeFileSync(join(outDir, "report.json"), JSON.stringify(report, null, 2));
if (!report.ok) {
  console.error(report.failures.join("\n"));
  process.exit(1);
}
console.log("PASS concord UI: 8 captures verified");
