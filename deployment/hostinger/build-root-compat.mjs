/**
 * Build a Hostinger inode-safe root package.
 *
 * Hostinger Premium shared hosting hit its inode limit, so new hashed asset
 * filenames cannot be created. This builder keeps the optimized CONTENT from
 * the latest dist/ but writes it under the ALREADY EXISTING filenames from the
 * previous verified deployment (commit c58ea51). Extracting this ZIP over the
 * live root therefore only overwrites files and needs no new inodes.
 */
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const root = process.cwd();
const distDir = path.join(root, 'frontend/dist');
const outDir = path.join(root, 'deployment/hostinger/root-build-compat');
const zipPath = path.join(root, 'deployment/hostinger/root-domain-compat.zip');
const baseline = 'c58ea51';

if (!fs.existsSync(path.join(distDir, 'index.html'))) {
  throw new Error('frontend/dist missing — run build-root.ps1 first');
}

fs.rmSync(outDir, { recursive: true, force: true });
fs.mkdirSync(outDir, { recursive: true });

// Old asset names from the already-deployed verified build.
const oldList = execFileSync('git', ['ls-tree', '-r', '--name-only', baseline, '--', 'deployment/hostinger/root-build/assets/'], { cwd: root, encoding: 'utf8' })
  .trim().split('\n').filter(Boolean)
  .map((p) => path.basename(p));

const key = (name) => name.replace(/-[A-Za-z0-9_-]+\.(js|css)$/, '.$1');
const oldByKey = new Map(oldList.map((n) => [key(n), n]));

const newAssets = fs.readdirSync(path.join(distDir, 'assets'));
const rename = new Map();
for (const name of newAssets) {
  const target = oldByKey.get(key(name));
  if (!target) throw new Error(`No existing Hostinger filename for new asset: ${name}`);
  rename.set(name, target);
}

function copyTree(src, dst) {
  for (const entry of fs.readdirSync(src, { withFileTypes: true })) {
    const from = path.join(src, entry.name);
    const to = path.join(dst, entry.name);
    if (entry.isDirectory()) { fs.mkdirSync(to, { recursive: true }); copyTree(from, to); }
    else if (entry.isFile()) fs.copyFileSync(from, to);
  }
}

// Copy everything except assets/ and image.jpg (handled below).
for (const entry of fs.readdirSync(distDir, { withFileTypes: true })) {
  if (entry.name === 'assets') continue;
  if (entry.name === 'image.jpg') continue;
  const from = path.join(distDir, entry.name);
  const to = path.join(outDir, entry.name);
  if (entry.isDirectory()) { fs.mkdirSync(to, { recursive: true }); copyTree(from, to); }
  else if (entry.isFile()) fs.copyFileSync(from, to);
}

// Optimized image content under the EXISTING image.png filename.
const jpg = path.join(distDir, 'image.jpg');
if (fs.existsSync(jpg)) fs.copyFileSync(jpg, path.join(outDir, 'image.png'));
else fs.copyFileSync(path.join(distDir, 'image.png'), path.join(outDir, 'image.png'));

// Assets under existing filenames.
const outAssets = path.join(outDir, 'assets');
fs.mkdirSync(outAssets, { recursive: true });
for (const [newName, oldName] of rename) {
  fs.copyFileSync(path.join(distDir, 'assets', newName), path.join(outAssets, oldName));
}

// Rewrite ALL internal references (HTML, JS and CSS) to existing filenames.
// Lazy chunks import other chunks by hashed filename; those specifiers must be
// remapped too, otherwise the browser requests non-existent new filenames.
function walkReplace(dir) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, entry.name);
    if (entry.isDirectory()) walkReplace(p);
    else if (entry.isFile() && /\.(?:html|js|css)$/.test(p)) {
      let text = fs.readFileSync(p, 'utf8');
      for (const [newName, oldName] of rename) text = text.split(newName).join(oldName);
      text = text.split('/image.jpg').join('/image.png');
      fs.writeFileSync(p, text);
    }
  }
}
walkReplace(outDir);

// Root .htaccess from the committed root build (correct SPA/API rules).
fs.copyFileSync(path.join(root, 'deployment/hostinger/root-build/.htaccess'), path.join(outDir, '.htaccess'));

for (const required of ['index.html', '.htaccess', 'assets', 'sitemap.xml', 'robots.txt', 'image.png']) {
  const p = path.join(outDir, required);
  if (!fs.existsSync(p)) throw new Error(`missing ${required}`);
}
console.log(`compat dir ready: ${outDir} (assets remapped: ${rename.size})`);
