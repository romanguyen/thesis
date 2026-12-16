#!/usr/bin/env php
<?php
/** Behavior checks against real DokuWiki APIs and disposable source fixtures. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/m6.php';

$requestedLayout = $argv[1] ?? null;
$checks = 0;
$renderedRequests = 0;
if ($requestedLayout === null) {
    foreach (['default', 'top', 'left', 'metacentrum', 'bootstrap5', 'invalid'] as $layout) {
        $process = proc_open([PHP_BINARY, __FILE__, $layout], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) exit(1);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || $stderr !== '' || !str_contains($stdout, 'baseline passed:')) {
            fwrite(STDERR, "reskin baseline failed ({$layout}):\n{$stdout}{$stderr}");
            exit(1);
        }
        fwrite(STDOUT, $stdout);
        if ($stderr !== '') fwrite(STDERR, $stderr);

        foreach (['archive', 'article', 'empty', 'edit', 'preview', 'ordinary', 'navigation-deep', 'navigation-start', 'home', 'home-empty', 'home-data', 'showcase', 'elements', 'home-en', 'showcase-en', 'elements-en', 'notoc', 'revisions', 'old-revision', 'news-old-revision', 'news-at', 'news-deleted-history', 'search', 'admin', 'signed-in', 'denied', 'fallback'] as $request) {
            $process = proc_open([PHP_BINARY, __FILE__, $layout, $request], [
                0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
            ], $pipes);
            if (!is_resource($process)) exit(1);
            fclose($pipes[0]);
            $html = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0 || $stderr !== '' || $html === '') {
                fwrite(STDERR, "reskin request failed ({$layout}/{$request}):\n{$stderr}{$html}");
                exit(1);
            }
            $doc = new DOMDocument();
            libxml_use_internal_errors(true);
            $doc->loadHTML($html);
            libxml_clear_errors();
            $xpath = new DOMXPath($doc);
            $renderedRequests++;
            // Rendered frame: MetaCentrum has its own; Bootstrap 5 falls back to the CESNET top frame here (combo is disabled in fixtures).
            $selectedLayout = ['left' => 'left', 'metacentrum' => 'metacentrum'][$layout] ?? 'top';
            $localCss = [];
            foreach ($xpath->query('//link[@rel="stylesheet"]') as $link) {
                $path = parse_url($link->getAttribute('href'), PHP_URL_PATH);
                if (str_starts_with((string) $path, '/wiki/lib/tpl/reskin/')) $localCss[] = substr($path, strlen('/wiki/lib/tpl/reskin/'));
            }
            $expectedCss = $selectedLayout === 'metacentrum'
                ? ['vendor/bootstrap/bootstrap.min.css', 'vendor/metacentrum/tokens.css', 'vendor/metacentrum/foundation.css', 'vendor/metacentrum/components.css', 'css/layouts/metacentrum.css']
                : array_merge(['vendor/bootstrap/bootstrap.min.css', 'vendor/bootstrap-icons/bootstrap-icons.min.css', 'css/tokens.css', 'css/bootstrap-overrides.css', 'css/dokuwiki.css', 'css/components.css', 'css/home.css'], $selectedLayout === 'left' ? ['css/frames/left.css'] : []);
            baselineSame($expectedCss, $localCss, "{$layout}/{$request}: ordered selective CSS links");
            baselineSame($selectedLayout, $xpath->query('//body')->item(0)->getAttribute('data-reskin-layout'), "{$layout}/{$request}: body token scope");
            baselineSame(1, $xpath->query('//main[@id="reskin-main" and @tabindex="-1"]')->length, "{$layout}/{$request}: skip target is programmatically focusable");
            baselineSame(0, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " reskin-layout-switcher ")]')->length, "{$layout}/{$request}: legacy layout switcher is replaced by shared preferences");
            baselineSame(1, $xpath->query('//details[@data-header-preferences]')->length, "{$layout}/{$request}: one native preferences disclosure in every layout");
            $chooser = '//details[@data-header-preferences]//div[contains(concat(" ", normalize-space(@class), " "), " reskin-preferences-group--%s ")]/a[contains(concat(" ", normalize-space(@class), " "), " reskin-layout-btn ")]';
            baselineSame($selectedLayout === 'metacentrum' ? 0 : 2, $xpath->query(sprintf($chooser, 'layouts'))->length, "{$layout}/{$request}: layout choices only where the style has no own frame");
            baselineSame(3, $xpath->query(sprintf($chooser, 'styles'))->length, "{$layout}/{$request}: style choices in every style");
            $expectedStyle = in_array($layout, ['metacentrum', 'bootstrap5'], true) ? $layout : 'cesnet';
            $currentStyle = $xpath->query(sprintf($chooser, 'styles') . '[@aria-current="page"]');
            baselineSame([1, $expectedStyle === 'cesnet' ? '' : 'style=' . $expectedStyle], [$currentStyle->length, (string) (preg_match('/style=[a-z0-9]+/', $currentStyle->item(0)?->getAttribute('href') ?? '', $m) ? $m[0] : '')], "{$layout}/{$request}: current style is marked and linked");
            baselineSame($expectedStyle === 'metacentrum' ? 'metacentrum' : 'cesnet', $xpath->query('//body')->item(0)->getAttribute('data-reskin-style'), "{$layout}/{$request}: body exposes the rendered look");
            // A renamed look must not orphan its stylesheet: the rendered classes have to match its selectors.
            $lookClass = array_values(preg_grep('/^reskin-style-/', preg_split('/\s+/', $xpath->query('//*[@id="dokuwiki__site"]')->item(0)->getAttribute('class'))))[0] ?? '';
            if ($selectedLayout === 'metacentrum') baselineSame(true, str_contains((string) file_get_contents(dirname(__DIR__) . "/css/layouts/{$selectedLayout}.css"), ".{$lookClass}"), "{$layout}/{$request}: layout stylesheet targets the rendered look class");
            else baselineSame('reskin-style-cesnet', $lookClass, "{$layout}/{$request}: look class; CESNET is the only style loading the shared files, so they need no prefix");
            if ($request === 'search' || $request === 'edit') baselineSame(0, $xpath->query('//nav[contains(@class,"reskin-topnav")]//a[@aria-current]')->length, "{$layout}/{$request}: no navigation item is current outside show");
            baselineSame($selectedLayout === 'metacentrum' ? 1 : 0, $xpath->query('//*[@data-design-header]')->length, "{$layout}/{$request}: canonical header belongs only to MetaCentrum");
            baselineSame($selectedLayout === 'metacentrum' ? 1 : 0, $xpath->query('//head/script[@type="module" and @blocking="render" and contains(@src,"/vendor/metacentrum/mc-elements.js?v=")]')->length, "{$layout}/{$request}: element bundle loads before first paint only in MetaCentrum");
            baselineSame($selectedLayout === 'metacentrum' ? 0 : 1, $xpath->query('//head/script[not(@src) and contains(.,"reskin-theme") and not(preceding::link[@rel="stylesheet"])]')->length, "{$layout}/{$request}: stored colour mode applies before stylesheets, so dark pages do not paint light first");
            baselineSame($selectedLayout === 'metacentrum' ? 1 : 0, $xpath->query('//mc-footer')->length, "{$layout}/{$request}: canonical footer belongs only to MetaCentrum");
            baselineSame(1, $xpath->query('//meta[@name="referrer" and @content="no-referrer"]')->length, "{$layout}/{$request}: actual page URL is not an HTTP referrer");
            $analyticsAllowed = !in_array($request, ['edit', 'preview', 'revisions', 'search', 'admin', 'signed-in', 'denied'], true);
            baselineSame($analyticsAllowed ? 1 : 0, $xpath->query('//script[@defer and contains(@src,"/js/analytics.js?")]')->length, "{$layout}/{$request}: analytics only on anonymous show actions");
            // The consent prompt and its footer control exist exactly where the tracker can load, hidden until the script runs.
            $consent = '//section[@data-analytics-consent and @hidden and @aria-labelledby="reskin-consent-title"]';
            baselineSame($analyticsAllowed ? 1 : 0, $xpath->query($consent)->length, "{$layout}/{$request}: consent prompt rendered hidden only with analytics");
            $footerControl = ($selectedLayout === 'metacentrum' ? '//mc-footer' : '//footer') . '//button[@type="button" and @data-analytics-consent-open]';
            baselineSame($analyticsAllowed ? [1, 1] : [0, 0], [$xpath->query($footerControl)->length, $xpath->query('//*[@data-analytics-consent-slot and @hidden]')->length], "{$layout}/{$request}: hidden footer control reopens the prompt only with analytics");
            if ($analyticsAllowed) {
                baselineSame(1, $xpath->query('//*[@id="dokuwiki__site"]/*[last()][@data-analytics-consent]')->length, "{$layout}/{$request}: prompt is the site's last child, so it sticks after the footer");
                $choices = iterator_to_array($xpath->query($consent . '//button[@type="button" and @data-consent]'));
                baselineSame(['granted', 'denied'], array_map(static fn(DOMElement $b): string => $b->getAttribute('data-consent'), $choices), "{$layout}/{$request}: Allow, then Decline");
                baselineSame(1, count(array_unique(array_map(static fn(DOMElement $b): string => $b->getAttribute('class'), $choices))), "{$layout}/{$request}: Allow and Decline carry equal weight");
            }
            if (baselineM6Verify($request, $xpath, $layout)) continue;
            if (preg_match('/^(home|showcase|elements)/', $request)) {
                $isEnglish = str_ends_with($request, '-en');
                $isShowcase = str_starts_with($request, 'showcase');
                $isElements = str_starts_with($request, 'elements');
                $isInline = in_array($layout, ['left'], true) || $isShowcase || $isElements;
                $isDesign = $selectedLayout === 'metacentrum'; // Cards and DataTables replace the CESNET rows, hexagons and slider.
                $class = static fn(string $name): string => 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")';
                $updateCard = $isDesign ? '//section[' . $class('reskin-update-card') . ']' : '//article[' . $class('reskin-update-card') . ']';
                $updateItem = $isDesign ? '//tbody/tr' : '//ul[' . $class('reskin-update-list') . ']/li';
                $language = $isEnglish ? 'en' : 'cs';
                baselineSame($language, $doc->documentElement->getAttribute('lang'), "{$layout}/{$request}: document language");
                baselineSame($isShowcase || $isElements ? 0 : 1, $xpath->query($isDesign ? '//section[' . $class('reskin-hero') . ']' : '//section[' . $class('reskin-hero') . ']')->length, "{$layout}/{$request}: hero placement");
                baselineSame($isElements ? 0 : 2, $xpath->query($updateCard)->length, "{$layout}/{$request}: update cards");
                baselineSame(!$isElements && $isInline ? 1 : 0, $xpath->query('//section[contains(@class,"reskin-updates--inline")]')->length, "{$layout}/{$request}: inline updates");
                if (!$isElements) {
                    $newsCount = $request === 'home-empty' ? 0 : ($isEnglish ? 2 : 3);
                    baselineSame($newsCount, $xpath->query('(' . $updateCard . ')[1]' . $updateItem)->length, "{$layout}/{$request}: live news items");
                    $newsTitle = $xpath->query($isDesign ? '(//a[' . $class('reskin-update-item-title') . '])[1]' : '(//span[' . $class('reskin-update-item-title') . '])[1]')->item(0)?->textContent;
                    $expectedTitle = $newsCount ? ($isEnglish ? 'Mirror' : 'Repeat') : null;
                    baselineSame($expectedTitle, $newsTitle, "{$layout}/{$request}: news rows come from articles, never invented");
                    baselineSame(0, $xpath->query('(' . $updateCard . ')[2]' . ($isDesign ? '//tbody/tr' : '//li'))->length, "{$layout}/{$request}: missing outage policy");
                }
                // Without fragment pages the sections are not rendered; nothing is invented.
                $metricCount = $request === 'home-data' ? 2 : 0;
                $storyCount = $request === 'home-data' ? 5 : 0;
                $metricLink = $isDesign ? '//a[' . $class('reskin-metric-link') . ' and ' . $class('mc-card') . ']' : '//a[' . $class('reskin-metric-link') . ']';
                baselineSame($metricCount, $xpath->query($metricLink)->length, "{$layout}/{$request}: metric fragment cards");
                baselineSame(0, $xpath->query($metricLink . '[@role]')->length, "{$layout}/{$request}: service cards retain native link semantics");
                baselineSame($storyCount, $xpath->query($isDesign ? '//article[' . $class('reskin-story-item') . ' and ' . $class('mc-card') . ']' : '//article[' . $class('reskin-story-item') . ']')->length, "{$layout}/{$request}: story fragment cards");
                baselineSame($metricCount && $isInline ? 1 : 0, $xpath->query('//section[contains(@class,"reskin-metrics--inline")]')->length, "{$layout}/{$request}: inline metrics");
                if ($storyCount) {
                    $trackId = $isInline ? 'reskinStoryTrackInline' : 'reskinStoryTrack';
                    baselineSame($isDesign ? 0 : 1, $xpath->query('//div[@id="' . $trackId . '"]')->length, "{$layout}/{$request}: slider track ID, plain cards in MetaCentrum");
                    baselineSame($isDesign ? 0 : 2, $xpath->query('//button[@aria-controls="' . $trackId . '"]')->length, "{$layout}/{$request}: slider control targets");
                    if (!$isDesign) {
                        $storyStyles = array_map(static fn(DOMElement $image): string => $image->getAttribute('style'), iterator_to_array($xpath->query('//span[' . $class('reskin-story-image') . ']')));
                        baselineSame(true, str_contains($storyStyles[0], "url('https://example.test/one.jpg')"), "{$layout}/{$request}: story image URL passes through");
                        baselineSame([true, true], [str_contains($storyStyles[2], "url('/wiki/lib/exe/fetch.php?w=800&tok="), str_ends_with($storyStyles[2], "&media=news:banner.png');")], "{$layout}/{$request}: story media ID uses the native resized fetch URL");
                        baselineSame(true, str_contains($storyStyles[3], 'media=news:poster.png'), "{$layout}/{$request}: leading colon media ID resolves");
                        baselineSame(['', 1], [$storyStyles[4], $xpath->query('//span[' . $class('reskin-story-image') . ' and not(@style)]')->length], "{$layout}/{$request}: unreadable story media gets no image");
                        baselineSame(1, $xpath->query('//span[' . $class('reskin-story-image--whole') . ' and contains(@style,"media=news:banner.png")]')->length, "{$layout}/{$request}: only the wide banner is shown whole; 16:9 fills the slot");
                    }
                }
                if ($isDesign) {
                    baselineSame(1, $xpath->query('//h1')->length, "{$layout}/{$request}: one page title");
                    baselineSame(0, $xpath->query('//*[@data-theme-toggle]')->length, "{$layout}/{$request}: light-only style has no theme control");
                }
                if (!$isShowcase && !$isElements) {
                    baselineSame(1, $xpath->query('//div[@class="' . ($isDesign ? 'mc-page-header__content' : 'reskin-hero-content') . '"]//strong[normalize-space(.)="Hero content"]')->length, "{$layout}/{$request}: native hero wiki rendering");
                    baselineSame(1, $xpath->query('//div[@class="reskin-page"]//' . ($isDesign ? 'h2' : 'h1') . '[normalize-space(.)="Home"]')->length, "{$layout}/{$request}: normal page content");
                    $hasFooterPage = $request === 'home-data';
                    baselineSame($hasFooterPage ? 1 : 0, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " reskin-footer-wiki ")]//strong[normalize-space(.)="Fixture contact"]')->length, "{$layout}/{$request}: localized footer page supplies contact details");
                    baselineSame(0, $xpath->query('//a[@href="mailto:support@cesnet.cz"]')->length, "{$layout}/{$request}: the template has no contact details of its own");
                }
                $ids = [];
                foreach ($xpath->query('//*[@id]') as $element) $ids[] = $element->getAttribute('id');
                baselineSame(count($ids), count(array_unique($ids)), "{$layout}/{$request}: unique component/sidebar IDs");
                continue;
            }
            $archiveCount = $request === 'archive' ? 3 : 0;
            baselineSame($archiveCount, $xpath->query('//article[contains(@class,"reskin-news-article--archive")]')->length, "{$layout}/{$request}: archive cards");
            baselineSame(1, $xpath->query('//nav[contains(@class,"reskin-pagetools")]')->length, "{$layout}/{$request}: page tools policy");
            if ($archiveCount) {
                baselineSame(1, $xpath->query('//div[@class="reskin-page"]//strong[normalize-space(.)="archive"]')->length, "{$layout}/{$request}: native archive introduction is retained");
                $cards = [];
                foreach ($xpath->query('//a[contains(@class,"reskin-news-heading-link")]') as $link) $cards[trim($link->textContent)] = $link->getAttribute('href');
                baselineSame(['Repeat', 'Second article', 'First article'], array_keys($cards), "{$layout}/{$request}: cards list the newest articles first");
                parse_str((string) parse_url($cards['Repeat'], PHP_URL_QUERY), $cardParams);
                baselineSame('cs:news:2026-01-03-repeat', $cardParams['id'], "{$layout}/{$request}: a card opens the article page");
                $repeatCard = '//article[contains(@class,"reskin-news-article--archive")][.//a[contains(@class,"reskin-news-heading-link")][normalize-space(.)="Repeat"]]';
                baselineSame(1, $xpath->query($repeatCard . '//div[contains(@class,"reskin-news-body")]//p[normalize-space(.)="Body of Repeat."]')->length, "{$layout}/{$request}: a card carries its article's opening native text");
                baselineSame(0, $xpath->query('//div[contains(@class,"reskin-news-body")]//h1')->length, "{$layout}/{$request}: the card text omits the article title");
            } elseif ($request === 'article') {
                baselineSame(1, $xpath->query('//h1[normalize-space(.)="Repeat"]')->length, "{$layout}/article: native article page");
                baselineSame(true, str_starts_with($xpath->query('//title')->item(0)->textContent, 'Repeat'), "{$layout}/article: native page title");
                parse_str((string) parse_url($xpath->query('//link[@hreflang="en"]')->item(0)->getAttribute('href'), PHP_URL_QUERY), $alternateParams);
                baselineSame('en:news:2026-01-03-repeat', $alternateParams['id'], "{$layout}/article: the counterpart is the page of the same name");
            } elseif ($request === 'empty') {
                baselineSame(1, $xpath->query('//h1[normalize-space(.)="News"]')->length, "{$layout}/empty: native wiki content rendered");
            } elseif ($request === 'fallback') {
                // A reader who asked for Czech sees the English page; the notice is written and marked in Czech.
                $notice = '//*[contains(concat(" ", normalize-space(@class), " "), " reskin-i18n-fallback ")]';
                baselineSame(['en', 1, 'cs'], [$doc->documentElement->getAttribute('lang'), $xpath->query($notice)->length, $xpath->query($notice)->item(0)?->getAttribute('lang')], "{$layout}/fallback: one notice, marked as Czech on an English page");
                baselineSame('Požadovaný obsah není dostupný v jazyce Čeština. Zobrazuje se jazyk English.', $xpath->evaluate('normalize-space(' . $notice . ')'), "{$layout}/fallback: notice text is in the requested language");
            } elseif (in_array($request, ['edit', 'preview'], true)) {
                baselineSame(1, $xpath->query('//textarea[@name="wikitext"]')->length, "{$layout}/edit: native editor remains available");
                $bootstrapForm = $selectedLayout === 'metacentrum' ? 0 : 1; // MetaCentrum maps native forms in its own stylesheet.
                baselineSame($bootstrapForm, $xpath->query('//textarea[@name="wikitext" and contains(@class,"form-control")]')->length, "{$layout}/edit: editor gets Bootstrap's field class");
                baselineSame($bootstrapForm, $xpath->query('//button[@id="edbtn__save" and contains(@class,"btn-primary")]')->length, "{$layout}/edit: save is the primary button");
                baselineSame(0, $xpath->query('//form[@id="dw__search"]//*[contains(@class,"form-control") and not(contains(@class,"reskin-"))]')->length, "{$layout}/edit: quick search is not a wiki form");
                if ($request === 'preview') {
                    baselineSame(1, $xpath->query('//div[@class="preview"]//strong[normalize-space(.)="Preview body"]')->length, "{$layout}/preview: native preview content");
                }
            } elseif ($request === 'ordinary') {
                baselineSame(1, $xpath->query('//aside[contains(@class,"reskin-page-toc")]')->length, "{$layout}/ordinary: content initializes TOC before extraction");
                baselineSame(1, $xpath->query('//h2[@id="second_section"]')->length, "{$layout}/ordinary: native heading anchors");
            } elseif (str_starts_with($request, 'navigation-')) {
                // MetaCentrum's mc-header is the sidebar, so no drawer copy is rendered there.
                $sidebarCopies = ['left' => 2, 'metacentrum' => 0][$layout] ?? 1;
                $topCopies = $layout === 'left' ? 0 : 1;
                $title = $request === 'navigation-deep' ? 'Deep child' : 'About';
                $activeId = $request === 'navigation-deep' ? 'cs:about:details:deep' : 'cs:about:start';
                baselineSame($title . ' – DokuWiki', $xpath->query('//title')->item(0)->textContent, "{$layout}/{$request}: title from full sidebar source, then the wiki title");
                baselineSame($sidebarCopies, $xpath->query('//a[@data-wiki-id="' . $activeId . '" and contains(@class,"is-active")]')->length, "{$layout}/{$request}: sidebar active policy");
                baselineSame($topCopies, $xpath->query('//nav[contains(@class,"reskin-topnav")]')->length, "{$layout}/{$request}: top visibility");
                baselineSame(0, $xpath->query('//nav[contains(@class,"reskin-topnav")]//a[normalize-space(.)="Deep child"]')->length, "{$layout}/{$request}: top menu depth limit");
                $ids = [];
                foreach ($xpath->query('//input[contains(@class,"reskin-nav-toggle-input")]') as $input) $ids[] = $input->getAttribute('id');
                baselineSame(count($ids), count(array_unique($ids)), "{$layout}/{$request}: sidebar instances do not share toggle IDs");
            }
        }
    }
    fwrite(STDOUT, "reskin request baseline passed: {$renderedRequests} rendered requests, {$checks} assertions\n");
    exit(0);
}

if (!in_array($requestedLayout, ['default', 'top', 'left', 'metacentrum', 'bootstrap5', 'invalid'], true)) {
    fwrite(STDERR, "Usage: php lib/tpl/reskin/tests/run.php [default|top|left|metacentrum|bootstrap5|invalid]\n");
    exit(1);
}
$_GET = match ($requestedLayout) {
    'default' => [],
    'invalid' => ['layout' => 'unknown', 'style' => 'unknown'],
    'metacentrum', 'bootstrap5' => ['style' => $requestedLayout],
    default => ['layout' => $requestedLayout],
};
require __DIR__ . '/bootstrap.php';
$checks = 0;

function baselineSame($expected, $actual, string $label): void
{
    global $checks;
    $checks++;
    if ($expected !== $actual) {
        throw new RuntimeException($label . "\nExpected: " . var_export($expected, true)
            . "\nActual: " . var_export($actual, true));
    }
}

try {
    $layout = $requestedLayout === 'left' ? 'left' : 'top';
    $style = in_array($requestedLayout, ['metacentrum', 'bootstrap5'], true) ? $requestedLayout : 'cesnet';
    baselineSame(['layout' => $layout, 'style' => $style], reskin_variant_context(), 'Layout and style selection');
    $params = array_merge($layout === 'top' ? [] : ['layout' => $layout], $style === 'cesnet' ? [] : ['style' => $style]);
    baselineSame(array_merge($params, ['do' => 'edit']), reskin_url_variant_params(reskin_variant_context(), ['do' => 'edit']), 'URL layout and extra parameters');

    // News: a start page plus one page per article; `YYYY-MM-DD-name` is the same in both languages.
    $newsArticles = [
        'cs:news:2026-01-03-repeat' => 'Repeat', 'cs:news:2026-01-02-second' => 'Second article', 'cs:news:2026-01-01-first' => 'First article',
        'en:news:2026-01-03-repeat' => 'Mirror', 'en:news:2026-01-02-second' => 'Second article (en)',
    ];
    baselinePage('cs:news:start', "====== News ======\n\nImported **archive**; original publication dates are retained.\n");
    baselinePage('en:news:start', "====== News ======\n\nImported **archive**.\n");
    foreach ($newsArticles as $id => $title) baselinePage($id, "====== {$title} ======\nBody of {$title}.\n");
    baselinePage('cs:news-edge', (string) file_get_contents(__DIR__ . '/fixtures/news-edge.txt'));
    baselinePage('cs:ordinary', "====== Ordinary ======\n===== First section =====\nOne.\n===== Second section =====\nTwo.\n===== Third section =====\nThree.\n");
    baselinePage('cs:sidebar', (string) file_get_contents(__DIR__ . '/fixtures/sidebar.txt'));
    baselinePage('cs:start', "====== Home ======\nWelcome.\n");
    baselinePage('en:start', "====== Home ======\nWelcome.\n");
    foreach (['cs:about:start', 'cs:about:details:start', 'cs:about:details:deep'] as $id) {
        baselinePage($id, "====== Fixture page ======\nText.\n");
    }
    baselinePage('en:only-english', "====== English fallback ======\n");
    baselinePage('legacy-page', "====== Legacy ======\n");
    baselinePage('cs:restricted', "====== Private ======\n");
    baselinePage('en:restricted', "====== Public counterpart ======\n");
    baselinePage('cs:secret:sidebar', "  * [[cs:restricted|Hidden navigation]]\n");
    baselinePage('cs:fragments:rows', (string) file_get_contents(__DIR__ . '/fixtures/home-rows.txt'));
    baselinePage('cs:fragments:malformed', "  * Missing separator\n  * Incomplete | only two\n");
    baselineRequest('cs:news:start');

    $request = $argv[2] ?? null;
    if ($request !== null) {
        if (preg_match('/^(home|showcase|elements)/', $request)) {
            $language = str_ends_with($request, '-en') ? 'en' : 'cs';
            baselinePage($language . ':hero', "====== Fixture hero ======\n**Hero content**\n");
            baselinePage($language . ':variants:news', "====== News showcase ======\n");
            baselinePage($language . ':variants:it4i-elements', "====== Elements showcase ======\n");
            $page = str_starts_with($request, 'showcase') ? 'variants:news' : (str_starts_with($request, 'elements') ? 'variants:it4i-elements' : 'start');
            if ($request === 'home-empty') foreach (array_keys($newsArticles) as $id) unlink(wikiFN($id));
            if ($request === 'home-data') {
                baselinePage('cs:fragments:home_metric_cards', (string) file_get_contents(__DIR__ . '/fixtures/home-rows.txt'));
                baselinePage('cs:fragments:home_metric_highlights', "  * 42 | Fixture metric\n");
                // Header-only PNGs: the template reads only their size; nothing is fetched here.
                $png = static fn(int $w, int $h): string => "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)
                    . pack('N', crc32('IHDR' . pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0))) . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
                foreach (['news:banner.png' => [1200, 240], 'news:poster.png' => [1600, 900], 'cs:secret:hidden.png' => [800, 450]] as $media => [$w, $h]) {
                    io_makeFileDir(mediaFN($media));
                    file_put_contents(mediaFN($media), $png($w, $h));
                }
                baselinePage('cs:fragments:home_stories', "  * 01/01 | 2026 | First story | news:start | https://example.test/one.jpg\n  * 02/01 | 2026 | Second story | news:start | https://example.test/two.jpg\n"
                    . "  * 03/01 | 2026 | Banner story | news:start | news:banner.png\n  * 04/01 | 2026 | Poster story | news:start | :news:poster.png\n  * 05/01 | 2026 | Hidden story | news:start | cs:secret:hidden.png\n");
                baselinePage('cs:footer', "**Fixture contact**\n  * Fixture address\n");
            }
            baselineRequest($language . ':' . $page);
        }
        if ($request === 'empty') foreach (array_keys($newsArticles) as $id) unlink(wikiFN($id));
        if ($request === 'article') baselineRequest('cs:news:2026-01-03-repeat');
        if ($request === 'fallback') baselineRequest('en:only-english', ['fallback_from' => 'cs']);
        if ($request === 'edit') $_GET['do'] = 'edit';
        if ($request === 'ordinary') baselineRequest('cs:ordinary');
        if ($request === 'navigation-deep') baselineRequest('cs:about:details:deep');
        if ($request === 'navigation-start') baselineRequest('cs:about:start');
        if ($request === 'preview') {
            $_GET['do'] = 'preview';
            $_POST = ['wikitext' => "====== Preview ======\n**Preview body**\n"];
        }
        baselineM6Prepare($request);
        $_REQUEST = array_merge($_GET, $_POST);
        require DOKU_INC . 'doku.php';
        exit;
    }

    $variant = reskin_variant_context();
    $articles = reskin_news_articles('cs', $variant);
    baselineSame(['cs:news:2026-01-03-repeat', 'cs:news:2026-01-02-second', 'cs:news:2026-01-01-first'], array_column($articles, 'id'), 'News is listed newest first, without the start page');
    baselineSame(['Repeat', 'Second article', 'First article'], array_column($articles, 'title'), 'Titles are the first headings');
    baselineSame(['2026-01-03', '2026-01-02', '2026-01-01'], array_column($articles, 'date_iso'), 'The date is the page name prefix');
    baselineSame('3. 1. 2026', $articles[0]['date'], 'Czech numeric archive date');
    baselineSame(2, count(reskin_news_articles('cs', $variant, 2)), 'Article limit');
    baselineSame([['id' => 'cs:news:2026-01-03-repeat', 'date_iso' => '2026-01-03']], array_slice(reskin_news_article_list('cs'), 0, 1), 'The light list reads no title: only ID and page-name date');
    baselineSame(array_slice($articles, 1, 1), reskin_news_article_rows(array_slice(reskin_news_article_list('cs'), 1, 1), 'cs', $variant), 'Rows of a slice equal the same slice of the full list');
    baselineSame(['de', 'en', 'cs'], reskin_i18n_lang_order('de'), 'Language order keeps an unknown preference first, then fallback and primary');
    baselineSame(['cs', 'en'], reskin_i18n_lang_order('cs'), 'Language order has no duplicates');
    baselineSame('start', reskin_i18n_clean_base(':'), 'An empty base is the start page');
    baselineSame(['en:news:2026-01-03-repeat', 'en:news:2026-01-02-second'], array_column(reskin_news_articles('en', $variant), 'id'), 'Each language lists its own pages');
    baselineSame([], reskin_news_articles('de', $variant), 'A language without news pages has no articles');
    // Names without a valid date prefix are still listed, after the dated ones.
    baselinePage('cs:news:undated', "====== Undated ======\n");
    baselinePage('cs:news:2026-13-45-impossible', "====== Impossible date ======\n");
    $withUndated = reskin_news_articles('cs', $variant);
    baselineSame(['Repeat', 'Second article', 'First article', 'Undated', 'Impossible date'], array_column($withUndated, 'title'), 'Undated pages follow the dated ones');
    baselineSame(['', ''], array_column(array_slice($withUndated, 3), 'date_iso'), 'No date is invented for them');
    unlink(wikiFN('cs:news:undated'));
    unlink(wikiFN('cs:news:2026-13-45-impossible'));
    // Archive-card text: the source without its title; an imported `//Name, date//` first line becomes the author.
    baselineSame(['body' => 'Body of Repeat.', 'author' => ''], reskin_news_article_card('cs:news:2026-01-03-repeat'), 'Card text is the article without its title');
    baselinePage('cs:news:2026-01-04-byline', "====== Byline ======\n\n//Jana Nováková, 4. 1. 2026//\n\nFirst **paragraph**.\n");
    baselineSame(['body' => 'First **paragraph**.', 'author' => 'Jana Nováková'], reskin_news_article_card('cs:news:2026-01-04-byline'), 'An imported byline supplies the card author');
    baselinePage('cs:news:2026-01-04-byline', "====== Emphasis ======\n//Only emphasis//\n\nText.\n");
    baselineSame(['body' => "//Only emphasis//\n\nText.", 'author' => ''], reskin_news_article_card('cs:news:2026-01-04-byline'), 'Emphasis without a date stays article text');
    unlink(wikiFN('cs:news:2026-01-04-byline'));
    // A story image cell ends up in CSS url('…'): values that could leave it give no image; plain URLs pass.
    baselineSame('', reskin_home_story_image("x');background:url(//tracker.example/p.gif")['url'], 'Story image cannot break out of CSS url()');
    baselineSame('https://example.org/a.png', reskin_home_story_image('https://example.org/a.png')['url'], 'Plain story image URL passes unchanged');
    // Archive cards: the first native paragraph only; 10 cards per page, out-of-range pages clamp.
    $excerpt = reskin_news_excerpt_html("First **one**.\n\nSecond paragraph.\n");
    baselineSame([true, false], [str_contains($excerpt, '<strong>one</strong>'), str_contains($excerpt, 'Second')], 'Archive excerpt is the first native paragraph');
    $paging = reskin_news_paging('cs:news:start', 21, 9, $variant);
    baselineSame([3, 3, '', 3], [$paging['current'], $paging['total'], $paging['next'], count($paging['pages'])], 'Archive paging clamps to the last page');
    baselineSame(true, str_contains($paging['prev'], 'page=2'), 'Previous archive page link');
    baselineSame(false, str_contains(reskin_news_paging('cs:news:start', 21, 2, $variant)['prev'], 'page='), 'Page one needs no page parameter');

    baselineSame(['Repeat', 'Nested title', 'Code heading', 'Repeat'], array_column(reskin_i18n_recent_headings('news-edge', 4, 'cs'), 'title'), 'Recent heading labels normalize internal whitespace');

    baselineRequest('cs:news:2026-01-03-repeat');
    $target = reskin_language_targets(reskin_parse_page_id((string) $ID), reskin_variant_context())['en'];
    parse_str((string) parse_url($target['url'], PHP_URL_QUERY), $targetParams);
    baselineSame(array_merge(['id' => 'en:news:2026-01-03-repeat'], $params), $targetParams, 'An article pairs with the page of the same name in the other language');
    baselineSame(true, $target['available'], 'The translated article is available');
    baselineRequest('cs:news:2026-01-01-first');
    $target = reskin_language_targets(reskin_parse_page_id((string) $ID), reskin_variant_context())['en'];
    parse_str((string) parse_url($target['url'], PHP_URL_QUERY), $targetParams);
    baselineSame(array_merge(['id' => 'cs:news:2026-01-01-first'], $params, ['fallback_from' => 'en']), $targetParams, 'An article without a translation keeps the reader on the current article');
    baselineSame(false, $target['available'], 'The missing translation is explicitly unavailable');
    $updates = reskin_news_update_items('cs', 2);
    baselineSame(['Repeat', 'Second article'], array_column($updates, 'title'), 'Recent news rows are the newest articles, limited');
    baselineSame(['2026-01-03', '2026-01-02'], array_column($updates, 'date_iso'), 'Recent news dates');
    baselineSame(true, str_contains($updates[1]['url'], '2026-01-02-second'), 'Recent news opens the article page');
    baselineSame('Mirror', reskin_news_update_items('en', 1)[0]['title'], 'Recent news follow the reader language');
    baselineSame('2026-02-28', reskin_i18n_heading_date_range('**Termín:** 28. 2. 2026', 'outages:start', 'cs')['start'], 'Czech outage date');
    baselineSame('2026-02-28', reskin_i18n_heading_date_range('**Window:** Sat 2026-02-28', 'outages:start', 'en')['start'], 'English outage date');
    baselineSame('', reskin_i18n_heading_date_range('**Window:** 2026-02-30', 'outages:start', 'en')['start'], 'Invalid outage date');
    $outageRange = static fn (string $source, string $lang): array => reskin_i18n_heading_date_range($source, 'outages:start', $lang);
    baselineSame(['start' => '2026-04-14', 'end' => ''], $outageRange('**Window:** 2026-04-14, 07:00–11:00 CEST', 'en'), 'English time-only range stays one day');
    baselineSame(['start' => '2026-04-28', 'end' => '2026-05-02'], $outageRange('**Window:** 2026-04-28 08:00 – 2026-05-02 16:00 CEST', 'en'), 'English outage end date');
    baselineSame(['start' => '2026-04-28', 'end' => '2026-05-02'], $outageRange('**Window:** Tue 2026-04-28 to Sat 2026-05-02', 'en'), 'English weekday/to outage range');
    baselineSame(['start' => '2026-04-14', 'end' => ''], $outageRange('**Termín:** 14. 4. 2026, 07:00–11:00 CEST', 'cs'), 'Czech time-only range stays one day');
    baselineSame(['start' => '2026-04-28', 'end' => '2026-05-02'], $outageRange('**Termín:** 28. 4. 2026 08:00 – 2. 5. 2026 16:00 CEST', 'cs'), 'Czech outage end date');
    baselineSame(['start' => '2026-10-09', 'end' => '2026-10-12'], $outageRange('**Termín:** 9.–12. 10. 2026', 'cs'), 'Czech same-month compact range');
    baselineSame(['start' => '2026-10-09', 'end' => '2026-10-12'], $outageRange('**Termín:** 9-12. 10. 2026', 'cs'), 'Czech MetaVO hyphen range');
    baselineSame(['start' => '2026-06-26', 'end' => '2026-06-29'], $outageRange('**Termín:** 26.6.-29.6.2026', 'cs'), 'Czech shared-year range');
    baselineSame(['start' => '2025-12-30', 'end' => '2026-01-02'], $outageRange('**Termín:** 30. 12. 2025 – 2. 1. 2026', 'cs'), 'Czech cross-year range');
    baselineSame(['start' => '2026-04-28', 'end' => ''], $outageRange('**Window:** 2026-04-28 – 2026-04-31', 'en'), 'Invalid end keeps start');
    baselineSame(['start' => '2026-04-28', 'end' => ''], $outageRange('**Termín:** 28. 4. 2026 – 20. 4. 2026', 'cs'), 'End before start is dropped');
    baselineSame('2026-04-28', reskin_i18n_heading_date_range('**Window:** 2026-04-28 – 2026-05-02', 'outages:start', 'en')['start'], 'Range start date');
    baselineSame('14. 4. 2026', reskin_i18n_format_card_date('2026-04-14', 'cs'), 'Czech numeric card date');
    baselineSame('2026-04-14', reskin_i18n_format_card_date('2026-04-14', 'en'), 'English ISO card date');
    baselineSame(['start' => '2026-04-20', 'end' => '2026-04-22', 'separator' => ' – '], reskin_i18n_format_update_range('2026-04-20', '2026-04-22', 'en'), 'English range stays full ISO');
    baselineSame(['date' => '2026-04-28', 'date_iso' => '2026-04-28', 'end_date' => '2026-05-02', 'end_date_iso' => '2026-05-02', 'date_range_start' => '2026-04-28', 'date_range_separator' => ' – '], reskin_update_item_dates('2026-04-28', '2026-05-02', 'en'), 'English range row fields');
    baselineSame(['start' => '20.', 'end' => '22. 4. 2026', 'separator' => '–'], reskin_i18n_format_update_range('2026-04-20', '2026-04-22', 'cs'), 'Czech same-month range label');
    baselineSame(['start' => '28. 4.', 'end' => '2. 5. 2026', 'separator' => ' – '], reskin_i18n_format_update_range('2026-04-28', '2026-05-02', 'cs'), 'Czech cross-month range label');
    baselineSame(['start' => '30. 12. 2025', 'end' => '2. 1. 2026', 'separator' => ' – '], reskin_i18n_format_update_range('2025-12-30', '2026-01-02', 'cs'), 'Czech cross-year range label');
    baselineSame(['date' => '2026-04-14', 'date_iso' => '2026-04-14', 'end_date' => '', 'end_date_iso' => '', 'date_range_start' => '', 'date_range_separator' => ''], reskin_update_item_dates('2026-04-14', '', 'en'), 'Single-date row fields');
    baselinePage('cs:outages:start', "====== Outages ======\n===== Scheduled =====\n**Termín:** 28. 2. 2026\n");
    baselineSame(true, str_ends_with(reskin_i18n_recent_headings('outages:start', 1, 'cs')[0]['url'], '#scheduled'), 'Outage uses archive anchor');
    baselinePage('cs:outages:start', "====== Outages ======\n===== Migration =====\n  * **Termín:** 28. 4. 2026 08:00 – 2. 5. 2026 16:00 CEST\n===== Scheduled =====\n**Termín:** 28. 2. 2026\n");
    $rangeFeed = reskin_i18n_recent_headings('outages:start', 2, 'cs');
    baselineSame(['2026-04-28', '2026-05-02', '28. 4.', ' – ', '2. 5. 2026'], [$rangeFeed[0]['date_iso'], $rangeFeed[0]['end_date_iso'], $rangeFeed[0]['date_range_start'], $rangeFeed[0]['date_range_separator'], $rangeFeed[0]['end_date']], 'Outage feed exposes end date');
    baselineSame('', $rangeFeed[1]['end_date'], 'Single-date outage feed row has no end');
    baselinePage('cs:outages:start', "====== Outages ======\n===== Scheduled =====\n**Termín:** 28. 2. 2026\n");

    baselineRequest('cs:start');
    baselineSame('en:only-english', reskin_resolve_page('only-english', 'cs')['id'], 'Missing Czech falls back to English');
    baselineSame(true, reskin_resolve_page('only-english', 'cs')['fallback'], 'Fallback is identified');
    baselineSame(false, reskin_resolve_page('legacy-page', 'cs')['found'], 'A page without a language prefix is not resolved');
    baselineSame('cs:about:start', reskin_resolve_page('about', 'cs')['id'], 'Namespace start resolution');
    baselineSame(AUTH_NONE, auth_quickaclcheck('cs:restricted'), 'Real ACL denies private source');
    baselineSame('en:restricted', reskin_resolve_page('restricted', 'cs')['id'], 'ACL-aware counterpart fallback');
    baselineSame('cs:restricted', reskin_resolve_page('restricted', 'cs', false)['id'], 'Explicit non-ACL resolution');
    baselineSame(false, reskin_resolve_fragment('secret:sidebar', 'cs', (string) $ID)['found'], 'Unreadable fragment stays hidden');
    baselineSame(true, reskin_i18n_is_excluded_base('wiki:syntax'), 'Excluded wiki root');
    baselineSame(true, reskin_i18n_is_excluded_base('playground:start'), 'Excluded playground root');
    baselineSame(false, reskin_i18n_is_excluded_base('about:start'), 'Ordinary root');
    baselineSame([
        ['Valid title', 'resources:hardware:start', 'bi-diagram-3'],
        ['Second title', 'https://example.test/', 'bi-search'],
    ], reskin_i18n_home_fragment_rows('fragments:rows', 3, 'cs'), 'Valid rows survive malformed rows');
    baselineSame([], reskin_i18n_home_fragment_rows('fragments:malformed', 3, 'cs'), 'Malformed homepage rows');
    baselineSame([], reskin_i18n_home_fragment_rows('fragments:missing', 3, 'cs'), 'Missing homepage rows');
    foreach (['javascript:alert(1)', 'javascript://example.test/%0Aalert(1)', 'data:text/html,test', 'vbscript:msgbox(1)', 'ftp://example.test/file'] as $url) {
        baselineSame('#', reskin_i18n_home_link($url), 'Homepage rejects executable/unsupported URL: ' . $url);
    }
    foreach (['https://example.test/', 'http://example.test/', '/wiki/doku.php'] as $url) {
        baselineSame($url, reskin_i18n_home_link($url), 'Homepage retains safe URL: ' . $url);
    }
    baselineSame(true, str_contains(reskin_i18n_home_link('news:start'), 'news'), 'Homepage retains native wiki destinations');

    baselineRequest('cs:about:details:deep');
    $sidebar = baselineRender('sidebar.php');
    $xpath = baselineXpath($sidebar);
    baselineSame(1, $xpath->query('//a[@data-wiki-id="cs:about:details:deep" and contains(@class,"is-active")]')->length, 'Deep sidebar active link');
    baselineSame(3, $xpath->query('//li[contains(@class,"is-active-parent")]')->length, 'Sidebar ancestors and normalized language-root home link retain parent state');
    baselineSame('Deep child', reskin_title_from_sidebar('cs:about:details:deep'), 'Title from localized sidebar');
    $top = baselineXpath(baselineRender('topnav.php'));
    baselineSame(0, $top->query('//a[normalize-space(.)="Deep child"]')->length, 'Top menu retains two-level depth');
    baselineSame(1, $top->query('//a[normalize-space(.)="Details"]')->length, 'Top menu retains immediate child');
    baselineSame(1, $top->query('//a[@href="https://example.test/external"]')->length, 'External navigation target');
    $offcanvas = baselineXpath(baselineRender('sidebar.php', 'offcanvas'));
    baselineSame(0, $offcanvas->query('//input[starts-with(@id,"reskin-toggle-desktop-")]')->length, 'Offcanvas has independent toggle IDs');
    baselineSame(2, $offcanvas->query('//input[starts-with(@id,"reskin-toggle-offcanvas-")]')->length, 'Nested offcanvas toggles');

    baselineRequest('cs:about');
    baselineSame('About', reskin_title_from_sidebar('cs:about'), 'Namespace alias title');
    baselineSame(1, baselineXpath(baselineRender('sidebar.php'))->query('//a[@data-wiki-id="cs:about:start" and contains(@class,"is-active")]')->length, 'Sidebar namespace alias is active');
    baselineSame(0, baselineXpath(baselineRender('topnav.php'))->query('//a[normalize-space(.)="About" and contains(@class,"is-active")]')->length, 'Top namespace alias preserves current distinct policy');

    baselinePage('cs:local:sidebar', "====== Local navigation ======\n  * [[cs:about:start|Local about]]\n");
    baselineRequest('cs:local:child');
    baselineSame('Local about', reskin_title_from_sidebar('cs:about:start'), 'Explicit title lookup uses the current request sidebar scope');
    baselinePage('en:sidebar', str_replace('cs:', 'en:', (string) file_get_contents(__DIR__ . '/fixtures/sidebar.txt')));
    baselinePage('en:about:start', "====== English page ======\n");
    baselinePage('en:about:details:start', "====== English details ======\n");
    baselinePage('en:about:details:deep', "====== English deep ======\n");
    baselineRequest('en:about:details:deep');
    baselineSame('Deep child', reskin_title_from_sidebar('en:about:details:deep'), 'English sidebar title');
    baselineSame(1, baselineXpath(baselineRender('sidebar.php'))->query('//a[@data-wiki-id="en:about:details:deep" and contains(@class,"is-active")]')->length, 'English deep active link');
    baselineSame(0, baselineXpath(baselineRender('topnav.php'))->query('//a[normalize-space(.)="Deep child"]')->length, 'English top depth limit');

    // Real DokuWiki event instrumentation: repeated includes retain native hook lifetimes.
    baselineRequest('cs:about:details:deep');
    $originalEventHandler = $EVENT_HANDLER;
    $EVENT_HANDLER = clone $EVENT_HANDLER;
    $cacheUses = 0;
    $EVENT_HANDLER->register_hook('PARSER_CACHE_USE', 'BEFORE', null, static function ($event) use (&$cacheUses) {
        if ($event->data instanceof \dokuwiki\Cache\CacheRenderer && $event->data->mode === 'xhtml' && $event->data->page === 'cs:sidebar') $cacheUses++;
    });
    try {
        reskin_title_from_sidebar('cs:about:details:deep');
        baselineRender('topnav.php');
        baselineRender('sidebar.php', 'desktop');
        baselineRender('sidebar.php', 'offcanvas');
        baselineSame(4, $cacheUses, 'Navigation consumers preserve native XHTML cache-use hooks');
    } finally {
        $EVENT_HANDLER = $originalEventHandler;
    }

    $uiLanguage = $conf['lang'];
    baselineRequest('cs:start');
    baselineUiLanguage('cs');
    $source = "~~PROJECT:Alpha <beta>~~\n\n~~GOAL~~\n\n**Native prose**\n\n~~ENDGOAL~~\n\n~~LINKS:https://example.test/info|javascript:alert(1)~~\n\n~~ENDPROJECT~~\n";
    $renderInfo = [];
    $card = (string) p_render('xhtml', p_get_instructions($source), $renderInfo);
    baselineSame(true, str_contains($card, 'Alpha &lt;beta&gt;'), 'Project title escaped');
    baselineSame(true, str_contains($card, '<strong>Native prose</strong>'), 'Native syntax inside project card');
    baselineSame(1, baselineXpath($card)->query('//nav[contains(@class,"reskin-project-actions")]//a')->length, 'Invalid project action omitted');
    baselineSame(true, str_contains($card, 'Cíl projektu'), 'Czech project label');
    baselineRequest('en:start');
    baselineUiLanguage('en');
    $card = (string) p_render('xhtml', p_get_instructions($source), $renderInfo);
    baselineSame(true, str_contains($card, 'Project goal'), 'English project label follows the UI language');
    baselineUiLanguage($uiLanguage);

    require __DIR__ . '/m2.php';
    require __DIR__ . '/m3.php';
    require __DIR__ . '/m4.php';
    require __DIR__ . '/m5.php';
    if ($requestedLayout === 'metacentrum') require __DIR__ . '/page-header.php';
    fwrite(STDOUT, "reskin baseline passed: {$requestedLayout}, {$checks} assertions\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
