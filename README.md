# Juslintek — WordPress Plugin & Block Theme Suite

33 standalone GPL-2.0-or-later WordPress plugins, `juslintek-docs`, and the `juslintek-theme` (`Juslintek`) FSE block theme.

## Plugin Registry

### Core (Performance & Infrastructure)

| Plugin | Purpose |
|--------|---------|
| [juslintek-cache](https://github.com/juslintek/juslintek-cache) | Page cache, Redis object cache, critical CSS, DB optimizer, image optimization, minification, heartbeat control, login protection, redirects, search index |
| [juslintek-backup](https://github.com/juslintek/juslintek-backup) | Stream-first backups, scheduled backups, rotation, pre-update snapshots, SQLite + MariaDB support |
| [juslintek-security](https://github.com/juslintek/juslintek-security) | WAF rules, file integrity monitor, malware scanner, TOTP 2FA |
| [juslintek-smtp-mail](https://github.com/juslintek/juslintek-smtp-mail) | SMTP configuration, encrypted credentials, email logs, test/stats CLI |
| [juslintek-cdn](https://github.com/juslintek/juslintek-cdn) | Asset fingerprinting, CDN domain rewrite, preconnect hints, cache purge webhooks |
| [juslintek-database-tools](https://github.com/juslintek/juslintek-database-tools) | SQLite compatibility scanner, table optimization, migration planner |
| [juslintek-devtools](https://github.com/juslintek/juslintek-devtools) | Staging environments and safe schema utilities |

### Theme & Builder

| Plugin | Purpose |
|--------|---------|
| [juslintek-theme](https://github.com/juslintek/juslintek-theme) | FSE block theme (`Juslintek`), 35+ patterns, dark mode, WooCommerce templates |
| [juslintek-block-builder](https://github.com/juslintek/juslintek-block-builder) | AI REST API, pattern management, directory listings |

### Marketing & SEO

| Plugin | Purpose |
|--------|---------|
| [juslintek-seo-toolkit](https://github.com/juslintek/juslintek-seo-toolkit) | Meta tags, Open Graph, canonical, sitemap, breadcrumbs, Schema.org JSON-LD |
| [juslintek-analytics](https://github.com/juslintek/juslintek-analytics) | Privacy-first analytics, cookie-free hashing, DNT support, retention pruning |
| [juslintek-crm](https://github.com/juslintek/juslintek-crm) | Contact management, tags, email campaigns, signed unsubscribe tokens |
| [juslintek-popups](https://github.com/juslintek/juslintek-popups) | Exit intent, scroll, timed popups + accessible slide-ins |
| [juslintek-social-share](https://github.com/juslintek/juslintek-social-share) | Zero-tracking share buttons (inline, floating, shortcode) |
| [juslintek-push-notifications](https://github.com/juslintek/juslintek-push-notifications) | Self-hosted push notifications and browser subscription endpoints |
| [juslintek-affiliate](https://github.com/juslintek/juslintek-affiliate) | Referral tracking, commissions, payout management |

### Content & Media

| Plugin | Purpose |
|--------|---------|
| [juslintek-forms](https://github.com/juslintek/juslintek-forms) | Form builder, conditional logic, submissions table, fresh-nonce REST refresh, CSV export |
| [juslintek-media-folders](https://github.com/juslintek/juslintek-media-folders) | Folder organization, bulk operations, gallery shortcode |
| [juslintek-tables](https://github.com/juslintek/juslintek-tables) | Sortable/searchable data tables, CSV import |
| [juslintek-reviews](https://github.com/juslintek/juslintek-reviews) | Star ratings, testimonials, Schema.org AggregateRating markup |
| [juslintek-lms](https://github.com/juslintek/juslintek-lms) | LMS: courses, lessons, quizzes, progress tracking |
| [juslintek-events](https://github.com/juslintek/juslintek-events) | Event management, calendar, RSVP, iCal export |
| [juslintek-translate](https://github.com/juslintek/juslintek-translate) | Multilingual content linking, hreflang tags, language switcher |

### Commerce & Business

| Plugin | Purpose |
|--------|---------|
| [juslintek-commerce](https://github.com/juslintek/juslintek-commerce) | Lightweight ecommerce, Stripe Checkout, digital downloads, WooCommerce helpers |
| [juslintek-invoices](https://github.com/juslintek/juslintek-invoices) | Invoicing, estimates, printable HTML output, multi-currency settings |
| [juslintek-booking](https://github.com/juslintek/juslintek-booking) | Appointment scheduling, business hours, slot validation |

### Management & Automation

| Plugin | Purpose |
|--------|---------|
| [juslintek-fleet-manager](https://github.com/juslintek/juslintek-fleet-manager) | Multi-site management, uptime, security scan, SEO audit, broken links, webhooks |
| [juslintek-automation](https://github.com/juslintek/juslintek-automation) | Workflow automation: triggers -> actions (email, webhook, cache, posts) |
| [juslintek-projects](https://github.com/juslintek/juslintek-projects) | Project management, tasks, Kanban statuses |

### Access & Compliance

| Plugin | Purpose |
|--------|---------|
| [juslintek-access-control](https://github.com/juslintek/juslintek-access-control) | Membership levels, content restriction, drip content |
| [juslintek-consent-privacy](https://github.com/juslintek/juslintek-consent-privacy) | Cookie consent banner, Google Consent Mode v2, script gating, consent log |

### AI & Community

| Plugin | Purpose |
|--------|---------|
| [juslintek-ai-assistant](https://github.com/juslintek/juslintek-ai-assistant) | BYOM AI, WP 7.0 Abilities API, content generation, SEO analysis |
| [juslintek-community](https://github.com/juslintek/juslintek-community) | User profiles, activity feed, messaging, groups |

### Meta & Internal

| Plugin | Purpose |
|--------|---------|
| [juslintek-suite-hub](https://github.com/juslintek/juslintek-suite-hub) | Internal suite activation and registry helper (GitHub/direct only) |
| [juslintek-docs](https://github.com/juslintek/juslintek-docs) | Documentation CPT (`jltek_doc`) and shortcodes |
| [juslintek-wp-plugins-suite](https://github.com/juslintek/juslintek-wp-plugins-suite) | This meta repo — docs, Docker environment, tooling, E2E suite |

## Quick Start

```bash
wp plugin activate juslintek-cache juslintek-security juslintek-seo-toolkit
wp theme activate juslintek-theme
wp juslintek-cache status
```

## Architecture

See [ARCHITECTURE.md](./ARCHITECTURE.md) for technical details and [WP-CLI.md](./WP-CLI.md) for command reference.

## Local Development

```bash
cd gratis-suite   # (or juslintek-wp-plugins-suite after directory rename)
./setup.sh
# Site: http://localhost:8080
# Admin: http://localhost:8080/wp-admin (admin/admin)
```

## License

Individual repositories are licensed under GPL-2.0-or-later.
