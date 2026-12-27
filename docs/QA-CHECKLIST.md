# DraftPin QA & Compatibility Testing Checklist

Use this checklist on a staging WordPress 6.0+ / PHP 8.0+ installation before production deployment or WordPress.org submission. Items below are intentionally unchecked until executed in your target WordPress environment.

## 1. Preview Security
- [ ] Valid preview link opens unpublished draft without logging in.
- [ ] Invalid / altered token returns HTTP 403 and renders `access-denied.php` with zero post title/body leakage.
- [ ] Expired link returns HTTP 410 and blocks access immediately.
- [ ] Revoked link returns HTTP 410 immediately while preserving previously submitted feedback.
- [ ] Changing `draftpin_post` query parameter to another draft ID fails token validation (`mismatch`).
- [ ] Unauthenticated requests to `/wp-json/wp/v2/posts/{draft_id}` still reject draft content.
- [ ] Unauthenticated requests to `/wp-json/draftpin/v1/posts/{id}/link` and `/feedback/{id}` return HTTP 401/403.
- [ ] Response headers include `Cache-Control: private, no-store, no-cache` and `X-Robots-Tag: noindex, nofollow`.

## 2. Visual Feedback Workflow
- [ ] Clicking paragraphs, headings, images, buttons, links, lists, quotes, and tables opens feedback popup.
- [ ] General page-level feedback submits via the toolbar **Add Feedback** button.
- [ ] Submitting `<script>alert(1)</script>` or HTML tags renders strictly as escaped plain text in guest drawer, Gutenberg sidebar, Classic metabox, and admin tables.
- [ ] Feedback count updates live in toolbar and persists across reload.
- [ ] Rapid repeat submissions trigger the minimum-interval rate limit (HTTP 429).
- [ ] Exceeding max submissions per window triggers window rate limit (HTTP 429).

## 3. Editor & Admin Workflows
- [ ] Gutenberg sidebar opens, generates/copies/regenerates/revokes links, filters feedback, locates matching blocks, displays fallback notice when a block is deleted, resolves/reopens, replies, and deletes with confirmation.
- [ ] Classic Editor metabox performs the same actions without JS errors.
- [ ] Dashboard KPIs match database counts; All Feedback table search, filter, sort, and pagination work.
- [ ] Settings API saves and sanitizes invalid bounds properly; enabling `delete_data_on_uninstall` stays unchecked by default.
- [ ] Deactivating the plugin preserves all data; uninstalling with default option preserves all tables and options.

## 4. Compatibility Matrix (Verify Before Claiming Support)
- [ ] Default block theme (e.g., Twenty Twenty-Four / Twenty Twenty-Five)
- [ ] Classic theme (e.g., Twenty Twenty-One)
- [ ] Mobile viewport (375px width) toolbar and feedback popup layout
- [ ] Active page caching plugin (confirm `DONOTCACHEPAGE` bypasses caching)
