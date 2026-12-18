<?php

/** Navigation, sections and page model. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$originalErrorMode = libxml_use_internal_errors(false);
$html = (string) file_get_contents(__DIR__ . '/fixtures/navigation-html.html');
$source = reskin_parse_navigation($html);
assertSame(false, libxml_use_internal_errors(), 'Navigation parsing restores disabled libxml mode');
assertSame([], libxml_get_errors(), 'Navigation parsing clears its libxml diagnostics');
libxml_use_internal_errors(true);
reskin_parse_navigation('<div><ul><li><a href="/broken">Broken');
assertSame(true, libxml_use_internal_errors(), 'Malformed navigation restores enabled libxml mode');
libxml_use_internal_errors($originalErrorMode);
assertSame(null, reskin_parse_navigation('')['document'], 'Empty markup has no DOM');
assertSame(
    'Heading label',
    reskin_navigation_label($source, 'cs:heading'),
    'Title links are captured before heading cleanup'
);
assertSame(
    'Prose label',
    reskin_navigation_label($source, 'cs:prose'),
    'Title labels retain links outside the first menu'
);
$xpath = new DOMXPath($source['document']);
assertSame(0, $xpath->query('//h1|//h2|//h3|//h4|//h5|//h6')->length, 'Displayed navigation removes headings');
assertSame(0, $xpath->query('//comment()')->length, 'Displayed navigation removes comments');
assertSame(2, count($source['items']), 'Top source retains the first eligible list policy');
assertSame(
    'Deep',
    $source['items'][0]['children'][0]['children'][0]['title'],
    'Prepared tree retains deeper descendants'
);

$variant = reskin_layout_variant('left');
$top = reskin_top_navigation_model($source, 'cs:section:child:deep', $variant, 'en');
assertSame([], $top['items'][0]['children'][0]['children'], 'Top projection prunes below its immediate children');
assertSame(
    true,
    $top['items'][0]['is_active'],
    'Top ancestor fallback remains active when no direct current item exists'
);
assertSame('https://example.test/external?x=1&y=2', $top['items'][1]['href'], 'External destination is preserved');
assertSame(true, str_contains($top['items'][0]['href'], 'layout=left'), 'Internal top URLs retain explicit variant');
assertSame('Navigation', $top['labels']['navigation'], 'Top labels use supplied presentation language');
$withDirect = $source;
$withDirect['items'][] = ['title' => 'Direct', 'href' => '', 'wiki_id' => 'cs:section:child:deep', 'children' => []];
$direct = reskin_top_navigation_model($withDirect, 'cs:section:child:deep', $variant, 'en');
assertSame(false, $direct['items'][0]['is_active'], 'Direct current item suppresses top ancestor fallback');
assertSame(true, $direct['items'][2]['is_current'], 'Direct top current item remains current');

$desktopHtml = reskin_sidebar_navigation_html($source, 'cs:section:child:deep', $variant, 'desktop', 'Toggle fixture');
$desktop = xpathFor($desktopHtml);
assertSame(
    1,
    $desktop->query('//a[@data-wiki-id="cs:section:child:deep" and contains(@class,"is-active")]')->length,
    'Sidebar projection retains full-depth active link'
);
assertSame(2, $desktop->query('//input[@checked]')->length, 'Sidebar active ancestors are expanded');
assertSame(true, str_contains($desktopHtml, 'Second list'), 'Sidebar retains additional lists');
assertSame(true, str_contains($desktopHtml, 'Intro'), 'Sidebar retains surrounding native prose');
assertSame(
    0,
    (new DOMXPath($source['document']))->query('//input')->length,
    'Sidebar projection does not mutate its source DOM'
);
$offcanvas = xpathFor(
    reskin_sidebar_navigation_html($source, 'cs:section:child:deep', $variant, 'offcanvas', 'Toggle fixture')
);
assertSame(
    2,
    $offcanvas->query('//input[starts-with(@id,"reskin-toggle-offcanvas-")]')->length,
    'Offcanvas projection has its own IDs'
);
assertSame(
    0,
    $offcanvas->query('//input[starts-with(@id,"reskin-toggle-desktop-")]')->length,
    'Offcanvas cannot inherit desktop IDs'
);

// Section links keep their #fragment in every projection and are never the current item.
$sections = reskin_parse_navigation(
    '<ul><li><div class="li"><a href="/doku.php?id=cs:sluzby:start" data-wiki-id="cs:sluzby:start">Services</a></div><ul><li><div class="li"><a href="/doku.php?id=cs:sluzby:start#cloud" data-wiki-id="cs:sluzby:start">Cloud</a></div></li></ul></li></ul>'
);
$sectionTop = reskin_top_navigation_model($sections, 'cs:sluzby:start', $variant, 'en')['items'][0];
assertSame(
    [true, false, true],
    [
        $sectionTop['is_current'],
        $sectionTop['children'][0]['is_current'],
        str_ends_with($sectionTop['children'][0]['href'], '#cloud')
    ],
    'Top section link keeps its fragment and is not current'
);
$sectionSide = xpathFor(
    reskin_sidebar_navigation_html($sections, 'cs:sluzby:start', $variant, 'desktop', 'Toggle fixture')
);
assertSame(
    [1, 1],
    [
        $sectionSide->query('//a[contains(@class,"is-active")]')->length,
        $sectionSide->query(
            '//a[contains(@href,"#cloud") and contains(@href,"layout=left") and not(contains(@class,"is-active"))]'
        )->length
    ],
    'Sidebar section link keeps its fragment and is not active'
);

// Public title APIs remain compatible, including native action-title priority.
fixtureRequest('cs:about:start');
$originalEventHandler = $EVENT_HANDLER;
$EVENT_HANDLER = clone $EVENT_HANDLER;
$nativeCalls = 0;
$EVENT_HANDLER->register_hook('PARSER_CACHE_USE', 'BEFORE', null, static function ($event) use (&$nativeCalls) {
    if (
        $event->data instanceof \dokuwiki\Cache\CacheRenderer &&
        $event->data->mode === 'xhtml' &&
        $event->data->page === 'cs:sidebar'
    ) {
        $nativeCalls++;
    }
});
try {
    $ACT = 'edit';
    assertSame(true, str_starts_with(reskin_page_title(), '✎ '), 'Native action title retains priority');
    assertSame(0, $nativeCalls, 'Native action title does not eagerly render navigation');
} finally {
    $ACT = 'show';
    $EVENT_HANDLER = $originalEventHandler;
}
$prepared = reskin_current_navigation();
$prepared['document']->documentElement->setAttribute('data-mutation', 'fixture');
$fresh = reskin_current_navigation();
assertSame(
    false,
    $fresh['document']->documentElement->hasAttribute('data-mutation'),
    'Consumers cannot mutate the cached DOM'
);

// Read checks/fallback are fresh even when an earlier output is already parsed.
$originalSidebar = $conf['sidebar'];
$originalAcl = $AUTH_ACL;
try {
    $conf['sidebar'] = 'private-navigation';
    fixturePage('cs:private-navigation', "  * [[cs:about:start|Private navigation]]\n");
    assertSame(
        'Private navigation',
        reskin_title_from_sidebar('cs:about:start'),
        'Readable scoped navigation warms parsed data'
    );
    $AUTH_ACL[] = 'cs:private-navigation @ALL 0';
    assertSame(
        [],
        reskin_current_navigation()['links'],
        'Denied navigation cannot reuse previously parsed private data'
    );
    assertSame(null, reskin_title_from_sidebar('cs:about:start'), 'Denied navigation cannot supply a title');
    assertSame([], reskin_current_top_navigation()['items'], 'Denied navigation cannot supply top items');
    assertSame(
        0,
        xpathFor(renderTemplate('sidebar.php'))->query('//a')->length,
        'Denied navigation remains empty in the view'
    );
    fixturePage('en:private-navigation', "  * [[cs:about:start|Public counterpart]]\n");
    assertSame(
        'Public counterpart',
        reskin_title_from_sidebar('cs:about:start'),
        'Readable counterpart still follows native fallback policy'
    );
} finally {
    $conf['sidebar'] = $originalSidebar;
    $AUTH_ACL = $originalAcl;
}

// A real postprocessor on NOCACHE content must run at each original consumer stage.
$originalId = $ID;
$originalToc = $TOC;
$originalEventHandler = $EVENT_HANDLER;
$EVENT_HANDLER = clone $EVENT_HANDLER;
$renders = 0;
$fail = false;
$EVENT_HANDLER->register_hook('RENDERER_CONTENT_POSTPROCESS', 'BEFORE', null, static function ($event) use (
    &$renders,
    &$fail
) {
    global $ID;
    if ($ID !== 'cs:dynamic-navigation' || $event->data[0] !== 'xhtml') {
        return;
    }
    if ($fail) {
        throw new RuntimeException('fixture navigation renderer failure');
    }
    $event->data[1] = str_replace('About', 'About ' . ++$renders, $event->data[1]);
});
try {
    $conf['sidebar'] = 'dynamic-navigation';
    fixturePage('cs:dynamic-navigation', "~~NOCACHE~~\n\n  * [[cs:about:start|About]]\n");
    $TOC = [['title' => 'Sentinel', 'link' => '#sentinel', 'level' => 1]];
    assertSame('About 1', reskin_title_from_sidebar('cs:about:start'), 'NOCACHE title sees first native render');
    assertSame(
        'About 2',
        reskin_current_top_navigation()['items'][0]['title'],
        'NOCACHE top menu sees a fresh native render'
    );
    assertSame(
        true,
        str_contains(renderTemplate('sidebar.php'), 'About 3'),
        'NOCACHE sidebar sees a fresh native render'
    );
    assertSame(3, $renders, 'Parsed reuse does not suppress native render postprocessors');
    assertSame($originalId, $ID, 'Native navigation includes preserve request ID');
    assertSame(
        [['title' => 'Sentinel', 'link' => '#sentinel', 'level' => 1]],
        $TOC,
        'Native navigation includes preserve caller TOC'
    );
    $fail = true;
    $threw = false;
    try {
        reskin_current_navigation();
    } catch (RuntimeException $error) {
        $threw = $error->getMessage() === 'fixture navigation renderer failure';
    }
    assertSame(true, $threw, 'Native navigation renderer failures propagate');
    assertSame($originalId, $ID, 'Failed navigation include restores request ID');
    assertSame(
        [['title' => 'Sentinel', 'link' => '#sentinel', 'level' => 1]],
        $TOC,
        'Failed navigation include restores caller TOC'
    );
} finally {
    $conf['sidebar'] = $originalSidebar;
    $EVENT_HANDLER = $originalEventHandler;
    $ID = $originalId;
    $TOC = $originalToc;
}
