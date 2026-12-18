<?php

if (!defined('DOKU_INC')) {
    die();
}

/**
 * ComboStrap (plugin `combo`) is used for its wiki-syntax components only; reskin owns the page shell and
 * Bootstrap. Combo has no setting for the output removed here.
 * Combo itself only runs on the requests selected in inc/plugin-controller.php (demo pages; the Bootstrap 5 style is
 * rendered by combo's own theme and never reaches this shell unless combo declines the page); everywhere else it is
 * disabled, so native pages are untouched. Everything below does nothing when combo is disabled. The separate
 * parser cache for combo requests is registered earlier, in inc/plugin-controller.php. Dependencies on
 * combo v1.25.5:
 * - the `snippet-bootstrap-cs` class on every Bootstrap/Popper/jQuery head entry (Snippet::getClass);
 * - page-menu item classes in the `ComboStrap\` namespace, and BacklinkMenuItem standing in for native Backlink;
 * - the meta names listed in reskin_combo_foreign_meta();
 * - combo's section-edit buttons in its own format carry no `secid` (core requires it);
 * - the `ano`, `minimal-front` and `combo-theme-enabled` flags combo appends to the css.php link: for anonymous
 *   visitors they cut css.php from ~51 KB to ~5 KB (DokuWiki core, template and plugin styles);
 * - with `combo-theme-enabled`, combo's CSS_STYLES_INCLUDED handler drops every file under lib/tpl, so
 *   reskin_combo_keep_palette() puts the palette (css/palette.less) back for the Bootstrap 5 style;
 * - combo's snippet scripts for the removed menu items, appended to the page body (non-strap templates) as
 *   `<script class="snippet-backlink|metadata|quality-cs">`;
 * - combo's TPL_TOC_RENDER handler, which replaces the TOC with ids that do not match the native headings;
 * - the CDN URLs in RESKIN_COMBO_LOCAL_LIBRARIES, combo's inline `snippet-combo-loader-cs` script defining
 *   `combos.loader.loadExternalScript|loadExternalStylesheet(url, integrity, class, callback)`, used by carrousel.js.
 * tests/assets.php pins these; re-check them on every combo update.
 */

const RESKIN_COMBO_BOOTSTRAP_CLASS = 'snippet-bootstrap-cs';

/**
 * Libraries combo loads from cdn.jsdelivr.net whatever its useCDN setting, served from vendor/ instead (vendor/README.md;
 * byte-identical, so combo's SRI hashes still match): anchor-js, attached by HeadingTag to pages with outline headings
 * (a head entry in the Bootstrap 5 style, a content snippet on demo pages), and Glide, which combo's carrousel.js
 * fetches at run time through combos.loader.
 */
const RESKIN_COMBO_LOCAL_LIBRARIES = [
    'https://cdn.jsdelivr.net/npm/anchor-js@4.3.0/anchor.min.js' => 'anchor-js/anchor.min.js?v=4.3.0',
    'https://cdn.jsdelivr.net/npm/@glidejs/glide@3.5.2/dist/glide.min.js' => 'glide/glide.min.js?v=3.5.2',
    'https://cdn.jsdelivr.net/npm/@glidejs/glide@3.5.2/dist/css/glide.core.min.css' =>
        'glide/glide.core.min.css?v=3.5.2'
];
const RESKIN_COMBO_LOCAL_LOADER_CLASS = 'reskin-combo-local-libraries';

/** Register once per request, before tpl_metaheaders() and the page menu run. */
function reskin_register_combo_guards(): void
{
    global $EVENT_HANDLER;
    static $done = false;
    if ($done || !$EVENT_HANDLER || !reskin_combo_request_active()) {
        return;
    }
    $done = true;
    $EVENT_HANDLER->register_hook(
        'TPL_METAHEADER_OUTPUT',
        'BEFORE',
        null,
        'reskin_drop_combo_head_entries',
        null,
        RESKIN_COMBO_HOOK_SEQUENCE
    );
    // Same event, before combo (sequence 0) and after it: keep the native TOC.
    $EVENT_HANDLER->register_hook(
        'TPL_TOC_RENDER',
        'BEFORE',
        null,
        'reskin_keep_native_toc',
        'save',
        -RESKIN_COMBO_HOOK_SEQUENCE
    );
    $EVENT_HANDLER->register_hook(
        'TPL_TOC_RENDER',
        'BEFORE',
        null,
        'reskin_keep_native_toc',
        'restore',
        RESKIN_COMBO_HOOK_SEQUENCE
    );
    $EVENT_HANDLER->register_hook(
        'HTML_SECEDIT_BUTTON',
        'BEFORE',
        null,
        'reskin_drop_combo_secedit_button',
        null,
        RESKIN_COMBO_HOOK_SEQUENCE
    );
    $EVENT_HANDLER->register_hook(
        'RENDERER_CONTENT_POSTPROCESS',
        'AFTER',
        null,
        'reskin_drop_combo_menu_snippets',
        null,
        RESKIN_COMBO_HOOK_SEQUENCE
    );
    $EVENT_HANDLER->register_hook(
        'MENU_ITEMS_ASSEMBLY',
        'AFTER',
        null,
        'reskin_drop_combo_menu_items',
        null,
        RESKIN_COMBO_HOOK_SEQUENCE
    );
}

