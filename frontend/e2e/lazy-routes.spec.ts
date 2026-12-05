import { expect, test } from '@playwright/test';

/**
 * Regression coverage for the code-split public pages. A previous plain
 * React.lazy conversion left new tabs / SPA navigations stuck on the fallback
 * forever; these tests cover direct loads, SPA history, chunk failure recovery
 * and the prerendered HTML shells.
 */
const FALLBACK_TEXT = 'Loading content…';

test.describe('code-split public routes', () => {
  test('direct loads render the real page, never a stuck fallback', async ({ page }) => {
    for (const path of ['/properties', '/properties?property=sample-property-id', '/agencies']) {
      await page.goto(path);
      await expect(page.locator('main')).toBeVisible();
      // An unknown ?property= id legitimately renders an h3 "Listing Not
      // Available" instead of the listing h1; both prove the chunk rendered.
      await expect(page.locator('main h1, main h3').first()).toBeVisible();
      await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);
    }
  });

  test('SPA navigation and back/forward settle on the right page', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('main')).toBeVisible();

    await page.getByRole('button', { name: 'Listings', exact: true }).first().click();
    await expect(page).toHaveURL(/\/properties/);
    await expect(page.locator('main h1').first()).toContainText(/Propert/i);
    await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);

    await page.locator('nav button:has-text("Agencies")').first().click();
    await expect(page).toHaveURL(/\/agencies/);
    await expect(page.locator('main h1').first()).toBeVisible();
    await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);

    await page.goBack();
    await expect(page).toHaveURL(/\/properties/);
    await expect(page.locator('main h1').first()).toContainText(/Propert/i);

    await page.goForward();
    await expect(page).toHaveURL(/\/agencies/);
    await expect(page.locator('main h1').first()).toBeVisible();
    await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);
  });

  test('a failed chunk shows a retryable error and recovers without a reload', async ({ page }) => {
    let failChunk = true;
    await page.route('**/*PropertiesListingPage*', async (route) => {
      if (failChunk) await route.abort('failed');
      else await route.continue();
    });

    await page.goto('/properties');
    const alert = page.getByRole('alert');
    await expect(alert).toContainText(/Couldn't load this page/);
    await expect(alert.getByRole('button', { name: 'Try again' })).toBeVisible();

    failChunk = false;
    await alert.getByRole('button', { name: 'Try again' }).click();
    await expect(alert).toHaveCount(0);
    await expect(page.locator('main h1').first()).toContainText(/Propert/i);
    await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);
  });

  test('a stalled chunk times out into the error UI instead of hanging forever', async ({ page }) => {
    await page.route('**/*PropertiesListingPage*', async (route) => {
      // Hold the request open past the 10 s loader timeout, then fail it.
      await new Promise((resolve) => setTimeout(resolve, 12_000));
      await route.abort('failed');
    });

    await page.goto('/properties');
    await expect(page.getByRole('alert')).toContainText(/Couldn't load this page/, { timeout: 15_000 });
    await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);
  });

  test('prerendered route HTML remains valid and boots the split chunk', async ({ page, request }) => {
    const response = await request.get('/properties/');
    expect(response.status()).toBe(200);
    const html = await response.text();
    expect(html).toMatch(/<title>[^<]+<\/title>/);
    expect(html).toMatch(/<script[^>]+type="module"/);
    // Dev server serves the untemplated shell; only production builds carry
    // the prerendered, route-specific head.
    if (html.includes('Plots for Sale in Taiser Town Scheme 45')) {
      expect(html).toMatch(/<link[^>]+rel="canonical"/);
      expect(html).toMatch(/<meta[^>]+name="description"/);
    }

    await page.goto('/properties/');
    await expect(page.locator('main h1').first()).toContainText(/Propert/i);
    await expect(page.getByText(FALLBACK_TEXT, { exact: true })).toHaveCount(0);
  });
});
