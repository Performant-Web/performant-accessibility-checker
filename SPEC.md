# SPEC: Performant Accessibility Checker

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-accessibility-checker` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | site-health-performance |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`). The scan also needs a current desktop browser (Chrome, Edge, Firefox or Safari) on the owner's side |
| Research | factory `research/performant-accessibility-checker.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfa11y_` (options, hooks, tables, post meta); REST `performant-a11y/v1`; namespace `Performant\AccessibilityChecker`; CLI `wp performant-a11y` |

## 1. One-liner

Find accessibility problems on your real pages and see how to fix each one. No overlay, no account, and nothing leaves your site.

(129 characters.)

## 2. The problem and who has it

Most sites have accessibility problems their owners can't see. WebAIM's February 2026 study of the top million home pages found detectable WCAG failures on 95.9% of them, and an average of 52.8 errors on the home pages built with WordPress. The same six kinds make up most of them: low-contrast text, images without alt text, form fields without labels, empty links, empty buttons, and a missing page language. An owner who looks for help in the plugin directory finds that three of the five most-installed plugins in the category are built around a toolbar for visitors, and that the largest asks for an account to be connected before it scans (§4).

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or editor | "What is wrong with my pages for people who use a keyboard or a screen reader, and what do I change?" | A list of real problems on real pages, each with its cause and a fix in WordPress terms |
| Agency or freelancer | Find the problems across a client's whole site before and after a redesign | One scan of every public page, grouped by problem, exportable from the command line |
| Content editor | Fill in the image descriptions that are missing | One list of the images without alt text, editable in place |

## 3. Evidence: the pains we fix

