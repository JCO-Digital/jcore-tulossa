=== JCORE Tulossa ===
Contributors: jcodigital
Tags: jcore
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Coming soon and maintenance mode for JCORE sites: the theme's own page, client preview links and a scheduled launch.

== Description ==

Close the site to visitors while it is being built or updated, and open it again by hand or at a set time. Logged-in users who write content keep seeing the real site; everyone else sees a coming soon or maintenance page.

The setting is under Settings → JCORE Tulossa. A red "Tulossa" badge in the admin bar shows while the site is closed, and switches it open or closed with one click.

= Features =

* **Two modes** – Coming soon for a site that hasn't launched yet, Maintenance (HTTP 503 with Retry-After, so search engines come back later) for one that is being worked on. Neither page is indexed or cached.
* **Content you edit like any other** – the page's text is Global Content (JCORE Maailma): "tulossa" for coming soon, "tulossa-maintenance" for maintenance, created on first use and translatable with Polylang. The page itself is a blank template in the theme's styles, with no header or footer. Without Maailma it shows a default text.
* **Scheduled launch** – set a launch time and the site opens by itself. The Launch countdown block counts down to it.
* **Preview links** – send a client a link that lets them see the real site without an account. Links can expire and can be revoked at any time.
* **Who sees the site** – choose which logged-in users get through, allow IP addresses or ranges, and keep paths such as the privacy policy or a payment provider's callback open.
* **Site Health** – warns about a site that has stayed closed too long, and about an open site that still asks search engines not to index it.
* **Per environment** – `define( 'JCORE_TULOSSA_MODE', 'coming_soon' );` in wp-config.php keeps for example a staging site closed whatever the setting says.
* **Automatic updates** – through the J&Co Digital update service.

= External services =

The plugin checks for updates against `https://update.jcore.fi`, operated by J&Co Digital Oy. It sends the plugin slug and the installed version, and the site URL as the request's origin. No visitor or content data is involved.

= Source code =

The readable source of the built assets is published at https://github.com/JCO-Digital/jcore-tulossa.

== Installation ==

1. Upload the `jcore-tulossa` folder to `/wp-content/plugins/`, or install the zip from the Plugins screen.
2. Activate the plugin.

== Changelog ==

