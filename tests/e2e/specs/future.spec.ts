import { test, expect } from '@playwright/test';

// Features implemented in code and verified on local (BASE_URL=http://localhost:8080).
test.describe('pending-deploy features (green on local) @future', () => {
  test('consent-privacy: consent banner + Google Consent Mode v2 defaults in dataLayer', async ({ page }) => {
    await page.goto('/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#juslintek-consent')).toBeVisible();
    const hasDefault = await page.evaluate(() => {
      const dl = (window as any).dataLayer;
      return Array.isArray(dl) && dl.some((e: any) => e && e[0] === 'consent' && e[1] === 'default');
    });
    expect(hasDefault, 'gtag consent default pushed').toBeTruthy();
  });

  test('reviews: AggregateRating JSON-LD on the Reviews page', async ({ page }) => {
    await page.goto('/wordpress-plugins/reviews/', { waitUntil: 'domcontentloaded' });
    const blocks = await page.locator('script[type="application/ld+json"]').allTextContents();
    expect(blocks.some((b) => /AggregateRating/.test(b))).toBeTruthy();
  });

  test('social-share: share buttons render on singular content', async ({ page }) => {
    await page.goto('/wordpress-plugins/docs/juslintek-ai-assistant/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.juslintek-share').first()).toBeVisible();
  });
});