From 109 one- and two-star reviews of the category's top plugins, keyword-tagged, 78% from the last 24 months (factory research, 2026-12-06), and the plugin pages read on the dates in §16. Shares overlap.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Setup that never finishes: "Stuck on the 'welcome page'", where the start button "does not do anything" (crash or "does nothing" reports are 27% of low-star reviews) | [review](https://wordpress.org/support/topic/stuck-on-the-welcome-page/) | No wizard and no connect step. The screen works straight after activation and shows one button, Scan site (F7) |
| P2 | An account to connect before the scanner works; a menu and links the reviewer had not asked for | [Ally's page](https://wordpress.org/plugins/pojo-accessibility/): its description says an account must be connected; a review of July 2026 listed on the page reports the menu and links | No account, no key, no outside service at all (Must never 4). One submenu under Tools (STANDARDS N2) |
| P3 | Free in one language only: "discriminate against non-English speakers" (billing or licensing complaints are 28% of low-star reviews) | [review](https://wordpress.org/support/topic/discriminate-against-non-english-speakers/) | Every string of ours is translatable through WordPress's own language packs (STANDARDS §7.5); nothing is unlocked by language, licence or payment |
| P4 | A toolbar on the visitor's page that stops working: "Not working" (a visitor pressed hide and could not get the toolbar back) | [review](https://wordpress.org/support/topic/not-working-4379/) | No toolbar, widget or script on visitors' pages (Must never 1). The work is done on the page's own HTML |
| P5 | Bulk changes that can't be taken back, and clashes with other plugins: "Scarsi risultati" (the reviewer reports freezes and that it is not compatible with other plugins the site needs). The bulk updater in question rewrites every image's attributes, and its page advises a database backup first (compatibility complaints are 51% of low-star reviews) | [review](https://wordpress.org/support/topic/ottimo-plugin-330/), [Auto Image Attributes' page](https://wordpress.org/plugins/auto-image-attributes-from-filename-with-bulk-updater/) | No alt text is written in bulk. Alt text is typed by the owner one image at a time with Undo; the one fix changes only the HTML sent, shows a preview first and is undone by switching it off (Must never 3) |
| P6 | Legal promises: one toolbar's page offers to "Shield Against Lawsuits", while wordpress.org's guideline 9 forbids implying that a plugin can provide legal compliance, and W3C says of evaluation tools that "Human judgement is required." | [UserWay's page](https://wordpress.org/plugins/userway-accessibility-widget/), [guideline 9](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), [W3C](https://www.w3.org/WAI/test-evaluate/tools/selecting/) | Must never 2 and 7: no claim, score or badge; every tab says what automated checks cannot find; what needs a person is listed as such |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Ally](https://wordpress.org/plugins/pojo-accessibility/) (listed as "Web Accessibility" in the factory research and on its review pages) | 500,000+ | version 4.1.5, dated 2026-12-03 in its changelog ("2 weeks ago" on the page copy of 2026-12-19) | 2.9/5 (163: 71 five-star, 3 four, 1 three, 10 two, 78 one; 54% are 1–2★) | Scans a URL for "180+" kinds of violation against WCAG 2.1 AA; guided fixes; a visitor toolbar with many options | An account must be connected before it works; it puts a toolbar on visitors' pages; its AI fixes are on paid plans and use credits |
| [Auto Image Attributes From Filename With Bulk Updater](https://wordpress.org/plugins/auto-image-attributes-from-filename-with-bulk-updater/) | 100,000+ | "4 months ago" on 2026-12-19 (2026-09-01 in the factory research) | 4.8/5 (93: 85, 3, 1, 0, 4; 4% are 1–2★) | Fills alt text, title, caption and description from the file name, on upload and for the whole library in one click | The alt text is the file name with separators removed; the bulk run rewrites every image's attributes, its page advises a database backup first and describes no undo; it checks nothing else |
| [Accessibility by UserWay](https://wordpress.org/plugins/userway-accessibility-widget/) | 80,000+ | "1 year ago" on the page copy of 2026-12-18 (2025-12-08 in the factory research); tested up to WordPress 6.9.12, with wordpress.org's warning that it hasn't been tested with the latest 3 major releases | 4.0/5 (57: 40, 1, 3, 0, 13; 23% are 1–2★) | One-step visitor toolbar | A toolbar only; sign-up is one of its install steps; its description claims help with legal requirements |
| [WP Accessibility](https://wordpress.org/plugins/wp-accessibility/) | 60,000+ | "2 months ago" on the page copy of 2026-12-18 (2026-10-25 in the factory research) | 4.8/5 (68: 59, 6, 0, 2, 1; 4% are 1–2★) | Thirteen fixes for common theme, core and content problems (skip links, language, focus outline, labels); lists images without alt attributes; no account | Fixes without a scan: its description lists no report of which pages have which problems |
| [Equalize Digital Accessibility Checker](https://wordpress.org/plugins/accessibility-checker/) | 10,000+ | version 1.54.0, "2 days ago" on the page copy of 2026-12-19 | 4.9/5 (80: 77, 1, 1, 0, 1; 1% are 1–2★) | Checks each post in the editor on save, on the site's own server, with documentation for every check; 12 fixes; no account | Scanning all posts and pages at once, post types other than posts and pages, and site-wide reports are in its paid version |

**Our angle in one sentence:** an honest checker that scans the pages visitors actually get, in the owner's own browser, explains each problem and its fix in WordPress terms, and puts nothing of its own on those pages: no toolbar, no account, no outside service.

**Parity with the closest competitor's free version.** Read from the wordpress.org pages on the dates in §16 (descriptions only; no plugin was installed). The closest free plugin is Equalize Digital Accessibility Checker: the same job, done on the site, with no account. The rows of the other four follow it.

| Their free version | Ours | Where |
| --- | --- | --- |
| Scans a post or page each time it is saved or published; results in the block editor's sidebar and the classic editor's box | later. v0.1 scans from its own screen (the whole site, the changed pages, or one page) and adds nothing to the editors | F1 to F4 |
| A button to scan without saving | v0.1: "Scan this page", for the published page | F3, F4 |
| A front-end view that highlights the issues for logged-in users | later. v0.1 names each element by its selector and a snippet of its HTML | F4 |
| "over 40 automated checks" based on WCAG 2.2, with documentation for each | v0.1: axe-core's rules for WCAG 2.0, 2.1 and 2.2 at levels A and AA, and its best-practice rules (91 in the documentation read on 2026-12-13), each with a cause and a fix | F2, F4 |
| 12 fixes: skip links; focus outlines; stop links opening new windows; underlined links; labels for comment fields; labels for search fields; missing `lang` and `dir`; a scalable viewport; no positive `tabindex`; no redundant `title` attributes; a warning on links that open new tabs; an error for an empty search | later, one switch each, starting with the ones scans flag most. v0.1 ships the fix mechanism and one fix that is not on their list: missing alt text filled from the media library | F6 |
| Readability score (Flesch-Kincaid) and a "simplified summary" block and shortcode, for WCAG 3.1.5 | not doing: 3.1.5 is a level AAA criterion, and v0.1 covers A and AA | — |
| Dismiss an issue, with a note, the user and the time | v0.1: ignore one finding on its page, or a rule everywhere; who and when go to the event log. Notes: stored (`IgnoreNotes`, `POST /ignore-note`) and shown in the Ignored lists with Add note and Edit note | F4 |
| An accessibility statement generator and a footer link to the statement | not doing: a statement is the owner's own declaration, and W3C publishes a free generator for one | §7 |
| "No limits on pages scanned" | v0.1: every public page, up to a list of 2,000 that a filter raises | F1 |
| Scans posts and pages (other post types in its paid version) | v0.1: every public post type | F1 |
| Works with the block and classic editors and six named page builders | v0.1: the scan reads the rendered page, so any builder's output is checked | F2 |
| Scans "run on your server"; no outside service | v0.1: the scan runs in the owner's browser on the site's own pages; no outside service, and no request made by the server | F2, §13 |
| *Its paid version:* scanning all posts and pages at once; site-wide reports | v0.1 | F1, F4, F7 |
| *Ally:* scan one URL at a time, after connecting an account | v0.1, without an account | F1 to F4 |
| *Ally:* guided and one-click fixes for alt text, forms, keyboard navigation and tables | v0.1 for alt text (F5, F6); the others later, with the fixes above | F5, F6 |
| *Ally:* visitor toolbar (contrast modes, font size, readable font, pause animations, hide images, line height, text alignment, keyboard navigation, underlined links, reading guide, skip to content, sitemap link, language selector) | not doing | Must never 1 |
| *Ally (paid):* fixes and alt text written by AI | not doing: the plugin has no AI feature (STANDARDS N5) | — |
| *UserWay:* visitor toolbar | not doing | Must never 1 |
| *WP Accessibility:* fixes for themes, core and content (skip links, `lang` and `dir`, focus outline, labels for search and comment fields, post titles in "read more" links, no `tabindex`, a scalable viewport, an error for an empty search, no redundant `title` attributes, no `target` on links) | later, with the fixes above | F6 |
| *WP Accessibility:* identifies images without alt attributes in the media library | v0.1 | F5 |
| *WP Accessibility:* enforces and reports missing alt attributes while editing; search the media library by alt text | later | — |
| *WP Accessibility:* contrast tester for two colour values; diagnostic CSS | not doing: the scan measures contrast and structure on the real page | F2 |
| *WP Accessibility:* long descriptions, an alt text visibility toggle, content summaries | not doing: none answers a problem the scan reports | — |
| *WP Accessibility:* statistics on how its features are used on the site | not doing: the plugin records nothing about visitors | Must never 5 |
| *Auto Image Attributes:* alt text, title, caption and description filled from the file name on upload and for the whole library in one click | not doing: alt text is typed by a person who has seen the image | F5, Must never 3 |
| *Auto Image Attributes:* image attributes as columns in the media library's list view | later; v0.1 has its own list of the images that lack alt text | F5 |

**v0.2 parity rows.** Each "later" row above that v0.2 takes up is answered here; the v0.1 rows stay as written. Rows are in the order of the table above.

| Their feature | Ours | Where |
| --- | --- | --- |
| Scans a post or page when it is saved; results in the block editor's sidebar and the classic editor's box | **v0.2:** the stored results of the post's page in the same two places, with "Scan this page" in the editor and a "Changed since scan" line after each save. The scan itself still runs in the owner's browser and starts with a press; saving a post still runs nothing of ours | F9 |
| *WP Accessibility:* enforces and reports missing alt attributes while editing | **v0.2:** reports them (images in the post without alt text, in the same editor panel); nothing blocks saving | F9 |
| 12 fixes (the half of them that change a tag's attributes in post content or in a form core prints) | **v0.2:** six more fixes, one switch each, with the preview of F6: no target on content links, no redundant `title` attributes, no positive `tabindex` in content, a label for the search field, labels for the comment fields, the post title in "read more" links | F8 |
| *Ally:* guided and one-click fixes for forms and keyboard navigation | **v0.2:** the form-label and `tabindex` fixes of F8, each with its preview | F8 |
| *WP Accessibility:* fixes for themes, core and content (the rows that change attributes) | **v0.2:** the same six fixes | F8 |
| *WP Accessibility:* search the media library by alt text | **v0.2:** the search box of the media library's list view, grid view and media modal also matches alt text | F12 |
| *Auto Image Attributes:* image attributes as columns in the media library's list view | **v0.2:** an "Alt text" column in the list view (the text, "Missing" or "Decorative"). Read-only | F12 |
| Scans posts and pages (other post types in its paid version) | **v0.2:** also the archive page of every public taxonomy term and of every post type that has an archive | F10 |
| *(v0.1 scans each page once, in a frame 1,280 pixels wide)* | **v0.2:** a second choice of width, a phone's (390 pixels), for every kind of scan | F11 |

**v0.3 parity rows** (decided on issue #175, 2026-12-30; the later rows of the tables above that v0.1 and v0.2 leave open). The planner files the build issues for the **v0.3** rows once this text is merged; the **not doing** rows are final.

| Their feature | Ours | Where |
| --- | --- | --- |
| *Fixes:* missing `lang` and `dir`; a scalable viewport | **v0.3:** two fixes, one switch each, with the preview of F6. They change attributes only, but a theme that lacks them hardcodes `<html>` or the viewport `<meta>` in its header, which no content filter reaches, so they need the whole page's HTML: WordPress core's own template output buffer, where the site's WordPress has it (6.9 and later; the developer confirms the hook against core). On an older site (the plugin requires 6.8) the two fixes show "Needs WordPress 6.9". Until then the scan reports `html-has-lang` and `meta-viewport` with a fix sentence for the theme | F6 |
| *Fixes:* skip links; focus outlines; underlined links; a warning on links that open new tabs; an error for an empty search | **not doing:** each adds an element, a style or a script to the page a visitor gets, which Must never 1 forbids. The Issues tab's fix text says how to fix each in the theme | Must never 1 |
| A front-end view that highlights the issues for logged-in users | **v0.3:** a "Show on page" button in the page view (F4). It loads the page in a frame on our own screen through the existing scan request (logged out, F2) and outlines each stored sample's selector from our admin script, which can reach the same-origin frame. Nothing is printed on a page a visitor gets, and the token's limits (Must never 8) are unchanged | F4 |
| *Ally:* guided fixes for tables | **not doing:** a fix would have to guess which cells are headers, which changes meaning without the owner writing it (the spirit of Must never 3). The scan reports `th-has-data-cells`, `td-headers-attr` and `table-duplicate-name`, with a fix for the block editor's table block | Must never 3 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Accessibility Checker |
| Tags (up to 5) | accessibility, wcag, a11y, alt text, axe |
| Other phrases for the readme | wordpress accessibility checker; wcag 2.2 checker; missing alt text; european accessibility act wordpress; accessibility overlay alternative; images without alt text |

How these were chosen: the category's plugins are named "accessibility", and "checker" says what this one does; the phrases are the factory research's seed searches (volumes were not measured). `axe` names the open-source engine the plugin bundles (NAMING rule 4: tags name only products we work with). The readme uses "WCAG" and "European Accessibility Act" as things people search for, never as something the plugin achieves (Must never 2).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 1 leaves out the visitor toolbar that three of the five most-installed plugins in the category offer, because a toolbar is not a check of the page's HTML and is itself a subject of this category's complaints (§3, P4). Rule 3 leaves out one-click bulk alt text. The closest competitor, the checker, has neither.

1. **Put a toolbar, widget, overlay, script or style of ours on a page a visitor gets.** The only change to a visitor's page is a fix the owner switched on, and a fix changes attributes in the page's own HTML and adds no script, style or element (F6). The scanner is printed only in a scan request (F2), which a visitor cannot make.
2. **Say or imply that a site is compliant, certified or protected from legal claims.** No score, percentage, grade, badge, seal or certificate, on any screen, in the readme or in WP-CLI output. A test greps the plugin's strings and readme for "compliant", "compliance", "certif", "guarantee" and "lawsuit". (wordpress.org's guideline 9 forbids "implying that a plugin can create, provide, automate, or guarantee legal compliance".)
3. **Change the site's content or its HTML without the owner seeing the change first and being able to undo it.** Every fix is off until the owner switches it on from its preview, changes only the HTML sent and never the database, and stops the moment it is switched off. Alt text is saved only as the owner typed it, one image per save, with Undo. No alt text is generated, from file names or anything else.
4. **Contact any other host.** The server makes no HTTP request at all, not even to the site itself. During a scan the owner's browser loads the site's own pages and nothing else. Activation makes no request (outbound-request test, STANDARDS N4).
5. **Record anything about a visitor.** No cookie, no browser storage, no log of visits. A scan request is rendered as a logged-out visitor would get it, so what is stored about a page (rule names, counts, selectors and snippets of at most 300 characters) comes from HTML anyone can already see.
6. **Do unbounded work** (STANDARDS N8). Every REST call does one bounded step: at most 500 posts of the inventory, or one page's results. The page list, the findings and the log have caps (§9). Nothing runs in the background.
7. **Hide what it could not check.** A page that could not be scanned is listed with the reason. A result axe-core marks as incomplete is shown as "needs a person to check", never as passed. Every tab of the screen carries the limits sentence (F7).
8. **Let the scan token do anything but add the scanner to a logged-out view of one page.** A valid token never signs anyone in and never shows anything a logged-out visitor could not see; used on another page's address it prints no scanner; an invalid or expired one changes nothing about the response (F2).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Scan every public page of the site with axe-core, in the owner's browser: the home page and every published post of every viewable post type (posts, pages, publicly queryable custom post types), up to 2,000 pages | yes |
| Scan only the pages that are new or changed since their last scan; scan one page | yes |
| Issues grouped by rule, with impact, WCAG success criterion, the pages and elements affected, the cause, the fix, and a "Learn more" link where a guide exists | yes |
| "Needs a person to check": what the automated checks could not decide | yes |
| Ignore a finding on its page, or a rule everywhere | yes |
| Alt text list: the media library's images without alt text, editable in place, with Undo and "decorative" | yes |
| Fix: fill missing alt text in post content from the media library, with a preview, off until switched on | yes |
| WP-CLI (`status`, `pages`, `list` with CSV and JSON; `cleanup --network` for multisite), Copy diagnostics, Site Health info | yes |
| Multisite | yes, each site on its own |

The plugin does the whole job for one site, and all of it is free: no account, no card, no key of ours.

**Not doing (v1), and why:**
- **A visitor toolbar or overlay** (Must never 1).
- **Alt text written by AI or made from file names** (STANDARDS N5; Must never 3). A description has to come from someone who has seen the image.
- **Scans on a schedule or in the background.** The checks need a real browser to measure contrast and layout, so a scan runs while the owner's tab is open. WP-CLI reads results and cannot start a scan.
- **An accessibility statement generator.** A statement is the owner's own declaration about their site. The readme's FAQ points to W3C's free generator.
- **The other fixes on the parity table:** six of them are v0.2 (F8, in "Scope in v0.2"); the `lang`/`dir` and scalable-viewport fixes are v0.3 (§4). **Not doing:** a skip link, focus outline, underlined links, a new-tab warning and an empty-search error (Must never 1).
- **Results inside the block or classic editor** are v0.2 (F9). **Highlighting on the front end** is "Show on page" in the page view, v0.3 (§4). Nothing is shown on a page a visitor gets, and there is no admin-bar toggle.
- **Pages that are not posts, or a phone's width:** term, post type and author archives are v0.2 (F10); a phone's width is v0.2 (F11). **Date archives and search results** are not doing (see "Not doing in v0.2"). **A cart with items in it:** not doing, because the scan request renders a logged-out view with no cart (Must never 8). v0.1 scans each page once, logged out, in a frame 1,280 pixels wide.
- **Scanning as a logged-in user: not doing, in any version** (decided 2026-12-30). The token would have to sign a request in, which Must never 8 forbids, and logged-in pages carry personal data that Must never 5 keeps out of stored snippets.
- **Readability scores and level AAA checks.** v0.1 covers levels A and AA and axe-core's best practices.
- **Checking PDFs, video captions or audio.** axe-core reads HTML.

**Scope in v0.2.** v0.2 is the second version. It takes the free items that the v0.1 text marks **later**, and only those that fit §6. Every line below is **v0.2**; the v0.1 table above is unchanged.

| Capability | In v0.2 |
| --- | --- |
| **v0.2** Results in the block editor's sidebar and the classic editor's box: the page's stored findings, "Scan this page", and the images in the post without alt text | yes (F9) |
| **v0.2** Six more fixes, one switch each, each with a preview: no `target` on content links, no redundant `title` attributes, no positive `tabindex` in content, a label for the search field, labels for the comment fields, the post title in "read more" links | yes (F8) |
| **v0.2** Archive pages in the page list: the first page of every public term archive that has posts, and the archive of every post type that has one | yes (F10) |
| **v0.2** A choice of frame width for a scan: a desktop's (1,280 pixels) or a phone's (390 pixels) | yes (F11) |
| **v0.2** The media library's list view: an Alt text column, and search that also matches alt text (list view, grid view and media modal) | yes (F12) |

**Scope in v0.3** (**v0.3**, `priority:3` banked work). The `lang`/`dir` and scalable-viewport fixes (needs WordPress 6.9 for the page-wide output buffer) and "Show on page" in the page view; both are described in the v0.3 parity rows of §4. **Not doing:** a skip link, focus outline, underlined links, a new-tab warning, an empty-search error (Must never 1); guided fixes for tables (Must never 3); scanning as a logged-in user (Must never 8 and 5).

**Not doing in v0.2:**
- **Date archives and search results.** They have no address to list: the plugin would have to invent addresses, and a scan reads only addresses the site itself gives for a piece of content or a term.
- **Paginated archive addresses** (page 2 and on) stay out as in v0.1.
- **Stopping a save because alt text is missing.** The editor panel reports; it never blocks.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\AccessibilityChecker`, under `src/`; scripts under `assets/`), its empty and error states, and what it leaves out. Capability for every screen, route and action: `manage_options` (filter `perfa11y_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, the two tables, the accessibility lab (§12), `bin/build-rules` and `data/rules.json` with `Rules` reading the rule ids from it, F1, F2, F3, the Pages tab (F4), the scan buttons and the status header's red and cap lines (F7). Milestone 2: the copy in `Rules`, F4 (the Issues tab, the page view, ignoring) and the other lines of the status header. Milestone 3: F5 and F6. Milestone 4: WP-CLI, Copy diagnostics, the multisite suite and the conflict set. Open questions 1 and 3 touch milestone 1, question 4 milestone 3, question 2 milestone 4.

**Words used below.** *A page* is a row of the pages table: one public address of the site. *The page list* is all of those rows. *A scan* is one run of "Scan site" or "Scan changed pages"; "Scan this page" is a single-page scan and is not a scan in this sense. *The scan frame* is the off-screen frame on our screen that loads one page at a time. *A scan request* is a request for a page that carries a valid scan token (F2). *The runner* is our small script, printed only in a scan request, that runs axe-core and reports. *A finding* is a row of the findings table: one rule on one page, of kind `issue` (axe-core is sure) or `review` (axe-core could not decide, and a person has to look). *An element* is one HTML element that a finding names. *A fix* is a switch that changes the HTML sent to visitors (F6). *The status header* is the coloured line above the tabs (F7). *The limits sentence* is the fixed line under it (F7).

**F1 The page list.** Code: `Pages` (the rows, the rank, the cap), `Inventory` (the batches). The table `{prefix}perfa11y_pages` holds one row per public address:
- the home page (`object_type` `home`, `is_home` 1; with a static front page, `object_id` is that page and the page gets no second row; otherwise `object_id` is 0);
- every published post of a viewable post type (one for which `is_post_type_viewable()` is true: a built-in type that is public, such as posts and pages, or any other type that is publicly queryable), attachments excluded, posts with a password excluded (`object_type` `post`; the page set as the posts page is an ordinary row). The filter `perfa11y_post_types` changes the list of post types.

A URL for which the filter `perfa11y_skip_url` returns true gets no row. `modified` is the post's `post_modified_gmt`; for the home row it is the newest `post_modified_gmt` among published posts of type `post` when the home page shows posts (`1970-01-01 00:00:00` when there is none, so such a home row never counts as changed), and the front page's own otherwise. The filter applies to the home address too: when it returns true for it, no home row is written, and `public_total` still counts it. **The rank**, used for the cap, the scan order and the Pages tab's default order: `is_home` first, then `modified`, newest first; ties break on `object_id`, highest first. The cap keeps the first 2,000 rows by the rank (filter `perfa11y_max_pages`).

Nothing keeps the rows current between scans: no hook runs when a post is saved. The inventory runs at the start of every scan, as that scan's first phase, driven by the browser one batch per `POST /scan/step`:
1. The first batch writes the home row and stores `public_total`: 1 plus the number of posts that qualify. The posts query leaves out the static front page (it is the home row), and the count is taken before `perfa11y_skip_url` is applied.
2. Each batch reads up to 500 qualifying posts in rank order, starting after the `inventory_done` posts already read (a field of the scan's state, F3), and adds what it read to `inventory_done`. A batch also ends when it has run for 20 seconds, checked after each post; the next call continues from `inventory_done`. The last batch is the one after which `inventory_done` reaches the smaller of the cap minus one and the number of qualifying posts, so no empty batch follows; with the default cap and no batch cut short by time, that is four batches at most. A post that `perfa11y_skip_url` leaves out still uses up one of the cap's places. For each it works out the permalink, applies `perfa11y_skip_url`, and inserts a row (`scan_status` `new`) or updates the existing row with the same `url_hash` (`modified`, the object fields, and `seen` set to this scan's id).
3. The last batch also deletes every row whose `seen` is not this scan's id, with its findings, and sets `queued` to 1 on the rows this scan will visit: every row for "Scan site"; for "Scan changed pages", the rows whose `scan_status` is not `ok`, or whose `modified` is later than `scanned`.

A post whose address changed therefore gets a new row at the next scan and its old row is dropped. Out of scope: term, date, author and search archives, paginated addresses, feeds, attachments' own pages.
- [ ] Given a site whose home page shows posts, with 3 published posts, 2 published pages, 1 draft, 1 private page and 1 password-protected post, when the inventory of a "Scan site" finishes, then the table has exactly 6 rows (the home page, 3 posts, 2 pages), all `queued`.
- [ ] Given exactly 25 published posts and no other public content, and `perfa11y_max_pages` filtered to 20, when the inventory finishes, then 20 rows exist (the home row and the 19 most recently modified posts), and once the scan has finished or been cancelled the status header is amber: "20 of 26 pages are in the list", with the fix (raise the cap with the `perfa11y_max_pages` filter).
- [ ] Given a static front page, then exactly one row has that page's address, with `object_type` `home`.
- [ ] Given a finished scan of the 6 pages above in which every page ended `ok`, when one post is updated and "Scan changed pages" runs its inventory, then exactly 2 rows are `queued`: that post and the home page.
- [ ] Given a scanned post that is then moved to the trash, when the next inventory finishes, then its row and its findings are gone.
- [ ] Given 1,200 published posts and no other public content, and no batch reaching its 20 seconds, then the inventory takes exactly 3 calls of `POST /scan/step` (500, 500 and 200 posts), and no call handles more than 500 posts.
- [ ] Given 3 published posts and a clock under which every batch reaches its 20 seconds after one post, then the inventory takes exactly 3 calls, `inventory_done` reads 1, 2 and 3 after them, and the table ends with the same 4 rows as without the limit.
- [ ] Given 25 published posts, a cap of 20, and `perfa11y_skip_url` leaving out the 2 most recently modified posts, then 18 rows exist (the home row and 17 posts) and the header reads "18 of 26 pages are in the list".
- [ ] Given no scan has ever run, when a post is published, then our tables are unchanged and the save made 0 queries of ours.

**F2 The scan request and the runner.** Code: `Scan\Token`, `Scan\Request`, `assets/runner.js`, the bundled `assets/vendor/axe/axe.min.js` (axe-core, MPL 2.0, served from the site itself, unmodified, with its licence file beside it). A token is `<page id>.<expiry>.<signature>`: the expiry is a Unix time 300 seconds after issue, and the signature is `hash_hmac( 'sha256', '<blog id>|<page id>|<expiry>', wp_salt( 'nonce' ) )`, with the current site's id (`get_current_blog_id()`), so a token made on one site of a network is invalid on every other. Tokens are issued only by `POST /scan/step` and `POST /scan/page`, in the page's address as the query argument `perfa11y_scan`.

On every front-end request the plugin looks for that query argument. Without it, nothing of ours runs (no query, no output) apart from a fix that is switched on (F6). With it, `Scan\Request` works in this order:
1. It checks the signature (with `hash_equals`) and the expiry. If either fails, it stops: the page is served exactly as without the plugin.
2. It makes the request a logged-out one: a `determine_current_user` filter at priority 9999 returns `false`.
3. It sends `nocache_headers()` and `X-Robots-Tag: noindex`, and defines `DONOTCACHEPAGE` if nothing has.
4. At `wp_footer`, priority 9999, it prints the first matching line of this table, as script tags written directly (not enqueued):

| # | Condition | Printed | The frame reports |
| --- | --- | --- | --- |
| 1 | the response status is not 200 | a one-line script | outcome `http`, with the status code |
| 2 | the request's path and query string differ from the row's `url` taken the same way (on both sides: the `perfa11y_scan` argument removed, one trailing slash ignored on the path, the rest of the query string compared as it is; the host is not compared, since the token is already tied to the site) | a one-line script | outcome `redirect`, with the address that answered, without its `perfa11y_scan` argument |
| 3 | otherwise | `axe.min.js`, then `runner.js`, whose settings (the token, the page's id and the admin's origin) are `data-` attributes on its own tag | outcome `ok` with the findings, or `failed` with the error message if axe-core throws or is not there |

Line 1 reads the status through the filter `perfa11y_scan_response_status` (default `http_response_code()`), which exists only so a PHPUnit test can stand in for the web server's status line.

Line 2 costs one query of ours (the row, by id). Because the rest of the query string is compared, it also holds on a site with plain permalinks, where every address is `/?p=<id>`: a token for one page used on another page's address reaches line 2 and never line 3. A redirect that drops the query string, a page that never reaches `wp_footer`, or a stored copy served by a page cache prints nothing, and the frame ends as `timeout` (F3).

The runner waits for the window's `load` event, then calls `axe.run( document, options )` once with: `runOnly` set to the tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa` and `best-practice`; `rules: { 'target-size': { enabled: true } }` (axe-core leaves its WCAG 2.2 rule off by default); `resultTypes: [ 'violations', 'incomplete' ]`; `iframes: false`, so frames inside the page (embedded video, maps) are not entered. It turns each `violations` entry into a finding of kind `issue` and each `incomplete` entry into one of kind `review`, with: the rule id; the impact as a number (`minor` 1, `moderate` 2, `serious` 3, `critical` 4, none 0); `elements`, the number of nodes; and up to 5 samples, the first nodes in the order axe-core returns them, each with `target` (the selector, parts joined by a space), `html` and `summary` (axe-core's `failureSummary`), cut by the runner to 255, 300 and 300 characters. It sends one message to the parent window with `postMessage`, addressed to the admin's origin only: the token, the outcome, axe-core's version and the findings. The runner stores nothing in the browser and makes no request.

Out of scope: running axe-core anywhere but in a scan request; a second pass at another width; waiting for content that appears after `load`.
- [ ] Given a front-end request without the query argument, then the response is byte for byte the one served with the plugin inactive, and the request made 0 queries of ours.
- [ ] Given a token whose signature is wrong, or whose expiry has passed, then the response contains no script of ours and the logged-in user (if any) stays logged in for that request.
- [ ] Given an administrator's browser and a valid token for the lab page `lab-clean`, then the response has no admin bar, carries `X-Robots-Tag: noindex` and no-cache headers, and contains exactly two script tags of ours, `axe.min.js` before `runner.js`.
- [ ] Given plain permalinks and a valid token for the post at `/?p=5`, when it is used on `/?p=7`, then the response contains no `axe.min.js` and no `runner.js`, only the one-line `redirect` script, and the frame reports `redirect` with the address `/?p=7` on the site's home URL.
- [ ] Given a valid token for a private page's row (left over from when it was public) used on that page's address, then the response is what a logged-out visitor gets (404), and the frame reports `http` with 404.
- [ ] Given `lab-six`, then the runner's message has `issue` findings for exactly these rules and element counts: `image-alt` 2, `label` 1, `link-name` 1, `button-name` 1, `color-contrast` 1, `html-has-lang` 1 (the lab page is built so that no other rule fires, and the test asserts the whole set).
- [ ] Given `lab-many` (300 images without alt text), then the `image-alt` finding has `elements` 300 and exactly 5 samples.
- [ ] Given a scan of the whole lab, then every request the browser made went to the site's own host, and the outbound-request logger recorded no request made by the server.

**F3 Running a scan and storing results.** Code: `Scan\State` (the scan's state, the lock), `Scan\Results` (checking and storing one page's outcome), `Findings` (the rows), `assets/admin-scan.js` (the loop in the browser). A scan has no background job: the owner's browser drives it, one REST call at a time, and it runs only while a tab of our screen is open. The state lives in the option `perfa11y_state`: the scan's `id` (a counter), `scope` (`all` or `changed`), `phase` (`inventory`, `scanning`, `finished`, `cancelled`), `holder` (the user who started or resumed it), `heartbeat` (the time of the holder's last call), `started`, `finished`, `inventory_done` (posts the inventory has read, F1), `total`, `done`, the count per outcome, `dropped`, `public_total` and axe-core's version; and `last`, the `started`, `finished` and `phase` of the last scan that ended (finished or cancelled), which a new scan leaves in place until it ends itself.

The loop, after "Scan site" or "Scan changed pages" (`POST /scan`):
1. `POST /scan/step`. In phase `inventory` it runs one batch (F1) and answers with the progress. When the inventory ends it sets `total` to the number of queued rows and the phase to `scanning`; if `total` is 0 it finishes at once, and the screen says "Nothing has changed since the last scan."
2. In phase `scanning`, the step answers with the first `queued` row by the rank: its id and its address with a fresh token. With no queued row left it sets the phase to `finished`, writes one summary entry to the event log (pages per outcome, findings dropped), and answers with the summary.
3. The browser creates the scan frame (1,280 by 800 CSS pixels, placed off-screen, not hidden with `display: none`), points it at that address and starts a 45-second timer (filter `perfa11y_frame_timeout`, in milliseconds, held to 1,000 to 90,000 so that one waiting frame never lets the 120-second heartbeat run out).
4. When a message arrives from the frame's own window, from the home URL's origin, carrying the token just issued, the browser sends it on with `POST /scan/result`. If the timer ends first it sends outcome `timeout`. Either way it removes the frame and goes back to step 1. One frame exists at a time.

`POST /scan/result` checks the token again (it must be valid and name this page), then stores the outcome. The page's `scan_status` is the first matching line:

| # | `scan_status` | Shown as | When | `scan_detail` | Fix shown |
| --- | --- | --- | --- | --- | --- |
| 1 | `timeout` | No answer | the frame sent nothing within the time limit | — | "No answer from this page within 45 seconds. Common causes: a caching or speed plugin served a stored copy or held back scripts (exclude addresses that contain `perfa11y_scan`); the site forbids showing its pages in a frame (`X-Frame-Options: DENY` or a `frame-ancestors` rule); the theme doesn't call `wp_footer()`." |
| 2 | `http` | Error page | outcome `http` | the status code | "Open the page in a private window to see what visitors get." |
| 3 | `redirect` | Redirects | outcome `redirect` | the address that answered, without its `perfa11y_scan` argument, cut to 255 characters | "This address sends visitors elsewhere, so there is nothing to scan here." |
| 4 | `failed` | Scanner error | outcome `failed` | the error message, cut to 255 characters | "Scan this page again. If it fails again, copy the diagnostics and ask for help." |
| 5 | `ok` | Scanned | outcome `ok` | — | — |

What `POST /scan/result` accepts. "Refused" means 400 `perfa11y_bad_result` with nothing stored; everything else is put right and stored.

| Field | Rule |
| --- | --- |
| `outcome` | one of `ok`, `timeout`, `http`, `redirect`, `failed`; anything else, or a missing or wrongly typed field anywhere in the body, is refused |
| `status` (with `http`), `target` (with `redirect`), `message` (with `failed`), `axe` (with `ok`) | required with that outcome, else refused; `status` is an integer from 100 to 599, else refused; the three strings are cut to 255, 255 and 20 characters |
| `findings` | required with `ok` (an empty list is fine); ignored with any other outcome |
| a finding's `rule` and `kind` | a `rule` that is not in `Rules` drops that finding (counted in `dropped`); a `kind` other than `issue` or `review` is refused; the same rule and kind twice is refused |
| a finding's `impact` and `elements` | integers; `impact` below 0 or `elements` below 1 is refused; `impact` above 4 is stored as 4 and `elements` above 65,535 as 65,535 |
| a finding's `samples` | a list; only the first 5 are kept; each sample's `target`, `html` and `summary` are strings, cut to 255, 300 and 300 characters, a missing one stored as empty |

A page never scanned is `new`, shown as "Not scanned". Every outcome sets `scanned` to now, clears `queued`, adds 1 to the scan's `done` if the row was queued, and replaces the page's earlier findings: for `ok`, with the new ones; for any other outcome, with none. A finding whose rule is not in `Rules` is dropped and counted in the state's `dropped`. A finding arrives ignored when the same rule and kind is ignored among the findings this result replaces, or the rule is ignored everywhere (F4). An ignore on one page is therefore lost when the page ends with another outcome, or when a scan no longer finds that rule there. A page has at most one finding per rule and kind, so at most twice the number of rules in `Rules`. The server cuts text again and never refuses it for length, and a number above its range is stored as the range's top value (the field table above). The page's counters (`issues`, `reviews`, `elements`, `worst`) are then recounted from its findings that are not ignored. After each result the action `perfa11y_page_scanned` fires.

**One scan at a time.** `POST /scan` while a scan is in phase `inventory` or `scanning` answers 409 (`perfa11y_busy`), whoever holds it. The holder's own tabs continue the scan without asking: any tab of our screen that loads while the holder's scan is unfinished goes on calling `POST /scan/step`. Another administrator who opens our screen meanwhile sees Scan site and Scan changed pages disabled, Cancel enabled, and the running line of the status header (F7). A scan whose heartbeat is older than 120 seconds is *stopped*. The holder's own tab continues a stopped scan by itself, as above; any other administrator can press Resume (`POST /scan/resume`), which makes them the holder. Cancel (`POST /scan/cancel`) is open to every administrator at any time, is never disabled, and sets the phase to `cancelled` and `finished` to now, and clears every `queued` flag; pages already scanned keep their results. Closing the tab simply stops the calls; nothing is lost.

**When a call fails.** If a REST call gets no answer or a 5xx, the browser tries the same call again after 5 seconds, three times at most, then stops and shows "The scan lost contact with the site: <error>." with a Resume button. On 401, or a 403 whose error code is not one of ours, it stops and shows "Your session has ended. Reload this page to continue the scan." A refusal with one of our own codes never leaves a page queued for ever:
- `POST /scan/result` answers 400 `perfa11y_bad_result` or 413 `perfa11y_too_large`: the browser sends outcome `failed` for that page, with the error code as its message, and goes on.
- `POST /scan/result` answers 404 `perfa11y_no_page`: the row is gone, and the browser goes on.
- `POST /scan/result` answers 403 `perfa11y_bad_token` (a token that expired while the computer slept): the browser goes back to step 1, which hands the page out again with a fresh token. If the result for the same page is refused with 403 a second time, or a `failed` outcome sent under the first line is itself refused, the browser stops and shows "The scan could not store a result for <address>." with a Resume button.
- `POST /scan/step` answers 409 (the scan was cancelled or taken over elsewhere): the browser stops the loop and reloads the screen.

A Resume button calls `POST /scan/resume` and starts the loop again.

"Scan this page" (`POST /scan/page`, then the same frame and `POST /scan/result`) works on one row, runs no inventory, changes nothing in the scan's state, and is refused with 409 while a scan is in phase `inventory` or `scanning`.

- [ ] Given the 6 pages of F1, each answering as an ordinary page, when "Scan site" finishes, then exactly 6 frames were created, never two at once; every row has `scanned` set and `queued` 0; the state is `finished` with `total` 6 and `done` 6; and the event log has exactly one new entry.
- [ ] Given each line of the status table from the lab (`lab-nofooter`, `lab-500`, `lab-redirect`, `lab-throw`, `lab-clean`), then the row carries exactly that `scan_status` and `scan_detail`, and a page that had findings before and now ends as `timeout` has none.
- [ ] Given `lab-review`, then the page has one finding of kind `review` and its `issues` counter is 0.
- [ ] Given a scan in phase `scanning` held by administrator A with a heartbeat 30 seconds old, when administrator B calls `POST /scan`, `POST /scan/step` or `POST /scan/resume`, then each answers 409 `perfa11y_busy`; with a heartbeat 121 seconds old, B's `POST /scan/resume` answers 200 and B's next step hands out the next queued page.
- [ ] Given a scan with 4 of 6 pages done, when Cancel is pressed, then the phase is `cancelled`, no row is `queued`, the 4 scanned pages keep their findings, and a further `POST /scan/step` answers 409 `perfa11y_no_scan`.
- [ ] Given the holder reloads our screen in the middle of a scan, then the scan goes on without a click, the page that was in the frame is handed out again, and `done` ends equal to `total`.
- [ ] Given a result whose token names another page, or has expired, then the answer is 403 `perfa11y_bad_token` and nothing is stored; given a body over 1 MB, 413 `perfa11y_too_large`.
- [ ] Given `POST /scan/result` refuses a page's result with 400, then the browser reports that page as `failed` with detail `perfa11y_bad_result`, the row is no longer `queued`, and the scan reaches `finished` with `done` equal to `total`.
- [ ] Given a finding with `elements` 70,000, then it is stored with `elements` 65,535 and the answer is 200.
- [ ] Given a result with a rule id that is not in `Rules`, then that finding is not stored, the others are, and the scan's summary entry says 1 finding was dropped.

**F4 Reading the results: issues, pages, ignoring.** Code: `Rules`, `Findings`, the Issues and Pages tabs and the page view of `Admin\Screen`. *(v0.3.)* **Show on page:** `Admin\PageView` shows a "Show on page" button after "Scanned at … pixels wide." for an `ok` row with at least one finding that is not ignored and has samples (disabled with "A scan is running" while a scan runs; each sample's `div.perfa11y-sample` carries `data-perfa11y-target`). `assets/admin-show.js` calls `POST /scan/page` (`id`, the row's `scan_width`), opens the address in a visible frame (width × 800; 390 × 844 for a phone) in a panel with Close, and on the frame's `load` outlines each non-ignored sample's matches (`3px solid #d63638`, offset 2px, inline, in the admin's copy only), scrolls to the first, and says "Outlined n of m samples." with the selectors not found as text. It never calls `POST /scan/result`, so nothing is stored; a 409 shows "A scan is running", a 404 "This page is no longer in the list.", and a frame it cannot read (other origin) closes with "This page could not be shown here. Use Open page instead."

`Rules` knows every rule the bundled axe-core can report under F2's tags. The file `data/rules.json`, written by the build script `bin/build-rules` from the bundled `axe.min.js` and committed, holds for each rule its id, axe-core's one-line `help`, its `helpUrl`, and the WCAG success criteria read from its tags (`wcag111` is 1.1.1, `wcag143` is 1.4.3, `wcag258` is 2.5.8; a rule with no such tag is shown as "Best practice"). On top of that, `Rules` carries our own title, cause and fix for the rules of **the written list**: `image-alt`, `link-name`, `button-name`, `label`, `select-name`, `input-image-alt`, `color-contrast`, `link-in-text-block`, `html-has-lang`, `document-title`, `heading-order`, `empty-heading`, `page-has-heading-one`, `bypass`, `skip-link`, `region`, `landmark-one-main`, `list`, `listitem`, `duplicate-id-aria`, `frame-title`, `meta-viewport`, `target-size`, `aria-hidden-focus`, `image-redundant-alt`, `tabindex`. Any other rule is shown with axe-core's `help` as its title, no cause or fix of ours, and a link to its `helpUrl` labelled "axe-core's explanation" (a link the owner may click, opened in a new tab with `rel="noopener noreferrer"`; the plugin itself requests nothing). Each rule of the written list also gets a "Learn more" link from the single map `Rules::GUIDES`; a rule with no guide shows no link, and a test asserts every address in the map is on `performantweb.com`. The map ships empty in v0.1, so no rule shows the link until a guide's address is added to it. The final cause and fix copy is written with the Rules issue; the test asserts that every rule of the written list has a non-empty title, cause and fix. Short forms for the six most common failures:

| Rule | Impact (axe-core) | WCAG | Cause and fix shown (short form) |
| --- | --- | --- | --- |
| `color-contrast` | serious | 1.4.3 | Text is too pale against its background. Change the colour in the block's or the theme's settings until the ratio is at least 4.5 to 1 (3 to 1 for large text) |
| `image-alt` | critical | 1.1.1 | An image has no alt attribute, so a screen reader reads its file name or nothing. Add alt text in the image block, or in the media library and switch on the fix (F5, F6) |
| `label` | critical | 4.1.2 | A form field has no label, so nobody using a screen reader knows what to type. Add a label in the form plugin's field settings; a placeholder is not a label |
| `link-name` | serious | 2.4.4, 4.1.2 | A link has no text, often an icon or an image without alt text. Give the image alt text, or add text to the link |
| `button-name` | critical | 4.1.2 | A button has no text, often an icon. Add text or an `aria-label` in the block's or the theme's settings |
| `html-has-lang` | serious | 3.1.1 | The page doesn't say what language it is in. The theme's `header.php` lacks `language_attributes()`: update or change the theme |

- **Issues tab.** One line per rule that has at least one finding of kind `issue` that is not ignored: title, impact (the highest among its findings), WCAG criterion, the number of pages and of elements, the cause, the fix, and the links. Order: impact, highest first; then pages, most first; then rule id. "View pages" opens the Pages tab filtered to that rule. Below it, the section "Needs a person to check" lists the `review` findings the same way, and a link "Ignored (n)" lists ignored findings of both kinds. "Ignore everywhere" on a line adds the rule to the option `perfa11y_ignored_rules` and marks all its findings ignored; "Stop ignoring" on that rule removes it from the option and un-ignores all its findings, including any that were ignored one page at a time.
- **Pages tab.** The page list, 50 rows a page: address and title (titles read from the posts shown, within the query budget), status (the F3 label and, for a row whose `modified` is later than `scanned`, "Changed since scan", as of the last inventory), Issues, To check, Scanned. Filters: status, rule, post type; search matches part of the address. Order: the rank by default; sortable by Issues and by Scanned. Row actions: View findings, Scan this page, Open page.
- **Page view** (View findings): the page's findings that are not ignored, issues first, highest impact first: title, impact, WCAG, the number of elements, the samples (selector and HTML snippet, shown as text), the cause, the fix, the links, and "Ignore on this page". Ignored findings follow in a closed section with "Stop ignoring"; a finding whose rule is ignored everywhere reads "Ignored everywhere" there and has no button (the rule is un-ignored on the Issues tab). For a row that is not `ok`: the F3 label, detail and fix instead.

Ignoring a finding sets its `ignored` flag; it then counts nowhere (the page's counters, the Issues tab, the status header, `list` without `--ignored`), and the counters of the pages concerned are recounted in the same request. Each ignore and un-ignore writes an event-log entry with the user's id, the rule and, for one page, the page's id.

Empty states. Before any scan the grey status header carries the explanation and the one Scan site button sits in the Buttons row (F7); the Issues and Pages tabs then show only "No results yet." Issues tab after a scan with no `issue` finding: "The automated checks found no issues on the <n> pages scanned. They cannot find every problem: also try the site with a keyboard alone, and read your alt text and link text for sense." Page view of an `ok` page with no finding: "The automated checks found nothing on this page."

Notes. Ignoring stays one press and asks for no note. In the page view's Ignored section each ignored finding shows, when it has one, "Note: <note> — <display name>, <date>" ("a deleted user" when the author is gone) and an "Add note" or "Edit note" button; a finding whose rule is ignored everywhere shows the rule's note and no button. The Issues tab's Ignored view shows the same line and button for each rule ignored everywhere. The button is replaced by a field "Note" (200 characters), "Save note" and "Cancel" (Escape cancels); saving calls `POST /ignore-note` and reloads; an empty note removes it; an error shows in the notice area and the field keeps its text. The notes are read once per render (`Admin\NoteLine`).

Out of scope: notes in WP-CLI and Copy diagnostics; highlighting the element on a page a visitor gets; results in the editor; a posts-list column.
- [ ] Given a scan of the lab, then the Issues tab shows `image-alt` with 2 pages (`lab-six`, `lab-many`) and 302 elements, above `color-contrast` (impact serious, 1 page, 1 element), and each written-list rule shown has a non-empty cause and fix.
- [ ] Given `lab-six` has 6 issues, when the `label` finding is ignored on that page, then the page's Issues counter is 5, the Issues tab no longer lists `label`, and after "Scan this page" the finding is still ignored and the counter still 5.
- [ ] Given `image-alt` is ignored everywhere, then no page counts it; when a later scan finds `image-alt` on a new page, that finding is stored ignored; when "Stop ignoring" is pressed, all of them count again.
- [ ] Given a rule outside the written list, then its line shows axe-core's `help` text and the "axe-core's explanation" link, and no empty cause or fix.
- [ ] Given a sample whose HTML is `<img src=x onerror=alert(1)>`, then the page view shows it as text and no script runs.
- [ ] Given the Pages tab filtered to status `timeout`, then exactly the `timeout` rows are listed, each with the F3 fix on its page view.

**F5 Alt text list.** Code: `AltText\Query` (the list and its counts), `AltText\Editor` (save, undo, decorative), the Alt text tab of `Admin\Screen`. The list is the media library's image attachments (`post_mime_type` beginning `image/`) whose alt text field (the post meta `_wp_attachment_image_alt`) is missing or empty after trimming, and that are not marked decorative (the post meta `_perfa11y_decorative`). Newest upload first, 50 a page, with two views: "Missing (n)" and "Decorative (m)". Each row: the thumbnail, the file name, "Uploaded to" (the parent post's title, linked, or a dash), a text field, Save, and "Decorative".

- **Save** (`POST /alt`) needs the screen's capability and `edit_post` for that attachment. The text is passed through `sanitize_text_field`; empty text is refused (400 `perfa11y_empty_alt`), as is text over 500 characters (400 `perfa11y_alt_too_long`). The row then reads "Saved." with **Undo** (`DELETE /alt/<id>`), which empties the field again; Undo is offered until the tab is reloaded.
- **Decorative** (`POST /alt/decorative`, one image or the ticked rows, 50 at most per call) needs `edit_post` for each image; an id the user may not edit, like one that is not an image, is skipped and named in the answer. It sets `_perfa11y_decorative` to 1: the image leaves the list and the fix of F6 never fills it. It changes nothing a visitor gets. "Not decorative" in the Decorative view removes the mark.

The tab says, above the list: "Alt text saved here is used wherever WordPress prints the image from the media library. An image already placed in a post keeps the alt text typed in that post; the fix on the Fixes tab can fill it in when it is empty." Empty state: "Every image in the media library has alt text or is marked decorative."

Out of scope: suggesting or generating alt text; editing the alt text typed inside a post; images that are not in the media library; a bulk save.
- [ ] Given 3 image attachments without alt text, 1 with alt text and 1 PDF, then the Missing view lists exactly the 3 and reads "Missing (3)".
- [ ] Given "Red kettle on a stove" is saved for one of them, then `_wp_attachment_image_alt` holds exactly that text and the count is 2; when Undo is pressed, the meta is empty and the count is 3.
- [ ] Given empty text, or 501 characters, then the answer is 400 with the code above and the meta is unchanged.
- [ ] Given a user with our capability but without `edit_post` for the attachment, then Save answers 403 `perfa11y_cannot_edit`.
- [ ] Given 2 ticked rows and "Decorative", then both carry `_perfa11y_decorative`, the Missing count drops by 2, and their `_wp_attachment_image_alt` is unchanged.
- [ ] Given 51 ids in one decorative call, then the answer is 400 `perfa11y_too_many` and nothing is marked.

**F6 Fix: alt text from the media library.** Code: `Fixes\Registry` (which fixes exist, which are on, their hooks), `Fixes\AltFromLibrary` (the filter and the preview), the Fixes tab of `Admin\Screen`. v0.1 has one fix, slug `alt-from-library`, off by default. The enabled slugs are the autoloaded option `perfa11y_fixes`, written as an empty list on activation and whenever a site's tables are created. On the front end `Fixes\Registry` reads it from the options WordPress has already loaded (`wp_load_alloptions()`), never with a lookup that could miss, so deciding whether to hook costs no query even on a site of a network where the option does not exist yet; a missing option means no fix is on. With no fix on, nothing is hooked on the front end.

WordPress copies an image's alt text into a post when the image is inserted, and not again when the alt text is written later in the media library. An image inserted before its alt text was written stays without one. While the fix is on, `Fixes\AltFromLibrary` filters `wp_content_img_tag` (the filter WordPress core runs for each image in content it processes) and sets the `alt` attribute when **all** of these hold:
1. core passed an attachment id above 0 (the tag carries the class `wp-image-<id>`);
2. the tag has no `alt` attribute, or an empty one after trimming;
3. the tag has neither `role="presentation"`, `role="none"` nor `aria-hidden="true"`;
4. the attachment is not marked decorative (F5);
5. the attachment's alt text in the media library is not empty after trimming.

The tag is read and written with `WP_HTML_Tag_Processor`, which escapes the value. Nothing else in the tag changes, nothing is added to the page, and nothing is written to the database. Images that core's content filter does not see (hard-coded in a theme, printed by a builder that bypasses the filter, or without the `wp-image-<id>` class) are not touched; the scan still reports them.

**Preview, then switch.** The Fixes tab describes the fix and has one button, Preview (`GET /fixes/alt-from-library/preview`). The preview reads the stored content of the 100 most recently modified published posts of F1's post types, applies the five conditions to each image tag (taking the id from the tag's `wp-image-<id>` class), and shows: how many posts were read, how many images would change, and the first 50 changes (the post's title, the thumbnail, and the alt text that would be added). The control that switches the fix on is inside the preview panel, so it cannot be pressed before a preview has been shown. Switching on or off (`POST /fixes`) writes an event-log entry with the user's id. While the fix is on, the tab says so with a "Switch off" button and the line "If the site uses a page cache, clear it to see the change." The plugin does not clear other plugins' caches (STANDARDS N9). Preview with nothing to change: "None of the 100 most recently changed posts has an image this fix would change."

Out of scope: any other fix; filling alt text the author typed; changing stored post content.
- [ ] Given the fix is off (the default) and a published post containing `<img class="wp-image-7" alt="">`, where attachment 7 has the alt text "Red kettle", then the post's front-end HTML has `alt=""` and the request made 0 queries of ours.
- [ ] Given the same post and the fix on, then the front-end HTML has `alt="Red kettle"` on that image, and `post_content` in the database is byte for byte what it was.
- [ ] Given the fix on, then an image whose tag has `alt="Typed in the post"`, an image without a `wp-image-<id>` class, an image with `role="presentation"`, and an image whose attachment is marked decorative are each sent unchanged.
- [ ] Given a library alt text of `5" <b>pipe</b>`, then the attribute is sent escaped and the page's HTML stays well formed.
- [ ] Given 3 published posts, of which 2 hold one image each that meets the five conditions, then the preview reads "3 posts read, 2 images would change" and lists those 2.
- [ ] Given the Fixes tab before any preview, then no control on it switches the fix on.
- [ ] Given the fix is switched off, then the next request for the post has `alt=""` again.

**F7 Screen, WP-CLI, status.** Code: `Admin\Screen` (CORE C3), `Rest`, `Status`, `Cli`. Tools → Accessibility Checker, one screen, rendered by the server:
- **Status header** (`Status`), above the tabs: the first matching line, top to bottom.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the network option `perfa11y_cleaned` is set (multisite, after `cleanup --network`) | "The plugin's data was removed by cleanup. Deactivate and activate it to start again." The tabs and buttons are not shown | the plugin is activated again |
| red | a table could not be created | "The plugin's tables could not be created: <database error>" | creation succeeds (tried again on each visit to the screen) |
| amber | a scan is stopped (phase `inventory` or `scanning`, heartbeat older than 120 seconds) | "The scan stopped at <done> of <total> pages." with Resume and Cancel. The holder rarely sees it: their tab continues the scan as it loads | a step arrives, or Cancel |
| grey | a scan is running (phase `inventory` or `scanning`, heartbeat 120 seconds old or less) | "A scan started by <user> is running: <done> of <total> pages." | the scan ends |
| amber | at least one row has `scanned` at or after `last.started`, and every such row is `timeout` | "The scanner got no answer from any page." with the `timeout` fix of F3 | a page gives any other outcome (a single-page scan counts), or a new scan starts |
| amber | `public_total` is above the cap | "<rows> of <public_total> pages are in the list" + fix, where <rows> is the number of rows in the page list | the total is within the cap at the next inventory |
| green | a scan has ended (`last` is set) | "Last scan <date>, at <width> pixels wide: <scanned> pages scanned, <issues> issues on <pages> pages, <reviews> to check by hand, <unscanned> pages could not be scanned." | — |
| grey | otherwise | "Nothing scanned yet. Scan site opens each public page in this browser and checks it with axe-core. It contacts only this site. Keep this tab open while it runs." | — |

In the green line, `<scanned>` counts `ok` rows; `<issues>` and `<reviews>` are the sums of the rows' counters; `<pages>` counts rows with at least one issue; `<unscanned>` counts rows that are `timeout`, `http`, `redirect` or `failed`, and that part is left out when it is 0; `<date>` is `last.finished`. The server works the table out on every load. While a scan is in phase `inventory` or `scanning`, only the first four lines can show (the cleaned line, the table line, stopped, running); the lines below them are judged when no scan is running, on the last scan that ended. The script on the page changes the progress figures in place and redraws the header only when the scan ends.
- **The limits sentence**, under the header on every tab, always: "Automated checks find only some accessibility problems. A scan with no issues does not mean the site meets WCAG or any law."
- **Buttons:** Scan site, and, once a scan has ended (finished or cancelled), Scan changed pages. Before the first scan this row holds the screen's only Scan site button, beside the grey header's sentence; the tabs repeat neither; while a scan runs, its progress ("<done> of <total> pages", from the step answers and `GET /status`) and Cancel.
- **Tabs:** Issues (F4), Pages (F4), Alt text (F5), Fixes (F6).
- **Foot of the screen, every tab:** "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), which is also in Site Health → Info: the bundled axe-core version; the last scan's date, scope and phase; pages per `scan_status`; findings per impact and kind; the ten rules with the most pages (ids and counts); the fixes that are on; rows and `public_total`. Never an address, a selector or a snippet. The log lines C8 includes carry the time, kind and counts only.

WP-CLI. There is no `scan` command: a scan needs a browser, and `wp help performant-a11y` says so.
- `wp performant-a11y status`: the green line's numbers, the scan's phase, and the bundled axe-core version.
- `wp performant-a11y pages [--status=<scan_status>] [--format=table|json|csv]`; columns: `url`, `type` (the post type, or `home`), `scan_status`, `scan_detail`, `issues`, `reviews`, `scanned`.
- `wp performant-a11y list [--rule=<rule id>] [--impact=<minor|moderate|serious|critical>] [--kind=<issue|review>] [--ignored] [--format=table|json|csv]`; one line per finding; columns: `url`, `rule`, `kind`, `impact`, `wcag`, `elements`, `ignored`, `scanned`. Without `--ignored` it lists findings that are not ignored; with it, only the ignored ones.
- `wp performant-a11y cleanup --network` removes the plugin's data from every site of a network, 100 sites at a time (§14). The flag is required and the command is for multisite only: without the flag, or on a single site, it does nothing and exits 2.
- Exit codes: 0 when the command finished, whatever it found; 1 when the plugin's tables are missing on this site, or `cleanup` failed on a site; 2 for a wrong argument (an unknown rule id, impact, kind, status or format; `cleanup` without `--network` or on a single site).

- [ ] Given a subscriber or a logged-out request, then the screen, every REST route and every action answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given any tab, in any state, then the limits sentence is on it, word for word.
- [ ] Given a scan of the lab, then `wp performant-a11y list --rule=image-alt --format=csv` prints valid CSV with the eight columns and exactly 2 data lines, and exits 0; `--impact=huge` exits 2.
- [ ] Given 2,000 rows and 40,000 findings, then the Issues and Pages tabs render within §10, and the Pages tab paginates at 50.

## 8b. v0.2 flows and acceptance criteria

Everything in this section is **v0.2**. It continues §8: the same words, the same capability (`manage_options`, filter `perfa11y_capability`), the same rules about states, and the v0.1 flows F1 to F7 are unchanged. v0.2 is done when every box below is ticked, on top of v0.1's.

**Build order (v0.2).** Milestone 5: F11 (the scan's width: a column, one choice) and F10 (archive rows). Milestone 6: F8 (the six fixes and their previews). Milestone 7: F9 and F12. Milestone 5 comes first because it changes the table and the scan; the others only add to it. Nothing here waits for a release of v0.1.

**F8 More fixes.** *(v0.2.)* Code: `Fixes\ContentFixes`, `Fixes\Labels`, `Fixes\ReadMore`, `Fixes\Preview`, registered by `Fixes\Registry` (F6), and six more cards on the Fixes tab. Each fix is off by default, has its own slug in the option `perfa11y_fixes`, its own Preview and its own switch, which sits inside that fix's preview panel exactly as in F6: before a preview has been shown, nothing on the tab switches it on. Switching on or off writes an event-log entry with the user's id, as in F6. While one is on the tab says so, with "Switch off" and the page-cache line of F6. Every fix changes attributes of tags that WordPress itself prints or passes through a filter; none adds a script, a style or an element (Must never 1), none writes to the database (Must never 3), and each uses `WP_HTML_Tag_Processor`, never a regular expression over HTML.

| Slug | Hook | It changes a tag when **all** of these hold |
| --- | --- | --- |
| `no-target` | `the_content` | the tag is an `a` with `target="_blank"` (or any `target` other than `_self`); it then removes the `target` attribute and leaves every other attribute, `rel` included, alone |
| `no-redundant-title` | `the_content` | the tag is an `a` or `img` whose `title` equals, after trimming and ignoring case, the link's text or the image's `alt`; it then removes the `title` attribute |
| `no-positive-tabindex` | `the_content` | the tag has a `tabindex` that is a whole number above 0; it then sets `tabindex` to `0` |
| `search-label` | `get_search_form` | the form's markup holds an `input` of type `search` with no `aria-label`, no `aria-labelledby` and no `label` element that names its `id`; it then adds `aria-label` with the text "Search" (translated) |
| `comment-labels` | `comment_form_fields` | for the fields named `comment`, `author`, `email` and `url`: the field's markup holds an `input` or `textarea` with no `aria-label`, no `aria-labelledby` and no `label` element that names its `id`; it then adds `aria-label` with the text "Comment", "Name", "Email" or "Website" (translated). Other fields, and a form without these names, are left alone |
| `read-more-title` | `the_content_more_link` | the filtered markup holds an `a` with no `aria-label`; it then adds `aria-label` with "Continue reading <post title>" (translated; the title is escaped as an attribute value). With no current post, nothing |

Changes are made to the HTML sent, never to the stored content (Must never 3). When a theme or a builder prints its own search form or comment fields without these filters, the fix does not see them, and the scan still reports them.

**Previews.** `GET /fixes/<slug>/preview` is the same shape as F6's, with one count per fix. For the three content fixes it reads the stored content of the 100 most recently modified published posts of F1's post types, applies the conditions to each tag, and shows how many posts were read, how many tags would change, and the first 50 changes (post title, the tag before and after, shown as text). For `search-label` it renders the site's own search form (`get_search_form( [ 'echo' => false ] )`) without and with the fix and shows both, as text. For `comment-labels` it does the same with the fields array the site's comment form builds for the most recently modified published post that accepts comments. For `read-more-title` it applies the fix to the "read more" link of the most recently modified published post that has a `<!--more-->` tag. Empty states: "None of the 100 most recently changed posts has a tag this fix would change." (content fixes); "This site's search form already has a label." / "No post accepts comments, so there is nothing to show." / "No post has a "read more" link." Error state: a preview that cannot render (a theme's fatal error is not caught) is the same 500 that page would give, shown by the tab's REST error line. Permission: the capability of the screen; a request without it answers 403.

Out of scope: any fix that adds an element, a style or a script; fixes that need the whole page's HTML; changing stored content; fixes for tags the filters above do not see.
- [ ] Given each of the six fixes off (the default), then a fixture page with a tag each fix would change is sent byte for byte as without the plugin, and the request made 0 queries of ours.
- [ ] Given `no-target` on and a content link `<a href="/x" target="_blank" rel="noopener">x</a>`, then the page has `<a href="/x" rel="noopener">x</a>` and `post_content` is unchanged.
- [ ] Given `no-redundant-title` on, then `<a title="About us">About us</a>` loses its `title`, `<a title="Opens the PDF">About us</a>` keeps it, and `<img alt="Kettle" title="kettle">` loses its `title`.
- [ ] Given `no-positive-tabindex` on, then `tabindex="3"` becomes `tabindex="0"`, and `tabindex="0"`, `tabindex="-1"` and `tabindex="x"` are sent unchanged.
- [ ] Given `search-label` on, then a core search form without a label gets `aria-label="Search"`, and one whose input has a matching `label` is sent unchanged.
- [ ] Given `comment-labels` on and a theme whose comment fields have no labels, then `comment`, `author`, `email` and `url` each get their `aria-label`, and a field named `cookies` is unchanged.
- [ ] Given `read-more-title` on, a post titled `5" <b>pipe</b>` has a "read more" link whose `aria-label` is escaped and the page's HTML stays well formed.
- [ ] Given 3 posts, of which 2 hold one `target="_blank"` link each, then the `no-target` preview reads "3 posts read, 2 tags would change" and lists those 2.
- [ ] Given the Fixes tab before any preview, then no control on it switches any of the six on.
- [ ] Given a fix is switched off, then the next request returns the original tag.
- [ ] Given a subscriber, then `GET /fixes/no-target/preview` answers 403, and `POST /fixes` with an unknown slug answers 400 `perfa11y_unknown_fix`.

**F9 Results in the editors.** *(v0.2.)* Code: `Editor\Panel`, `Editor\PostReport`, `Rest\EditorRoutes`, `assets/editor.js`, `assets/editor-classic.js`. On the screen that edits a post of one of F1's post types, a user with the screen's capability and `edit_post` for that post sees a panel named "Accessibility Checker": in the block editor, a sidebar panel (`PluginDocumentSettingPanel`); in the classic editor, a box under the content. For any other user nothing is added and nothing is loaded. The panel shows:
1. **The page's last scan**: its F3 label, the date, and the findings that are not ignored (title, impact, the number of elements), highest impact first, with "Open in Accessibility Checker" linking to that page's view (F4). It never shows a score or a grade (Must never 2). The limits sentence of F7 sits under it. If the post's `modified` is later than `scanned`, the line "Changed since scan" shows.
2. **Scan this page**: `POST /scan/page` and the same frame and `POST /scan/result` as F3, run from the editor in a frame 1,280 pixels wide (the width chosen last on our screen, F11). Refused while a scan is running (409): the button says "A scan is running" and is disabled. The editor's own unsaved changes are not scanned: the frame loads the published page, and the panel says so. After a save the panel reloads its data and shows "Changed since scan".
3. **Images without alt text in this post**: up to 50 images from the post's stored content, read with `WP_HTML_Tag_Processor`, that have no `alt` attribute or an empty one after trimming, and no `role="presentation"`, `role="none"` or `aria-hidden="true"`; each with its `src` as text and the post's library attachment (the `wp-image-<id>` class) linked to the Alt text tab when it has one. It reports; nothing blocks a save.

Nothing is hooked when a post is saved, and nothing is scanned automatically: a scan starts only with a press (Must never 6). The panel makes no request until it opens (block editor: when the panel is first opened; classic: when the page loads, one `GET /editor/<id>`).

States. *Empty:* a post that was never scanned: "This page has not been scanned." and the button; no findings: "The automated checks found nothing on this page."; no image without alt: "Every image in this post has alt text." *Not yet public:* a draft, pending, private, password-protected or future post: "Publish this post to scan it." and no button, since a scan reads the public page. *Error:* a failed `GET /editor/<id>`: "The results could not be loaded: <message>" with a retry. *Permission:* above; `GET /editor/<id>` answers 403 `perfa11y_cannot_edit` without `edit_post` for the post.

Out of scope: scanning the unsaved content; scanning on every save; blocks that stop a save; highlighting anything in the editor.
- [ ] Given a post of F1's types and an administrator, then the block editor shows the panel and the classic editor shows the box; given a user without our capability (an author with `edit_post` on the post), neither shows and `editor.js` is not enqueued.
- [ ] Given a scanned `ok` page with 2 issues, then the panel lists those 2 with impact and element counts, and the "Open in Accessibility Checker" link opens the page view.
- [ ] Given the post is updated after its scan, then the panel reads "Changed since scan"; when "Scan this page" finishes, the line is gone and the findings are the new ones.
- [ ] Given a scan is running (F3), then the button is disabled with "A scan is running", and `POST /scan/page` answers 409 as in F3.
- [ ] Given a draft, then the panel reads "Publish this post to scan it." and has no button.
- [ ] Given content with 3 images with no `alt`, one with `alt=""` and `role="presentation"`, and one with `alt="Kettle"`, then the panel lists exactly the 3.
- [ ] Given a save of a post, then the save made 0 queries of ours (§10), and the front end of that post has no script or style of ours.
- [ ] Given a request to `GET /editor/<id>` for a post the user cannot edit, then 403 `perfa11y_cannot_edit`; for an id that is no post, 404 `perfa11y_no_post`.

**F10 More pages in the page list: archives.** *(v0.2.)* Code: `Archives`, with `Inventory` (F1) calling it as its third phase. v0.1's rows are unchanged. Two more kinds of address join the page list:
- **Term archives** (`object_type` `term`): for every taxonomy for which `is_taxonomy_viewable()` is true (filter `perfa11y_taxonomies`), the first page of the archive of each term that has at least one published post of one of F1's post types. `object_subtype` is the taxonomy, `object_id` the term id, the address is `get_term_link()`.
- **Post type archives** (`object_type` `archive`): for every post type of F1's list for which `has_archive` is set, the first page of its archive (`get_post_type_archive_link()`). `object_subtype` is the post type, `object_id` 0.
- **Author archives** (`object_type` `author`; component `AuthorArchives`, called by `Archives` after the post type archives): only when `post` is in F1's post types and the filter `perfa11y_author_archives` (bool, default `true`) allows it, every user with at least one published post of type `post` without a password. `object_subtype` is empty, `object_id` the user id, the address is `get_author_posts_url()`, `modified` the newest `post_modified_gmt` of those posts. One query per batch reads the authors and their dates; user objects are primed with `cache_users()`. An author archive that redirects (an SEO plugin turned it off) ends `redirect` like any page. The Pages tab's type filter has "Author archive", the title is the display name (the page view says "Author archive: <name>"), and `wp performant-a11y pages` gives `type` `author`. Date archives and search results stay out.

Where they go. Archives come after the posts: the cap (`perfa11y_max_pages`) keeps the home row and the posts first, as in F1, and archives fill what is left, so an archive never pushes a post out of the list. Among archives the rank is the same as F1's (`modified`, newest first, then `object_id`, highest first), where `modified` is the newest `post_modified_gmt` among the term's or post type's published posts (`1970-01-01 00:00:00` when none). The dates of a batch are read with one query. `perfa11y_skip_url` applies to each address. An address of a term archive that has no `get_term_link()` (an error object) is skipped. The status header's cap line counts them: `public_total` includes every archive that qualifies, taken before `perfa11y_skip_url`.

The inventory. After the last batch of posts (F1 step 2) the inventory goes through term archives and then post type archives, 500 rows a batch, 20 seconds at most, one `POST /scan/step` per batch, exactly as F1 step 2. Step 3 (deleting rows not seen, setting `queued`) happens after the last archive batch instead of after the last post batch. For "Scan changed pages" an archive is queued when its `modified` is later than `scanned`, or its status is not `ok`: so publishing a post queues the archives of its terms, and the next scan visits them.

The Pages tab's type filter gets the values "Term archive" and "Post type archive". The Page view and the CLI name them. `wp performant-a11y pages` gives `type` as the taxonomy, or the post type, or `archive:<post type>`; the `type` of a term row is its taxonomy name.

The scan of such a row is F2 unchanged: the request's path and query string are compared with the row's address, and a redirect gives the `redirect` outcome.

Empty state: a site with no taxonomies or terms with posts has no extra rows, and nothing changes. Error state: the same `scan_status` lines as F3. Permission: as the rest of the screen.

Out of scope: date, author and search archives; second pages of an archive; feeds.
- [ ] Given a site with 2 categories that hold posts, 1 empty category, 1 tag that holds a post, and a post type with `has_archive`, when the inventory finishes, then the table has the v0.1 rows plus 3 `term` rows, 1 `archive` row and no row for the empty category.
- [ ] Given 25 published posts and 4 archives, and `perfa11y_max_pages` filtered to 20, then 20 rows exist: the home row and 19 posts, no archive, and the header reads "20 of 30 pages are in the list".
- [ ] Given 3 posts and 500 term archives, then the inventory takes 1 batch of posts and 1 of archives, and the archive batch makes 8 queries of ours or fewer.
- [ ] Given a finished scan in which every page was `ok`, when a post in one category is updated, then "Scan changed pages" queues that post, the home page and that category's archive, and no other archive.
- [ ] Given `perfa11y_skip_url` returns true for one term address, then it has no row.
- [ ] Given a scan of the lab with a term archive added to it, then the archive is scanned like any page, its row ends `ok`, and every browser request went to the site's own host.
- [ ] Given a term deleted, then at the next inventory its row and findings are gone.

**F11 Scanning at a phone's width.** *(v0.2.)* Code: `Scan\State` (the scan's `width`), `Scan\Results` (the page's `scan_width`), `assets/admin-scan.js` (the frame), the Buttons row of `Admin\Screen`. Beside Scan site, Scan changed pages and "Scan this page" the screen offers one choice: "Width: Desktop (1,280 px) / Phone (390 px)", Desktop by default. The choice goes with the call (`width` in `POST /scan` and `POST /scan/page`); the scan's state keeps the width of the scan, and the browser sizes the scan frame to it (1,280 by 800, or 390 by 844 CSS pixels; still off-screen, still not `display: none`, still one frame at a time). Everything else in F2 and F3 is unchanged: one pass per page, the same options, and the same findings. The page's result replaces its earlier findings as in F3, so a page holds the findings of its last scan, at whatever width that was; its row records the width in `scan_width`.

"Scan changed pages" is told by the width too: with the chosen width, a row is queued when its status is not `ok`, or its `modified` is later than `scanned`, or its `scan_width` is not the chosen width. So after a phone-width scan, "Scan changed pages" at Desktop re-queues every page. The green line of the status header reads, from v0.2, "Last scan <date>, at <width> pixels wide: …" with the rest as in F7. The Page view says "Scanned at <width> pixels wide." and the Pages tab has a "Width" filter. `wp performant-a11y pages` gets the column `width` (last in the list) and `status` prints the last scan's width.

Empty state: before any scan the choice is shown and nothing else changes. Error state: a `width` that is not 1280 or 390 answers 400 `perfa11y_bad_width` and nothing starts. Permission: as the screen. The runner is unchanged; the page's own CSS decides what a narrow frame looks like.

Out of scope: any other width; two passes in one scan; reading a page's CSS to guess breakpoints.
- [ ] Given the lab page `lab-narrow` (a paragraph whose colour is black on white, and `#999999` on white under a `max-width: 600px` rule), then a Desktop scan gives `ok` with no `color-contrast` finding, and a Phone scan gives `color-contrast` with 1 element, and the row's `scan_width` is 1280 and 390 respectively.
- [ ] Given a Phone scan, then every frame was 390 pixels wide and never two existed at once, and the status line reads "at 390 pixels wide".
- [ ] Given a finished Phone scan of the lab, when "Scan changed pages" runs at Desktop, then every row is queued; at Phone, none is.
- [ ] Given `POST /scan` with `width` 500, then 400 `perfa11y_bad_width` and the state is unchanged; with no `width`, the scan runs at 1,280.
- [ ] Given a single-page scan at Phone, then that row has `scan_width` 390 and the others keep theirs.
- [ ] Given a site upgraded from v0.1, then every existing row has `scan_width` 1280 and no result is lost (§14).

**F12 Media library: an Alt text column and search.** *(v0.2.)* Code: `Admin\MediaColumns`. On the media library's list view (`upload.php`, list mode), for a user with `upload_files` and the screen's capability:
- **Column "Alt text"**: for each image, its alt text (the post meta `_wp_attachment_image_alt`, escaped, cut to 80 characters with an ellipsis), or the word "Missing" when it is empty after trimming, or "Decorative" when the image is marked (F5). For a row that is not an image the cell is a dash. The cell is text only: it carries no colour as its only meaning, and no link or button. It is read-only: editing stays on the Alt text tab, and the column links there for a missing one ("Add on the Alt text tab").
- **Search**: a search typed in the list view's box, in the grid view's box and in the media modal's box also matches images whose alt text contains the term, in addition to what WordPress already matches. On the list view it touches only the main query of that screen when a search is set; in the grid view and the modal it touches only the attachment query that their browser sends (`query-attachments`, read through core's handler at its priority 0 hook). Each adds one join on the post meta table and nothing else.

The column is added only on that screen. The search hooks are registered only there and on the attachment query, for a user with `upload_files` and the screen's capability. Nothing else is added to the grid view or the media modal. Empty state: no image has alt text: every image reads "Missing". Error and permission: a user without the capability sees WordPress's own list and nothing of ours.

Out of scope: editing in the column; sorting by alt text; an Alt text column in the grid view or the media modal; the block editor's media inserter (`/wp/v2/media`).
- [ ] Given 3 images (alt "Red kettle", none, and marked decorative) and a PDF, then the column reads "Red kettle", "Missing", "Decorative" and a dash.
- [ ] Given a library alt text of `5" <b>pipe</b>`, then the cell shows it as text and the page stays well formed.
- [ ] Given the search "kettle", then the list holds the image whose alt text is "Red kettle" and any image whose title WordPress would match, and not the others; given no search, the list's query is unchanged.
- [ ] Given a user without the capability, then the column is absent and the search matches what WordPress matches.
- [ ] Given the list view with 20 images, then the column adds no query of ours.

**F13 Page-wide fixes.** *(v0.3.)* Code: `Fixes\PageFixes`, slugs `lang-dir` and `scalable-viewport`, both off by default, stored in `perfa11y_fixes`. Hook: `wp_template_enhancement_output_buffer` (core's template output buffer, WordPress 6.9+; confirmed in the 6.9+ source: it receives the filtered and the original output, and core starts the buffer only when the filter has a callback, in `wp_start_template_enhancement_output_buffer()`). With neither slug on nothing is hooked. `PageFixes::available()` is true when `wp_start_template_enhancement_output_buffer` exists (no version comparison); when false, `Registry::boot()` hooks neither slug, even if the option lists it. `PageFixes::apply( $html, $slugs )` is pure, reads the document with `WP_HTML_Tag_Processor` and stops at the `BODY` start tag. The Fixes tab's two cards come last, after the F8 cards (`Admin\FixCard`, in `Registry::FIXES` order): "Add the page's language" and "Let visitors zoom the page", each with one sentence on what it changes. Preview (`Fixes\PagePreview`, from the stored findings, no request made) shows "N pages would change" and a table of the page (linked to its page view), Before and After as text, with Switch on inside the panel. The empty states are the messages of `PagePreview`. Before WordPress 6.9 each card shows "Needs WordPress 6.9." in place of Preview, with no switch on; Switch off shows if the slug is still on.
- `lang-dir`: only when the first tag is `HTML`. A missing or blank `lang` is set to `get_bloginfo( 'language' )`; when `is_rtl()` and `dir` is missing, `dir="rtl"`. A non-empty `lang` and any `dir` stay. A first tag that is not `HTML` leaves the response unchanged.
- `scalable-viewport`: each `META` before `BODY` named `viewport` (any case): drop `user-scalable` of `no` or `0`, and `maximum-scale` below 5; keep the other entries in order, joined with `, `. A tag with nothing to drop is untouched. No viewport tag is ever added.
- Applies in scan requests too (F6). Nothing is written to the database.
- [ ] Given `<html class="x">` on an `en_US` site with `lang-dir` on, then it gets `lang="en-US"` (the Tag Processor puts it first: `<html lang="en-US" class="x">`); `lang="fr"` is unchanged.
- [ ] Given `maximum-scale=1, user-scalable=no` with `scalable-viewport` on, then both entries are gone and the rest stays.
- [ ] Given a WordPress without the start function, then neither slug is hooked.

**Previews.** Code: `Fixes\PagePreview` (`Preview::for()` hands it both slugs). The server makes no HTTP request (Must never 4), so it reads the stored findings: kind `issue`, not ignored, rule `html-has-lang` (`lang-dir`) or `meta-viewport` and `meta-viewport-large` (`scalable-viewport`), joined to the pages table, newest `scanned` first, then page `id`. The first sample's `html` of each page goes through `PageFixes::apply()`; `lang-dir` runs under `switch_to_locale( get_locale() )`, so the administrator's own locale does not change the answer. `GET /fixes/<slug>/preview` answers `{ pages, changes, examples: [ { page_id, url, title, before, after } ], on, available }`: `pages` counts pages with a matching finding, `changes` those among the first 500 finding rows that `apply()` changes, at most 50 examples; `title` is `PagesTable::row_title()` or the address. Empty states give `examples: []` and a `message`: "Scan the site first: this preview uses the scan's findings." and "No scanned page has this problem, so there is nothing to show." Without WordPress 6.9 (`PageFixes::available()` false) the preview and `POST /fixes` with `on: true` answer 409 `perfa11y_fix_unavailable`, "Needs WordPress 6.9.", and write nothing; `on: false` is always accepted. At most 6 queries of ours.

## 9. Design

- **Components** (17, one job each; CORE excluded): `Pages` (the rows, the rank, the cap), `Inventory` (the batches that reconcile the page list), `Scan\State` (the scan's state, the lock and the heartbeat), `Scan\Token` (issue and verify), `Scan\Request` (a scan request on the front end: logged out, headers, what is printed), `Scan\Results` (check and store one page's outcome), `Findings` (the rows, ignoring, the recount), `Rules` (the rule map, our copy, WCAG numbers, guide links), `AltText\Query` (the list and its counts), `AltText\Editor` (save, undo, decorative), `Fixes\Registry` (which fixes exist and are on, their hooks), `Fixes\AltFromLibrary` (the filter and the preview), `Admin\Screen` (the four tabs, the page view and their actions; the Pages tab's list table is in `src/Admin/PagesTable.php`, the Pages tab's filter form in `src/Admin/PagesFilter.php`, the Issues tab in `src/Admin/IssuesTab.php`, the Alt text tab's list table in `src/Admin/AltTextTab.php`, the Fixes tab in `src/Admin/FixesTab.php` (each fix's card and preview panel in `src/Admin/FixCard.php`), the foot (Keep data, Copy diagnostics) in `src/Admin/Foot.php`, the page view in `src/Admin/PageView.php`; the F3 status labels, reasons and fixes in `src/Admin/PageStatus.php`), `Rest` (the routes; the scan routes in `src/Rest/ScanRoutes.php`, the alt-text routes in `src/Rest/AltRoutes.php`, the fix routes in `src/Rest/FixRoutes.php`), `Status` (the status header, the limits sentence, the shared `numbers()`; Site Health info and the diagnostics block's content are in `src/Status/Diagnostics.php`), `Cli` (the commands; the page and finding rows in `src/Cli/Rows.php`; the network cleanup walk in `src/Cli/Cleanup.php`), `Lifecycle` (activation, migrations, per-site tables, uninstall, the privacy-policy text).
- **Scripts:** `assets/admin.js` (the shared helpers and the ignore buttons), `assets/admin-scan.js` (the scan loop, the frame), `assets/admin-tabs.js` (the Alt text tab's Save, Undo and Decorative, the Fixes switch, the foot), `assets/admin-show.js` ("Show on page", F4), loaded on our screen only; `assets/runner.js` and `assets/vendor/axe/axe.min.js` (printed only in a scan request; never loaded on our admin screen or on any other page).
- **CORE:** C1, C2, C3, C4, C6, C8, C12, C13. Not C5 (there is no background job) and not C7 (there is no outside call). CORE is our own code under this plugin's namespace.
- **axe-core** is the plugin's one third-party runtime library: version 4.14.1 (the latest release on 2026-12-19), MPL 2.0, which the GNU licence list gives as compatible with GPL version 2 and later. It is shipped as released, unmodified, with its `LICENSE` file, and the readme says where its source is (`https://github.com/dequelabs/axe-core`, tag `v4.14.1`), as MPL 2.0 asks of minified code. A version bump is its own change: it replaces the file, regenerates `data/rules.json` and reruns the lab.
- **HTML parsing:** `WP_HTML_Tag_Processor` for image tags (the fix and its preview); no regular expressions over HTML, no DOM extension.
- **Table** `{prefix}perfa11y_pages`, cap 2,000 rows (`perfa11y_max_pages`); at the cap the inventory keeps the first rows by the rank and the status header says so:

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, primary key | |
| `url_hash` | CHAR(32), unique | MD5 of the address as WordPress returns it (`home_url( '/' )`, `get_permalink`) with scheme and host lower-cased and any fragment removed |
| `url` | TEXT | |
| `object_type` | VARCHAR(8) | `home`, `post` |
| `object_subtype` | VARCHAR(32) | the post type; empty for `home` |
| `object_id` | BIGINT UNSIGNED | 0 for a home page that shows posts |
| `is_home` | TINYINT(1) | 0, 1 |
| `modified` | DATETIME (UTC) | F1 |
| `seen` | INT UNSIGNED | the id of the last scan whose inventory saw the row |
| `queued` | TINYINT(1) | 1 while the running scan still has to visit the row |
| `scan_status` | VARCHAR(8) | `new`, `timeout`, `http`, `redirect`, `failed`, `ok` |
| `scan_detail` | VARCHAR(255), null | F3 table |
| `scanned` | DATETIME, null | |
| `issues`, `reviews` | SMALLINT UNSIGNED | the page's findings of each kind that are not ignored |
| `elements` | INT UNSIGNED | the sum of `elements` over its `issue` findings that are not ignored |
| `worst` | TINYINT | the highest impact among those findings, 0 to 4 |

Indexes: (`is_home`, `modified`, `object_id`), (`queued`, `is_home`, `modified`), (`object_type`, `object_id`), (`object_subtype`), (`scan_status`), (`issues`), (`scanned`).

- **Table** `{prefix}perfa11y_findings`. Its unique index is its cap: one row per page, rule and kind, so at most twice the number of rules for a page (182 with the 91 rules of the documentation read), and that times the page cap for the table. There is no filter to raise it:

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, primary key | |
| `page_id` | BIGINT UNSIGNED | |
| `rule` | VARCHAR(64) | an axe-core rule id that is in `Rules` |
| `kind` | VARCHAR(6) | `issue`, `review` |
| `impact` | TINYINT | 0 none, 1 minor, 2 moderate, 3 serious, 4 critical |
| `elements` | SMALLINT UNSIGNED | 1 to 65,535 |
| `samples` | TEXT | JSON: up to 5 of `{ "target", "html", "summary" }` |
| `ignored` | TINYINT(1) | 0, 1 |

Indexes: unique (`page_id`, `rule`, `kind`); (`rule`, `kind`, `ignored`); (`ignored`, `kind`, `impact`).

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Fixes that are on | option `perfa11y_fixes` (autoload on; a list of slugs) | an empty list, written on activation and when a site's tables are created; a site that has neither yet has no option, which reads as empty at no cost (F6) | yes unless "Keep data" |
| Schema version | option `perfa11y_db_version` (autoload on; CORE C12) | set on activation | yes |
| The scan's state (F3), and a table-creation error if there was one | option `perfa11y_state` (autoload off, one JSON object) | empty | yes, always |
| Rules ignored everywhere | option `perfa11y_ignored_rules` (autoload off; a list of rule ids) | empty | yes unless "Keep data" |
| Notes on ignored findings | option `perfa11y_ignore_notes` (autoload off; a map: `rule:<rule id>` or `finding:<page_id>:<rule>:<kind>` to note, user id and UTC time; at most 2,000, notes of 200 characters at most) | empty | yes unless "Keep data" |
| Keep data on uninstall | option `perfa11y_keep_data` (autoload off) | off | yes |
| Pages | table `{prefix}perfa11y_pages` | empty | yes unless "Keep data" |
| Findings | table `{prefix}perfa11y_findings` | empty | yes unless "Keep data" |
| Decorative marks | post meta `_perfa11y_decorative` on attachments | none | yes unless "Keep data" |
| Event log (scan summaries, ignores, fix switches) | option `perfa11y_log` (autoload off; CORE C6, a list oldest first), 30 days, cap 500 entries, oldest dropped first | empty | yes unless "Keep data" |
| Alt text the owner saved | WordPress's own field, post meta `_wp_attachment_image_alt` | — | no: it is the site's content, not the plugin's |
| Network cleaned (multisite only) | network option `perfa11y_cleaned` | not set | yes |

There are no transients and no scheduled events.

- **REST**, under `performant-a11y/v1`, all `manage_options` with the REST nonce. The tabs are rendered by the server (CORE C3's list table, with query arguments for page, filter, search and order) and reloaded after an action; the scan loop and the Alt text tab's Save, Undo and Decorative update the screen in place. Errors use CORE C4's shape. While `perfa11y_cleaned` is set (F7), every route except `GET /status` answers 409 `perfa11y_cleaned`.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /scan` (`scope`: `all` or `changed`) | starts a scan in phase `inventory`; the caller becomes the holder | 409 `perfa11y_busy` (a scan is in phase `inventory` or `scanning`); 400 for another scope |
| `POST /scan/step` | one inventory batch, or the next page with its token, or the finish (F3) | 409 `perfa11y_no_scan` (no scan in phase `inventory` or `scanning`); 409 `perfa11y_busy` (the caller is not the holder) |
| `POST /scan/resume` | makes the caller the holder of a stopped scan | 409 `perfa11y_no_scan`; 409 `perfa11y_busy` (another user holds it and their heartbeat is 120 seconds old or less) |
| `POST /scan/cancel` | cancels the scan, whoever holds it | 200 even when none runs |
| `POST /scan/page` (`id`) | answers with that page's address and a token | 404 `perfa11y_no_page`; 409 `perfa11y_busy` |
| `POST /scan/result` (`id`, `token`, `outcome`, and per outcome `status`, `target`, `message`, `axe`, `findings`) | stores one page's outcome (F3) | 403 `perfa11y_bad_token`; 404 `perfa11y_no_page`; 400 `perfa11y_bad_result` (the body does not fit the schema); 413 `perfa11y_too_large` (over 1 MB) |
| `GET /status` | the scan's progress and the status header | — |
| `POST /findings/ignore` (`id`, `on`) | ignores one finding on its page, or stops | 404 `perfa11y_no_finding`; 409 `perfa11y_rule_ignored` (its rule is ignored everywhere) |
| `POST /rules/ignore` (`rule`, `on`) | ignores a rule everywhere, or stops | 400 `perfa11y_unknown_rule` |
| `POST /ignore-note` (`id` or `rule`, `note`) | writes, changes or (empty note) deletes the note on an ignored finding or on a rule ignored everywhere; stopping the ignore deletes it; an event `note` (added, changed, removed; never the text) | 400 `perfa11y_bad_note`, `perfa11y_note_too_long`, `perfa11y_unknown_rule`; 404 `perfa11y_no_finding`; 409 `perfa11y_not_ignored`, `perfa11y_rule_ignored`, `perfa11y_too_many_notes` |
| `POST /alt` (`id`, `alt`) | saves alt text (F5) | 400 `perfa11y_empty_alt`, `perfa11y_alt_too_long`; 403 `perfa11y_cannot_edit`; 404 `perfa11y_no_image` |
| `DELETE /alt/<id>` | Undo: empties the field | 403 `perfa11y_cannot_edit`; 404 `perfa11y_no_image` |
| `POST /alt/decorative` (`ids`, `on`) | marks or unmarks up to 50 images | 400 `perfa11y_too_many`; ids that are not images, or that the user may not edit, are skipped and named in the answer |
| `GET /fixes/alt-from-library/preview` | the preview (F6): `posts`, `images`, the first 50 `changes`, `on` | — |
| `POST /fixes` (`fix`, `on`) | switches a fix on or off; a `fix` entry in the event log when the state changes | 400 `perfa11y_unknown_fix` |
| `POST /settings` (`keep_data`) | the Keep data box | — |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfa11y_post_types` (what is listed); `perfa11y_skip_url` (address → true to leave it out); `perfa11y_max_pages`; `perfa11y_frame_timeout`; `perfa11y_capability`. Action: `perfa11y_page_scanned( int $page_id, string $scan_status, array $counters )`, fired after each stored outcome, with the page's four counters.
- **Admin UI.** One submenu, Tools → Accessibility Checker (STANDARDS N2). Empty, loading and error states are in each flow of §8. No settings page (design-guidance 13). No dashboard widget, no admin-bar item, no notice outside the screen, nothing in the editors, and no column added to the posts or media lists in v0.1.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Pages.php`, `src/Inventory.php` | F1, F3 | administrator |
| `src/Scan/Token.php`, `src/Scan/Request.php`, `assets/runner.js` | F2, F3 | administrator, logged-out visitor (no token, a bad token) |
| `src/Scan/State.php`, `src/Scan/Results.php`, `assets/admin.js`, `assets/admin-scan.js` | F3, F7 (Cancel, Resume) | administrator, a second administrator |
| `src/Findings.php` | F3, F4, F7 | administrator |
| `src/IgnoreNotes.php`, `src/Admin/NoteLine.php` | F4 | administrator |
| `src/Rules.php`, `src/RulesCopy.php` | F4, F3 (dropped findings) | administrator |
| `src/AltText/Query.php`, `src/AltText/Editor.php` | F5 | administrator |
| `src/Fixes/Registry.php`, `src/Fixes/AltFromLibrary.php` | F6 | administrator, logged-out visitor (the page's HTML) |
| `src/Admin/Screen.php`, `src/Admin/PageStatus.php`, `src/Admin/PagesTable.php`, `src/Admin/PagesFilter.php`, `src/Admin/AltTextTab.php`, `src/Admin/FixesTab.php`, `src/Admin/Foot.php`, `src/Admin/IssuesTab.php`, `src/Admin/PageView.php` | F7, and the tabs of F4 to F6 | administrator, subscriber (refused) |
| `src/Rest.php`, `src/Rest/ScanRoutes.php`, `src/Rest/AltRoutes.php`, `src/Rest/FixRoutes.php` | every action of F3 to F7 | administrator, subscriber and logged-out (refused) |
| `src/Status.php`, `src/Status/Diagnostics.php` | F7, F1 (the cap), F3 (stopped, no answer) | administrator |
| `src/Cli.php` | F7 | shell user |
| `src/Cli/Rows.php` | F7 | shell user |
| `src/Cli/Cleanup.php` | F7, §14 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

### v0.2 design additions

- **New components** (7; CORE excluded): `Editor\Panel` (the block editor's sidebar panel and the classic editor's box, F9), `Editor\PostReport` (the page's stored findings and the post's images without alt text, F9), `Fixes\ContentFixes` (no `target`, no redundant `title`, no positive `tabindex`, all on `the_content`, F8), `Fixes\Labels` (the search field and the comment fields, F8), `Fixes\ReadMore` (the post title in "read more" links, F8) and `Archives` (the term and post-type archive rows and their inventory batches, F10) and `AuthorArchives` (the author archive rows, called by `Archives`, F10). The Alt text column and the search of F12 are in `src/Admin/MediaColumns.php`, part of `Admin\Screen`'s family (it adds no tab). The preview of the six fixes is in `src/Fixes/Preview.php`, used by the three fix classes. Routes for F9 are in `src/Rest/EditorRoutes.php`. Components after v0.2: 24; `IgnoreNotes` and `Admin\NoteLine` (notes on ignored findings, F4) make 26.
- **Existing components that change:** `Inventory` (a third phase of batches, after the posts, calls `Archives`), `Scan\State` (the scan's `width`), `Scan\Results` (stores the page's `scan_width`), `Pages` (the three new `object_type` values, `term`, `archive` and `author`, and the cap order), `Fixes\Registry` (six more slugs), `Admin\FixesTab` (six more fixes, each with its own Preview), `Admin\PageView`, `Admin\PagesTable` (the width and the archive types, `author` among them), `Status` (the width in the green line), `Cli\Rows` (the `type` and `width` columns; `author` is one of the archive types), `assets/admin-scan.js` (the frame's width) and `Lifecycle` (the migration).
- **Scripts:** `assets/editor.js`, plain JavaScript on WordPress's `wp.*` script globals (no build step; the committed file is what ships), loaded on the post edit screens only and only for a user who has the screen's capability; `assets/editor-classic.js` for the classic box and `assets/editor-scan.js`, the single-page scan both editor scripts share (plain JavaScript, no build step). Neither is loaded on any front-end page.
- **Table `{prefix}perfa11y_pages`, v0.2:** `object_type` also holds `term` (a term archive; `object_subtype` is the taxonomy, `object_id` the term id) and `archive` (a post type's archive; `object_subtype` is the post type, `object_id` 0) and `author` (an author archive; `object_subtype` empty, `object_id` the user id), all within the column's 8 characters. One column is added: `scan_width` SMALLINT UNSIGNED, default 1280, the frame width of the page's last scan. No index. The findings table does not change.
- **Settings and stored data, v0.2.** Nothing new is stored: the six fixes use the option `perfa11y_fixes` (a longer list of slugs). Uninstall and "Keep data" cover the new column and rows as they cover the table.
- **REST, v0.2** (same capability, nonce and error shape as v0.1; while `perfa11y_cleaned` is set they answer 409 `perfa11y_cleaned`):

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /scan` (`scope`, and now `width`: 1280 or 390, 1280 if absent) | as v0.1, and the scan's frame width is `width`; the page each step hands out carries it as `width` | 400 `perfa11y_bad_width` for another width, checked before the 409, and nothing starts |
| `POST /scan/page` (`id`, and now `width`) | as v0.1, with that frame width; the answer carries it as `width` | 400 `perfa11y_bad_width` for another width |
| `POST /scan/result` (as v0.1, and now `width`: 1280 or 390, 1280 if absent) | as v0.1, and the row's `scan_width` is the scan's width when the row was queued by a scan in phase `scanning`, else this `width` (a single-page scan) | 400 `perfa11y_bad_result` for another width, nothing stored |
| `GET /fixes/<slug>/preview` for `no-target`, `no-redundant-title`, `no-positive-tabindex`, `search-label`, `comment-labels`, `read-more-title` | the preview of that fix (F8): `posts` read, `changes` counted, the first 50 `examples` | 404 `perfa11y_unknown_fix` |
| `GET /editor/<post id>` | the post's page row, its findings that are not ignored (rule, impact, elements) and the post's images without alt text (up to 50) | 403 `perfa11y_cannot_edit` (no `edit_post` for it); 404 `perfa11y_no_post` |

  `POST /fixes` accepts the six slugs as well. The scan routes of F9 are the existing `POST /scan/page` and `POST /scan/result`.
- **Hooks for developers, v0.2.** Filter `perfa11y_taxonomies` (the list of taxonomies whose term archives are listed; default: every taxonomy for which `is_taxonomy_viewable()` is true). `perfa11y_author_archives` (bool, default `true`; `false` lists no author archives). `perfa11y_post_types` also decides which post types' archives are listed. `perfa11y_skip_url` applies to every new row.
- **Component → flows map, v0.2.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Editor/Panel.php`, `src/Editor/PostReport.php`, `src/Rest/EditorRoutes.php`, `assets/editor.js`, `assets/editor-classic.js` | F9 | administrator, an editor without the screen's capability (sees nothing) |
| `src/Fixes/ContentFixes.php`, `src/Fixes/Labels.php`, `src/Fixes/ReadMore.php`, `src/Fixes/Preview.php` | F8 | administrator, logged-out visitor (the page's HTML) |
| `src/Archives.php`, `src/AuthorArchives.php` | F10, F1 | administrator |
| `src/Admin/MediaColumns.php` | F12 | administrator |
| the existing scan components | F11 | administrator |

### v0.3 design additions

- **New components** (2; CORE excluded): `Fixes\PageFixes` (`lang`, `dir` and a scalable viewport on core's template output buffer, F13) and `Fixes\PagePreview` (their previews from the stored findings, F13). `Admin\FixCard` stays in `Admin\Screen`'s family, as `Admin\MediaColumns` does, and is not counted. Components after v0.3: 28.
- **Lab, v0.3:** `tests/e2e/fixtures/a11y-lab.php` starts core's template output buffer (`wp_start_template_enhancement_output_buffer()`, when it exists) before it prints a lab page, because core starts that buffer only before a theme's template is included. A test-only change; nothing in `src/` changes for it.
- **Component → flows map, v0.3.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Fixes/PageFixes.php`, `src/Fixes/PagePreview.php` | F13 | administrator, logged-out visitor (the page's HTML) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no fix on (active vs inactive) | +0 queries, and no script, style or markup of ours in the page (PR gate); time recorded, judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| Front-end page with `lang-dir` or `scalable-viewport` on | +0 queries of ours; no script, style or element of ours; only `lang`/`dir` on `<html>` or the viewport `content` differ | a test on `lab-six` |
| Front-end page with the fix on, holding 3 media-library images with empty alt attributes | +0 queries of ours (core has already loaded each image's meta when the filter runs); no script, style or element of ours; only `alt` attributes differ. Never more than one query per image | a test on that fixture page |
| A scan request | may add 1 query of ours, `axe.min.js` as released (653,780 bytes unpacked for 4.14.1; its gzipped size, 182,614 bytes, is recorded in `data/rules.json` at build and may only change with a version bump) and `runner.js`, 3 KB or less gzipped | a test on that request; the build's size check |
| Saving a post | 0 queries of ours; nothing is hooked | a test on the save request |
| Inventory batch (`POST /scan/step`) | 500 posts or 20 seconds, whichever comes first; 8 queries of ours or fewer, not counting what WordPress itself runs to build the permalinks | REST test on the product fixture |
| Handing out a page (`POST /scan/step`) | 5 queries of ours or fewer | REST test |
| Storing a result with 20 findings (`POST /scan/result`) | 10 queries of ours or fewer; the findings go in with one multi-row insert | REST test |
| In the browser | one frame at a time; 45 seconds a page at most | Playwright on the lab |
| Our screen, Issues tab, 2,000 pages and 40,000 findings | 8 queries of ours or fewer; under 400 ms server time (nightly) | product fixture `tests/fixtures/a11y`, which seeds both tables directly |
| Our screen, Pages tab, same data | 10 queries of ours or fewer; under 300 ms (nightly) | the same fixture |
| Our screen, Alt text tab, 20,000 image attachments of which 5,000 lack alt text | 12 queries of ours or fewer; under 500 ms (nightly) | the same fixture, which seeds attachments without files |
| The preview of F6 | 100 posts read; 6 queries of ours or fewer | REST test |
| Our screen's own script and style | the four admin scripts together 10 KB or less and `admin.css` 3 KB or less, gzipped; loaded on our screen only | the build's size check; the org admin-assets check |
| Idle | nothing: no scheduled event, no job, no request | the org pain suite's cron and outbound checks |
| Autoloaded options | the two autoloaded values together under 100 bytes | autoload test (STANDARDS §4.3) |

**How queries are counted.** For page loads (the two front-end rows, the scan request and saving a post) the figure is the difference in the request's total number of queries, plugin active against inactive (QUALITY.md §5): every query counts, whoever sent it. For our REST calls and our screen there is no inactive request to compare with, so "queries of ours" are the queries our classes send through `$wpdb` or a `WP_Query` they start, plus reads and writes of our options and post meta that reach the database; queries WordPress core runs inside its own functions on our behalf (building permalinks, loading the posts and thumbnails a list shows) are left out.

**v0.2 budget lines.**

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with one of the six fixes of F8 on | +0 queries of ours; no script, style or element of ours; only the attributes the fix names differ | a test per fix on a fixture page |
| Front-end page with every v0.2 fix on, and one with all of them off | with all off, the v0.1 rows apply unchanged: +0 queries, nothing of ours in the page | the org pain suite's front-end check, run on the v0.2 build |
| Saving a post, with F9's panel installed | 0 queries of ours; nothing is hooked on save | a test on the save request |
| Post edit screen, F9 | `GET /editor/<id>`: 4 queries of ours or fewer; `editor.js` 4 KB or less gzipped, loaded on post edit screens only | REST test; the build's size check |
| Inventory batch of archives (`POST /scan/step`) | 500 terms or archives or 20 seconds; 8 queries of ours or fewer, the newest-post dates for the batch read in one query | REST test on the product fixture with 2,000 terms |
| Handing out a page, a result, the Issues and Pages tabs at 2,000 pages including archives | the v0.1 rows, unchanged | the same fixtures |
| Preview of a fix of F8 | 100 posts read; 6 queries of ours or fewer | REST test |
| Media library list view, 20 per page, with the Alt text column | +0 queries of ours (core reads each image's meta for the list); a search adds 1 join | a test on the list request |
| Idle | nothing, as in v0.1: no scheduled event, no job, no request | the org pain suite |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix (WordPress oldest-supported, most-common, newest). The scan is tested in Chromium on every PR, and in Firefox and WebKit nightly.
- Runs alongside the factory conflict set, plus LiteSpeed Cache with page caching on and Elementor. What the conflict run must show: a scan request is not served from the page cache and is not stored in it; a page given the fix is cached like any other HTML; a page built with Elementor is scanned like any other. A plugin that delays or combines scripts, or one that forbids framing, can leave the frame without an answer; the result is the `timeout` row with its fix, never a wrong finding (§15.2).
- A site whose admin and front end are on different hosts is supported: the frame and our screen talk through `postMessage`, and each side checks the other's origin. A front end on `http` under an admin on `https` cannot be framed by a browser; every page ends as `timeout`, and the status header says so.
- Multisite: supported. Each site has its own tables, page list, findings, fixes and ignored rules. The tables for a new site are created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates them the first time our screen is opened or one of our WP-CLI commands runs on that site (never on a front-end page load; a scan request can only follow a visit to our screen). No network screen in v0.1.
- Editors: block and classic; nothing is added to either. The fix works on content from both, since core gives both the `wp-image-<id>` class.
- WooCommerce: products are a public post type and are scanned like posts. The cart, checkout and account pages are scanned as a logged-out visitor with an empty cart gets them. Nothing WooCommerce-specific.

## 12. Tests that prove it

**The accessibility lab.** There is no outside service to stand in for: the plugin makes no HTTP request. The lab is a dev-only mu-plugin that creates published pages on the dev site and serves them through its own bare template (a valid document with `lang="en"`, a title, one `main` landmark, one `h1`, `wp_head()` and `wp_footer()`), so the active theme adds no findings of its own:

| Lab page | What it holds | Expected |
| --- | --- | --- |
| `lab-clean` | a paragraph of black text on white | `ok`, no findings |
| `lab-six` | two images without alt attributes; a text input without a label; a link with no text; a button with no text; a paragraph in grey `#999999` on white; and no `lang` on the document | `ok`; `issue` findings for exactly `image-alt` (2 elements), `label` (1), `link-name` (1), `button-name` (1), `color-contrast` (1), `html-has-lang` (1); `issues` 6, `elements` 7, `worst` 4 |
| `lab-review` | a case axe-core reports as incomplete (a paragraph over a background image; confirmed against the pinned release when the lab is built) | `ok`; one `review` finding; `issues` 0 |
| `lab-many` | 300 images without alt attributes | `ok`; `image-alt` with `elements` 300 and 5 samples |
| `lab-nofooter` | the template without `wp_footer()` | `timeout` |
| `lab-500` | the template, sent with status 500 | `http`, detail `500` |
| `lab-redirect` | a 302 to the home page (`lab-clean`) that keeps the query string | `redirect`, detail the home page's address |
| `lab-throw` | an inline script that makes reading `window.axe` throw | `failed`, with the error message |

The lab runs on the small fixture (QUALITY.md §4). It makes `lab-clean` the static front page and uses `perfa11y_skip_url` to leave every other address out, so "a scan of the lab" visits exactly these eight pages (`lab-clean` as the home row). It sets `perfa11y_frame_timeout` to 2,000 milliseconds so the `timeout` case takes two seconds. Playwright drives the scan in a real browser; PHPUnit posts recorded runner messages (JSON files in `tests/fixtures/messages/`) to `POST /scan/result`.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1 | Playwright `fresh-install.spec` | after activation the screen shows the grey header's sentence and exactly one Scan site button, and pressing it starts a scan with no other step |
| P2, Must never 4 | outbound-request logger; Playwright request log in `scan.spec`; `menus.spec` | activation, a scan of the lab, every tab and every action make no request by the server, and every browser request goes to the site's own host; the only menu entry is Tools → Accessibility Checker |
| P3 | `textdomain.spec`; i18n sniff | every string of ours is translatable; no feature depends on the locale |
| P4, Must never 1 | Playwright `frontend.spec`; `frontend-zero.spec` | with every fix off, and with the fix on, visitors' pages contain no script, style or element of ours; only a scan request contains the two script tags |
| P5, Must never 3 | Playwright `fixes.spec`, `alt-text.spec`; PHPUnit `Fixes/AltFromLibraryTest`, `AltText/EditorTest` | no control switches a fix on before its preview; `post_content` is unchanged with the fix on; switching off restores the HTML; one image per save; Undo empties the field; no code path writes alt text the owner did not type |
| P6, Must never 2 | PHPUnit `StringsTest` | no string of ours and no readme line contains "compliant", "compliance", "certif", "guarantee" or "lawsuit"; no screen shows a score, percentage or badge |
| Must never 5 | Playwright `frontend.spec`; PHPUnit `Scan/RequestTest` | no cookie and no browser storage is written on any front-end page or in a scan request; a scan request made with an administrator's cookies is rendered logged out |
| Must never 6 | product fixture, nightly; PHPUnit `InventoryTest`, `Scan/ResultsTest` | inventory batches, result storing and every tab stay inside §10 at 2,000 pages and 40,000 findings; the page cap holds; a result naming one rule and kind twice is refused, so no page holds more than one row per rule and kind |
| Must never 7 | Playwright `screen.spec`; PHPUnit `StatusTest` | the limits sentence is on every tab; `review` findings are never counted as issues or as passed; every row that is not `ok` shows its reason |
| Must never 8 | PHPUnit `Scan/TokenTest`, `Scan/RequestTest` (run with pretty and with plain permalinks; the lab itself runs with pretty permalinks) | a wrong or expired token, or one made on another site of the network, changes nothing in the response; a valid token used on another page's address gives the logged-out page and the one-line `redirect` script, never the scanner; a valid one never returns content a logged-out visitor could not get |
| F1 | PHPUnit `InventoryTest`, `PagesTest` | the F1 criteria: what is listed, the rank, the cap, the batches, the changed set |
| F2 | Playwright `runner.spec`; PHPUnit `Scan/RequestTest` | the F2 table in order; the lab's expected findings; `data/rules.json` equals what the bundled axe-core lists for F2's tags, `target-size` included |
| F3 | Playwright `scan.spec`; PHPUnit `Scan/StateTest`, `Scan/ResultsTest` | the status table; one frame at a time; the lock, Resume and Cancel; the 403, 409 and 413 answers; dropped findings counted |
| F4 | PHPUnit `RulesTest`, `FindingsTest`; Playwright `issues.spec` | every written-list rule has a title, cause and fix; every guide link is on `performantweb.com`; ignoring and the recount; samples shown as text |
| F5 | PHPUnit `AltText/QueryTest`, `AltText/EditorTest`; Playwright `alt-text.spec` | the F5 criteria |
| F6 | PHPUnit `Fixes/AltFromLibraryTest`, `Fixes/RegistryTest`; Playwright `fixes.spec` | the five conditions, one test each; escaping; the preview's counts |
| F7 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `RestTest`, `CliTest` | the status-header table; 401 and 403 answers; the CLI columns and exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14); PHPUnit multisite group `MultisiteTest` | the leftover scan is empty after uninstall; saved alt text is still there; two sites keep separate tables and fixes; a deleted site leaves nothing |

Edge cases to test, each with its expected result: a site in a subdirectory (scan addresses and the token work under the home path); admin and front end on different hosts (the scan completes); a front end on `http` under an `https` admin (every page `timeout`, the amber "no answer" header); a page with 50,000 elements (it finishes or ends as `timeout`, and the scan goes on to the next page); a page whose own script calls `postMessage` to the parent (ignored: wrong shape or token); two tabs of the holder open at once (each page's findings are stored whole and `done` never exceeds `total`); the browser reloaded mid-scan (the scan continues); a post whose slug changes between scans (a new row at the next inventory, the old one dropped with its findings); an address with non-ASCII characters (stored and requested percent-encoded as WordPress returns it); a multilingual site whose translations are separate posts (each is its own row); an image tag with two classes of the form `wp-image-<id>` (the first is used, as core does); a library alt text of only spaces (treated as empty: the image is on the Missing list and the fix leaves the tag alone); a finding whose rule left `Rules` after an axe-core update (kept until the page's next scan and shown with its rule id as the title, no cause, fix or link; it can be ignored on its page only).

**Release gate, manual checks.** The dev stack serves one scheme, so the front end on `http` under an `https` admin is checked by hand before each release, not faked: open the admin over `https`, serve the front end over `http`, press Scan site, and expect every page `timeout` and the amber "no answer" header. The browser cases of the list above (two holder tabs, a page that posts to the parent, a page with 50,000 elements) are Playwright cases in `tests/e2e/scan.spec.ts`.

**v0.2 tests.** Everything here is **v0.2**; the lab gains one page, `lab-narrow` (F11: black on white, and `#999999` on white under `@media (max-width: 600px)`; expected: `ok` with no finding at 1,280 pixels, and `color-contrast` with 1 element at 390). The small fixture also gets a category, a tag, an empty category and a post type with an archive (F10).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| Must never 1, 3 (v0.2) | Playwright `frontend.spec` and `fixes.spec`, run with all six new fixes on; PHPUnit `Fixes/ContentFixesTest`, `Fixes/LabelsTest`, `Fixes/ReadMoreTest` | visitors' pages contain no script, style or element of ours; only the named attributes differ; `post_content` is unchanged; switching off restores the HTML |
| F8 | PHPUnit `Fixes/ContentFixesTest`, `Fixes/LabelsTest`, `Fixes/ReadMoreTest`, `Fixes/PreviewTest`; Playwright `fixes.spec` | each condition of the F8 table, one test each; escaping; the previews' counts; no control switches a fix on before its preview |
| F9 | PHPUnit `Editor/PostReportTest`, `RestTest`; Playwright `editor.spec` (block editor and classic) | the F9 criteria; the panel is absent for a user without the capability; the save made 0 queries of ours |
| F10 | PHPUnit `ArchivesTest`, `InventoryTest`; Playwright `scan.spec` | the F10 criteria: what is listed, the cap order, the batches, the changed set |
| F11 | PHPUnit `Scan/StateTest`, `Scan/ResultsTest`, `UpgradeTest`; Playwright `scan.spec` with `lab-narrow` | the F11 criteria: the frame's width, the stored `scan_width`, the changed set, the 400 for another width, the upgrade from v0.1 |
| F12 | PHPUnit `Admin/MediaColumnsTest`; Playwright `media.spec` | the F12 criteria |
| P6, Must never 2 (v0.2) | PHPUnit `StringsTest`, run on the v0.2 strings | no new string and no readme line contains the forbidden words; the editor panel shows no score, percentage or badge |
| Must never 6, §10 (v0.2) | product fixture, nightly | batches with archives, the preview of each fix and the editor route stay inside the v0.2 budget lines |
| §14 (v0.2) | upgrade suite (CORE C12), multisite group | v0.1 data survives the upgrade; the new column exists on every site of a network after its first visit; uninstall leaves nothing |

Edge cases to test (v0.2): a term whose link is an error; a taxonomy filtered out by `perfa11y_taxonomies` after its rows exist (the rows go at the next inventory); a post in two categories (both archives are queued when it changes); a `target` attribute in capitals or with other values than `_blank`; a `title` with entities (compared after decoding); a content link with no text; a comment form with no `author` field (logged-in user); a search form printed twice; a post with a `<!--more-->` tag and a title of only spaces (the `aria-label` is not added); the editor panel on a post type that is not in F1's list (absent); a page scanned at a phone's width and then at Desktop (the findings are replaced and `scan_width` changes).

## 13. Privacy, security and outside connections

- **External requests: none.** The server makes no HTTP request, to another host or to itself. During a scan the owner's browser requests the site's own pages; that is the owner browsing their own site. The readme's "External services" section says the plugin uses none. Two kinds of link appear on our screen for the owner to click: "Learn more" (a guide on performantweb.com) and "axe-core's explanation" (dequeuniversity.com); nothing is requested until a link is clicked.
- Nothing is ever sent to us. There is no account with us, no card and no email address anywhere in the plugin.
- **Personal data:** the plugin stores none of its own and nothing about visitors. A sample is up to 300 characters of a public page's HTML and so may contain what that page shows everyone, such as the name on a comment; it is replaced at the next scan of the page and removed with the plugin. Samples are not tied to a user or an email address, so no exporter or eraser is registered. `Lifecycle` registers privacy-policy text (CORE C13) saying that the plugin stores no personal data and contacts no outside service.
- **Security beyond STANDARDS §3:**
  - The scan token is signed with the site's own salt, names one site and one page, lasts 300 seconds, and only ever lowers what a request may see (Must never 8). It is not a nonce and is never accepted in place of one.
  - Everything in a result is untrusted text that came from a page's HTML: rule ids are checked against `Rules`, numbers are held to their ranges, strings are cut and stored as text, and samples are escaped on output and never rendered as HTML. The body is capped at 1 MB (twice the number of rules, 5 samples each at their full length, stays under it).
  - The browser side accepts a message only from the frame it created, from the home URL's origin, carrying the token it was just given; the runner addresses its message to the admin's origin only.
  - The addresses of `axe.min.js` and `runner.js` are built from the plugin's own URL; the plugin has no setting or filter of its own that changes them.
  - Saving alt text, Undo and the decorative mark each need `edit_post` for that attachment as well as the screen's capability.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the two tables and sets `perfa11y_db_version` (failure shows on our screen, never a fatal). Makes no request, shows no notice, schedules nothing, and lists no page until the first scan.
- **Upgrade:** versioned, idempotent migrations keyed on `perfa11y_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** there is nothing scheduled to stop. The fix stops applying, so pages go back to the HTML they had. Tables, options, marks and the log are kept; on reactivation a fix that was on is on again.
- **Uninstall:** drops both tables and the event log, and deletes every option and every `_perfa11y_decorative` mark. With "Keep data" ticked, the tables, the log, the decorative marks, the ignored rules and the fixes option stay; the scan's state is deleted regardless. Alt text the owner saved is never removed: it lives in WordPress's own field and is the site's content.
- **Multisite:** as §11. Uninstall walks the network's sites 100 at a time in the request WordPress gives it. For a network too large to finish that way, the readme says to run `wp performant-a11y cleanup --network` first: it does for each site what uninstall does (honouring that site's "Keep data"), then sets the network option `perfa11y_cleaned`. While that option is set, no table is created on any site and uninstall skips the walk; uninstall deletes the option, and activating the plugin again clears it.

- **Upgrade to v0.2 (v0.2).** The one migration adds the column `scan_width` (SMALLINT UNSIGNED, default 1280) to `{prefix}perfa11y_pages` through the table's own creation statement (CORE C12), keyed on `perfa11y_db_version`, idempotent, and run on the first visit to our screen or the first WP-CLI command on each site, as for new tables (§11); a front-end page load never runs it. No row is moved or removed: every row has 1280, which is the width v0.1 scanned at. Deactivating and uninstalling are as in v0.1, and the new rows and column go with the table.

## 15. Open questions

1. **The gzipped size of `axe.min.js` 4.14.1 and the exact number of rules under F2's tags.** Answered: 182,614 bytes gzipped at level 9 (§10), and 100 rules in `data/rules.json`.
2. **What it takes for script-delaying and script-combining plugins to leave the two scan-request tags alone** (an attribute on the tag, a constant, or nothing) was not read from those plugins' documentation. *The developer finds out against the conflict set in milestone 4. Until then such a setup gives `timeout` with its fix, which is correct behaviour, so no flow waits on this.* *Still open: `tests/e2e/conflicts.spec.ts` now runs LiteSpeed Cache (page caching on) and Elementor, but it skips where they are not installed, and the build sandbox could not download them, so it has not been run. The answer for the script-delaying plugins is still to be read from a run.*
3. **(Answered in milestone 1: `runner.spec` confirms `target-size` runs under these options and `lab-review` gives one `review` finding on 4.14.1.) That `rules: { 'target-size': { enabled: true } }` together with `runOnly` tags runs `target-size`, and that text over a background image is reported as incomplete,** are taken from axe-core's documentation as read, not from a run. *The developer confirms both in the lab in milestone 1; if the second differs, `lab-review` uses another case that the pinned release reports as incomplete.*
4. **(Answered in milestone 3: one image costs 0 queries of ours, and three images cost 0.)** That WordPress core has always loaded an image's meta before `wp_content_img_tag` runs (core primes the cache only when a post has more than one library image, and otherwise loads the meta while adding `srcset`). Measured by `AltFromLibraryTest::test_one_image_costs_nothing_of_ours` (asserts exactly 0) and `test_three_images_cost_nothing_of_ours` (asserts 0). §10's first fix row is unchanged.

5. **(v0.2) Whether the media library's search can also match alt text in the grid view and the media modal,** whose search runs through WordPress's AJAX query for attachments, not the list view's main query. *Answered: core's `wp_ajax_query_attachments()` runs one `new WP_Query()` with `post_type` `attachment` and the typed `s`, so the same `posts_join` and `posts_search` clauses apply. `Admin\MediaColumns` adds them from a callback at priority 0 on `wp_ajax_query-attachments`, for a user with `upload_files` and the screen's capability; the follow-up issue is #172.*
6. **(v0.2) The block editor's `PluginDocumentSettingPanel` on WordPress 6.8, and the build of `assets/editor.js`,** were taken from the developer documentation as read. *Answered in milestone 7: `assets/editor.js` is plain JavaScript with no build step; the panel is `wp.editor.PluginDocumentSettingPanel`, falling back to `wp.editPost.PluginDocumentSettingPanel` when the first is absent. `editor.spec` saw the panel through `wp.editor` on WordPress 7.2 (the dev stack); WordPress 6.8 itself was not run.* *The developer confirms the panel in milestone 7 with `editor.spec`; if the panel's package or name differs on the oldest supported WordPress, F9 uses the nearest equivalent sidebar component.*
7. **(v0.2) That axe-core 4.14.1 reports `color-contrast` for `lab-narrow` at 390 pixels and not at 1,280 under F2's options** was confirmed in milestone 5 by `scan.spec.ts`: `lab-narrow` gives no `color-contrast` at 1,280 and one at 390.

## 16. Sources

- Ally: https://wordpress.org/plugins/pojo-accessibility/ (version 4.1.5, installs, ratings by star, requirements, the account requirement, the scanner, the toolbar's features, the paid AI fixes, the changelog date 2026-12-03, the reviews listed; page copy of 2026-12-19). The factory research (API, 2026-12-06) lists it as "Web Accessibility", last updated 2026-08-24.
- Auto Image Attributes From Filename With Bulk Updater: https://wordpress.org/plugins/auto-image-attributes-from-filename-with-bulk-updater/ (version 4.9.1, installs, ratings by star, free and paid features, what the bulk updater does and its backup advice; read 2026-12-19). Last-updated 2026-09-01 from the factory research.
- Accessibility by UserWay: https://wordpress.org/plugins/userway-accessibility-widget/ (version 2.6.6, installs, ratings by star, the tested-up-to warning, sign-up, its claims; page copy of 2026-12-18). Last-updated 2025-12-08 from the factory research.
- WP Accessibility: https://wordpress.org/plugins/wp-accessibility/ (version 2.4.5, installs, ratings by star, requirements, its fixes and tools; page copy of 2026-12-18). Last-updated 2026-10-25 from the factory research.
- Equalize Digital Accessibility Checker: https://wordpress.org/plugins/accessibility-checker/ (version 1.54.0, installs, ratings by star, requirements, free features, the 12 fixes by name, paid features, where scans run; page copy of 2026-12-19).
- The five most-installed plugins of the category, three of them with a visitor toolbar (Ally, Accessibility by UserWay, Accessibility Widget by OneTap), and the low-star review themes with the linked reviews: factory `research/performant-accessibility-checker.md` (109 reviews, 2026-12-06); the linked reviews cited in §3 were reread on 2026-12-19.
- The WebAIM Million, February 2026 (95.9% of home pages with detected WCAG 2 failures; the six most common failure types; 52.8 errors on average on WordPress home pages): https://webaim.org/projects/million/ (page copy of 2026-12-18).
- axe-core: https://github.com/dequelabs/axe-core (MPL 2.0; incomplete results need manual review; supported browsers; page copy of 2026-11-06). Releases, 4.14.1 the latest: https://github.com/dequelabs/axe-core/releases (page copy of 2026-11-19) and https://data.jsdelivr.com/v1/packages/npm/axe-core (read 2026-12-19). File sizes of 4.14.1: https://data.jsdelivr.com/v1/packages/npm/axe-core@4.14.1 (read 2026-12-19).
- axe-core's API (`axe.run`, `runOnly` tags, `rules`, `resultTypes`, `iframes`, the result and node fields, impact values, the note on pages over 50,000 elements): https://github.com/dequelabs/axe-core/blob/develop/doc/API.md (page copy of 2026-12-03).
- axe-core's rules (ids, impacts, tags; 60 rules for WCAG 2.0 A and AA, 3 for 2.1, 1 for 2.2, 27 best practices; the WCAG 2.2 rule off by default): https://github.com/dequelabs/axe-core/blob/develop/doc/rule-descriptions.md (page copy of 2026-12-13).
- WCAG 2.2, a W3C Recommendation of 12 December 2024: https://www.w3.org/TR/WCAG22/ (page copy of 2026-12-18).
- What evaluation tools can and cannot do: https://www.w3.org/WAI/test-evaluate/tools/selecting/ (updated 13 May 2024; page copy of 2026-12-19).
- wordpress.org's detailed plugin guidelines (1: GPL-compatible libraries; 8: scripts included locally; 9: no implying legal compliance): https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ (read 2026-12-19).
- MPL 2.0 and the GPL: https://www.gnu.org/licenses/license-list.html (read 2026-12-19); minified JavaScript and telling recipients where the source is: https://www.mozilla.org/en-US/MPL/2.0/FAQ/ (questions 8 and 16; page copy of 2026-12-19).
- WordPress core: the `wp_content_img_tag` filter (since 6.0.0): https://developer.wordpress.org/reference/hooks/wp_content_img_tag/ (read 2026-12-19); `wp_filter_content_tags` (how the attachment id is found, when the cache is primed, the order of its steps): https://developer.wordpress.org/reference/functions/wp_filter_content_tags/ (page copy of 2026-12-03); the `determine_current_user` filter: https://developer.wordpress.org/reference/hooks/determine_current_user/ (read 2026-12-19); `wp_load_alloptions()` (loads and caches the autoloaded options): https://developer.wordpress.org/reference/functions/wp_load_alloptions/ (page copy of 2026-12-13); `is_post_type_viewable()` (since 4.4.0): https://developer.wordpress.org/reference/functions/is_post_type_viewable/ (read 2026-12-19).
