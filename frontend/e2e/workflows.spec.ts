import { expect, test, type APIRequestContext, type Page } from '@playwright/test';

/**
 * PHASE 6 — End-to-End Business Workflow Testing.
 */

const SUPER_ADMIN = {
  email: 'superadmin@taisartownhub.com',
  password: 'Super@Admin2026!',
};
const API_BASE = process.env.PLAYWRIGHT_API_URL || process.env.VITE_API_URL || 'http://127.0.0.1:8080/api';

async function loginToAdmin(page: Page, request: APIRequestContext) {
  // The auth limiter is deliberately 10/min per IP. The suite already signs
  // in as five roles elsewhere, so another form login from 127.0.0.1 would be
  // throttled for reasons unrelated to the workflow under test. Sign in via
  // the API from a TEST-NET-2 address (trusted only because the test client is
  // 127.0.0.1), then load the real admin SPA with that session. The sign-in
  // form itself is covered by admin-pages.spec.ts and role-based.spec.ts.
  const response = await request.post(`${API_BASE}/auth/login`, {
    headers: { 'X-Forwarded-For': '198.51.100.42', Accept: 'application/json' },
    data: SUPER_ADMIN,
  });
  expect(response.ok(), `API login failed: ${response.status()}`).toBeTruthy();
  const body = await response.json();
  const token = body.token as string;
  expect(token).toBeTruthy();

  // Establish the browser origin on the public route before writing the token.
  // Avoid addInitScript here: it runs on every navigation and would silently
  // re-authenticate the browser after the logout test clears sessionStorage.
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.evaluate((value) => sessionStorage.setItem('tth_token', value), token);
  await page.goto('/admin', { waitUntil: 'domcontentloaded' });
  await expect(page).toHaveURL(/\/admin(\/.*)?$/, { timeout: 20000 });
  await expect(page.locator('main')).toBeVisible({ timeout: 20000 });
}

test.describe('Business Workflows', () => {
  test('Workflow: Visitor → Browse → Contact', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('main')).toBeVisible();

    await page.getByRole('button', { name: /^listings$/i }).first().click();
    await expect(page).toHaveURL(/\/properties/, { timeout: 10000 });
    await expect(page.locator('main')).toBeVisible();

    await page.getByRole('button', { name: /^contact$/i }).first().click();
    await expect(page).toHaveURL(/\/contact/, { timeout: 10000 });
    await expect(page.locator('main')).toBeVisible();
  });

  test('Workflow: Login → Admin Dashboard', async ({ page, request }) => {
    await loginToAdmin(page, request);
    await expect(page).toHaveURL(/\/admin/);
  });

  test('Workflow: Protected route access after logout flow is blocked', async ({ page, context, request }) => {
    await loginToAdmin(page, request);
    await expect(page).toHaveURL(/\/admin/);

    await context.clearCookies();
    await page.evaluate(() => {
      localStorage.clear();
      sessionStorage.clear();
    });
    await page.goto('/admin');
    await page.waitForTimeout(2000);
    const hasSignIn = (await page.locator('text=/sign in|login/i').count()) > 0;
    const isLoginPage = /\/login|\/admin-login/.test(page.url());
    expect(hasSignIn || isLoginPage).toBe(true);
  });

  test('API: Health check responds', async ({ request }) => {
    const response = await request.get(`${API_BASE}/health`);
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(['healthy', 'ok']).toContain(body.status);
  });

  test('API: Catalog responds', async ({ request }) => {
    const response = await request.get(`${API_BASE}/catalog`);
    expect(response.status()).toBe(200);
  });
});
