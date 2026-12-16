# reskin template

DokuWiki template for the bilingual MetaCentrum prototype. It renders ordinary wiki pages in three looks and adds
what the MetaCentrum site needs on top of DokuWiki: a homepage, news and outage lists, a hardware drawer, language
routing with a fallback, dark mode and an analytics consent prompt. Installation and the content workflow are in the
[repository README](../../../README.md); the tests are described in [tests/README.md](tests/README.md).

## Styles and layouts

Two URL parameters choose the variant. Both are independent, and an unknown value falls back to the default.

| Parameter | Values | Effect |
| --- | --- | --- |
| `style` | `cesnet` (default), `metacentrum`, `bootstrap5` | The look |
| `layout` | `top` (default), `left` | Where the CESNET navigation is: a top menu, or a sidebar on the left |

- **CESNET** follows the CESNET brand manual and is built on Bootstrap 5.3. It has a light and a dark mode.
- **MetaCentrum** uses the MetaCentrum design system (Carbon-based web components in `vendor/metacentrum/`). It
  brings its own header and footer, so `layout` has no effect, and it is light only.
- **Bootstrap 5** is rendered by the ComboStrap plugin with the theme in `combo-theme/bootstrap5/`, as a comparison
  baseline of stock Bootstrap. It applies to shown pages only; editing, search, login and other actions fall back to
  the CESNET look.

The header has a Preferences menu with the same choice. `js/variant-links.js` keeps the chosen parameters on wiki
links and search forms, so the variant stays while browsing.

## How a page is rendered

1. DokuWiki loads `main.php` (pages and actions) or `detail.php` (media details).
2. `main.php` loads the function files through `inc/bootstrap.php` and registers the template's event handlers.
3. `reskin_request_state()` reads DokuWiki's request globals once. `reskin_handle_request()` sends a redirect when the
   address has no language prefix, or when the page is missing in the requested language (see below).
4. `reskin_page_context()` decides which regions the page shows (homepage sections, sidebar, top menu, hardware
   drawer) and which CSS and JS files it loads (`inc/assets.php`).
5. `main.php` prints the page shell and includes `head.php`, `header.php`, `topnav.php`, `sidebar.php` and
   `footer.php`. Repeated pieces are partials in `partials/`, printed with `reskin_render_partial()`; each partial
   sees only the model passed to it, and its expected shape is in the `@var` comment at its top. The MetaCentrum
   style uses the `design-*` partials, the others the plain ones.
6. The page body is DokuWiki's own HTML (`tpl_content()`). The template adds classes and accessible names to it
   through events (forms, video frames, search results) but does not rewrite the wiki syntax.

For the Bootstrap 5 style the request does not reach `main.php`: `inc/plugin-controller.php` (loaded from
`inc/preload.php`) lets ComboStrap run for that request, and ComboStrap renders the page with
`combo-theme/bootstrap5/`. On every other request ComboStrap is treated as disabled, so native pages parse and
render as if it were not installed. The only other place ComboStrap runs is the `demo` namespace, where its
components are used inside the reskin shell; `inc/combo.php` removes the parts of its output that would clash with
the template.

## Languages

Pages live under a language prefix: `cs:` (primary) and `en:`. The list is in `inc/i18n-config.php`.

- An address without a prefix (`doku.php?id=about:start`) redirects to the Czech page.
- A page missing in the requested language redirects to the other language with a notice in the requested one. The
  missing translation is written to DokuWiki's debug log when debug logging is on (`dontlog`).
- The same page name in both languages is the same page (`cs:about:contacts`, `en:about:contacts`); the language
  switcher and the `hreflang` links are built from that.
- The `wiki` and `playground` namespaces are DokuWiki's own and are not localized.
- Interface strings are in `inc/i18n-messages.php`, one array per language. DokuWiki's own interface (buttons,
  forms) follows the page language through the Translation plugin (`inc/translation.php`).

## Pages and files the template reads

Each ID below is used in both languages, with the language prefix added (`en:news:start`). The constants are in
`inc/i18n-config.php`.

