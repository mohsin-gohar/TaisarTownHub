import { expect, test } from '@playwright/test';

const viewports = [
  { name: '360x800', width: 360, height: 800 },
  { name: '390x844', width: 390, height: 844 },
  { name: '768x1024', width: 768, height: 1024 },
  { name: '1024x768', width: 1024, height: 768 },
  { name: '1440x900', width: 1440, height: 900 },
];

const publicPages = ['/', '/properties', '/agencies', '/about', '/services', '/contact'];

test.describe('presentation demo smoke', () => {
  for (const vp of viewports) {
    test(`viewport ${vp.name} - public pages render without horizontal overflow`, async ({ page }) => {
      await page.setViewportSize({ width: vp.width, height: vp.height });
      for (const path of publicPages) {
        const response = await page.goto(path, { waitUntil: 'domcontentloaded' });
        expect(response?.status(), `${path} status`).toBeLessThan(400);
        await page.waitForTimeout(500);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 2);
        expect(overflow, `horizontal overflow on ${path} @ ${vp.name}`).toBeFalsy();
        await expect(page.locator('body')).toBeVisible();
        await page.screenshot({ path: `test-results/presentation/${vp.name}-${path.replace(/\//g, '_') || 'home'}.png`, fullPage: false });
      }
    });
  }

  test('agencies page shows demo banner and sample agencies when demo flag on', async ({ page }) => {
    await page.goto('/agencies', { waitUntil: 'domcontentloaded' });
    const banner = page.getByText(/PRESENTATION DEMO/i).first();
    test.skip(!(await banner.count()), 'Sample agencies are only published in explicit presentation-demo mode.');
    await expect(banner).toBeVisible();
    await expect(page.getByText('Rise Ground').first()).toBeVisible();
    await expect(page.getByText('Taisar Estates').first()).toBeVisible();
    await expect(page.getByText('Scheme 45 Realty').first()).toBeVisible();
    await page.screenshot({ path: 'test-results/presentation/agencies-demo.png', fullPage: false });
  });

  test('sample agency profiles open and show demo labels', async ({ page }) => {
    await page.goto('/agencies', { waitUntil: 'domcontentloaded' });
    const demoBanner = page.getByText(/PRESENTATION DEMO/i).first();
    test.skip(!(await demoBanner.count()), 'Sample profiles are only published in explicit presentation-demo mode.');

    for (const slug of ['rise-ground', 'taisar-estates', 'scheme-45-realty']) {
      const res = await page.goto(`/agencies/${slug}`, { waitUntil: 'domcontentloaded' });
      expect(res?.status(), slug).toBeLessThan(400);
      await page.waitForTimeout(500);
      await expect(page.getByText(/SAMPLE AGENCY|DEMO PROFILE|PRESENTATION DEMO/i).first()).toBeVisible();
      await page.screenshot({ path: `test-results/presentation/agency-${slug}.png`, fullPage: false });
    }
  });
});
