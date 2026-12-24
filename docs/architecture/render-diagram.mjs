/**
 * Renders docs/architecture/component-diagram.pu to component-diagram.png.
 *
 * Uses the PlantUML rendering service with the same deflate + encode64
 * URL algorithm PlantUML documents, so no local Java installation is
 * required. Exits non-zero when rendering is unavailable (offline).
 *
 * Usage: node docs/architecture/render-diagram.mjs
 */

import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";

const here = import.meta.dirname;
const source = path.join(here, "component-diagram.pu");
const target = path.join(here, "component-diagram.png");

const ALPHABET =
  "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz-_";

function encode6bit(value) {
  return ALPHABET[value & 0x3f];
}

function encode64(bytes) {
  let out = "";
  for (let i = 0; i < bytes.length; i += 3) {
    const b1 = bytes[i];
    const b2 = i + 1 < bytes.length ? bytes[i + 1] : 0;
    const b3 = i + 2 < bytes.length ? bytes[i + 2] : 0;
    out += encode6bit(b1 >> 2);
    out += encode6bit(((b1 & 0x03) << 4) | (b2 >> 4));
    out += encode6bit(((b2 & 0x0f) << 2) | (b3 >> 6));
    out += encode6bit(b3 & 0x3f);
  }
  return out;
}

function encodePlantuml(text) {
  const deflated = zlib.deflateRawSync(Buffer.from(text, "utf8"), { level: 9 });
  return encode64(deflated);
}

async function main() {
  const diagram = fs.readFileSync(source, "utf8");
  const encoded = encodePlantuml(diagram);
  const url = `https://www.plantuml.com/plantuml/png/${encoded}`;

  const response = await fetch(url);
  if (!response.ok) {
    console.error(`Rendering failed: HTTP ${response.status}`);
    process.exit(1);
  }

  const bytes = Buffer.from(await response.arrayBuffer());
  const signature = bytes.subarray(0, 8).toString("hex");
  const pngSignature = "89504e470d0a1a0a";
  if (signature !== pngSignature) {
    console.error("Rendering failed: response is not a PNG");
    process.exit(1);
  }

  fs.writeFileSync(target, bytes);
  console.log(`Rendered ${target} (${bytes.length} bytes).`);
}

main().catch((err) => {
  console.error(`Rendering failed: ${err.message}`);
  process.exit(1);
});
