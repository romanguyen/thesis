# DokuWiki template for the MetaCentrum websites

Code of the bachelor's thesis *Dokuwiki style for the MetaCentra website*, Faculty of Informatics, Masaryk University,
2026. Author: Duong Nguyen Hoang.

This repository is a complete DokuWiki installation (release 2026-07-14d "Mort") with a custom template and two
plugins that make it a bilingual (Czech/English) prototype of the MetaCentrum websites. Pages and media are kept in
the separate `dokuwiki-content` repository and reach the server only through Git.

## What is in this repository

**Written for this thesis**

| Path | Purpose |
| --- | --- |
| `lib/tpl/reskin/` | The `reskin` template: CESNET, MetaCentrum and Bootstrap 5 styles, Top and Left layouts, homepage, news, outages, hardware drawer, language switching, dark mode, analytics consent ([README](lib/tpl/reskin/README.md)) |
| `lib/tpl/reskin/tests/` | Template tests (PHP, against the real DokuWiki APIs) |
| `lib/tpl/reskin/combo-theme/bootstrap5/` | ComboStrap theme used by the Bootstrap 5 style |
| `lib/plugins/projectcard/` | `~~PROJECT~~` syntax for project cards ([README](lib/plugins/projectcard/README.md)) |
| `lib/plugins/gitonly/` | Blocks page and media changes in the browser, so content changes only through Git ([README](lib/plugins/gitonly/README.md)) |
| `deploy/` | Server script that pulls the content repository and rebuilds the search index ([README](deploy/README.md)) |
| `inc/preload.php` | Loads the template's plugin controller, which limits ComboStrap to the pages that use it |
| `conf/local.php.dist` | Example configuration with the project's settings added to the upstream example |
| `README.md`, `Makefile`, `.gitignore` | This file, helper commands, ignore rules |

**Third-party code, included unmodified so the wiki runs**

| Path | Package | Licence |
| --- | --- | --- |
| everything else (`inc/`, `bin/`, `lib/exe/`, the bundled plugins in `lib/plugins/`, `lib/tpl/dokuwiki/`, `vendor/`, ...) | DokuWiki core, bundled plugins and default template | GPL 2, `COPYING` |
| `lib/plugins/combo/` | ComboStrap 1.25.5 | GPL 2, `LICENSE` |
| `lib/plugins/sqlite/` | sqlite plugin (needed by ComboStrap) | GPL 2, `README` |
| `lib/plugins/translation/` | Translation plugin | GPL 2, `README` |
| `lib/plugins/vshare/` | Video Sharing Site plugin | GPL 2, `README` |
| `lib/tpl/reskin/fonts/` | Source Sans 3, Source Code Pro | SIL Open Font License, `OFL.txt` |
| `lib/tpl/reskin/vendor/` | Bootstrap 5.3.8, Bootstrap Icons 1.11.3, AnchorJS 4.3.0, Glide 3.5.2 (MIT); MetaCentrum design build (Apache 2.0) | [vendor/README.md](lib/tpl/reskin/vendor/README.md) |

`README` and `SECURITY.md` are DokuWiki's own files.

## Requirements

- PHP 8.2 or newer with the `intl`, `pdo_sqlite`, `mbstring`, `xml` and `gd` extensions (`intl` and `pdo_sqlite`
  are used by ComboStrap for the Bootstrap 5 style)
- Node.js, only to rebuild the MetaCentrum design bundle (`lib/tpl/reskin/vendor/metacentrum/build.mjs`)
- Git, for the content workflow

## Running locally

Put both repositories side by side; the folder names matter, because `conf/local.php.dist` refers to
`../dokuwiki-content`:

    parent/
      dokuwiki/           (this repository)
      dokuwiki-content/   (pages and media)

1. Start the built-in PHP server from this directory:

       make serve            # http://localhost:8000

   It first creates the `data/combo/theme/bootstrap5` link that ComboStrap needs, then runs
   `php -S localhost:8000 index.php`. Without `make`, run the two commands from the `Makefile`. The built-in server
   ignores `.htaccess`, so use it only on your own machine.

2. Open <http://localhost:8000/install.php> and create the administrator account. The installer writes
   `conf/local.php`, `conf/users.auth.php` and `conf/acl.auth.php`, which are not in Git.

3. Copy the project settings from `conf/local.php.dist` into `conf/local.php` and uncomment them: the `reskin`
   template, the content paths (`datadir`, `mediadir`), the translation and vshare settings and the ComboStrap block.
   The ComboStrap block is required whenever the plugin is installed. Locally the `gitonly` plugin is off, so a page
   saved in the browser changes the files in `dokuwiki-content`; set `$conf['plugin']['gitonly']['enforce'] = 1` to
   try the server behaviour.

4. Build the search index for the content:

       php bin/indexer.php

The variants can be switched in the page header or with `?layout=top|left` and `?style=cesnet|metacentrum|bootstrap5`.

## Tests

    make test       # php lib/tpl/reskin/tests/run.php

The PHP tests start DokuWiki with a temporary configuration and storage; they never read `conf/local.php`, accounts
or content. The test files are described in [lib/tpl/reskin/tests/README.md](lib/tpl/reskin/tests/README.md).
The content repository has its own checks, which also run in its GitHub Actions.

The browser measurements of the thesis evaluation (Appendix A, Python with Playwright) were one-off scripts and are
not part of this repository.

## Content and deployment

Pages (`data/pages/{cs,en}`) and media are edited in `dokuwiki-content` and merged through pull requests checked by
CI. On the demonstration server, `deploy/content-pull.sh` runs every five minutes: it fast-forwards the server's clone
of the content repository and runs the indexer. The `gitonly` plugin and file permissions stop changes from the
browser. See [deploy/README.md](deploy/README.md).

## Analytics

`lib/tpl/reskin/js/analytics.js` loads Matomo from `https://metacentrum-matomo.duckdns.org` (site ID 1), the
author's own instance for the prototype; it is not run by MetaCentrum or CESNET. It runs only after the visitor
accepts the consent banner and never on `localhost`. Change both URLs in that file before using the template on
another site.

## Licence

The template (`lib/tpl/reskin/`), the `projectcard` and `gitonly` plugins, `deploy/` and `inc/preload.php` are under
the MIT licence (see the `LICENSE` files in the template and plugins). DokuWiki is under GPL 2 (`COPYING`); bundled
third-party code keeps its own licence (see above). Logos and images in `lib/tpl/reskin/img/` belong to
CESNET/MetaCentrum ([provenance](lib/tpl/reskin/img/README.md)).
