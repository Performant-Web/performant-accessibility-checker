# v0.1 release read

Read and used on 2026-12-24, at commit `f6ed869` (the only commit on `main` at the time), for issue #106. The plugin is version 0.1.0.

This is one person's read plus one session of use by hand. It is not a full line-by-line audit. "Not checked" at the end says what was left out.

## What was read

- Read in full: `uninstall.php`, `src/Rest.php`, `src/Rest/ScanRoutes.php`, `src/Rest/FixRoutes.php`, `src/Scan/Token.php`, `src/Scan/Request.php`, `src/AltText/Editor.php`.
- Searched across all of `src/`, `uninstall.php` and the main file for every entry point and risky pattern: `register_rest_route`, `permission_callback`, `current_user_can`, nonce checks, `$_GET`/`$_POST`/`$_REQUEST`, `$wpdb`, `WP_CLI::add_command`, `echo`/`printf` without an escape, `innerHTML` in `assets/*.js`, and any HTTP function (`wp_remote_*`, `curl_*`).
- Other files in `src/` were not read line by line.

## Security look

| Surface | Capability | Nonce | Input | Output | SQL |
| --- | --- | --- | --- | --- | --- |
| REST routes (`/status`, `/scan*`, `/findings/ignore`, `/rules/ignore`, `/settings`, `/fixes*`, alt-text routes) | every route uses `Rest::permit` (`perfa11y_capability`, default `manage_options`); 401 when logged out, 403 when logged in without it | WordPress's REST cookie nonce, checked by core for cookie-authenticated requests | POST routes declare typed, required args; `scope` is an enum; the result body is capped at `Rest::MAX_BODY` | JSON | no user input in SQL outside `prepare` |
| Alt-text save, decorative, Undo | route capability, then `edit_post` on each attachment; non-images are refused (404) or skipped | as above | at most 50 ids per bulk call | text only | post meta API |
| Admin screen (`Screen::render`) | `current_user_can( Rest::capability() )` | no form posts: every change goes through REST | each `$_GET` value is checked with `is_scalar`, then `sanitize_key`, `absint` or `sanitize_text_field` and `wp_unslash` | escaped; the 6 `phpcs:ignore` lines for escaping in `src/` were not each examined | `PagesTable` builds its `WHERE` from `$wpdb->prepare` fragments; `esc_like` on search |
| Scan request (`?perfa11y_scan=`) | none, by design (Must never 8): the token is an HMAC-SHA256 of site id, page id and expiry under `wp_salt( 'nonce' )`, compared with `hash_equals`; 5 minutes; strict format regex | n/a | the token must match the page row, and the request address must match the row's address, or only a one-line `postMessage` is printed and no scanner | script tags use `esc_url` and `esc_attr`; the message is JSON with `JSON_HEX_*` flags | `Pages::find` uses `prepare` |
| WP-CLI (`status`, `pages`, `list`, `cleanup`) | runs as the shell user, as WP-CLI does | n/a | `--status`, `--rule`, `--kind`, `--impact` all go through `prepare` | table, CSV or JSON | `prepare` |
| Uninstall | the `WP_UNINSTALL_PLUGIN` guard in `uninstall.php` | n/a | none | none | `DROP TABLE` uses `esc_sql` on a table name the plugin builds itself |

Multisite: the token signature includes `get_current_blog_id()`; tables use `$wpdb->prefix`, so each site has its own. `tests/phpunit/MultisiteTest.php` covers the rest (not run in this session; the gate runs it).

No defect was found in what was read. Nothing was changed in `src/`.

## "Must never" (SPEC §6)

