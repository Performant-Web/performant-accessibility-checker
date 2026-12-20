=== Performant Accessibility Checker ===
Tags: accessibility, wcag, a11y, alt text, axe
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find accessibility problems on your real pages and see how to fix each one. No overlay, no account, and nothing leaves your site.

== Description ==

Performant Accessibility Checker is in development and not yet released.

== Third-party code ==

This plugin bundles axe-core 4.14.1 (Deque Systems, MPL 2.0), unmodified, in `assets/vendor/axe/` with its LICENSE file. It is served from your own site. The source is at https://github.com/dequelabs/axe-core, tag `v4.14.1`.

== Frequently Asked Questions ==

= Is there a WP-CLI command? =

Yes, three that read the results: `wp performant-a11y status`, `wp performant-a11y pages` and `wp performant-a11y list`. The last two take `--format=table|json|csv`. There is no scan command: a scan needs a browser. Run it from Tools → Accessibility Checker.

= What happens when I delete the plugin on a large network? =

On a large network, run `wp performant-a11y cleanup --network` before deleting the plugin. It removes the plugin's data from every site (keeping it where Keep data is ticked), then deleting the plugin finishes at once.

== Changelog ==

= 0.1.0 =
* WP-CLI: `wp performant-a11y cleanup --network` removes the plugin's data from every site of a network before you delete the plugin.
* WP-CLI: `wp performant-a11y status`, `pages` and `list` print the results, with CSV and JSON.
* In development. Creates its two tables on activation and removes them on uninstall (unless "Keep data" is on).
* Each of the 26 most common checks has its own title, the problem a visitor meets, and where in WordPress to fix it. Every other check shows axe-core's own description and a link to its explanation.
* Scan site, Scan changed pages, Cancel and Resume on the screen, and "Scan this page" on the Pages tab: the scan runs in your browser, one page of your own site at a time.
* The Issues tab, shown first: one line per rule with its impact, WCAG criterion, pages, elements, cause and fix; a "Needs a person to check" section; "Ignore everywhere" and "Stop ignoring" for a rule, with each change written to the event log.
* The page view, from "View findings" on the Pages tab: a page's findings with their samples shown as text, and "Ignore on this page" and "Stop ignoring" for one finding, which keep their state across a rescan.
* The foot of the screen: a "Keep data when the plugin is deleted" box, and "Copy diagnostics" for a support request.
* The Fixes tab: a description of the fix that fills in empty alt text from the media library, a preview of what it would change, "Switch on" inside the preview, and "Switch off".