/** True for the meta tags combo adds on every page (generator, social cards, app names, CSP). */
function reskin_combo_foreign_meta(array $meta): bool
{
    $name = strtolower($meta['name'] ?? '');
    $property = strtolower($meta['property'] ?? '');
    $httpEquiv = strtolower($meta['http-equiv'] ?? '');
    return in_array($name, ['generator', 'application-name', 'apple-mobile-web-app-title'], true) ||
        str_starts_with($name, 'twitter:') ||
        str_starts_with($property, 'og:') ||
        str_starts_with($property, 'fb:') ||
        $httpEquiv === 'content-security-policy';
}

/** TPL_METAHEADER_OUTPUT: combo's Bootstrap/Popper entries (reskin loads its own 5.3.8) and its meta tags. */
function reskin_drop_combo_head_entries($event): void
{
    foreach ($event->data as $type => $entries) {
        if (!is_array($entries)) {
            continue;
        }
        $event->data[$type] = array_values(
            array_filter(
                array_map(function ($entry) use ($type) {
                    if (
                        is_array($entry) &&
                        $type === 'link' &&
                        isset($entry['href']) &&
                        strpos($entry['href'], 'css.php') !== false
                    ) {
                        $entry['href'] = preg_replace(
                            '/&(?:amp;)?(?:ano|minimal-front|combo-theme-enabled)(?=&|$)/',
                            '',
                            $entry['href']
                        );
                    }
                    return $entry;
                }, $entries),
                function ($entry) use ($type) {
                    if (!is_array($entry)) {
                        return true;
                    }
                    if (strpos((string) ($entry['class'] ?? ''), RESKIN_COMBO_BOOTSTRAP_CLASS) !== false) {
                        return false;
                    }
                    return !($type === 'meta' && reskin_combo_foreign_meta($entry));
                }
            )
        );
    }
}

/** Template stylesheet that turns the style.ini palette into --reskin-brand-* variables (listed in style.ini). */
const RESKIN_PALETTE_STYLESHEET = 'css/palette.less';

/**
 * CSS_STYLES_INCLUDED, after combo (sequence 0): the Bootstrap 5 style's css.php carries `combo-theme-enabled`, for
 * which combo removes all template styles. Its theme.css (via css/tokens.css) needs the palette, so add it back.
 */
function reskin_combo_keep_palette($event): void
{
    global $INPUT;
    if (($event->data['mediatype'] ?? '') !== 'all' || !$INPUT->has('combo-theme-enabled')) {
        return;
    }
    $event->data['files'][DOKU_INC . 'lib/tpl/reskin/' . RESKIN_PALETTE_STYLESHEET] = DOKU_BASE . 'lib/tpl/reskin/';
}

/** MENU_ITEMS_ASSEMBLY: combo's page-menu items; its BacklinkMenuItem replaces native Backlink, so restore that. */
function reskin_drop_combo_menu_items($event): void
{
    $items = [];
    foreach ($event->data['items'] as $item) {
        if (strpos(get_class($item), 'ComboStrap\\') !== 0) {
            $items[] = $item;
        } elseif (get_class($item) === 'ComboStrap\\BacklinkMenuItem') {
            $items[] = new \dokuwiki\Menu\Item\Backlink();
        }
    }
    $event->data['items'] = $items;
}

/** HTML_SECEDIT_BUTTON: combo adds a second button per section without `secid`; keep only the native one. */
function reskin_drop_combo_secedit_button($event): void
{
    if (isset($event->data['secid'])) {
        return;
    }
    $event->preventDefault();
    $event->result = '';
}

/** TPL_TOC_RENDER: combo's handler (sequence 0) replaces the TOC; save it before and put it back after. */
function reskin_keep_native_toc($event, $step): void
{
    static $native = null;
    if ($step === 'save') {
        $native = $event->data;
    } elseif ($native !== null) {
        $event->data = $native;
        $native = null;
    }
}

/** RENDERER_CONTENT_POSTPROCESS: combo appends the scripts of its menu items (removed above) to the page body. */
function reskin_drop_combo_menu_snippets($event): void
{
    if (($event->data[0] ?? '') !== 'xhtml' || !is_string($event->data[1] ?? null)) {
        return;
    }
    $event->data[1] = preg_replace(
        '~<script class="snippet-(?:backlink|metadata|quality)-cs"[^>]*>.*?</script>\s*~s',
        '',
        $event->data[1]
    );
}

