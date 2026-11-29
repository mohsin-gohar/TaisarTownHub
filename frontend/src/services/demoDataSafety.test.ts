import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '..');
const read = (rel: string) => fs.readFileSync(path.join(root, rel), 'utf8');

test('apiFetch blocks non-read requests in PUBLIC_DEMO_DATA mode', () => {
  const api = read('services/api.ts');
  assert.match(api, /PUBLIC_DEMO_DATA && !\['GET', 'HEAD', 'OPTIONS'\]\.includes\(method\)/);
  assert.match(api, /Demo presentation only — no information was submitted\./);
  assert.match(api, /demo_blocked: true/);
});

test('public property/agency getters do not return static demo data when flag is off', () => {
  const api = read('services/api.ts');
  assert.match(api, /if \(!API_BASE_URL\) \{\s*if \(PUBLIC_DEMO_DATA\) return PRESENTATION_PROPERTIES\.map/);
  assert.match(api, /if \(!API_BASE_URL\) \{\s*if \(PUBLIC_DEMO_DATA\) return buildStaticPublicCatalog\(\);/);
  assert.match(api, /if \(!PUBLIC_DEMO_DATA\) return null;\s*\/\/ Frontend-only presentation demo data, gated by explicit flag\./);
});

test('no direct fetch/axios/XMLHttpRequest outside api service and guarded auth flow pages', () => {
  const srcDir = root;
  const offenders: string[] = [];
  const walk = (dir: string) => {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) {
        if (['node_modules', 'dist', '.git'].includes(entry.name)) continue;
        walk(full);
      } else if (/\.(ts|tsx|js|jsx)$/.test(entry.name)) {
        const rel = path.relative(srcDir, full).replace(/\\/g, '/');
        if (rel.includes('.test.')) continue;
        if (rel === 'services/api.ts') continue;
        const content = fs.readFileSync(full, 'utf8');
        if (/\bfetch\(|axios\(|XMLHttpRequest|sendBeacon\(/.test(content)) {
          if (rel === 'pages/AuthFlowPages.tsx') {
            assert.match(content, /PUBLIC_DEMO_DATA/, 'AuthFlowPages must be demo-guarded');
            assert.match(content, /Demo presentation only — no information was submitted\./);
            continue;
          }
          offenders.push(rel);
        }
      }
    }
  };
  walk(srcDir);
  assert.deepEqual(offenders, [], `Unexpected direct network calls: ${offenders.join(', ')}`);
});

test('presentation demo dataset is clearly marked and has no fake contact/verification claims', () => {
  const demo = read('data/publicPresentationDemo.ts');
  assert.match(demo, /PRESENTATION DEMO/);
  for (const name of ['Rise Ground', 'Taisar Estates', 'Scheme 45 Realty']) {
    assert.match(demo, new RegExp(name));
  }
  assert.match(demo, /is_demo: true/);
  assert.match(demo, /verification_status: 'unverified'/);
  assert.doesNotMatch(demo, /phone: '\+|whatsapp: '\+|https?:\/\/(?!images\.unsplash)/);
  assert.match(demo, /phone: null/);
  assert.match(demo, /whatsapp: null/);
});

test('inquiry submission is blocked in demo mode in AppContext', () => {
  const ctx = read('context/AppContext.tsx');
  assert.match(ctx, /if \(PUBLIC_DEMO_DATA\) \{\s*showToast\('info', 'Demo presentation only — no message was sent\.'\);/);
});
