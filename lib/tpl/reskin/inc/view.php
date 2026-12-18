<?php

if (!defined('DOKU_INC')) {
    die();
}

/**
 * Renders a template partial; the partial sees only the variables passed to it.
 *
 * @param string $name Literal partial name, never request input
 * @param array<string,mixed> $model Shape documented in the selected partial
 * @param array<string,mixed> $options Presentation options documented in the partial
 */
function reskin_render_partial(string $name, array $model, array $options = []): void
{
    require __DIR__ . '/../partials/' . $name . '.php';
}

/**
 * Adapt native page content to presentation after the native pageheader hook. The news start page adds its article
 * cards after the native content; every other page, each news article included, is plain native content.
 *
 * @param array<int,array{id:string,title:string,date_iso:string,date:string,url:string,body:string,author:string}> $entries Authorized news articles of the start page, otherwise []
 * @param bool $heroTitle The home hero already holds the page H1 (MetaCentrum PageHeader); the native one follows as H2
 * @param array $paging Archive paging from reskin_news_paging(), otherwise []
 * @return array{content_html:string,entries:array,design:bool,labels:array<string,string>,paging:array}
 */
function reskin_page_content_model(
    string $pageId,
    string $contentHtml,
    array $entries,
    ?array $variant = null,
    bool $heroTitle = false,
    array $paging = []
): array {
    global $ACT;
    $variant = $variant ?? reskin_variant_context();
    $design = $variant['style'] === 'metacentrum' && $ACT === 'show';
    if ($variant['style'] === 'metacentrum' && $ACT === 'search') {
        // EmptyState replaces the frame of the native "nothing found" message, not its text.
        $contentHtml =
            preg_replace_callback(
                '~<div class="nothing">([^<]*)</div>~u',
                static function (array $match): string {
                    ob_start();
                    reskin_render_partial('design-empty-state', [
                        'title' => html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    ]);
                    return (string) ob_get_clean();
                },
                $contentHtml
            ) ?? $contentHtml;
    }
    if ($design && in_array($pageId, ['cs:' . RESKIN_PAGE_OUTAGES, 'en:' . RESKIN_PAGE_OUTAGES], true)) {
        // One Card per notice: each H2 section stays a run of native siblings, as section editing expects.
        $sections = preg_split('~(?=<h2\b)~u', $contentHtml) ?: [$contentHtml];
        $contentHtml = array_shift($sections);
        foreach ($sections as $section) {
            $contentHtml .= '<section class="mc-card reskin-notice">' . $section . '</section>';
        }
    }
    if ($design && $heroTitle) {
        $contentHtml = preg_replace('~<h1\b([^>]*)>(.*?)</h1>~su', '<h2$1>$2</h2>', $contentHtml, 1) ?? $contentHtml;
    } elseif ($design) {
        // Wrap the native heading in place: retain its ID, inline markup and section-edit boundaries.
        $contentHtml =
            preg_replace_callback(
                '~<h1\b[^>]*>.*?</h1>~su',
                static function (array $match) use ($pageId, $variant): string {
                    $title = trim(html_entity_decode(strip_tags($match[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    return reskin_page_header_html($match[0], reskin_page_breadcrumbs($pageId, $title, $variant));
                },
                $contentHtml,
                1
            ) ?? $contentHtml;
    }
    return [
        'content_html' => $contentHtml,
        'entries' => $entries,
        'design' => $design,
        'labels' =>
            $entries === []
                ? []
                : [
                    'eyebrow' => reskin_i18n_t('updates_news_title'),
                    'read' => reskin_i18n_t('news_article_read'),
                    'paging' => reskin_i18n_t('news_paging'),
                    'newer' => reskin_i18n_t('news_newer'),
                    'older' => reskin_i18n_t('news_older')
                ],
        'paging' => ($paging['total'] ?? 1) > 1 ? $paging : []
    ];
}

/**
 * Native XHTML of a news card's wiki body; reskin_news_excerpt_html() keeps its first paragraph. The archive's own TOC and
 * section-edit buttons belong to `news:start`, so the article's TOC never replaces it and its edit markers are dropped.
 */
function reskin_news_body_html(string $source): string
{
    global $TOC;
    if (trim($source) === '') {
        return '';
    }
    $toc = $TOC;
    $info = [];
    $html = (string) p_render('xhtml', p_get_instructions($source), $info);
    $TOC = $toc;
    return html_secedit($html, false);
}

/**
 * Native page-menu items as list items (PageMenu::getListItems() markup). Content comes from Git, so anonymous
 * visitors do not get the always-empty revisions, the backlinks or the page source; the actions stay reachable.
 */
function reskin_page_tools_html(): string
{
    global $INPUT;
    $anonymous = $INPUT->server->str('REMOTE_USER') === '';
    $html = '';
    foreach ((new \dokuwiki\Menu\PageMenu())->getItems() as $item) {
        if ($anonymous && in_array($item->getType(), ['revs', 'backlink', 'source'], true)) {
            continue;
        }
        $html .= '<li class="' . hsc($item->getType()) . '">' . $item->asHtmlLink(false) . '</li>';
    }
    return $html;
}

/**
 * Page info line. Signed-in users keep the native line; visitors get only the last-modified date in the template's
 * date format, without the file name and the author (the Git import host, e.g. 127.0.0.1).
 */
function reskin_page_info_html(string $language): string
{
    global $INFO, $INPUT, $lang;
    if ($INPUT->server->str('REMOTE_USER') !== '') {
        return (string) tpl_pageinfo(true);
    }
    if (empty($INFO['exists']) || empty($INFO['lastmod'])) {
        return '';
    }
    $time = (int) $INFO['lastmod'];
    return hsc(trim((string) $lang['lastmod'])) .
        ' <time datetime="' .
        hsc(date('c', $time)) .
        '">' .
        hsc(reskin_i18n_format_card_date(date('Y-m-d', $time), $language)) .
        '</time>';
}

/** Not-found text that replaces DokuWiki's "create this page" text for anonymous visitors. */
function reskin_missing_page_html(): string
{
    return '<h1>' .
        hsc(reskin_i18n_t('missing_title')) .
        '</h1>' .
        "\n" .
        '<p>' .
        hsc(reskin_i18n_t('missing_text')) .
        '</p>' .
        "\n" .
        '<p><a href="' .
        hsc(reskin_i18n_link('start')) .
        '">' .
        hsc(reskin_i18n_t('missing_home')) .
        '</a></p>';
}

/** Search snippets come from the rendered page text instead of the raw wiki source. Call before tpl_content(). */
function reskin_register_search_snippets(): void
{
    global $EVENT_HANDLER;
    $EVENT_HANDLER->register_hook('FULLTEXT_SNIPPET_CREATE', 'BEFORE', null, 'reskin_search_snippet_text');
}

/** FULLTEXT_SNIPPET_CREATE: plain text of the (cached) page render; core still cuts, highlights and escapes it. */
function reskin_search_snippet_text(object $event): void
{
    global $TOC;
    $toc = $TOC; // a fresh render sets the global TOC, which the search page must not get
    $html = (string) p_wiki_xhtml($event->data['id'], '', false);
    $TOC = $toc;
    $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $event->data['text'] = trim((string) preg_replace('/\s+/u', ' ', $text));
}

/** Archive-card excerpt: the first native paragraph of the article body; the card links to the full article. */
function reskin_news_excerpt_html(string $source): string
{
    return preg_match('~<p\b[^>]*>.*?</p>~su', reskin_news_body_html($source), $match) ? $match[0] : '';
}

/** Heading HTML is the trusted native H1. */
function reskin_page_header_html(string $headingHtml, array $breadcrumbs): string
{
    ob_start();
    reskin_render_partial('page-header', ['heading_html' => $headingHtml, 'breadcrumbs' => $breadcrumbs]);
    return (string) ob_get_clean();
}

/**
 * Prepare header presentation at its native include stage, reusing context language/layout targets.
 * DokuWiki auth, labels and links are read here; header.php calls tpl_searchform() itself.
 * MetaCentrum brings its own frame, so its chooser offers styles only; the other styles also offer the layout.
 * @param array{
 *   language_targets:array,show:array<string,bool>,
 *   variant_links:array{layouts:array<string,string>,styles:array<string,string>},variant:array{layout:string,style:string}
 * } $context
 * @return array{
 *   brand_url:string,logo_url:string,logo_negative_url:string,design_layout:bool,mobile_navigation:bool,labels:array<string,string>,
 *   languages:list<array{code:string,label:string,url:string,class:string,title:string,current:bool}>,
 *   layouts:list<array{url:string,icon:string,title:string,current:bool}>,
 *   styles:list<array{url:string,icon:string,title:string,current:bool}>,logout:array{url:string,label:string}|null,
 *   user:array{firstName:string,lastName:string,href:string}|null,elements_url:string
 * }
 */
function reskin_header_model(array $context): array
{
    global $ID, $INPUT, $lang, $INFO;
    $languages = [];
    foreach ($context['language_targets'] as $code => $target) {
        $classes = 'reskin-lang-btn';
        if ($target['current']) {
            $classes .= ' is-current';
        }
        if (!$target['available']) {
            $classes .= ' is-unavailable';
        }
        $languages[] = [
            'code' => $code,
            'label' => strtoupper($code),
            'url' => $target['url'],
            'class' => $classes,
            'title' => $target['available'] ? $target['label'] : reskin_i18n_t('translation_missing'),
            'current' => $target['current']
        ];
    }
    $choices = ['layouts' => [], 'styles' => []];
    $groups = [
        'layouts' =>
            $context['variant']['style'] === 'metacentrum'
                ? []
                : ['left' => 'bi-layout-sidebar', 'top' => 'bi-menu-button-wide'],
        'styles' => ['cesnet' => 'bi-palette', 'metacentrum' => 'bi-border-all', 'bootstrap5' => 'bi-bootstrap']
    ];
    foreach ($groups as $group => $icons) {
        $key = $group === 'layouts' ? 'layout' : 'style';
        foreach ($icons as $value => $icon) {
            $choices[$group][] = [
                'url' => $context['variant_links'][$group][$value],
                'icon' => $icon,
                'title' => reskin_i18n_t($key . '_' . $value . '_hint'),
                'current' => $context['variant'][$key] === $value
            ];
        }
    }
    $labels = [];
    foreach (
        [
            'close',
            'skip_to_content',
            'language_switcher',
            'close_search',
            'open_search',
            'toggle_theme',
            'layout_switcher',
            'preferences',
            'menu',
            'preference_layout',
            'preference_style'
        ] as $key
    ) {
        $labels[$key] = reskin_i18n_t($key);
    }
    $logout = null;
    if ($INPUT->server->str('REMOTE_USER')) {
        $logout = [
            'url' => wl(
                $ID,
                reskin_url_variant_params($context['variant'], ['do' => 'logout', 'sectok' => getSecurityToken()]),
                true,
                '&'
            ),
            'label' => $lang['btn_logout'] ?? 'Logout'
        ];
    }
    $user = null;
    if ($logout !== null) {
        $name = trim((string) ($INFO['userinfo']['name'] ?? $INPUT->server->str('REMOTE_USER')));
        if ($name === '') {
            $name = $INPUT->server->str('REMOTE_USER');
        }
        $names = preg_split('/\s+/', $name, 2);
        $user = [
            'firstName' => $names[0],
            'lastName' => $names[1] ?? '',
            'href' => wl($ID, reskin_url_variant_params($context['variant'], ['do' => 'profile']), true, '&')
        ];
    }
    return [
        'brand_url' => reskin_i18n_link('start'),
        'logo_url' =>
            tpl_basedir() .
            'img/' .
            ($context['variant']['style'] === 'metacentrum' ? 'reference-metacentrum-logo.svg' : 'metacentrum_RGB.svg'),
        // CESNET manual 3.2: two-colour negative (white name, orange tag and squares) for black/dark grounds.
        'logo_negative_url' => tpl_basedir() . 'img/metacentrum_negative.svg',
        'design_layout' => $context['variant']['style'] === 'metacentrum',
        'mobile_navigation' => $context['show']['sidebar_offcanvas'],
        'labels' => $labels,
        'languages' => $languages,
        'layouts' => $choices['layouts'],
        'styles' => $choices['styles'],
        'logout' => $logout,
        'user' => $user,
        'elements_url' => reskin_local_asset('vendor/metacentrum/mc-elements.js')['url']
    ];
}

/**
 * Analytics consent prompt, rendered hidden after the footer on analytics pages; js/analytics.js shows it while no
 * valid choice is stored. MetaCentrum uses the design's info Alert, CESNET a Bootstrap bar.
 * @return array{design:bool,labels:array{title:string,text:string,allow:string,decline:string}}
 */
function reskin_analytics_consent_model(bool $design): array
{
    return [
        'design' => $design,
        'labels' => [
            'title' => reskin_i18n_t('analytics_consent_title'),
            'text' => reskin_i18n_t('analytics_consent_text'),
            'allow' => reskin_i18n_t('analytics_consent_allow'),
            'decline' => reskin_i18n_t('analytics_consent_decline')
        ]
    ];
}
