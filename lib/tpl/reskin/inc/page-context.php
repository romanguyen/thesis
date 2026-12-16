<?php

if (!defined('DOKU_INC')) {
    die();
}

/** Selectable looks; `layout` only chooses where CESNET's navigation lives. */
const RESKIN_STYLES = ['cesnet', 'metacentrum', 'bootstrap5'];

/**
 * Layout (top|left) and style (cesnet|metacentrum|bootstrap5) are independent URL inputs.
 * Unknown values fall back to Top and CESNET.
 * @return array{layout:string,style:string}
 */
function reskin_layout_variant(string $layout, string $style = ''): array
{
    $layout = strtolower(trim($layout));
    $style = strtolower(trim($style));
    if (!in_array($style, RESKIN_STYLES, true)) {
        $style = 'cesnet';
    }
    if (!in_array($layout, ['left', 'top'], true)) {
        $layout = 'top';
    }
    return ['layout' => $layout, 'style' => $style];
}

/**
 * Frame the reskin shell renders: MetaCentrum brings its own header/footer (frame `metacentrum`, used by
 * css/layouts/metacentrum.css and the body/site classes), otherwise the layout. Bootstrap 5 reaches the shell only as a
 * fallback (requests ComboStrap does not render) and then uses the CESNET frame of the selected layout.
 */
function reskin_variant_frame(array $variant): string
{
    return $variant['style'] === 'metacentrum' ? 'metacentrum' : $variant['layout'];
}

/** The current request's variant, computed once. */
function reskin_variant_context(): array
{
    global $INPUT;
    static $variant;
    // A Bootstrap 5 request that combo declined (e.g. a missing page) reaches the shell without `style`, see plugin-controller.php.
    if (!is_array($variant)) {
        $variant = reskin_layout_variant(
            $INPUT->str('layout'),
            reskin_combo_request_mode() === 'style' ? 'bootstrap5' : $INPUT->str('style')
        );
    }
    return $variant;
}

/** An anonymous visitor viewing a missing page: the body shows the not-found text (main.php) and the tab title says so. */
function reskin_shows_missing_page(): bool
{
    global $ACT, $INFO, $INPUT;
    return $ACT === 'show' && empty($INFO['exists']) && $INPUT->server->str('REMOTE_USER') === '';
}

/**
 * Reads DokuWiki's request globals once, so the rest of request preparation takes plain inputs and is testable.
 * @return array{id:string,action:mixed,historical:bool,anonymous:bool,variant:array{layout:string,style:string},fallback_from:string,news_page:int,start:string,sidebar:string}
 */
function reskin_request_state(): array
{
    global $ID, $ACT, $INPUT, $conf, $REV, $DATE_AT;
    return [
        'id' => (string) $ID,
        'action' => $ACT,
        'historical' => !empty($REV) || !empty($DATE_AT),
        'anonymous' => $INPUT->server->str('REMOTE_USER') === '',
        'variant' => reskin_variant_context(),
        'fallback_from' => $INPUT->str('fallback_from'),
        'news_page' => $INPUT->int('page', 1),
        'start' => (string) $conf['start'],
        'sidebar' => (string) $conf['sidebar']
    ];
}

/** Resolve routing data without printing or redirecting. @return array{url:string,missing:?array}|null */
function reskin_request_redirect(array $request): ?array
{
    if ($request['action'] !== 'show' || !empty($request['historical'])) {
        return null;
    }
    $page = reskin_parse_page_id($request['id']);
    if (reskin_i18n_is_excluded_base($page['base'])) {
        return null;
    }
    if (!$page['localized']) {
        $target = reskin_resolve_page($page['base'], RESKIN_I18N_PRIMARY_LANG);
        if (!$target['found'] || $target['id'] === $request['id']) {
            return null;
        }
        return [
            'url' => wl($target['id'], reskin_url_variant_params($request['variant']), true, '&'),
            'missing' => null
        ];
    }
    if (page_exists($request['id'])) {
        return null;
    }
    $target = reskin_resolve_page($page['base'], $page['lang']);
    if (!$target['found'] || $target['id'] === '' || $target['id'] === $request['id']) {
        return null;
    }
    $params = [];
    $missing = null;
    if ($target['lang'] !== $page['lang']) {
        $params['fallback_from'] = $page['lang'];
        $missing = ['base' => $page['base'], 'wanted' => $page['lang'], 'served' => $target['lang']];
    }
    return [
        'url' => wl($target['id'], reskin_url_variant_params($request['variant'], $params), true, '&'),
        'missing' => $missing
    ];
}

