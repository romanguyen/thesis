<?php
/** Page model and native-lifetime checks in the disposable DokuWiki environment. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$originalErrorMode = libxml_use_internal_errors(false);
$html = (string) file_get_contents(__DIR__ . '/fixtures/navigation-html.html');
$source = reskin_parse_navigation($html);
baselineSame(false, libxml_use_internal_errors(), 'Navigation parsing restores disabled libxml mode');
baselineSame([], libxml_get_errors(), 'Navigation parsing clears its libxml diagnostics');
libxml_use_internal_errors(true);
reskin_parse_navigation('<div><ul><li><a href="/broken">Broken');
baselineSame(true, libxml_use_internal_errors(), 'Malformed navigation restores enabled libxml mode');
libxml_use_internal_errors($originalErrorMode);
baselineSame(null, reskin_parse_navigation('')['document'], 'Empty markup has no DOM');
baselineSame('Heading label', reskin_navigation_label($source, 'cs:heading'), 'Title links are captured before heading cleanup');
baselineSame('Prose label', reskin_navigation_label($source, 'cs:prose'), 'Title labels retain links outside the first menu');
$xpath = new DOMXPath($source['document']);
baselineSame(0, $xpath->query('//h1|//h2|//h3|//h4|//h5|//h6')->length, 'Displayed navigation removes headings');
baselineSame(0, $xpath->query('//comment()')->length, 'Displayed navigation removes comments');
baselineSame(2, count($source['items']), 'Top source retains the first eligible list policy');
baselineSame('Deep', $source['items'][0]['children'][0]['children'][0]['title'], 'Prepared tree retains deeper descendants');

$variant = reskin_layout_variant('left');
$top = reskin_top_navigation_model($source, 'cs:section:child:deep', $variant, 'en');
baselineSame([], $top['items'][0]['children'][0]['children'], 'Top projection prunes below its immediate children');
baselineSame(true, $top['items'][0]['is_active'], 'Top ancestor fallback remains active when no direct current item exists');
baselineSame('https://example.test/external?x=1&y=2', $top['items'][1]['href'], 'External destination is preserved');
baselineSame(true, str_contains($top['items'][0]['href'], 'layout=left'), 'Internal top URLs retain explicit variant');
baselineSame('Navigation', $top['labels']['navigation'], 'Top labels use supplied presentation language');
$withDirect = $source;
$withDirect['items'][] = ['title' => 'Direct', 'href' => '', 'wiki_id' => 'cs:section:child:deep', 'children' => []];
$direct = reskin_top_navigation_model($withDirect, 'cs:section:child:deep', $variant, 'en');
baselineSame(false, $direct['items'][0]['is_active'], 'Direct current item suppresses top ancestor fallback');
baselineSame(true, $direct['items'][2]['is_current'], 'Direct top current item remains current');

$desktopHtml = reskin_sidebar_navigation_html($source, 'cs:section:child:deep', $variant, 'desktop', 'Toggle fixture');
$desktop = baselineXpath($desktopHtml);
baselineSame(1, $desktop->query('//a[@data-wiki-id="cs:section:child:deep" and contains(@class,"is-active")]')->length, 'Sidebar projection retains full-depth active link');
baselineSame(2, $desktop->query('//input[@checked]')->length, 'Sidebar active ancestors are expanded');
baselineSame(true, str_contains($desktopHtml, 'Second list'), 'Sidebar retains additional lists');
baselineSame(true, str_contains($desktopHtml, 'Intro'), 'Sidebar retains surrounding native prose');
baselineSame(0, (new DOMXPath($source['document']))->query('//input')->length, 'Sidebar projection does not mutate its source DOM');
$offcanvas = baselineXpath(reskin_sidebar_navigation_html($source, 'cs:section:child:deep', $variant, 'offcanvas', 'Toggle fixture'));
baselineSame(2, $offcanvas->query('//input[starts-with(@id,"reskin-toggle-offcanvas-")]')->length, 'Offcanvas projection has its own IDs');
baselineSame(0, $offcanvas->query('//input[starts-with(@id,"reskin-toggle-desktop-")]')->length, 'Offcanvas cannot inherit desktop IDs');

// Section links keep their #fragment in every projection and are never the current item.
$sections = reskin_parse_navigation('<ul><li><div class="li"><a href="/doku.php?id=cs:sluzby:start" data-wiki-id="cs:sluzby:start">Services</a></div><ul><li><div class="li"><a href="/doku.php?id=cs:sluzby:start#cloud" data-wiki-id="cs:sluzby:start">Cloud</a></div></li></ul></li></ul>');
$sectionTop = reskin_top_navigation_model($sections, 'cs:sluzby:start', $variant, 'en')['items'][0];
baselineSame([true, false, true], [$sectionTop['is_current'], $sectionTop['children'][0]['is_current'], str_ends_with($sectionTop['children'][0]['href'], '#cloud')], 'Top section link keeps its fragment and is not current');
$sectionSide = baselineXpath(reskin_sidebar_navigation_html($sections, 'cs:sluzby:start', $variant, 'desktop', 'Toggle fixture'));
baselineSame([1, 1], [$sectionSide->query('//a[contains(@class,"is-active")]')->length, $sectionSide->query('//a[contains(@href,"#cloud") and contains(@href,"layout=left") and not(contains(@class,"is-active"))]')->length], 'Sidebar section link keeps its fragment and is not active');

// Public title APIs remain compatible, including native action-title priority.
baselineRequest('cs:about:start');
$originalEventHandler = $EVENT_HANDLER;
$EVENT_HANDLER = clone $EVENT_HANDLER;
$nativeCalls = 0;
$EVENT_HANDLER->register_hook('PARSER_CACHE_USE', 'BEFORE', null, static function ($event) use (&$nativeCalls) {
    if ($event->data instanceof \dokuwiki\Cache\CacheRenderer && $event->data->mode === 'xhtml' && $event->data->page === 'cs:sidebar') $nativeCalls++;
});
try {
    $ACT = 'edit';
    baselineSame(true, str_starts_with(reskin_page_title(), '✎ '), 'Native action title retains priority');
    baselineSame(0, $nativeCalls, 'Native action title does not eagerly render navigation');
} finally {
    $ACT = 'show';
    $EVENT_HANDLER = $originalEventHandler;
}
$prepared = reskin_current_navigation();
$prepared['document']->documentElement->setAttribute('data-mutation', 'fixture');
$fresh = reskin_current_navigation();
baselineSame(false, $fresh['document']->documentElement->hasAttribute('data-mutation'), 'Consumers cannot mutate the cached DOM');

// Read checks/fallback are fresh even when an earlier output is already parsed.
$originalSidebar = $conf['sidebar'];
$originalAcl = $AUTH_ACL;
try {
    $conf['sidebar'] = 'private-navigation';
    baselinePage('cs:private-navigation', "  * [[cs:about:start|Private navigation]]\n");
    baselineSame('Private navigation', reskin_title_from_sidebar('cs:about:start'), 'Readable scoped navigation warms parsed data');
    $AUTH_ACL[] = "cs:private-navigation @ALL 0";
    baselineSame([], reskin_current_navigation()['links'], 'Denied navigation cannot reuse previously parsed private data');
    baselineSame(null, reskin_title_from_sidebar('cs:about:start'), 'Denied navigation cannot supply a title');
    baselineSame([], reskin_current_top_navigation()['items'], 'Denied navigation cannot supply top items');
    baselineSame(0, baselineXpath(baselineRender('sidebar.php'))->query('//a')->length, 'Denied navigation remains empty in the view');
    baselinePage('en:private-navigation', "  * [[cs:about:start|Public counterpart]]\n");
    baselineSame('Public counterpart', reskin_title_from_sidebar('cs:about:start'), 'Readable counterpart still follows native fallback policy');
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
$EVENT_HANDLER->register_hook('RENDERER_CONTENT_POSTPROCESS', 'BEFORE', null, static function ($event) use (&$renders, &$fail) {
    global $ID;
    if ($ID !== 'cs:dynamic-navigation' || $event->data[0] !== 'xhtml') return;
    if ($fail) throw new RuntimeException('fixture navigation renderer failure');
    $event->data[1] = str_replace('About', 'About ' . ++$renders, $event->data[1]);
});
try {
    $conf['sidebar'] = 'dynamic-navigation';
    baselinePage('cs:dynamic-navigation', "~~NOCACHE~~\n\n  * [[cs:about:start|About]]\n");
    $TOC = [['title' => 'Sentinel', 'link' => '#sentinel', 'level' => 1]];
    baselineSame('About 1', reskin_title_from_sidebar('cs:about:start'), 'NOCACHE title sees first native render');
    baselineSame('About 2', reskin_current_top_navigation()['items'][0]['title'], 'NOCACHE top menu sees a fresh native render');
    baselineSame(true, str_contains(baselineRender('sidebar.php'), 'About 3'), 'NOCACHE sidebar sees a fresh native render');
    baselineSame(3, $renders, 'Parsed reuse does not suppress native render postprocessors');
    baselineSame($originalId, $ID, 'Native navigation includes preserve request ID');
    baselineSame([['title' => 'Sentinel', 'link' => '#sentinel', 'level' => 1]], $TOC, 'Native navigation includes preserve caller TOC');
    $fail = true;
    $threw = false;
    try {
        reskin_current_navigation();
    } catch (RuntimeException $error) {
        $threw = $error->getMessage() === 'fixture navigation renderer failure';
    }
    baselineSame(true, $threw, 'Native navigation renderer failures propagate');
    baselineSame($originalId, $ID, 'Failed navigation include restores request ID');
    baselineSame([['title' => 'Sentinel', 'link' => '#sentinel', 'level' => 1]], $TOC, 'Failed navigation include restores caller TOC');
} finally {
    $conf['sidebar'] = $originalSidebar;
    $EVENT_HANDLER = $originalEventHandler;
    $ID = $originalId;
    $TOC = $originalToc;
}
