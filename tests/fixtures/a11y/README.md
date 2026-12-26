# Product fixture (SPEC §10)

Seeds `perfa11y_pages`, `perfa11y_findings` and the media library directly, for the screen budgets:
2,000 pages, 40,000 findings (20 a page, spread over the rules in `data/rules.json`) and 20,000 image
attachments without files, of which 5,000 lack alt text.

```bash
bin/dev wp eval-file wp-content/plugins/performant-accessibility-checker/tests/fixtures/a11y/seed.php
```

Running it clears the fixture's rows and our findings table first, then seeds. `tests/phpunit/Admin/BudgetTest.php`
includes `seed.php` and asserts the query counts; server time is asserted only when `PERFA11Y_NIGHTLY=1`.

`perfa11y_fixture_terms( 2000 )` adds 2,000 `category` terms, each with one published fixture post (the archive batch
budget). `perfa11y_fixture_seed()` takes `$archives`: that many of the 2,000 page rows are `term` rows (`category`)
instead of `post` rows; `BudgetTest` passes 200. `perfa11y_fixture_clear()` removes the terms and posts too.