| # | What proves it |
| --- | --- |
| 1 No toolbar, widget, script or style on a visitor's page | `tests/e2e/frontend.spec.ts`, `tests/e2e/org/frontend-zero.spec.ts`. Seen: on a post with the fix on, the page held no script or link from the plugin (script and link `src`/`href` filtered for the plugin's folder: none). `Request::print_footer` prints the two script tags only after `Token::verify` succeeds. |
| 2 No compliance claim | `tests/phpunit/StringsTest.php`. Seen: the header sentence on every tab says an automated scan with no issues "does not mean the site meets WCAG or any law"; no score, grade or badge on any screen. |
| 3 No content change without preview and Undo | `tests/e2e/fixes.spec.ts`, `tests/e2e/alt-text.spec.ts`, `tests/phpunit/Fixes/AltFromLibraryTest.php`, `tests/phpunit/AltText/EditorTest.php`. Seen: the fix was off until switched on from its preview; with it on, the page's HTML had the library alt text while the stored `post_content` still held `alt=""`; alt text saved one image at a time and Undo emptied the field. |
| 4 No contact with another host | `tests/e2e/org/no-outbound.spec.ts`; search of `src/` and the main file for HTTP functions found none. Seen: every request of the plugin's screen went to `localhost:8888`. The one failed request on each admin page was WordPress's own Gravatar avatar. |
| 5 Nothing recorded about a visitor | `tests/e2e/frontend.spec.ts`, `tests/phpunit/Scan/RequestTest.php`. Seen: no cookie or storage of ours on the front end (the cookie and the two local-storage entries on the page were from the logged-in admin session and other plugins). |
| 6 No unbounded work | `tests/phpunit/InventoryTest.php`, `tests/phpunit/Scan/ResultsTest.php`. Read: `scan_step` does one inventory batch or hands out one page; `scan_result` refuses bodies over `Rest::MAX_BODY`. The 2,000-page and 40,000-finding limits were not tried by hand. |
| 7 Nothing hidden | `tests/e2e/screen.spec.ts`, `tests/phpunit/StatusTest.php`. Seen: the limits sentence on all four tabs; the header counts "to check by hand" separately from issues. No page failed in this session, so a failed row's reason was not seen. |
| 8 The token does nothing else | `tests/phpunit/Scan/TokenTest.php`, `tests/phpunit/Scan/RequestTest.php`. Read: `Request::init` clears the current user, and sends `nocache` and `X-Robots-Tag: noindex`. |

## v0.1 rows of the parity table (SPEC §7 and §4)

| Row | What proves it |
| --- | --- |
| Scan every public page, up to 2,000 | `tests/phpunit/InventoryTest.php`, `PagesTest.php`. Seen: home page, 3 pages, the sample page and a post (7 rows) after a scan. |
| Scan only new or changed pages; scan one page | `tests/phpunit/Scan/StateTest.php`, `tests/e2e/scan.spec.ts`. Seen: the "Scan changed pages" button appears after a first scan. "Scan this page" was not used by hand. |
| Issues by rule with impact, WCAG, cause, fix, guide link | `tests/phpunit/RulesTest.php`, `FindingsTest.php`, `tests/e2e/issues.spec.ts`. Seen: six rules, each with impact, WCAG number, cause, fix, "View pages" and "Ignore everywhere". "Learn more" links were not seen (none of these six shows one). |
| "Needs a person to check" | `tests/e2e/runner.spec.ts`, `tests/e2e/issues.spec.ts`. Not seen by hand: the scan produced 0. |
| Ignore a finding or a rule | `tests/phpunit/FindingsTest.php`, `tests/e2e/issues.spec.ts`. Not used by hand. |
| Alt text list, edit in place, Undo, decorative | `tests/phpunit/AltText/*`, `tests/e2e/alt-text.spec.ts`. Seen: Save, "Saved", Undo (empty value afterwards), and the Decorative view (empty). The Decorative button and the bulk action were not pressed. |
| Fix: fill alt text from the library | see Must never 3. Seen: preview ("6 posts read, 1 image would change"), Switch on, front-end HTML, off. |
| WP-CLI `status`, `pages`, `list`; Copy diagnostics; Site Health; `cleanup --network` | `tests/phpunit/CliTest.php`, `Status/DiagnosticsTest.php`. Seen: `wp performant-a11y status` after a scan (correct counts). `pages`, `list`, `cleanup`, Copy diagnostics and Site Health were not run by hand. |
| Multisite, each site on its own | `tests/phpunit/MultisiteTest.php`. Not used by hand. |

