import { test, expect } from '@playwright/test';

// juslintek-tables — check for rendered table with search/sort if shortcode is in use.
test.describe('tables @tables', () => {
  test('juslintek-table renders with search/sort if present on any page', async ({ page, request }) => {
    const r = await request.get('/');
    const body = await r.text();
    const hasTable = /class="[^"]*juslintek-table/.test(body) || /data-juslintek-table/.test(body);
    test.skip(!hasTable, 'No juslintek-table widget rendered on homepage — feature not in use or no table on this page');

    await page.goto('/', { waitUntil: 'domcontentloaded' });
    const table = page.locator('.juslintek-table, [data-juslintek-table]').first();
    await expect(table).toBeVisible();
    const hasControls =
      (await table.locator('input[type="search"], input[placeholder*="earch"], [class*="sort"], th[data-sort]').count()) > 0;
    expect(hasControls, 'table should have search or sort controls').toBeTruthy();
  });
});
