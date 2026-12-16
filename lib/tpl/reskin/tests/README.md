# Reskin template tests

## PHP behaviour tests (`make test`)

    php lib/tpl/reskin/tests/run.php

`bootstrap.php` builds a throw-away DokuWiki environment in the system temp directory (its own `conf/`,
`users.auth.php`, ACL and `data/`), loads the real DokuWiki core with the `reskin` template and the `projectcard`
plugin, and deletes everything at exit. The site's `conf/local.php`, accounts and content are never read, and no
DokuWiki API is mocked.

`run.php` renders each variant in its own PHP process (default, `layout=top`, `layout=left`, `style=metacentrum`,
`style=bootstrap5` and an invalid value) for about 30 request types (home, news archive and articles, edit and
preview, revisions, search, admin, signed-in, ACL-denied, language fallback, ...) and checks the HTML output and the
template helpers:

| File | Covers |
| --- | --- |
| `run.php` | Request matrix, news list and cards, language pairing, dates, outages, home rows, analytics loading rules |
| `m2.php` | Page-ID parsing, layout and style variants, URL parameters |
| `m3.php` | Navigation and section parsing, page models, native include and TOC state |
| `m4.php` | CSS and JS selection and order, file versions, palette and token rules, ComboStrap output filtering |
| `m5.php` | Project-card markers, headings, links and languages |
| `m6.php` | Native actions: revisions, old revisions, deleted pages, search, admin |
| `page-header.php` | MetaCentrum page header and breadcrumbs (MetaCentrum process only) |
| `fixtures/` | Sample wiki sources for the above |

## Browser checks (optional, manual)

They need Node.js, the [agent-browser](https://github.com/vercel-labs/agent-browser) command-line browser with
Chromium, and a running local wiki with the content repository configured (`make serve`). They do not change wiki
pages, except `capture-browser.mjs`, which opens `do=edit`; run that one only against a disposable copy.

    node lib/tpl/reskin/tests/check-smoke.mjs http://127.0.0.1:8000 /tmp/smoke --feature=header --layout=metacentrum
    # features: header, search, slider, tokens, hardware, components

| Script | Purpose |
| --- | --- |
| `check-smoke.mjs` | Small feature checks at 1366 px light and 390 px dark |
| `check-hardware.mjs` | Hardware table and detail drawer, including failure cases |
| `check-modes.mjs` | Print and JavaScript-disabled rendering |
| `check-integration.mjs` | Older Top-layout matrix (contrast, breakpoints, keyboard) |
| `capture-browser.mjs`, `capture-layout.mjs` | Screenshot and computed-style capture |
| `compare-browser.mjs`, `compare-layout.mjs` | Compare two captures |
| `browser-support.mjs` | Shared browser session and transport code |

`make test-js` runs `browser-support.test.mjs` and `browser-transport.test.mjs`, which test this tooling without a
browser by using a fake `agent-browser` executable.

Passing checks do not replace looking at the screenshots.
