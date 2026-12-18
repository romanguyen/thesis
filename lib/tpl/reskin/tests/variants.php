<?php

/** Layout and style variants, URL parameters and page IDs. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

assertSame(
    ['lang' => 'en', 'base' => 'about', 'localized' => true, 'id' => 'en:about'],
    reskin_parse_page_id('en:about:'),
    'Explicit page-ID parsing'
);
assertSame(
    ['layout' => 'left', 'style' => 'bootstrap5'],
    reskin_layout_variant(' LEFT ', ' Bootstrap5 '),
    'Explicit variant normalization'
);
assertSame(
    ['layout' => 'top', 'style' => 'cesnet'],
    reskin_layout_variant('unknown', 'unknown'),
    'Invalid layout and style use the defaults'
);
assertSame(['layout' => 'top', 'style' => 'cesnet'], reskin_layout_variant(' CLEAN '), 'layout=clean is not a layout');
assertSame(
    ['layout' => 'top', 'style' => 'metacentrum'],
    reskin_layout_variant('metacentrum', 'metacentrum'),
    'MetaCentrum is selected only by style, not as a layout'
);
assertSame(
    ['metacentrum', 'left', 'top'],
    [
        reskin_variant_frame(reskin_layout_variant('left', 'metacentrum')),
        reskin_variant_frame(reskin_layout_variant('left', 'bootstrap5')),
        reskin_variant_frame(reskin_layout_variant(''))
    ],
    'MetaCentrum renders its own frame; other styles keep the layout frame'
);
assertSame(
    [[], ['style' => 'metacentrum'], ['layout' => 'left', 'style' => 'bootstrap5']],
    [
        reskin_url_variant_params(reskin_layout_variant('top', 'cesnet')),
        reskin_url_variant_params(reskin_layout_variant('', 'metacentrum')),
        reskin_url_variant_params(reskin_layout_variant('left', 'bootstrap5'))
    ],
    'URL parameters omit defaults'
);
assertSame(
    [true, false, true, true, false],
    array_map(
        static fn (array $case): bool => reskin_page_visibility('faq:start', 'start', $case[0], $case[1], $case[2])[
            'top_navigation'
        ],
        [
            ['metacentrum', 'edit', true],
            ['metacentrum', 'show', false],
            ['top', 'show', true],
            ['top', 'edit', true],
            ['left', 'show', true]
        ]
    ),
    'Top navigation needs a sidebar source and renders on every action; Left uses its sidebar instead'
);
assertSame(
    [true, true, true],
    array_map(
        static fn (string $action): bool => reskin_page_visibility('faq:start', 'start', 'left', $action, true)[
            'sidebar_aside'
        ],
        ['search', 'revisions', 'backlink']
    ),
    'Left keeps its sidebar menu outside show'
);
$variantLinks = reskin_variant_links('cs:start', reskin_layout_variant('left', 'bootstrap5'));
assertSame(
    [
        'layout=left&style=bootstrap5',
        'style=bootstrap5',
        'layout=left',
        'layout=left&style=metacentrum',
        'layout=left&style=bootstrap5'
    ],
    array_map(
        static fn (string $url): string => explode('&', (string) parse_url($url, PHP_URL_QUERY), 2)[1] ?? '',
        array_merge(array_values($variantLinks['layouts']), array_values($variantLinks['styles']))
    ),
    'Layout links keep the style; style links keep the layout'
);
assertSame(
    ['layout' => 'top', 'do' => 'edit'],
    reskin_url_variant_params(reskin_layout_variant('left'), ['layout' => 'top', 'do' => 'edit']),
    'Explicit URL parameters retain override precedence'
);

$edgeSource = (string) file_get_contents(__DIR__ . '/fixtures/news-edge.txt');
$sections = reskin_wiki_sections($edgeSource);
assertSame([1, 2, 3, 2, 2], array_column($sections, 'level'), 'Section levels retain native heading meaning');
assertSame(
    ['edge', 'repeat', 'nested_title', 'code_heading', 'repeat1'],
    array_column($sections, 'anchor'),
    'Shared parser retains title and nested/code-like anchors'
);

// A page without a language prefix is found through page_findnearest() without leaking the temporary ID.
fixturePage('branch:fragment', "====== Legacy fragment ======\n");
$originalId = $ID;
assertSame(
    'branch:fragment',
    reskin_resolve_fragment('fragment', 'cs', 'branch:child')['id'],
    'Explicit legacy fragment context'
);
assertSame($originalId, $ID, 'Legacy fragment lookup restores the current ID');

// Sections follow the current page source and read permissions.
fixturePage('cs:mutable', "====== Mutable ======\n===== First =====\nBefore.\n");
assertSame('first', reskin_read_wiki_sections('cs:mutable')[1]['anchor'], 'Initial parsed source');
fixturePage('cs:mutable', "====== Mutable ======\n===== Second =====\nAfter.\n");
assertSame('second', reskin_read_wiki_sections('cs:mutable')[1]['anchor'], 'Changed source is read again');
$originalAcl = $AUTH_ACL;
try {
    $AUTH_ACL[] = 'cs:mutable @ALL 0';
    assertSame([], reskin_read_wiki_sections('cs:mutable'), 'Read ACL is checked on every read');
    $AUTH_ACL[] = 'cs:news:2026-01-02-second @ALL 0';
    assertSame(
        ['cs:news:2026-01-03-repeat', 'cs:news:2026-01-01-first'],
        array_column(reskin_news_articles('cs', reskin_variant_context()), 'id'),
        'Unreadable articles are not listed'
    );
    $AUTH_ACL[] = 'cs:news:start @ALL 0';
    fixtureRequest('cs:news:start');
    $denied = reskin_page_context(reskin_request_state());
    assertSame([], $denied['news_entries'], 'Unreadable archive stays outside prepared presentation');
} finally {
    $AUTH_ACL = $originalAcl;
}

fixtureRequest('cs:start');
$request = reskin_request_state();
$route = reskin_request_redirect(array_replace($request, ['id' => 'start']));
parse_str((string) parse_url($route['url'], PHP_URL_QUERY), $routeParams);
assertSame(array_merge(['id' => 'cs:start'], $params), $routeParams, 'Non-localized routing retains layout parameters');
assertSame(null, $route['missing'], 'Primary-language redirect is not a fallback notice');
$route = reskin_request_redirect(array_replace($request, ['id' => 'cs:only-english']));
parse_str((string) parse_url($route['url'], PHP_URL_QUERY), $routeParams);
assertSame(
    array_merge(['id' => 'en:only-english'], $params, ['fallback_from' => 'cs']),
    $routeParams,
    'Missing-language routing retains fallback and layout parameters'
);
assertSame('en', $route['missing']['served'], 'Missing-language log model');
assertSame(
    ['text' => 'Požadovaný obsah není dostupný v jazyce Čeština. Zobrazuje se jazyk English.', 'lang' => 'cs'],
    reskin_fallback_notice(reskin_parse_page_id('en:only-english'), 'cs'),
    'Fallback notice is in the requested language, not the one shown'
);
assertSame(
    ['text' => 'Requested content is not available in English. Showing Čeština instead.', 'lang' => 'en'],
    reskin_fallback_notice(reskin_parse_page_id('cs:only-czech'), 'en'),
    'Fallback notice from Czech to English is in English'
);
assertSame(
    null,
    reskin_fallback_notice(reskin_parse_page_id('en:only-english'), 'en'),
    'No fallback notice when the requested language is shown'
);
fixtureRequest('en:only-english');
$missingPageTarget = reskin_language_targets(reskin_parse_page_id((string) $ID), reskin_variant_context())['cs'];
parse_str((string) parse_url($missingPageTarget['url'], PHP_URL_QUERY), $missingPageParams);
assertSame(
    array_merge(['id' => 'en:only-english'], $params, ['fallback_from' => 'cs']),
    $missingPageParams,
    'Language link names the displayed language when the whole counterpart page is missing'
);
assertSame(
    [false, 'en'],
    [$missingPageTarget['available'], $missingPageTarget['resolved_lang']],
    'Whole-page fallback remains explicitly unavailable'
);
fixtureRequest('cs:start');
assertSame(
    null,
    reskin_request_redirect(array_replace($request, ['id' => 'start', 'action' => 'edit'])),
    'Routing leaves editing on native path'
);
fixturePage('cs:wiki:syntax', "====== Syntax ======\n");
assertSame(
    null,
    reskin_request_redirect(array_replace($request, ['id' => 'wiki:syntax'])),
    'Excluded root is not redirected even with a localized candidate'
);
assertSame(
    null,
    reskin_request_redirect(array_replace($request, ['id' => 'legacy-page'])),
    'A page without a language prefix and without a localized version is not redirected'
);
$route = reskin_request_redirect(array_replace($request, ['id' => 'only-english']));
parse_str((string) parse_url($route['url'], PHP_URL_QUERY), $routeParams);
assertSame(
    array_merge(['id' => 'en:only-english'], $params),
    $routeParams,
    'A name without a prefix redirects to the only version that exists'
);
assertSame(
    null,
    reskin_request_redirect(array_replace($request, ['id' => 'cs:restricted'])),
    'Existing unreadable page retains native authorization path'
);
assertSame(
    null,
    reskin_request_redirect(array_replace($request, ['id' => 'cs:missing-everywhere'])),
    'Missing source has no fabricated redirect'
);

fixtureRequest('cs:news:start');
$request = reskin_request_state();
$context = reskin_page_context($request);
assertSame(3, count($context['news_entries']), 'Context prepares archive data once');
assertSame(
    'reskin-pageid-cs-news-start reskin-pagebase-news-start',
    $context['page_class'],
    'Page classes: the full ID for scripts, the language-neutral base for CSS'
);
assertSame(
    'reskin-pageid-wiki-syntax',
    reskin_page_context(array_replace($request, ['id' => 'wiki:syntax']))['page_class'],
    'A page outside the language namespaces has no base class'
);
parse_str((string) parse_url($context['language_targets']['en']['url'], PHP_URL_QUERY), $contextParams);
assertSame('en:news:start', $contextParams['id'], 'The archive page pairs by name like any page');
$editing = reskin_page_context(array_replace($request, ['action' => 'edit']));
assertSame([], $editing['news_entries'], 'Editing uses native content, not archive cards');
assertSame(
    [true, false, false],
    [
        reskin_page_context(array_replace($request, ['anonymous' => true]))['analytics'],
        reskin_page_context(array_replace($request, ['anonymous' => false]))['analytics'],
        reskin_page_context(array_replace($request, ['anonymous' => true, 'action' => 'edit']))['analytics']
    ],
    'Analytics and its consent prompt belong to anonymous page views only'
);
fixtureRequest('cs:news:2026-01-03-repeat');
assertSame(
    [],
    reskin_page_context(reskin_request_state())['news_entries'],
    'An article page is plain content without archive cards'
);

// A translation exists only while the other language has the page of the same name; ACL decides what is visible.
$AUTH_ACL[] = 'en:news:2026-01-03-repeat @ALL 0';
fixtureRequest('cs:news:2026-01-03-repeat');
assertSame(
    false,
    reskin_language_targets(reskin_parse_page_id((string) $ID), reskin_variant_context())['en']['available'],
    'An unreadable counterpart is not offered'
);
$AUTH_ACL = $originalAcl;
fixtureRequest('cs:start');
