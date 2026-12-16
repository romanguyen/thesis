# Reskin template tests

## PHP behaviour tests (`make test`)

    php lib/tpl/reskin/tests/run.php

`bootstrap.php` builds a throw-away DokuWiki environment in the system temp directory (its own `conf/`,
`users.auth.php`, ACL and `data/`), loads the real DokuWiki core with the `reskin` template and the `projectcard`
plugin, and deletes everything at exit. The site's `conf/local.php`, accounts and content are never read, and no
DokuWiki API is mocked.
Every other plugin is switched off there (ComboStrap, Translation, vshare, gitonly), so the `style=bootstrap5` run
covers the style chooser and the CESNET fallback, not ComboStrap's own rendering; that was checked by hand.

`run.php` renders each variant in its own PHP process (default, `layout=top`, `layout=left`, `style=metacentrum`,
`style=bootstrap5` and an invalid value) for about 30 request types (home, news archive and articles, edit and
preview, revisions, search, admin, signed-in, ACL-denied, language fallback, ...) and checks the HTML output and the
template helpers:

| File | Covers |
| --- | --- |
| `run.php` | Request matrix, news list and cards, language pairing, dates, outages, home rows, analytics loading rules |
| `variants.php` | Page-ID parsing, layout and style variants, URL parameters |
| `navigation.php` | Navigation and section parsing, page models, native include and TOC state |
| `assets.php` | CSS and JS selection and order, file versions, palette and token rules, ComboStrap output filtering |
| `projectcard.php` | Project-card markers, headings, links and languages |
| `actions.php` | Native actions: revisions, old revisions, deleted pages, search, admin |
| `page-header.php` | MetaCentrum page header and breadcrumbs (MetaCentrum process only) |
| `fixtures/` | Sample wiki sources for the above |
