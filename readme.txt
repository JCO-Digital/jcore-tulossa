=== JCORE Tulossa ===
Contributors: jcodigital
Tags: jcore
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Coming soon and maintenance mode for JCORE sites: the theme's own page, client preview links and a scheduled launch.

== Description ==

Close the site to visitors while it is being built or updated, and open it again by hand or at a set time. Logged-in users who write content keep seeing the real site; everyone else sees a coming soon or maintenance page.

The setting is under Settings → JCORE Tulossa. A red "Tulossa" badge in the admin bar shows while the site is closed, and switches it open or closed with one click.

= Features =

* **Two modes** – Coming soon for a site that hasn't launched yet, Maintenance (HTTP 503 with Retry-After, so search engines come back later) for one that is being worked on. Neither page is indexed or cached.
* **Pages you edit like any other** – a private "Coming soon" and "Under maintenance" page, marked as such in Pages, created on first use (and again if deleted) and translatable with Polylang. Their template is blank, in the theme's styles, with no header or footer, and editable in the Site Editor.
* **Scheduled launch** – set a launch time and the site opens by itself. The Launch countdown block counts down to it.
* **Scheduled closing** – set a closing time and the site stays open until then, then closes by itself and shows the coming soon page. With a later launch time it opens again.
* **Preview links** – send a client a link that lets them see the real site without an account. Links can expire and can be revoked at any time.
* **Who sees the site** – choose which logged-in users get through, allow IP addresses or ranges, and keep paths such as the privacy policy or a payment provider's callback open.
* **Site Health** – warns about a site that has stayed closed too long, and about an open site that still asks search engines not to index it.
* **Per environment** – `define( 'JCORE_TULOSSA_MODE', 'coming_soon' );` in wp-config.php keeps for example a staging site closed whatever the setting says.
* **Automatic updates** – through the J&Co Digital update service.

= What stays reachable while the site is closed =

The plugin closes every page WordPress builds and the whole REST API. A few things are served another way and are not closed:

* **Media files** – uploads (`wp-content/uploads`) are sent by the web server, not WordPress, so anyone with a file's address can open it.
* **XML-RPC, comments and other plugins' callbacks** – `xmlrpc.php`, comment posting (`wp-comments-post.php`) and other plugins' `admin-ajax.php` and `admin-post.php` actions that work without logging in. Turn off XML-RPC and comments if the site doesn't need them yet.
* **Other SEO plugins' sitemaps** – WordPress's own sitemap and Yoast's are off while the site is closed. Turn off the sitemap of another SEO plugin (Rank Math, SEOPress, All in One SEO) by hand.
* **Pages cached before the site closed** – the plugin empties the SpinupWP, Nginx Helper, WP Rocket, LiteSpeed, W3 Total Cache and WP Super Cache caches when the mode changes, also when `JCORE_TULOSSA_MODE` changes it. Empty any other cache (a host's own nginx cache, a CDN) by hand after closing a site that was open. Nothing is cached while the site is closed: its pages also send `X-Accel-Expires: 0` for nginx caches that ignore `Cache-Control`.
* **Allowed IP addresses behind a proxy** – the plugin uses the address the web server reports. Behind a CDN or load balancer, the server must pass on the visitor's real address, or every visitor has the proxy's address. The settings screen warns when it sees one.

= External services =

The plugin checks for updates against `https://update.jcore.fi`, operated by J&Co Digital Oy. It sends the plugin slug and the installed version, and the site URL as the request's origin. No visitor or content data is involved.

= Source code =

The readable source of the built assets is published at https://github.com/JCO-Digital/jcore-tulossa.

== Installation ==

1. Upload the `jcore-tulossa` folder to `/wp-content/plugins/`, or install the zip from the Plugins screen.
2. Activate the plugin.

== Changelog ==

= 0.3.0 (2026-12-28) =

* Feature: launch - close the site by itself at a set closing time
* Feature: gate - empty Nginx Helper's cache when the mode changes
* Fix: launch - keep a site closed by hand closed after an old launch time
* Fix: gate - empty page caches when JCORE_TULOSSA_MODE changes the mode
* Fix: i18n - Finnish and Swedish for the new access warnings
* Fix: ci - read-only token by default, pin the release action
* Fix: links - mark the preview cookie Secure on an https site behind a proxy
* Fix: admin - warn when anyone who signs up would see the closed site
* Fix: admin - warn when the site sees a proxy's address instead of yours
* Fix: ip - compare IPv4-mapped IPv6 addresses as IPv4
* Fix: gate - keep nginx page caches from storing the real site while it is closed
* Documentation: readme - list Nginx Helper and the constant among the cache purges
* Documentation: readme - list what stays reachable while the site is closed

= 0.2.0 =

* Feature: coming soon and maintenance pages instead of Global Content
* Feature: i18n - add Finnish and Swedish translations
* Feature: admin - update the admin bar badge when the mode is saved
* Feature: preview the page from the Global Content editor; older Maailma
* Feature: coming soon and maintenance mode with a scheduled launch
* Fix: Plugin Check findings
* Fix: one title on the closed page, also with Yoast
* Fix: harden the closed site after a security audit
* Fix: close the REST API and page caches to the closed site; admin accessibility
* Documentation: readme - describe the plugin for site owners
* Maintenance: scaffold from the JCORE plugin templates
