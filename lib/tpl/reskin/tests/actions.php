<?php

/** DokuWiki actions (revisions, old revisions, deleted pages, search, admin); writes go to the temporary storage. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function prepareActionRequest(string $request): void
{
    global $conf, $auth;
    if ($request === 'notoc') {
        fixturePage(
            'cs:notoc',
            "====== No TOC ======\n~~NOTOC~~\n===== First =====\nOne.\n===== Second =====\nTwo.\n===== Third =====\nThree.\n"
        );
        fixtureRequest('cs:notoc');
    } elseif (in_array($request, ['revisions', 'old-revision'], true)) {
        fixturePage('cs:history', "====== Historical fixture ======\nHistorical body only.\n");
        $revision = time() - 120;
        touch(wikiFN('cs:history'), $revision);
        clearstatcache();
        saveWikiText('cs:history', "====== Current fixture ======\nCurrent body only.\n", 'Disposable update');
        fixtureRequest('cs:history', $request === 'revisions' ? ['do' => 'revisions'] : ['rev' => $revision]);
    } elseif ($request === 'search') {
        fixturePage(
            'cs:search-fixture',
            "====== Search fixture ======\n**uniquem6searchtoken** [[cs:start|home link]]\n"
        );
        if (is_file(DOKU_INC . 'inc/indexer.php')) {
            require_once DOKU_INC . 'inc/indexer.php';
        } // removed in 2026-07-14; idx_addPage() stays as a wrapper
        idx_addPage('cs:search-fixture', false, true);
        fixtureRequest('cs:search-fixture', ['do' => 'search', 'q' => 'uniquem6searchtoken']);
    } elseif (str_starts_with($request, 'news-')) {
        $id = 'cs:news:start';
        // Two real saves: since DokuWiki 2026-07-14 a backdated page file no longer becomes an old revision here.
        saveWikiText(
            $id,
            "====== News ======\n===== Historical =====\nHistorical body only.\n",
            'Disposable news history'
        );
        $revision = (new \dokuwiki\ChangeLog\PageChangeLog($id))->lastRevision();
        sleep(1);
        saveWikiText($id, "====== News ======\n===== Current =====\nCurrent body only.\n", 'Disposable news update');
        if ($request === 'news-deleted-history') {
            unlink(wikiFN($id));
        }
        $params = $request === 'news-at' ? ['at' => (string) $revision] : ['rev' => $revision];
        fixtureRequest($id, $params);
    } elseif (in_array($request, ['admin', 'signed-in'], true)) {
        $conf['superuser'] = 'fixture-admin';
        $password = bin2hex(random_bytes(16));
        if (
            !$auth->createUser('fixture-admin', $password, 'Fixture admin', 'fixture@example.test', ['admin']) ||
            !auth_login('fixture-admin', $password, false, true)
        ) {
            throw new RuntimeException('Disposable admin authentication failed');
        }
        fixtureRequest('cs:ordinary', $request === 'admin' ? ['do' => 'admin'] : []);
    } elseif ($request === 'denied') {
        fixtureRequest('cs:restricted');
    }
}

function verifyActionRequest(string $request, DOMXPath $xpath, string $layout): bool
{
    $prefix = "{$layout}/{$request}: ";
    if ($request === 'notoc') {
        assertSame(
            0,
            $xpath->query('//aside[contains(@class,"reskin-page-toc")]')->length,
            $prefix . 'no empty TOC column'
        );
        assertSame(1, $xpath->query('//h2[@id="third"]')->length, $prefix . 'native headings retained');
    } elseif ($request === 'revisions') {
        assertSame(1, $xpath->query('//form[@id="page__revisions"]')->length, $prefix . 'native revision form');
        assertSame(
            true,
            $xpath->query('//form[@id="page__revisions"]//a[contains(@href,"rev=")]')->length > 0,
            $prefix . 'actual archived revision link'
        );
    } elseif ($request === 'old-revision' || str_starts_with($request, 'news-')) {
        $text = $xpath->query('//div[contains(@class,"reskin-page")]')->item(0)->textContent;
        assertSame(true, str_contains($text, 'Historical body only.'), $prefix . 'archived native content');
        assertSame(false, str_contains($text, 'Current body only.'), $prefix . 'current content not substituted');
        assertSame(
            0,
            $xpath->query('//article[contains(@class,"reskin-news-article")]')->length,
            $prefix . 'history bypasses current-news cards'
        );
    } elseif ($request === 'search') {
        assertSame(
            true,
            $xpath->query(
                '//dl[@class="search_results"]//a[contains(@href,"cs%3Asearch-fixture") or contains(@href,"cs:search-fixture")]'
            )->length > 0,
            $prefix . 'indexed native search result'
        );
        $snippet = (string) $xpath->query('//dd[@class="snippet"]')->item(0)?->textContent;
        assertSame(
            [true, false],
            [str_contains($snippet, 'uniquem6searchtoken home link'), (bool) preg_match('/\*\*|\[\[|====/', $snippet)],
            $prefix . 'search snippet is rendered page text, not wiki markup'
        );
        assertSame(
            0,
            $xpath->query('//article[contains(@class,"reskin-news-article")]')->length,
            $prefix . 'native action path'
        );
    } elseif ($request === 'admin') {
        assertSame(1, $xpath->query('//div[@class="ui-admin"]')->length, $prefix . 'authenticated native admin view');
        assertSame(1, $xpath->query('//div[@id="admin__version"]')->length, $prefix . 'native admin content');
    } elseif ($request === 'signed-in') {
        assertSame(
            0,
            $xpath->query('//script[contains(@src,"/js/analytics.js?")]')->length,
            $prefix . 'signed-in reading excludes analytics'
        );
        assertSame(
            0,
            $xpath->query('//*[@data-analytics-consent or @data-analytics-consent-open]')->length,
            $prefix . 'signed-in reading has no consent prompt'
        );
    } elseif ($request === 'denied') {
        assertSame(
            0,
            $xpath->query('//h1[normalize-space(.)="Private"]')->length,
            $prefix . 'restricted heading not disclosed'
        );
        assertSame(
            0,
            $xpath->query('//article[contains(@class,"reskin-news-article")]')->length,
            $prefix . 'no replacement content'
        );
    } else {
        return false;
    }
    return true;
}