/** Sends a redirect or a 404 status when needed; main.php calls it before any output. */
function reskin_handle_request(array $request): void
{
    $redirect = reskin_request_redirect($request);
    if ($redirect === null) {
        return;
    }
    if ($redirect['missing'] !== null) {
        $missing = $redirect['missing'];
        reskin_i18n_log_missing($missing['base'], $missing['wanted'], $missing['served'], 'route');
    }
    send_redirect($redirect['url'], 302);
}

/**
 * Notice after a language fallback, in the requested language: the reader asked for it and may not read the one shown.
 * A page without a language prefix counts as the fallback language.
 * @return array{text:string,lang:string}|null
 */
function reskin_fallback_notice(array $page, string $from): ?array
{
    $from = trim($from);
    if (!isset(RESKIN_I18N_LANGS[$from])) {
        return null;
    }
    $to = $page['localized'] ? $page['lang'] : RESKIN_I18N_FALLBACK_LANG;
    if (!isset(RESKIN_I18N_LANGS[$to]) || $to === $from) {
        return null;
    }
    return [
        'text' => reskin_i18n_t('fallback_notice', [RESKIN_I18N_LANGS[$from], RESKIN_I18N_LANGS[$to]], $from),
        'lang' => $from
    ];
}

/**
 * Which page regions show, from page/request inputs and the rendered frame (top|left|metacentrum, see
 * reskin_variant_frame()); sidebar authorization stays with the caller.
 * @return array{
 *   sidebar_aside:bool,top_navigation:bool,sidebar_offcanvas:bool,
 *   hero:bool,updates_section:bool,updates_inline:bool,metrics_section:bool,stories_section:bool,
 *   metrics_inline:bool,stories_inline:bool,start:bool
 * }
 */
function reskin_page_visibility(string $base, string $startPage, string $layout, mixed $action, bool $hasSidebar): array
{
    $show = $action === 'show';
    $start = $base === $startPage;
    $leftInline = $show && $start && $layout === 'left';
    // Navigation renders on every action (search, revisions, backlinks, login, editing), as the main menu.
    $cesnet = in_array($layout, ['left', 'top'], true);
    return [
        'sidebar_aside' => $hasSidebar && $layout === 'left',
        'top_navigation' => $hasSidebar && in_array($layout, ['metacentrum', 'top'], true),
        'sidebar_offcanvas' => $hasSidebar && $cesnet,
        'hero' => $start && $show,
        'updates_section' => $show && $start && !$leftInline,
        'updates_inline' => $show && ($base === RESKIN_PAGE_VARIANT_NEWS || $leftInline),
        'metrics_section' => $show && $start && !$leftInline,
        'stories_section' => $show && $start && !$leftInline,
        'metrics_inline' => $show && ($base === RESKIN_PAGE_VARIANT_ELEMENTS || $leftInline),
        'stories_inline' => $show && ($base === RESKIN_PAGE_VARIANT_ELEMENTS || $leftInline),
        'start' => $start
    ];
}