| Page or media | Used for |
| --- | --- |
| `sidebar` | Navigation. The first-level list items are the top menu, their sub-lists the dropdowns; in the Left layout and on small screens the whole page is the sidebar. As in DokuWiki, the nearest `sidebar` in the page's namespace wins. |
| `footer` | Footer contact details |
| `hero` | Homepage introduction |
| `fragments:home_metric_cards` | Homepage cards, one list item per card: `Title\|Target page or URL\|Bootstrap icon class` |
| `fragments:home_metric_highlights` | Homepage numbers: `Number\|Label` |
| `fragments:home_stories` | Homepage story slider: `DD/MM\|YYYY\|Title\|Target page or URL\|Image` |
| `news:start` and `news:YYYY-MM-DD-name` | News archive with paging, and the homepage news card. The date comes from the page name, so no page has to be read to sort the list. |
| `outages:start` | Outage archive and the homepage outage card: each level-2 section is one outage, dated by its `**Window:**` line (Czech `**Termín:**`) |
| `resources:hardware:start` and media `hardware:catalog.json` | Cluster table with a Detail button per machine (`js/hardware-drawer.js`) |
| `variants:news`, `variants:it4i-elements` | Demonstration pages that show the homepage sections inline |

All pages are read through DokuWiki with the reader's ACL, so a page the reader may not see is simply left out. The
fragment pages explain their own format at the top.

## Files

| Path | Contents |
| --- | --- |
| `main.php`, `detail.php` | Page and media-detail entry points |
| `head.php`, `header.php`, `topnav.php`, `sidebar.php`, `footer.php` | Parts of the page shell; the header and footer hand over to the `design-*` partials in the MetaCentrum style |
| `partials/` | Reusable pieces (hero, update cards, stories, news entries, preferences); `design-*` for the MetaCentrum style |
| `inc/` | PHP functions, described below |
| `css/` | CESNET style: `tokens.css` (design tokens), `bootstrap-overrides.css`, `dokuwiki.css` (wiki content), `components.css`, `home.css`, `frames/left.css` (Left layout); `layouts/metacentrum.css` adapts DokuWiki markup to the MetaCentrum design; `palette.less` turns the colours from `style.ini` into CSS variables |
| `js/` | Small scripts without a build step, each loaded only where it is needed (`reskin_script_paths()` in `inc/assets.php`) |
| `style.ini` | Brand colours; they can also be changed under Admin > Template Style Settings |
| `combo-theme/bootstrap5/` | ComboStrap theme of the Bootstrap 5 style |
| `vendor/` | Bootstrap, Bootstrap Icons, AnchorJS, Glide and the MetaCentrum design build ([vendor/README.md](vendor/README.md)) |
| `img/`, `fonts/` | Logos, hero image and icons ([img/README.md](img/README.md)); Source Sans 3 and Source Code Pro |
| `tests/` | PHP tests ([tests/README.md](tests/README.md)) |

### inc/

| File | Contents |
| --- | --- |
| `bootstrap.php` | Loads the other files; nothing runs there |
| `i18n-config.php` | Languages, page IDs the template depends on, pages analytics may report |
| `page-context.php` | Variant from the URL, request routing and redirects, which regions a page shows |
| `localized-pages.php` | Page-ID parsing and the ACL-aware lookup with language fallback |
| `links.php` | Links that keep the variant, language switcher, `hreflang` |
| `navigation.php` | Top menu and sidebar built from the rendered `sidebar` page |
| `title-resolver.php` | Page and browser-tab titles |
| `home-data.php` | Homepage models from the fragment pages |
| `news.php`, `outages.php`, `dates.php`, `wiki-sections.php` | News and outage lists, date parsing and formatting, splitting wiki source into sections |
| `view.php` | Partial rendering and the models of the header, footer and page content |
| `assets.php` | CSS and JS files for each variant, with a file-time version in the URL |
| `plugin-controller.php`, `combo.php` | Where ComboStrap may run, and the filtering of its output |
| `translation.php` | Bridge to the Translation plugin |
| `form-classes.php` | Bootstrap classes on DokuWiki's forms (CESNET style) |
| `video-frames.php` | Accessible names for embedded videos (vshare plugin) |
| `i18n-messages.php` | Interface strings |

## Common changes

- **Colours.** Edit the `__brand_*__`, `__theme_color__` and `__link__` values in `style.ini`, then empty
  `data/cache`, because ComboStrap caches whole Bootstrap 5 pages with the colour written into them. The MetaCentrum
  style keeps its own tokens.
- **Interface text.** Add or change the key in both languages in `inc/i18n-messages.php`.
- **Another language.** Add it to `RESKIN_I18N_LANGS` in `inc/i18n-config.php`, add its strings to
  `inc/i18n-messages.php` and its pages under the new prefix in the content repository.
- **Analytics.** The Matomo address and site ID are set in `js/analytics.js`; see the repository README.
- **MetaCentrum design update.** Rebuild the bundle with `vendor/metacentrum/build.mjs`
  ([vendor/metacentrum/README.md](vendor/metacentrum/README.md)).
