import { test, expect } from '@playwright/test';

// Response headers — caching (juslintek-cache), hardening (juslintek-security),
// private CPT REST access, and fresh-nonce form endpoint.
test.describe('headers / caching / hardening @headers', () => {
  test('home sends a public Cache-Control (juslintek-cache)', async ({ request }) => {
    const r = await request.get('/');
    expect((r.headers()['cache-control'] ?? '')).toMatch(/public|max-age/);
  });

  test('security headers present (X-Content-Type-Options + X-Frame-Options/CSP) [F-02]', async ({ request }) => {
    const h = (await request.get('/')).headers();
    expect(h['x-content-type-options']).toBe('nosniff');
    expect(h['x-frame-options'] || h['content-security-policy']).toBeTruthy();
  });

  test('X-Powered-By is not exposed [F-03]', async ({ request }) => {
    const h = (await request.get('/')).headers();
    expect(h['x-powered-by']).toBeFalsy();
  });

  // Sensitive database/config/dotfile paths must never be downloadable over HTTP.
  test('sensitive SQLite database, dotfiles, debug log, and config paths are blocked', async ({ request }) => {
    const sensitivePaths = [
      '/wp-content/database/.htaccess',
      '/wp-content/database/db-path.php',
      '/wp-content/database/.ht.sqlite',
      '/wp-content/debug.log',
      '/wp-config.php',
      '/xmlrpc.php',
    ];
    for (const p of sensitivePaths) {
      const r = await request.get(p);
      expect([403, 404], `${p} returned HTTP ${r.status()}`).toContain(r.status());
    }
  });

  // Private/internal CPTs must never expose records unauthenticated via /wp-json/wp/v2/<cpt>.
  test('private CPT REST routes are not publicly exposed', async ({ request }) => {
    const privateRoutes = [
      '/wp-json/wp/v2/jltek_contact',
      '/wp-json/wp/v2/jltek_invoice',
      '/wp-json/wp/v2/jltek_message',
      '/wp-json/wp/v2/jltek_activity',
      '/wp-json/wp/v2/jltek_project',
      '/wp-json/wp/v2/jltek_task',
      '/wp-json/wp/v2/jltek_quiz',
      '/wp-json/wp/v2/jltek_table',
      '/wp-json/wp/v2/jltek_popup',
      '/wp-json/wp/v2/jltek_testimonial',
      '/wp-json/wp/v2/jltek_form',
    ];
    for (const route of privateRoutes) {
      const r = await request.get(route);
      expect([401, 403, 404], `${route} leaked HTTP ${r.status()}`).toContain(r.status());
    }
  });

  // Fresh-nonce form check: cached HTML pages refresh nonces via no-store REST endpoint.
  test('forms nonce endpoint returns non-empty nonce with Cache-Control: no-store', async ({ request }) => {
    const r = await request.get('/wp-json/juslintek-forms/v1/nonce');
    expect(r.status()).toBe(200);
    expect((r.headers()['cache-control'] ?? '')).toMatch(/no-store/i);
    const body = await r.json();
    expect(typeof body?.nonce).toBe('string');
    expect(body.nonce.length).toBeGreaterThan(0);
  });
});
