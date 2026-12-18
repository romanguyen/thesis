<?php

if (!defined('DOKU_INC')) {
    die();
}

/**
 * News articles of one language, newest first: the readable pages directly in `<lang>:news:` except its start page.
 * An article is the page `news:YYYY-MM-DD-name` in each language, so the same name pairs the translations like any
 * other page, and the date sorts and displays without reading the source. The archive adds each card's text with
 * reskin_news_article_card(); the homepage rows need only these fields.
 * @return list<array{id:string,title:string,date_iso:string,date:string,url:string}>
 */
function reskin_news_articles(string $lang, array $variant, int $limit = 0): array
{
    $list = reskin_news_article_list($lang);
    return reskin_news_article_rows($limit > 0 ? array_slice($list, 0, $limit) : $list, $lang, $variant);
}

/**
 * Readable article IDs of one language with the date from their page name, newest first; no page is read.
 * @return list<array{id:string,date_iso:string}>
 */
function reskin_news_article_list(string $lang): array
{
    global $conf;
    $found = [];
    search($found, $conf['datadir'], 'search_allpages', [], $lang . '/news'); // checks read access per page
    $list = [];
    foreach ($found as $item) {
        if (getNS($item['id']) !== $lang . ':news' || noNS($item['id']) === $conf['start']) {
            continue;
        }
        $date =
            preg_match('/^(\d{4})-(\d{2})-(\d{2})-/', noNS($item['id']), $day) &&
            checkdate((int) $day[2], (int) $day[3], (int) $day[1])
                ? "{$day[1]}-{$day[2]}-{$day[3]}"
                : '';
        $list[] = ['id' => $item['id'], 'date_iso' => $date];
    }
    usort($list, static fn (array $a, array $b): int => [$b['date_iso'], $b['id']] <=> [$a['date_iso'], $a['id']]);
    return $list;
}

/**
 * Title, display date and URL of the listed articles; titles are read only for the articles that are shown.
 * @param list<array{id:string,date_iso:string}> $list
 * @return list<array{id:string,title:string,date_iso:string,date:string,url:string}>
 */
function reskin_news_article_rows(array $list, string $lang, array $variant): array
{
    return array_map(
        static fn (array $item): array => [
            'id' => $item['id'],
            'title' => (string) (p_get_first_heading($item['id'], METADATA_RENDER_UNLIMITED) ?: noNS($item['id'])), // a missing title must not depend on the per-request render limit
            'date_iso' => $item['date_iso'],
            'date' => reskin_i18n_format_card_date($item['date_iso'], $lang),
            'url' => wl($item['id'], reskin_url_variant_params($variant), false, '&')
        ],
        $list
    );
}

/**
 * Archive-card text of one (already authorized) article, as on the MetaCentrum news archive: the article's wiki
 * source without its page title, which the card shows itself. A first line that is the imported byline
 * (`//Name, date//`) leaves the body and supplies the card's author; the date already comes from the page name.
 * The source stays unrendered here: the card partial renders it natively at its body slot.
 * @return array{body:string,author:string}
 */
function reskin_news_article_card(string $id): array
{
    $source = (string) preg_replace('/\A\s*={2,}[^\r\n]*={2,}[ \t]*(?:\r?\n|\z)/u', '', (string) rawWiki($id), 1);
    $author = '';
    if (preg_match('~\A\s*//([^/\r\n]+),[ \t]*([^/,\r\n]*\d[^/,\r\n]*)//[ \t]*(?:\r?\n|\z)~u', $source, $byline)) {
        $author = trim($byline[1]);
        $source = substr($source, strlen($byline[0]));
    }
    return ['body' => trim($source), 'author' => $author];
}

/** Archive cards per page of `news:start`. */
const RESKIN_NEWS_PAGE_SIZE = 10;

/**
 * Archive page links (`page` request parameter, 1-based; out-of-range values clamp to the nearest page).
 * @return array{current:int,total:int,pages:list<array{number:int,url:string,current:bool}>,prev:string,next:string}
 */
function reskin_news_paging(string $id, int $count, int $requested, array $variant): array
{
    $total = max(1, (int) ceil($count / RESKIN_NEWS_PAGE_SIZE));
    $current = min(max(1, $requested), $total);
    $url = static fn (int $number): string => wl(
        $id,
        reskin_url_variant_params($variant, $number > 1 ? ['page' => $number] : []),
        false,
        '&'
    );
    $pages = [];
    for ($number = 1; $number <= $total; $number++) {
        $pages[] = ['number' => $number, 'url' => $url($number), 'current' => $number === $current];
    }
    return [
        'current' => $current,
        'total' => $total,
        'pages' => $pages,
        'prev' => $current > 1 ? $url($current - 1) : '',
        'next' => $current < $total ? $url($current + 1) : ''
    ];
}

/** Homepage update rows: the newest news of the preferred language, else of the other one. */
function reskin_news_update_items(string $preferred, int $limit): array
{
    $articles = [];
    foreach (reskin_i18n_lang_order($preferred) as $lang) {
        $articles = reskin_news_articles($lang, reskin_variant_context(), $limit);
        if ($articles !== []) {
            break;
        }
    }
    return array_map(
        static fn (array $article): array => [
            'title' => $article['title'],
            'url' => $article['url']
        ] + reskin_update_item_dates($article['date_iso'], '', $preferred),
        $articles
    );
}