## Used by hand

Dev site at `http://localhost:8888` (WordPress 7.2), driven with Chrome DevTools in a real browser, not a committed Playwright script. Content: the default home page, sample page and post, plus three pages written for the test (one with an unlabelled image, one with pale text and an empty link, one plain), then a post with an image that had `alt=""` pointing at a media-library image, and an image attachment with no alt text.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate, first screen | Seen after uninstall and reactivation: grey "Nothing scanned yet" header with the limits sentence, one Scan site button, "No results yet." | not looked at |
| Scan site | Ran in the browser: 6 pages, 19 issues on the first run; 7 pages, 22 issues on the second. Both completed with no page failing. | The scan was started and watched at 1280 only. |
| Issues tab | Seen. Six rule cards in a table: readable, nothing cut off. | Seen. Works, but the table keeps five columns, so the rule's title and text sit in a column about 120 px wide and wrap to up to ten lines. The "Ignore everywhere" button wraps onto its own line. Nothing is cut off. |
| Pages tab | Seen. Address, status, issues, to check, scanned; the date wraps onto two lines. | Seen. Only the address shows; status and counts are behind the row's "Show more details" arrow (WordPress's standard list-table behaviour). The search box has no visible label. |
| Alt text tab | Seen (Decorative view, empty; the Missing list was empty after the fix because the alt text had been saved). | Seen with one missing image: the file name shows and the editing field is behind the row arrow; after opening it, Save and Decorative work, and "Saved" with Undo appears. The image's thumbnail column shows "Im…" because the test attachment had no real file. |
| Fixes tab | Not seen as a screenshot; its text and buttons were checked through the accessibility tree ("This fix is on", Switch off, page-cache note). | Seen: preview table, Switch on, and the on state. |
| Switch fix on, check page, off | Page HTML checked in the browser (see Must never 3). | Preview seen. |
| Deactivate, uninstall | `wp plugin deactivate` worked. Uninstall was run by calling `Lifecycle::uninstall()` through `wp eval` with `WP_UNINSTALL_PLUGIN` defined, because `wp plugin uninstall` would delete the checked-out files. Afterwards: no `perfa11y` table, no `perfa11y` option; the alt text saved on the attachment, and the post content, were untouched. | n/a |

Nothing moved while loading and nothing was slow: each tab rendered in 0.03 to 0.04 s with 28 to 40 queries (Query Monitor's figure, on a 7-row site).

## What was found

- No defect that needed a code change, and no new issue was opened.
- Layout notes at 390 px (not defects; for whoever polishes the screen): the Issues table's narrow rule column, and the Pages and Alt text tables hiding their data behind a row toggle.

## Not checked

- Every file of `src/` line by line. Of the admin tabs, `Findings`, `Inventory`, `Results`, `Diagnostics`, `Cli` and `Rules*`, only the entry points and SQL were checked by search.
- The six `phpcs:ignore` lines that skip an escaping check.
- The PHPUnit and Playwright suites were not run separately by this read; `bin/check --gate` is what runs them (result in the pull request).
- Multisite by hand; a site in a subdirectory; admin and front end on different hosts; the 2,000-page cap; a page with 50,000 elements.
- Pages that fail to scan, "needs a person to check" findings, Ignore, "Scan this page", the Decorative controls, WP-CLI `pages`, `list` and `cleanup`, Copy diagnostics, Site Health.
- Screen readers and keyboard-only use.
- The Fixes tab at 1280 px as a screenshot.
- Plugin Check and the front-end query budget by hand.
