<?php

if (!defined('DOKU_INC')) {
    die();
}

require_once __DIR__ . '/i18n-config.php';
require_once __DIR__ . '/video-frames.php';
require_once __DIR__ . '/combo.php';

/**
 * Confines the ComboStrap plugin (`combo`) to the requests that use it (see inc/combo.php).
 * Combo overrides native syntax (bold, headings, paragraphs, tables, edit
 * markers) and has no setting to stop that, so on every other request the plugin is treated as disabled: native
 * pages parse and render exactly as without combo.
 *
 * Loaded from inc/preload.php. Combo requests:
 * - `components`: pages in the `demo` namespace (any language prefix), rendered by reskin with combo's wiki-syntax
 *   components (theme system off in conf/local.php, output filtered by inc/combo.php); plus combo's own routes:
 *   `fetch.php?drive=combo|combo-theme`, ajax `call=combo...` and `css.php` carrying combo's `combo-theme-enabled`
 *   flag (combo then serves its theme pages without template/core styles);
 * - `style`: the Bootstrap 5 style (`style=bootstrap5`) on a shown, current, localized page. Combo's theme system
 *   renders the whole page with the project theme `combo-theme/bootstrap5` (reskin's main.php does not run).
 *   Other actions (edit, search, login, revisions...) stay native and reskin renders them in the CESNET look.
 * Every combo request parses with separate parser cache keys, so native requests never reuse combo instructions.
 */

const RESKIN_COMBO_PAGE_PATTERN = '~^(?:[a-z]{2}:)?demo(?::|$)~';
const RESKIN_COMBO_THEME = 'bootstrap5';
const RESKIN_COMBO_HOOK_SEQUENCE = 1000; // combo registers at the default 0

/** Whether combo may run for this page or route; plain inputs so tests need no request. */
function reskin_combo_scope_matches(string $id, string $drive = '', string $call = '', bool $themeCss = false): bool
{
    return preg_match(RESKIN_COMBO_PAGE_PATTERN, $id) === 1 ||
        str_starts_with($drive, 'combo') ||
        str_starts_with($call, 'combo') ||
        $themeCss;
}

/** Whether combo renders the Bootstrap 5 style: shown current revisions of localized pages only. */
function reskin_combo_style_matches(string $id, string $style, mixed $do, bool $historical): bool
{
    $lang = explode(':', $id, 2)[0];
    return $style === 'bootstrap5' &&
        in_array($do, ['', 'show'], true) &&
        !$historical &&
        str_contains($id, ':') &&
        isset(RESKIN_I18N_LANGS[$lang]);
}

/**
 * Request-time settings for the Bootstrap 5 style; conf/local.php keeps the components-only defaults.
 * @return array{plugin:array<string,int|string>,lang:string}
 */
function reskin_combo_style_settings(string $id): array
{
    return [
        'plugin' => [
            'combo-conf-001' => 1, // theme system: combo renders the whole page
            'combo-conf-005' => RESKIN_COMBO_THEME,
            'bootstrapVersionStylesheet' => '5.3.8 - bootstrap',
            'defaultLayoutContainer' => 'xl',
            // Combo owns this page, so its heading, code and image rendering apply as designed. Its link mode stays off
            // as everywhere else: it drops query parameters (?layout=, ?style=) and writes obfuscated mailto: addresses.
            // Its highlight stays off (conf/local.php): it turns ''monospace'' into a light <mark>, unreadable in dark mode.
            'disableLink' => 1,
            'headingWikiEnable' => 1,
            'preformattedEnable' => 1,
            'imageEnable' => 1,
            'privateRailbar' => 1, // no combo admin railbar for anonymous visitors
            // Combo serves its bundled Bootstrap/Popper; anchor-js and Glide stay hard-coded CDN URLs in combo, which
            // inc/combo.php points at the reskin vendor/ copies.
            'useCDN' => 0
        ],
        // <html lang>, DokuWiki and combo strings follow the page language.
        'lang' => explode(':', $id, 2)[0]
    ];
}

/** Combo mode of the current request, decided once: '' (disabled), 'components' or 'style'. */
function reskin_combo_request_mode(): string
{
    static $mode = null;
    if ($mode !== null) {
        return $mode;
    }
    global $INPUT;
    if (!$INPUT) {
        return '';
    } // too early to know; not cached
    $id = getID('id', true);
    if (
        reskin_combo_style_matches(
            $id,
            $INPUT->str('style'),
            $INPUT->param('do', ''),
            $INPUT->has('rev') || $INPUT->has('at')
        )
    ) {
        return $mode = 'style';
    }
    $themeCss = str_ends_with($INPUT->server->str('SCRIPT_NAME'), '/css.php') && $INPUT->has('combo-theme-enabled');
    return $mode = reskin_combo_scope_matches($id, $INPUT->str('drive'), $INPUT->str('call'), $themeCss)
        ? 'components'
        : '';
}

/** True when the current request should run with combo enabled. */
function reskin_combo_request_active(): bool
{
    return reskin_combo_request_mode() !== '';
}

/**
 * PARSER_CACHE_USE: pages parsed with combo enabled (and the fragments they include) get their own cache files.
 * Metadata is different: `.meta` is shared and persistent, so a combo request reuses existing metadata instead of
 * re-rendering it in combo mode (native requests would keep that). The next native request refreshes stale metadata.
 */
function reskin_separate_combo_parser_cache($event): void
{
    $cache = $event->data;
    if ($cache->mode === 'metadata' && file_exists(metaFN($cache->page, '.meta'))) {
        $event->preventDefault();
        $event->result = true;
        return;
    }
    if (strpos($cache->key, '|combo') !== false) {
        return;
    }
    $cache->key .= '|combo';
    $cache->cache = getCacheName($cache->key, $cache->ext);
}

