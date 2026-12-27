# DraftPin Developer Architecture & Security Documentation

**Plugin:** DraftPin  
**Version:** 1.0.0  
**License:** GPL-2.0-or-later  
**Author:** Umang Prajapati  
**Text Domain:** `draftpin`

## Architecture Overview

DraftPin is structured as a modular, object-oriented WordPress plugin with zero external SaaS dependencies, zero API keys, and zero required frontend build steps.

- `draftpin.php`: Singleton bootstrap, version guard (PHP 8.0+), constants, hook registration, activation/deactivation hooks, daily cleanup cron.
- `includes/class-draftpin-database.php`: `dbDelta()` schema installer and versioned upgrade routine for 4 custom tables (`draftpin_links`, `draftpin_feedback`, `draftpin_replies`, `draftpin_rate_limits`).
- `includes/class-draftpin-token-manager.php`: Generates 256-bit random tokens (`random_bytes(32)`), stores only HMAC-SHA256 hashes keyed with `wp_salt('auth')`, verifies in constant time with `hash_equals()`, enforces expiration/revocation/post scoping.
- `includes/class-draftpin-preview.php`: Intercepts `template_redirect` for `draftpin_token` requests, defines caching bypass constants (`DONOTCACHEPAGE`), emits `Cache-Control: private, no-store, no-cache` and `X-Robots-Tag: noindex, nofollow`, disables admin bar and canonical redirects, and annotates rendered Gutenberg blocks via `WP_HTML_Tag_Processor`.
- `includes/class-draftpin-feedback.php`: Prepared CRUD queries, per-post sequential pin numbering, internal editor replies, HMAC-IP rate limiting, and retention cleanup.
- `includes/class-draftpin-rest-api.php`: Registers authenticated endpoints (`current_user_can('edit_post', $post_id)` + WP REST nonce) and guest token-authorized endpoints (`X-DraftPin-Token`). Unpublished post bodies are never exposed over REST.
- `includes/class-draftpin-settings.php`: WordPress Settings API registration and strict server-side sanitization.
- `includes/class-draftpin-notifications.php`: Optional `wp_mail()` notifications sent to the post author.
- `admin/class-draftpin-editor.php` + `admin/js/draftpin-editor.js`: Native Gutenberg `PluginSidebar` using WordPress built-in globals (`wp.plugins`, `wp.element`, `wp.components`, `wp.data`, `wp.apiFetch`, `wp.i18n`).
- `admin/class-draftpin-metabox.php`: Classic Editor metabox (`__back_compat_meta_box => true`) powered by vanilla JS in `admin/js/draftpin-admin.js`.
- `admin/class-draftpin-dashboard.php`: Overview KPIs, searchable/filterable/sortable/paginated feedback table, and nonce-verified row actions.
- `public/templates/preview.php` & `access-denied.php`: Isolated guest preview and non-leaking denial views.
- `public/js/draftpin-feedback.js`: Safe DOM-only (`textContent`) visual element selection, block-anchored pin rendering, general page feedback, and review drawer.
- `uninstall.php`: Preserves user data by default; drops tables and options only if administrator explicitly opts in.

## Security Safeguards

1. **Zero raw tokens at rest:** Only HMAC-SHA256 hashes are written to `wp_draftpin_links`. Raw tokens are returned exactly once upon creation or regeneration and stripped from saved `page_url` values.
2. **Constant-time verification:** Candidate token hashes are compared with `hash_equals()`.
3. **Post isolation:** Every validation verifies the token belongs to the requested `post_id` and that the post status is still unpublished (`draft`, `pending`, `auto-draft`, `future`, `private`).
4. **No public caching or indexing:** Private `no-store` headers, `X-Robots-Tag`, `wp_robots`, and `DONOTCACHEPAGE`.
5. **Prepared SQL & Escaped Output:** All database queries use `$wpdb->prepare()` or typed `$wpdb->insert()`/`update()`/`delete()`; all PHP templates escape output and guest JS uses `textContent` instead of `innerHTML`.
6. **Rate limiting without raw IP storage:** `ip_hash` is computed with `hash_hmac('sha256', $ip, wp_salt('nonce'))` and purged daily.

## Hosting & CDN Notes

If your site sits behind Varnish, Cloudflare, or another full-page edge cache, add a cache bypass rule whenever the query string contains `draftpin_token`.

## Extending DraftPin

Developers can listen to WordPress core filters/actions or query via `DraftPin_REST_API` endpoints under `/wp-json/draftpin/v1/`.
