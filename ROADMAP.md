# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, the two tables, the accessibility lab (§12), `bin/build-rules` and `data/rules.json` with `Rules` reading the rule ids from it, F1, F2, F3, the Pages tab (F4), the scan buttons and the status header's red and cap lines (F7). Milestone 2: the copy in `Rules`, F4 (the Issues tab, the page view, ignoring) and the other lines of the status header. Milestone 3: F5 and F6. Milestone 4: WP-CLI, Copy diagnostics, the multisite suite and the conflict set. Open questions 1 and 3 touch milestone 1, question 4 milestone 3, question 2 milestone 4.

**Then: v0.2** (SPEC §7 "Scope in v0.2", and every **v0.2** row of the parity table in SPEC §4). v0.2 issues do not wait for a release of v0.1 (Mike, 2026-12-25): the planner fills the queue with both, v0.1 first by priority, then oldest.

**Build order, v0.2** (after the v0.1 milestones; SPEC §8b): Milestone 5: F11 (the scan's width and the `scan_width` column, with its upgrade in §14) and F10 (archive rows in the page list). Milestone 6: F8 (the six more fixes, each with its preview). Milestone 7: F9 (results in the editors) and F12 (the media library's column and search). Open question 7 touches milestone 5, question 6 milestone 7, question 5 F12.

**Later: v0.3** (SPEC §7 "Scope in v0.3", banked `priority:3` work): the `lang`/`dir` and scalable-viewport fixes (WordPress 6.9 and later) and "Show on page" in the page view. Skip link, focus outline, underlined links, new-tab warning, empty-search error, table fixes and logged-in scans are not doing (SPEC §4 and §7).

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships). What v0.2 leaves out is in SPEC §7, "Not doing in v0.2".
