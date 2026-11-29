# Vendored front-end dependencies

Served from the template instead of a CDN, unmodified. Upgrade by replacing the files with a new pinned release
and checking them against the release's published SRI hashes.

| Directory | Package | Source | SHA-384 (SRI) |
| --- | --- | --- | --- |
| `bootstrap/` | Bootstrap 5.3.8 (MIT, `LICENSE`) | `npm bootstrap@5.3.8`: `dist/css/bootstrap.min.css`, `dist/js/bootstrap.bundle.min.js` | css `sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB`, js `FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI` |
| `bootstrap-icons/` | Bootstrap Icons 1.11.3 (MIT, `LICENSE`) | `npm bootstrap-icons@1.11.3`: `font/bootstrap-icons.min.css`, `font/fonts/*` | css `XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+` |
| `metacentrum/` | MetaCentrum design build | see `metacentrum/README.md` | `metacentrum/manifest.json` |

The minified files keep their `sourceMappingURL` comments; the maps are not shipped, so only browser developer tools request them (404).