/** Local URL of the vendored copy of a combo CDN library, or null for any other URL. */
function reskin_combo_local_library(string $url): ?string
{
    $path = RESKIN_COMBO_LOCAL_LIBRARIES[$url] ?? null;
    return $path === null ? null : DOKU_BASE . 'lib/tpl/reskin/vendor/' . $path;
}

/** Inline script placed right after combo's loader: its run-time CDN requests (Glide) get the local URLs. */
function reskin_combo_local_loader_script(): string
{
    $local = [];
    foreach (array_keys(RESKIN_COMBO_LOCAL_LIBRARIES) as $url) {
        $local[$url] = reskin_combo_local_library($url);
    }
    return '(function (loader, local) { if (!loader) return; ["loadExternalScript", "loadExternalStylesheet"].forEach(function (name) {' .
        ' var load = loader[name]; if (typeof load !== "function") return;' .
        ' loader[name] = function (url) { var args = Array.prototype.slice.call(arguments);' .
        ' if (Object.prototype.hasOwnProperty.call(local, url)) args[0] = local[url]; return load.apply(this, args); }; });' .
        ' })(window.combos && window.combos.loader, ' .
        json_encode($local, JSON_HEX_TAG | JSON_HEX_AMP) .
        ');';
}

/** TPL_METAHEADER_OUTPUT (all combo requests): local anchor-js, and the loader script after combo's loader entry. */
function reskin_combo_local_head_libraries($event): void
{
    foreach (['script' => 'src', 'link' => 'href'] as $type => $attribute) {
        if (!is_array($event->data[$type] ?? null)) {
            continue;
        }
        $entries = [];
        foreach ($event->data[$type] as $entry) {
            if (
                is_array($entry) &&
                is_string($entry[$attribute] ?? null) &&
                ($local = reskin_combo_local_library($entry[$attribute])) !== null
            ) {
                $entry[$attribute] = $local;
            }
            $entries[] = $entry;
            if (
                $type === 'script' &&
                is_array($entry) &&
                strpos((string) ($entry['class'] ?? ''), 'snippet-combo-loader-cs') !== false
            ) {
                $entries[] = [
                    'class' => RESKIN_COMBO_LOCAL_LOADER_CLASS,
                    '_data' => reskin_combo_local_loader_script()
                ];
            }
        }
        $event->data[$type] = $entries;
    }
}

/** RENDERER_CONTENT_POSTPROCESS (all combo requests): the same for snippets combo appends to the content (demo pages). */
function reskin_combo_local_content_libraries($event): void
{
    if (($event->data[0] ?? '') !== 'xhtml' || !is_string($event->data[1] ?? null)) {
        return;
    }
    $html = $event->data[1];
    foreach (array_keys(RESKIN_COMBO_LOCAL_LIBRARIES) as $url) {
        $html = str_replace('"' . $url . '"', '"' . reskin_combo_local_library($url) . '"', $html);
    }
    if (strpos($html, RESKIN_COMBO_LOCAL_LOADER_CLASS) === false) {
        $html =
            preg_replace_callback(
                '~<script class="snippet-combo-loader-cs">.*?</script>~s',
                static function (array $m): string {
                    return $m[0] .
                        '<script class="' .
                        RESKIN_COMBO_LOCAL_LOADER_CLASS .
                        '">' .
                        reskin_combo_local_loader_script() .
                        '</script>';
                },
                $html,
                1
            ) ?? $html;
    }
    $event->data[1] = $html;
}

/**
 * RENDERER_CONTENT_POSTPROCESS, Bootstrap 5 style only: the language homepages have no H1 in their wiki text (the other
 * styles show the `<lang>:hero` fragment's heading above it), so the page had none. Prepend that fragment's first
 * heading to the homepage's rendered content, once per request; nothing when the content already has an H1.
 */
function reskin_combo_style_home_heading($event): void
{
    global $ID, $conf;
    static $done = false;
    if ($done || ($event->data[0] ?? '') !== 'xhtml' || !is_string($event->data[1] ?? null)) {
        return;
    }
    [$lang, $page] = array_pad(explode(':', (string) $ID, 2), 2, '');
    if ($page !== $conf['start'] || !isset(RESKIN_I18N_LANGS[$lang]) || stripos($event->data[1], '<h1') !== false) {
        return;
    }
    $title = trim((string) p_get_first_heading($lang . ':hero'));
    if ($title === '') {
        return;
    }
    $done = true;
    // Combo's heading classes, so it looks like the H1 of every other page in this style.
    $event->data[1] = '<h1 class="outline-heading-cs heading-cs">' . hsc($title) . "</h1>\n" . $event->data[1];
}
