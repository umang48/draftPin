=== DraftPin ===
Contributors: umangprajapati
Tags: draft preview, client feedback, guest review, editorial workflow, comments
Requires at least: 6.0
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Share drafts. Pin feedback. Publish confidently. Secure guest draft previews and pinpointed visual feedback stored locally in WordPress.

== Description ==

DraftPin lets you securely share unpublished WordPress posts and pages with clients through temporary preview links. Guests can click directly on content elements to leave contextual feedback without creating a WordPress account.

Everything stays inside your own WordPress database. No external SaaS accounts, API keys, subscriptions, or third-party tracking are required.

= Features =

* **Secure Guest Preview Links:** Generate cryptographically secure preview URLs using `random_bytes(32)`, store only HMAC-SHA256 hashes, verify with `hash_equals()`, configure expirations (24 hours to 30 days, or optional never-expiring), regenerate safely, and revoke immediately.
* **Private Preview Protection:** Sends `private, no-store, no-cache` headers, `X-Robots-Tag: noindex, nofollow`, defines `DONOTCACHEPAGE`, suppresses admin bars, and disables canonical redirects on preview responses.
* **Pinpointed Visual Feedback:** Guests click paragraphs, headings, images, buttons, links, lists, quotes, tables, or Gutenberg blocks—or submit general page-level feedback—with numbered pins and optional reviewer names.
* **Gutenberg & Classic Editor Integration:** Review, filter (All / Open / Resolved), locate blocks, reply internally, resolve, reopen, and delete feedback right inside your editor.
* **DraftPin Admin Dashboard:** Track active/expired preview links and open/resolved feedback with search, filtering, sorting, and pagination.
* **Configurable Security & Privacy:** WordPress Settings API options for expiration defaults, enabled post types, anonymous vs. required reviewer names, IP-hash rate limiting, email notifications via `wp_mail()`, data retention, and optional uninstall cleanup (disabled by default).

== Installation ==

1. Download `draftpin.zip`.
2. In your WordPress admin dashboard, go to **Plugins > Add New > Upload Plugin**.
3. Upload `draftpin.zip` and click **Install Now**.
4. Click **Activate Plugin**.
5. Open any draft, pending, scheduled, or private post, open the **DraftPin** sidebar (or Classic Editor metabox), and click **Generate Link**.

== Frequently Asked Questions ==

= Does DraftPin require an external account or API key? =

No. All preview links, feedback items, replies, and settings live locally in your WordPress MySQL database.

= Are raw preview tokens stored in the database? =

No. DraftPin generates 256-bit tokens using `random_bytes(32)` and stores only an HMAC-SHA256 hash salted with `wp_salt('auth')`. Copy your link when generated; if lost, simply regenerate a new link.

= What happens when I revoke a preview link? =

Guests using that URL immediately see an access-denied screen without exposing unpublished content. All previously submitted feedback remains intact.

= Does DraftPin remove my data if I uninstall it? =

No. By default, uninstalling DraftPin preserves your links, feedback, and settings. You can opt in to full deletion under **DraftPin > Settings > Privacy Settings**.

= Should I verify compatibility on my WordPress setup? =

Yes. Before deploying to production, test DraftPin with your specific WordPress version, active theme, caching plugins, and server configuration (especially CDN or edge caching rules around the `draftpin_token` query parameter).

== Screenshots ==

1. DraftPin Gutenberg sidebar with secure preview link controls and contextual feedback cards.
2. Guest preview experience with private draft banner, review toolbar, and numbered feedback pins.
3. DraftPin Dashboard showing link and feedback totals alongside recent review activity.
4. Settings page covering preview defaults, feedback rules, rate limiting, and privacy retention.

== Changelog ==

= 1.0.0 =
* Initial release with custom database tables, HMAC-hashed preview links, isolated guest preview template, visual feedback pinning, Gutenberg sidebar, Classic Editor metabox, admin dashboard, REST API, Settings API, email notifications, rate limiting, and uninstall protection.
