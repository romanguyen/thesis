# Pinned MetaCentrum shell

| File | Origin |
| --- | --- |
| `mc-elements.js` | Unmodified `dist/` output: `mc-header`/`mc-footer`, Lit runtime, shadow-scoped Carbon header styles, embedded artwork |
| `tokens.css` | Unmodified `dist/tokens/variables.css` (`--mc-*`) |
| `foundation.css` | Unmodified `dist/foundation.css` (Carbon reset and theme) |
| `components.css` | Compiled from `components.scss`: the design's `dist/index.css`, the Carbon list/link/type styles it does not compile, and native DokuWiki markup mapped onto those classes with `@extend` |

Licence: Apache License 2.0, copyright 2026 Kateřina Čepelková. `metacentrum-design-LICENSE.txt` is the design
repository's `LICENSE` (copied at commit `e39897d`); the repository has no `NOTICE` file. The build is from commit
`30de28a`. The `*-LICENSE.txt` files of Lit and Carbon cover the parts bundled from them.

Only the MetaCentrum style loads these files. The source map of `mc-elements.js` is not shipped, so its
`sourceMappingURL` gives a 404 in browser developer tools only. The design's React components are not used, only
its Lit web components.

## Updating

Export the chosen revision of the design repository to a scratch directory and run `node build.mjs <scratch copy>`.
It uses the design's lockfile, copies its output unmodified, compiles `components.scss` and records every hash in
`manifest.json`. It refuses to build inside a checkout. Never patch the generated files: wiki URLs, authentication,
search/preferences, the home-link logo, the skip target and the page offset belong to the native PHP models, the
design partials, `js/design-header.js` and `css/layouts/metacentrum.css`.

The current build (`30de28a`) renders `mc-header` as a sidebar (a top bar below 66rem); it has no `home-href` and
needs no overflow handling.
