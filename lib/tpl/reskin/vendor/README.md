# Vendored front-end dependencies

Served from the template instead of a CDN, unmodified. Upgrade by replacing the files with a new pinned release
and checking them against the release's published SRI hashes.

| Directory | Package | Source | SRI hash (SHA-384 unless marked) |
| --- | --- | --- | --- |
| `bootstrap/` | Bootstrap 5.3.8 (MIT, `LICENSE`) | `npm bootstrap@5.3.8`: `dist/css/bootstrap.min.css`, `dist/js/bootstrap.bundle.min.js` | css `sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB`, js `FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI` |
| `bootstrap-icons/` | Bootstrap Icons 1.11.3 (MIT, `LICENSE`) | `npm bootstrap-icons@1.11.3`: `font/bootstrap-icons.min.css`, `font/fonts/*` | css `XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+` |
| `metacentrum/` | MetaCentrum design build (Apache-2.0, `metacentrum-design-LICENSE.txt`) | see `metacentrum/README.md` | `metacentrum/manifest.json` |
| `anchor-js/` | AnchorJS 4.3.0 (MIT, `LICENSE`) | `npm anchor-js@4.3.0`: `anchor.min.js` | sha256 `LGOWMG4g6/zc0chji4hZP1d8RxR2bPvXMzl/7oPZqjs=` |
| `glide/` | Glide.js 3.5.2 (MIT, `LICENSE`) | `npm @glidejs/glide@3.5.2`: `dist/glide.min.js`, `dist/css/glide.core.min.css` | sha256 js `cXguqBvlUaDoW4nGjs4YamNC2mlLGJUOl64bhts/ztU=`, css `bmdlmBAVo1Q6XV2cHiyaBuBfe9KgYQhCrfQmoRq8+Sg=` |

The minified files keep their `sourceMappingURL` comments; the maps are not shipped, so only browser developer tools request them (404).

`anchor-js/` and `glide/` replace the cdn.jsdelivr.net URLs that ComboStrap v1.25.5 hard-codes (outline anchors in
`HeadingTag.php`, the carousel in `resources/snippet/js/carrousel.js`) whatever its `useCDN` setting; `inc/combo.php`
points combo at these copies. The files are byte-identical to the npm tarballs (`dist.integrity` checked against the
registry on 2026-12-03), so combo's own SHA-256 SRI hashes above still match. SHA-256 (hex): `anchor.min.js`
`2c6396306e20ebfcdcd1c8638b88593f577c4714766cfbd733397fee83d9aa3b`, `glide.min.js`
`71782ea81be551a0e85b89c68ece186a6342da694b18950e97ae1b86db3fced5`, `glide.core.min.css`
`6e6765981015a3543a5d5d9c1e2c9a06e05f7bd2a0610842adf426a11abcf928`. The anchor-js package ships no licence file:
`anchor-js/LICENSE` is the upstream repository's MIT text (github.com/bryanbraun/anchorjs, `master`); the 4.3.0 file
header reads "Copyright (c) 2020 Bryan Braun; Licensed MIT". Upgrade together with combo, matching its pinned URLs.
