=== Performant Accessibility Checker ===
Contributors: performantweb
Tags: accessibility, wcag, a11y, alt text, axe
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find accessibility problems on your real pages and see how to fix each one. No overlay, no account, and nothing leaves your site.

== Description ==

Performant Accessibility Checker finds accessibility problems on your own WordPress pages and tells you how to fix each one, in WordPress terms.

A scan opens each public page of your site in your own browser, as a logged-out visitor sees it, and checks it with axe-core against WCAG 2.0, 2.1 and 2.2 levels A and AA and axe-core's best practices. You get:

* issues grouped by problem, with the cause and the fix for each;
* a "Needs a person to check" list for what a tool cannot decide alone;
* a way to ignore a rule everywhere or on one page;
* the list of images without alt text;
* one fix that fills in empty alt text from the media library, shown as a preview before you switch it on;
* two page-wide fixes, "Add the page's language" and "Let visitors zoom the page", each shown as a preview before you switch it on (WordPress 6.9 and later);
* WP-CLI commands that print the results.

It is an alternative to accessibility overlays: it never adds a toolbar, widget, overlay, script or style to your visitors' pages. It needs no account, and it sends nothing to an outside service. It does not write alt text for you.

If you are checking your site because of the European Accessibility Act, this shows you what automated checks can find; it cannot tell you whether you meet any law.

Automated checks find only some accessibility problems. A scan with no issues does not mean the site meets WCAG or any law.

== Third-party code ==

This plugin bundles axe-core 4.14.1 (Deque Systems, MPL 2.0), unmodified, in `assets/vendor/axe/` with its LICENSE file. It is served from your own site. The source is at https://github.com/dequelabs/axe-core, tag `v4.14.1`.

== External services ==

This plugin connects to no external service. Scans run in your own browser and load only your own site's pages; the server makes no HTTP request. axe-core is bundled and served from your site.

== Frequently Asked Questions ==

= Is there a WP-CLI command? =

Yes, three that read the results: `wp performant-a11y status`, `wp performant-a11y pages` and `wp performant-a11y list`. The last two take `--format=table|json|csv`. There is no scan command: a scan needs a browser. Run it from Tools → Accessibility Checker.

= Does a scan with no issues mean my site is accessible? =

Automated checks find only some accessibility problems. A scan with no issues does not mean the site meets WCAG or any law.

Also try the site with a keyboard alone, and read your alt text and link text for sense.

= Why does a page say "No answer"? =

No answer from this page within 45 seconds. Common causes: a caching or speed plugin served a stored copy or held back scripts (exclude addresses that contain perfa11y_scan); the site forbids showing its pages in a frame (X-Frame-Options: DENY or a frame-ancestors rule); the theme does not call wp_footer().

= Why does a page say "Redirects", "Error page" or "Scanner error"? =

Redirects: This address sends visitors elsewhere, so there is nothing to scan here.

Error page: Open the page in a private window to see what visitors get.

Scanner error: Scan this page again. If it fails again, copy the diagnostics and ask for help.

= Does it add anything to my visitors' pages? =

No. It adds no toolbar, widget, overlay, script or style. The only change it can make is the alt-text fix, and only once you switch it on after its preview.

= Can it write alt text for me? =

No. Alt text is typed by someone who has seen the image, one image at a time, with Undo. Nothing is generated from file names or by AI.

= Is there an accessibility statement generator? =

No. A statement is your own declaration about your site. W3C publishes a free generator at https://www.w3.org/WAI/planning/statements/generator/

= Does it work with caching plugins? =

Exclude addresses that contain `perfa11y_scan` from the page cache, and from script delaying or combining.

= What happens when I delete the plugin? =

Its tables, the event log, its settings and its decorative marks are removed, unless "Keep data when the plugin is deleted" is ticked. Alt text you saved is always kept.

On a large network, run `wp performant-a11y cleanup --network` before deleting the plugin. It removes the plugin's data from every site (keeping it where Keep data is ticked), then deleting the plugin finishes at once.

= How do I get help? =

Press Copy diagnostics at the foot of Tools → Accessibility Checker and paste the text into your support request. It holds no addresses, names or page content.

== Changelog ==

= 0.1.0 =
* The page view has a "Show on page" button: it opens the page in a frame on the screen and outlines the elements of the stored samples. Nothing is stored and nothing changes on the page visitors see.
* Author archives are in the page list, scanned like the other archives. If your site redirects them (some SEO plugins do), they show as "Redirects"; return `false` from the `perfa11y_author_archives` filter to leave them out. The page list shows the author's name; the page view says "Author archive: <name>".
* Ignored findings and rules can have a note: the Ignored lists show it with who wrote it and when, and an "Add note" or "Edit note" button. Ignoring itself still takes one press.
* The block editor has an "Accessibility Checker" panel in the document sidebar with the same content, loaded when you first open it and refreshed after each save.
* The media library's list view has an "Alt text" column (the alt text, Missing with a link to the Alt text tab, Decorative, or a dash for files that are not images), and its search also matches alt text. The grid view and the media modal search alt text too.
* The classic editor shows an "Accessibility Checker" box under the content: the page's last scan, "Scan this page", and the images in the post without alt text.
* Three more fixes, each off until switched on and changing only the HTML sent: no `target` on content links, no `title` that repeats a link's text or an image's alt, no positive `tabindex` in content. Each has a preview of the first 50 tags it would change on the 100 most recently changed posts (the Fixes tab's cards for them come next).
* Two page-wide fixes, off until switched on: "Add the page's language" sets the language (and the direction, for right-to-left languages) on a page whose theme leaves it out; "Let visitors zoom the page" removes the settings that stop zooming from the viewport tag. Each changes only the HTML sent, shows a preview of the stored scan findings, and needs WordPress 6.9 and later; older sites show "Needs WordPress 6.9".
* WP-CLI: `wp performant-a11y cleanup --network` removes the plugin's data from every site of a network before you delete the plugin.
* WP-CLI: `wp performant-a11y status`, `pages` and `list` print the results, with CSV and JSON.
* In development. Creates its two tables on activation and removes them on uninstall (unless "Keep data" is on).
* Each of the 26 most common checks has its own title, the problem a visitor meets, and where in WordPress to fix it. Every other check shows axe-core's own description and a link to its explanation.
* Scan site, Scan changed pages, Cancel and Resume on the screen, and "Scan this page" on the Pages tab: the scan runs in your browser, one page of your own site at a time.
* The Issues tab, shown first: one line per rule with its impact, WCAG criterion, pages, elements, cause and fix; a "Needs a person to check" section; "Ignore everywhere" and "Stop ignoring" for a rule, with each change written to the event log.
* The page view, from "View findings" on the Pages tab: a page's findings with their samples shown as text, and "Ignore on this page" and "Stop ignoring" for one finding, which keep their state across a rescan.
* Notes on ignored findings are stored (a line of up to 200 characters, with who wrote it and when); they are deleted when the ignore stops. The screen for them comes next.
* The foot of the screen: a "Keep data when the plugin is deleted" box, and "Copy diagnostics" for a support request.
* The Fixes tab: a description of the fix that fills in empty alt text from the media library, a preview of what it would change, "Switch on" inside the preview, and "Switch off".
