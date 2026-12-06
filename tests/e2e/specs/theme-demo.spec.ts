import { test, expect } from '@playwright/test';

// Non-destructive verification for Juslintek Block Theme demo, navigation links,
// interactive style switcher, XSS-hardened REST search, and toast/bell notifications.
test.describe('juslintek-theme demo & docs @demos', () => {
  test('/wordpress-plugins/demo/ links to /wordpress-plugins/demo/juslintek-theme/', async ({ page }) => {
    const res = await page.goto('/wordpress-plugins/demo/', { waitUntil: 'domcontentloaded' });
    expect(res?.status()).toBe(200);
    await expect(page.locator('a[href*="/wordpress-plugins/demo/juslintek-theme/"]').first()).toBeVisible();
  });

  test('/wordpress-plugins/docs/juslintek-theme/ returns 200 and links to /wordpress-plugins/demo/juslintek-theme/', async ({ page }) => {
    const res = await page.goto('/wordpress-plugins/docs/juslintek-theme/', { waitUntil: 'domcontentloaded' });
    expect(res?.status()).toBe(200);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('a[href*="/wordpress-plugins/demo/juslintek-theme/"]').first()).toBeVisible();
  });

  test('/wordpress-plugins/demo/juslintek-theme/ renders all showcase sections with 0 broken images and working interactive widgets', async ({ page }) => {
    const res = await page.goto('/wordpress-plugins/demo/juslintek-theme/', { waitUntil: 'load' });
    expect(res?.status()).toBe(200);
    await expect(page.locator('h1')).toHaveCount(1);

    for (const id of ['#tokens', '#variations', '#block-styles', '#patterns', '#interactive', '#templates']) {
      await expect(page.locator(id), `section ${id} visible`).toBeVisible();
    }

    const brokenImages = await page.evaluate(() =>
      Array.from(document.images)
        .filter((img) => !img.complete || img.naturalWidth === 0)
        .map((img) => img.src)
    );
    expect(brokenImages, `broken images: ${brokenImages.join(', ')}`).toEqual([]);

    // Interactive variation switcher updates aria-pressed state.
    const darkBtn = page.locator('[data-jt-var="dark"], .gt-var-btn[data-gt-var="dark"]').first();
    const lightBtn = page.locator('[data-jt-var="light"], .gt-var-btn[data-gt-var="light"]').first();
    await expect(darkBtn).toHaveAttribute('aria-pressed', 'true');
    await lightBtn.click();
    await expect(lightBtn).toHaveAttribute('aria-pressed', 'true');
    await expect(darkBtn).toHaveAttribute('aria-pressed', 'false');

    // Live REST search safely renders XSS payload as plain text without executing it.
    const searchInput = page.locator('.juslintek-search-input').first();
    await expect(searchInput).toBeVisible();
    const xssPayload = 'zzznonexistent<img src=x onerror=window.__juslintekXss=1>';
    await searchInput.fill(xssPayload);
    const searchResults = page.locator('.juslintek-search-results').first();
    await expect(searchResults).toBeVisible({ timeout: 10_000 });
    await expect(searchResults).toContainText(xssPayload);
    await expect(searchResults.locator('img')).toHaveCount(0);
    const xssTriggered = await page.evaluate(() => (window as unknown as { __juslintekXss?: unknown }).__juslintekXss);
    expect(xssTriggered).toBeUndefined();

    // JUSLINTEK.toast and JUSLINTEK.notify render accessible toast & bell badge.
    await page.locator('[data-jt-toast="success"], [data-gt-toast="success"]').first().click();
    const toastRegion = page.locator('#juslintek-toasts');
    await expect(toastRegion).toHaveAttribute('role', 'status');
    await expect(toastRegion).toHaveAttribute('aria-live', 'polite');
    await expect(toastRegion.locator('.juslintek-toast--success')).toBeVisible();

    await page.locator('[data-jt-notify], [data-gt-notify]').first().click();
    const bellBadge = page.locator('#interactive .juslintek-bell-badge');
    await expect(bellBadge).toHaveClass(/juslintek-bell-badge--active/);
    await expect(bellBadge).toHaveText('1');
  });
});