/**
 * ACTION_ACT_PREPROCESS, before combo (sequence 0): combo's theme and its `do=combo_*` actions render the page
 * before core checks read permission. Skip combo when the page is not readable; core then shows its denied page.
 */
function reskin_combo_require_read($event): void
{
    global $ID;
    if (auth_quickaclcheck($ID) < AUTH_READ) {
        $event->stopPropagation();
    }
}

/**
 * AJAX_CALL_UNKNOWN, before combo: combo's ajax fetchers (`call=combo&fetcher=page`) render any page without an ACL
 * check, and its search box is not part of the Bootstrap 5 frame, so refuse them all.
 */
function reskin_combo_refuse_ajax_fetchers($event): void
{
    global $INPUT;
    if ($INPUT->has('fetcher')) {
        $event->stopPropagation();
    }
}

/**
 * In-memory action component that the controller below adds to combo requests: plugin-load time is the first point
 * where a hook can be registered, and doku.php's pageinfo() may already parse before any template code runs.
 */
class action_plugin_reskincombo extends \dokuwiki\Extension\ActionPlugin
{
    public function getInfo()
    {
        return [
            'base' => 'reskincombo',
            'name' => 'reskin combo guard',
            'desc' =>
                'Separate parser cache, local libraries and video titles for combo requests (lib/tpl/reskin/inc/plugin-controller.php)'
        ];
    }

    public function register(\dokuwiki\Extension\EventHandler $controller)
    {
        $controller->register_hook(
            'ACTION_ACT_PREPROCESS',
            'BEFORE',
            null,
            'reskin_combo_require_read',
            null,
            -RESKIN_COMBO_HOOK_SEQUENCE
        );
        $controller->register_hook(
            'AJAX_CALL_UNKNOWN',
            'BEFORE',
            null,
            'reskin_combo_refuse_ajax_fetchers',
            null,
            -RESKIN_COMBO_HOOK_SEQUENCE
        );
        $controller->register_hook(
            'PARSER_CACHE_USE',
            'BEFORE',
            null,
            'reskin_separate_combo_parser_cache',
            null,
            -RESKIN_COMBO_HOOK_SEQUENCE
        );
        // Combo renders the Bootstrap 5 style without main.php; name its video frames when the page is rendered.
        $controller->register_hook('RENDERER_CONTENT_POSTPROCESS', 'AFTER', null, 'reskin_title_video_frames_event');
        // Local anchor-js and Glide on every combo request; after combo's own handlers (sequence 0).
        $controller->register_hook(
            'TPL_METAHEADER_OUTPUT',
            'BEFORE',
            null,
            'reskin_combo_local_head_libraries',
            null,
            RESKIN_COMBO_HOOK_SEQUENCE
        );
        // css.php of the Bootstrap 5 style: combo drops template styles; keep the style.ini palette.
        $controller->register_hook(
            'CSS_STYLES_INCLUDED',
            'BEFORE',
            null,
            'reskin_combo_keep_palette',
            null,
            RESKIN_COMBO_HOOK_SEQUENCE
        );
        $controller->register_hook(
            'RENDERER_CONTENT_POSTPROCESS',
            'AFTER',
            null,
            'reskin_combo_local_content_libraries',
            null,
            RESKIN_COMBO_HOOK_SEQUENCE
        );
        if (reskin_combo_request_mode() === 'style') {
            $controller->register_hook(
                'RENDERER_CONTENT_POSTPROCESS',
                'AFTER',
                null,
                'reskin_combo_style_home_heading',
                null,
                RESKIN_COMBO_HOOK_SEQUENCE
            );
        }
    }
}

class ReskinPluginController extends \dokuwiki\Extension\PluginController
{
    private bool $comboActive = false;

    public function __construct()
    {
        global $conf;
        parent::__construct();
        if (empty($this->masterList['combo'])) {
            return;
        }
        if (!reskin_combo_request_active()) {
            $this->masterList['combo'] = 0;
            return;
        }
        $this->comboActive = true;
        if (reskin_combo_request_mode() !== 'style') {
            return;
        }
        $settings = reskin_combo_style_settings(getID('id', true));
        $conf['plugin']['combo'] = array_replace($conf['plugin']['combo'] ?? [], $settings['plugin']);
        $conf['lang'] = $settings['lang'];
        // Combo turns every request parameter into a fetcher attribute and parses `style` as inline CSS; the
        // decision is made, so hide it (reskin_variant_context() asks reskin_combo_request_mode() instead).
        unset($_GET['style'], $_POST['style'], $_REQUEST['style']);
        // Combo reads the theme from <savedir>/combo/theme/bootstrap5; deployment links it there (`make serve` does it locally).
    }

    public function getList($type = '', $all = false)
    {
        $list = parent::getList($type, $all);
        if ($this->comboActive && $type === 'syntax') {
            // Combo's $variable templates would eat shell variables such as $USER in page text and code.
            $list = array_values(array_diff($list, ['combo_variable']));
        }
        if ($this->comboActive && $type === 'action') {
            $list[] = 'reskincombo';
        }
        return $list;
    }

    public function load($type, $name, $new = false, $disabled = false)
    {
        if ($this->comboActive && $type === 'action' && $name === 'reskincombo') {
            return $GLOBALS['DOKU_PLUGINS']['action']['reskincombo'] ??= new action_plugin_reskincombo();
        }
        return parent::load($type, $name, $new, $disabled);
    }
}
