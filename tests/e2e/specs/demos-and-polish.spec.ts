import { test, expect } from '@playwright/test';

// Non-destructive regression checks for single posts, Open Graph imagery,
// Reviews contrast, and all live plugin demo pages under /wordpress-plugins/.
test.describe('live site polish and interactive demos @demos', () => {
  test('home and plugins hub emit valid HTTP 200 og:image and proper H1', async ({ page, request }) => {
    for (const path of ['/', '/wordpress-plugins/']) {
      const res = await page.goto(path, { waitUntil: 'domcontentloaded' });
      expect(res?.status()).toBe(200);
      expect(await page.locator('h1').count(), `H1 count on ${path}`).toBe(1);

      const ogImage = await page.locator('meta[property="og:image"]').first().getAttribute('content');
      expect(ogImage, `og:image present on ${path}`).toMatch(/^https?:\/\//);
      const imgRes = await request.get(ogImage!);
      expect(imgRes.status(), `og:image ${ogImage} returns 200`).toBe(200);

      // Must not have broken empty-url duplicate share links.
      const brokenShare = await page.locator('a[href$="?url="]').count();
      expect(brokenShare, `empty-url share links on ${path}`).toBe(0);
    }
  });

  test('/wordpress-plugins/reviews/ aggregate rating text has readable light contrast on dark card', async ({ page }) => {
    await page.goto('/wordpress-plugins/reviews/', { waitUntil: 'domcontentloaded' });
    const textEl = page.locator('.juslintek-aggregate-rating-text').first();
    await expect(textEl).toBeVisible();
    const color = await textEl.evaluate((el) => getComputedStyle(el).color);
    const m = color.match(/rgb\((\d+),\s*(\d+),\s*(\d+)\)/);
    expect(m, `parsed RGB from ${color}`).not.toBeNull();
    expect(Number(m![1])).toBeGreaterThan(180);
    expect(Number(m![2])).toBeGreaterThan(180);
    expect(Number(m![3])).toBeGreaterThan(180);
  });

  test('/wordpress-plugins/demo/book/ renders interactive service selector and live REST time slots', async ({ page }) => {
    await page.goto('/wordpress-plugins/demo/book/', { waitUntil: 'networkidle' });
    await expect(page.locator('.juslintek-booking-service option').first()).toBeAttached();
    const serviceCount = await page.locator('.juslintek-booking-service option').count();
    expect(serviceCount).toBeGreaterThanOrEqual(2);
    const slotCount = await page.locator('.juslintek-booking-slot').count();
    expect(slotCount, 'live REST time slots populated').toBeGreaterThanOrEqual(4);
  });

  test('courses, events, community, and project-board demos render populated, high-contrast widgets', async ({ page }) => {
    await page.goto('/wordpress-plugins/demo/courses/', { waitUntil: 'domcontentloaded' });
    expect(await page.locator('.juslintek-course-card').count()).toBeGreaterThanOrEqual(3);

    await page.goto('/wordpress-plugins/demo/events/', { waitUntil: 'domcontentloaded' });
    const eventsBody = await page.locator('main').innerText();
    expect(eventsBody).not.toMatch(/No upcoming events\./i);

    await page.goto('/wordpress-plugins/demo/community/', { waitUntil: 'domcontentloaded' });
    expect(await page.locator('.juslintek-activity-item').count()).toBeGreaterThanOrEqual(3);

    await page.goto('/wordpress-plugins/demo/project-board/', { waitUntil: 'domcontentloaded' });
    const colBg = await page.locator('.juslintek-board-col').first().evaluate((el) => getComputedStyle(el).backgroundColor);
    const colFg = await page.locator('.juslintek-board-col h3').first().evaluate((el) => getComputedStyle(el).color);
    expect(colBg).not.toBe(colFg);
    const tops = await page.locator('.demo-feature-card').evaluateAll((els) =>
      els.map((el) => Math.round(el.getBoundingClientRect().top))
    );
    expect(new Set(tops).size, `aligned feature cards: ${tops.join(',')}`).toBe(1);
  });

  test('/wordpress-plugins/demo/data-table/ renders GPL-2.0 data rows with working live search', async ({ page }) => {
    await page.goto('/wordpress-plugins/demo/data-table/', { waitUntil: 'domcontentloaded' });
    const search = page.locator('.juslintek-table-wrap input[type="search"], input[placeholder*="Search"]').first();
    await expect(search).toBeVisible();
    expect(await page.locator('main').innerText()).not.toContain('GPL-3.0');
    await search.fill('Booking');
    const visibleRows = await page.locator('table tbody tr').evaluateAll((rows) =>
      rows.filter((r) => getComputedStyle(r).display !== 'none').length
    );
    expect(visibleRows).toBe(1);
  });
});