/**
 * Prepare one stable page model; native content/TOC rendering still happens later in main.
 * @param array{id:string,action:mixed,historical?:bool,anonymous?:bool,variant:array{layout:string,style:string},fallback_from:string,start:string,sidebar:string} $request
 * @return array{
 *   request:array{id:string,action:mixed,historical?:bool,anonymous?:bool,variant:array{layout:string,style:string},fallback_from:string,start:string,sidebar:string},
 *   page:array{lang:string,base:string,localized:bool,id:string},variant:array{layout:string,style:string},
 *   show:array{
 *     sidebar_aside:bool,top_navigation:bool,sidebar_offcanvas:bool,
 *     hero:bool,updates_section:bool,updates_inline:bool,metrics_section:bool,stories_section:bool,
 *     metrics_inline:bool,stories_inline:bool,start:bool
 *   },
 *   news_entries:list<array{id:string,title:string,date_iso:string,date:string,url:string,body:string,author:string}>,
 *   news_paging:array{current:int,total:int,pages:list<array{number:int,url:string,current:bool}>,prev:string,next:string}|array{},
 *   language_targets:array<string,array{label:string,url:string,url_abs:string,current:bool,available:bool,resolved_lang:string}>,
 *   variant_links:array{layouts:array{left:string,top:string},styles:array{cesnet:string,metacentrum:string,bootstrap5:string}},
 *   fallback_notice:array{text:string,lang:string}|null,outdated_notice:string,
 *   hardware:bool,hardware_catalog_url:string,page_class:string,analytics:bool
 * }
 */
function reskin_page_context(array $request): array
{
    $page = reskin_parse_page_id($request['id']);
    $show = $request['action'] === 'show';
    $variant = $request['variant'];
    $hasSidebar = reskin_resolve_fragment($request['sidebar'], $page['lang'], $request['id'])['found'];
    $visibility = reskin_page_visibility(
        $page['base'],
        $request['start'],
        reskin_variant_frame($variant),
        $request['action'],
        $hasSidebar
    );
    $entries = [];
    $paging = [];
    if (
        $show &&
        empty($request['historical']) &&
        $page['base'] === RESKIN_PAGE_NEWS &&
        page_exists($request['id']) &&
        auth_quickaclcheck($request['id']) >= AUTH_READ
    ) {
        // One page of cards, each with its article's opening text; the list already checked read access.
        $list = reskin_news_article_list($page['lang']);
        $paging = reskin_news_paging($request['id'], count($list), (int) ($request['news_page'] ?? 1), $variant);
        $slice = reskin_news_article_rows(
            array_slice($list, ($paging['current'] - 1) * RESKIN_NEWS_PAGE_SIZE, RESKIN_NEWS_PAGE_SIZE),
            $page['lang'],
            $variant
        );
        $entries = array_map(
            static fn (array $article): array => $article + reskin_news_article_card($article['id']),
            $slice
        );
    }
    $hardware =
        $page['localized'] &&
        in_array($page['base'], [RESKIN_PAGE_HARDWARE, preg_replace('/:start$/', '', RESKIN_PAGE_HARDWARE)], true);
    $pageClass = trim((string) preg_replace('/[^a-z0-9_-]+/i', '-', strtolower($request['id'])), '-');
    return [
        'request' => $request,
        'page' => $page,
        'variant' => $variant,
        'show' => $visibility,
        'news_entries' => $entries,
        'news_paging' => $paging,
        'language_targets' => reskin_language_targets($page, $variant),
        'variant_links' => reskin_variant_links($request['id'], $variant),
        'fallback_notice' => reskin_fallback_notice($page, $request['fallback_from']),
        'outdated_notice' => reskin_translation_outdated_notice($request),
        'hardware' => $hardware,
        'hardware_catalog_url' => $hardware
            ? DOKU_BASE . 'lib/exe/fetch.php?media=' . rawurlencode(RESKIN_MEDIA_HARDWARE_CATALOG)
            : '',
        // reskin-pageid-* stays for scripts that read the language (hardware-drawer.js); CSS uses the language-neutral reskin-pagebase-*.
        'page_class' =>
            'reskin-pageid-' .
            ($pageClass !== '' ? $pageClass : 'start') .
            ($page['localized']
                ? ' reskin-pagebase-' .
                    trim((string) preg_replace('/[^a-z0-9_-]+/i', '-', strtolower($page['base'])), '-')
                : ''),
        // Tracker, consent prompt and its footer control: anonymous page views only (js/analytics.js).
        'analytics' => $show && !empty($request['anonymous'])
    ];
}
