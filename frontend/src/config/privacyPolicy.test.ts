import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (rel: string) => readFileSync(resolve(root, rel), 'utf8');

test('privacy policy route is wired in app, context, footer, and seo', () => {
  const app = read('src/App.tsx');
  assert.match(app, /PrivacyPolicyPage/);
  assert.match(app, /resolvedView === 'privacy-policy'/);
  assert.match(app, /\/privacy-policy/);

  const ctx = read('src/context/AppContext.tsx');
  assert.match(ctx, /'\/privacy-policy': 'privacy-policy'/);
  assert.match(ctx, /'privacy-policy': '\/privacy-policy'/);

  const footer = read('src/components/common/Footer.tsx');
  assert.match(footer, /Privacy Policy/);
  assert.match(footer, /privacy-policy/);

  const seo = read('src/config/seo.ts');
  assert.match(seo, /view: 'privacy-policy'/);
  assert.match(seo, /path: '\/privacy-policy'/);
  assert.match(seo, /Privacy Policy \| TaisarTownHub/);
  assert.match(seo, /inSitemap: true/);
});

test('privacy policy page exists with required sections and safe claims', () => {
  const path = 'src/components/public/PrivacyPolicyPage.tsx';
  assert.ok(existsSync(resolve(root, path)), 'PrivacyPolicyPage.tsx should exist');
  const page = read(path);

  for (const heading of [
    '1. Introduction',
    '2. Information We Collect',
    '3. How We Use Information',
    '4. Authentication and Account Security',
    '5. Cookies and Similar Technologies',
    '6. How We Share Information',
    '7. Data Storage and Retention',
    '8. Data Security',
    '9. User Rights and Choices',
    '10. Third-Party Services and External Links',
    '11. International Data Transfers',
    "12. Children",
    '13. Changes to This Privacy Policy',
    '14. Contact and Privacy Requests',
  ]) {
    assert.match(page, new RegExp(heading.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
  }

  assert.match(page, /Last Updated/i);
  assert.match(page, /contact@taisartownhub\.com/);
  assert.match(page, /does not claim to sell personal information/i);
  assert.match(page, /no website, application, storage system, or transmission method can be guaranteed to be completely secure/i);

  // Avoid obviously fabricated absolute claims
  assert.doesNotMatch(page, /guaranteed?\s+secure/i);
  assert.doesNotMatch(page, /100%\s+secure/i);
  assert.doesNotMatch(page, /GDPR compliant/i);
  assert.doesNotMatch(page, /we sell your personal/i);
});
