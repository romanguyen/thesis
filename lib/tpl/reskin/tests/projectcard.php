<?php

/** Project-card markers, rendering, languages and optional links. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$originalUiLanguage = $conf['lang'];
try {
    foreach (['cs', 'en'] as $language) {
        fixtureRequest($language . ':start');
        setUiLanguage($language);
        foreach (
            [
                '' => 0,
                'https://example.test/info' => 1,
                '|https://example.test/results' => 1,
                'https://example.test/info|https://example.test/results' => 2,
                'javascript:alert(1)|ftp://example.test/file' => 0
            ] as $links => $expected
        ) {
            $source =
                "~~PROJECT:Fixture & title~~\n\n~~PERIOD:2026~~\n\n~~GOAL~~\n\n**Native goal**\n\n~~ENDGOAL~~\n\n~~TASKS~~\n\nNative tasks.\n\n~~ENDTASKS~~\n\n~~LINKS:" .
                $links .
                "~~\n\n~~ENDPROJECT~~\n";
            $info = [];
            $rendered = (string) p_render('xhtml', p_get_instructions($source), $info);
            $xpath = xpathFor($rendered);
            assertSame(
                $expected,
                $xpath->query('//a[@class="reskin-project-action"]')->length,
                $language . ': optional project action slots'
            );
            assertSame(
                1,
                $xpath->query('//strong[normalize-space(.)="Native goal"]')->length,
                $language . ': descriptions retain native wiki parsing'
            );
            assertSame(
                true,
                str_contains($rendered, $language === 'en' ? 'MetaCentrum tasks' : 'Úkoly MetaCentra'),
                $language . ': labels follow the UI language (the page language under translateui)'
            );
            $card = $xpath->query('//article')->item(0);
            assertSame(
                $xpath->query('//*[@class="reskin-project-title"]')->item(0)->getAttribute('id'),
                $card->getAttribute('aria-labelledby'),
                $language . ': card heading/anchor relationship'
            );
            if (($links[0] ?? '') === '|') {
                assertSame(
                    $language === 'en' ? 'Results' : 'Výsledky',
                    $xpath->query('//a[@class="reskin-project-action"]/span')->item(0)->textContent,
                    $language . ': empty first slot retains results label'
                );
            }
        }
        $info = [];
        $minimal = (string) p_render(
            'xhtml',
            p_get_instructions("~~PROJECT:Minimal~~\n\nPlain description.\n\n~~ENDPROJECT~~\n"),
            $info
        );
        assertSame(0, xpathFor($minimal)->query('//section')->length, $language . ': absent sections remain absent');
    }
    // Card headings nest one level below the wiki heading before them (WCAG 1.3.1); section labels sit one level below the card title.
    $outlineLevels = static function (string $source): array {
        $info = [];
        $xpath = xpathFor((string) p_render('xhtml', p_get_instructions($source), $info));
        $levels = [];
        foreach (
            $xpath->query('//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]') as $heading
        ) {
            $levels[] =
                $heading->nodeName .
                ' ' .
                ($heading->getAttribute('class') === 'reskin-project-section-title'
                    ? 'label'
                    : trim($heading->textContent));
        }
        return $levels;
    };
    $card = static fn (string $title, string $section): string => '~~PROJECT:' .
        $title .
        "~~\n\n~~" .
        $section .
        "~~\n\nText.\n\n~~END" .
        $section .
        "~~\n\n~~ENDPROJECT~~\n\n";
    assertSame(
        [
            'h1 Page',
            'h2 Category',
            'h3 Subcategory',
            'h4 Nested',
            'h5 label',
            'h4 Second',
            'h5 label',
            'h2 Other',
            'h3 Direct',
            'h4 label',
            'h3 Last'
        ],
        $outlineLevels(
            "====== Page ======\n\n===== Category =====\n\n==== Subcategory ====\n\n" .
                $card('Nested', 'GOAL') .
                $card('Second', 'TASKS') .
                "===== Other =====\n\n" .
                $card('Direct', 'GOAL') .
                "==== Last ====\n"
        ),
        'project card headings follow the page outline'
    );
    assertSame(
        ['h2 Lone', 'h3 label'],
        $outlineLevels($card('Lone', 'TASKS')),
        'card without an earlier heading sits under the page title'
    );
    assertSame(
        ['h1 A', 'h2 B', 'h3 C', 'h4 D', 'h5 E', 'h6 Deep', 'h6 label'],
        $outlineLevels(
            "====== A ======\n\n===== B =====\n\n==== C ====\n\n=== D ===\n\n== E ==\n\n" . $card('Deep', 'GOAL')
        ),
        'card heading levels stop at h6'
    );
    // Instructions cached before the levels were recorded keep the former h3/h4.
    $legacy = [
        ['plugin', ['projectcard', ['PROJECT', 'Legacy'], DOKU_LEXER_SPECIAL, '~~PROJECT:Legacy~~'], 0],
        ['plugin', ['projectcard', ['GOAL', ''], DOKU_LEXER_SPECIAL, '~~GOAL~~'], 0],
        ['plugin', ['projectcard', ['ENDGOAL', ''], DOKU_LEXER_SPECIAL, '~~ENDGOAL~~'], 0],
        ['plugin', ['projectcard', ['ENDPROJECT', ''], DOKU_LEXER_SPECIAL, '~~ENDPROJECT~~'], 0]
    ];
    $info = [];
    $legacyXpath = xpathFor((string) p_render('xhtml', $legacy, $info));
    assertSame(
        [1, 1],
        [
            $legacyXpath->query('//h3[@class="reskin-project-title"]')->length,
            $legacyXpath->query('//h4[@class="reskin-project-section-title"]')->length
        ],
        'cached instructions without levels keep h3/h4'
    );

    // The XHTML cache is kept per UI language, so labels rendered in one language never reach readers of the other.
    $cacheFiles = [];
    foreach (['cs', 'en'] as $language) {
        setUiLanguage($language);
        $cache = new \dokuwiki\Cache\CacheRenderer('cs:start', wikiFN('cs:start'), 'xhtml');
        $cache->useCache();
        $cacheFiles[] = $cache->cache;
    }
    assertSame(true, $cacheFiles[0] !== $cacheFiles[1], 'XHTML cache file differs per UI language');
} finally {
    setUiLanguage($originalUiLanguage);
}
