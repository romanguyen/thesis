<?php

if (!defined('DOKU_INC')) {
    die();
}

/**
 * @param string|null $lang
 * @return string
 */
function reskin_i18n_home_lang(?string $lang = null): string
{
    $lang = $lang ?: reskin_i18n_current_lang();
    if (!isset(RESKIN_I18N_LANGS[$lang])) {
        $lang = RESKIN_I18N_FALLBACK_LANG;
    }
    return $lang;
}

/**
 * @param string $target
 * @return string
 */
function reskin_i18n_home_link(string $target): string
{
    $target = trim($target);
    if ($target === '') {
        return '#';
    }

    if (preg_match('/[\x00-\x20\x7f]/', $target) && preg_match('/^[a-z][a-z0-9+.-]*:/i', $target)) {
        return '#';
    }
    if (preg_match('/^https?:\/\//i', $target) || str_starts_with($target, '/')) {
        return $target;
    }
    if (preg_match('/^(?:javascript|vbscript|data|file|blob):/i', $target) || str_contains($target, '://')) {
        return '#';
    }

    return reskin_i18n_link($target);
}

/**
 * Read "|" separated rows from a localized fragment page
 *
 * @param string $base
 * @param int $columns
 * @param string|null $preferredLang
 * @return array<int, array<int, string>>
 */
function reskin_i18n_home_fragment_rows(string $base, int $columns, ?string $preferredLang = null): array
{
    $columns = max(1, $columns);
    $preferred = reskin_i18n_home_lang($preferredLang);
    $resolved = reskin_resolve_page($base, $preferred);

    if (!$resolved['found'] || $resolved['id'] === '') {
        return [];
    }

    return reskin_parse_home_fragment_rows((string) rawWiki($resolved['id']), $columns);
}

/**
 * Parse explicit fragment source; page resolution and ACL stay in the reader.
 * The final column retains additional pipes, and every required column must be non-empty.
 * @return list<list<string>>
 */
function reskin_parse_home_fragment_rows(string $source, int $columns): array
{
    $columns = max(1, $columns);
    if (trim($source) === '') {
        return [];
    }

    $rows = [];
    $lines = preg_split('/\R/u', $source) ?: [];
    foreach ($lines as $line) {
        $line = trim((string) $line);
        if ($line === '') {
            continue;
        }
        if (str_starts_with($line, '#') || str_starts_with($line, '//')) {
            continue;
        }

        if (!preg_match('/^\s*[*\-]\s*(.+)$/u', $line, $match)) {
            continue;
        }

        $line = trim((string) ($match[1] ?? ''));
        if ($line === '' || !str_contains($line, '|')) {
            continue;
        }

        $parts = array_map('trim', explode('|', $line, $columns));
        if (count($parts) !== $columns) {
            continue;
        }

        $isValid = true;
        foreach ($parts as $part) {
            if ($part === '') {
                $isValid = false;
                break;
            }
        }
        if (!$isValid) {
            continue;
        }

        $rows[] = $parts;
    }

    return $rows;
}

/**
 * @param string|null $lang
 * @return array<int, array{title:string,url:string,icon:string}>
 */
function reskin_i18n_start_metric_cards(?string $lang = null): array
{
    $lang = reskin_i18n_home_lang($lang);

    $rows = reskin_i18n_home_fragment_rows(RESKIN_FRAGMENT_METRIC_CARDS, 3, $lang);
    $cards = [];
    foreach ($rows as $row) {
        $cards[] = [
            'title' => $row[0],
            'url' => reskin_i18n_home_link($row[1]),
            'icon' => $row[2]
        ];
    }

    return $cards;
}

/**
 * @param string|null $lang
 * @return array<int, array{number:string,label:string}>
 */
function reskin_i18n_start_metric_highlights(?string $lang = null): array
{
    $lang = reskin_i18n_home_lang($lang);

    $rows = reskin_i18n_home_fragment_rows(RESKIN_FRAGMENT_METRIC_HIGHLIGHTS, 2, $lang);
    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'number' => $row[0],
            'label' => $row[1]
        ];
    }

    return $items;
}

/**
 * Story row date (`DD/MM` and `YYYY`) in the template's date format; an unparsable value stays as written.
 * @return array{date:string,date_iso:string}
 */
function reskin_home_story_date(string $dayMonth, string $year, string $lang): array
{
    $iso =
        preg_match('~^(\d{1,2})/(\d{1,2})$~', trim($dayMonth), $m) &&
        preg_match('/^\d{4}$/', trim($year)) &&
        checkdate((int) $m[2], (int) $m[1], (int) $year)
            ? sprintf('%04d-%02d-%02d', (int) $year, (int) $m[2], (int) $m[1])
            : '';
    return [
        'date' => $iso !== '' ? reskin_i18n_format_card_date($iso, $lang) : trim($dayMonth . '/' . $year, '/'),
        'date_iso' => $iso
    ];
}

/** Widest image the 16:9 story slot crops; wider event artwork (banners, posters) is shown whole on the slot background. */
const RESKIN_STORY_CROP_MAX_RATIO = 1.9;
/** Width the news articles request for their images, so a card and its article share one resized file. */
const RESKIN_STORY_MEDIA_WIDTH = 800;

/**
 * Story image cell: a template path (`lib/tpl/reskin/img/…`, prefixed with the installation base), an existing wiki
 * media ID (native fetch URL; no URL when the reader may not read it) or anything else, passed through unchanged.
 * The URL lands inside CSS `url('…')`, where HTML escaping does not help, so a value that could end it gives no image.
 * @return array{url:string,whole:bool}
 */
function reskin_home_story_image(string $image): array
{
    $image = trim($image);
    if (preg_match('/[\s\'"()\\\\<>]/', $image)) {
        return ['url' => '', 'whole' => false];
    }
    if (str_starts_with($image, 'lib/tpl/reskin/img/')) {
        return ['url' => DOKU_BASE . $image, 'whole' => false];
    }
    if ($image === '' || str_starts_with($image, '/') || str_contains($image, '://')) {
        return ['url' => $image, 'whole' => false];
    }

    $id = cleanID($image);
    $file = mediaFN($id);
    if ($id === '' || !is_file($file)) {
        return ['url' => $image, 'whole' => false];
    }
    if (auth_quickaclcheck($id) < AUTH_READ) {
        return ['url' => '', 'whole' => false];
    }

    $size = @getimagesize($file);
    $width = $size[0] ?? 0;
    $height = $size[1] ?? 0;
    return [
        'url' => ml($id, $width > RESKIN_STORY_MEDIA_WIDTH ? ['w' => RESKIN_STORY_MEDIA_WIDTH] : [], true, '&'),
        'whole' => $height > 0 && $width / $height > RESKIN_STORY_CROP_MAX_RATIO
    ];
}

/**
 * @param string|null $lang
 * @return array<int, array{date:string,date_iso:string,title:string,url:string,image:string,image_whole:bool}>
 */
function reskin_i18n_start_story_cards(?string $lang = null): array
{
    $lang = reskin_i18n_home_lang($lang);

    $rows = reskin_i18n_home_fragment_rows(RESKIN_FRAGMENT_STORIES, 5, $lang);
    $cards = [];
    foreach ($rows as $row) {
        $image = reskin_home_story_image($row[4]);
        $cards[] =
            [
                'title' => $row[2],
                'url' => reskin_i18n_home_link($row[3]),
                'image' => $image['url'],
                'image_whole' => $image['whole']
            ] + reskin_home_story_date($row[0], $row[1], $lang);
    }

    return $cards;
}

/**
 * Both update cards from the live news articles and outage page; an empty feed shows the empty state.
 * @return array{label:string,cards:array<int,array{title:string,icon:string,archive_url:string,archive_label:string,empty_label:string,items:array}>}
 */
function reskin_home_updates_model(string $lang): array
{
    $items = [
        'news' => reskin_news_update_items($lang, 3),
        'outages' => reskin_i18n_recent_headings(RESKIN_PAGE_OUTAGES, 3, $lang)
    ];
    $groups = [
        'news' => ['base' => RESKIN_PAGE_NEWS, 'icon' => 'bi-journal-text'],
        'outages' => ['base' => RESKIN_PAGE_OUTAGES, 'icon' => 'bi-exclamation-triangle']
    ];
    $cards = [];
    foreach ($groups as $kind => $group) {
        $cards[] = [
            'title' => reskin_i18n_t('updates_' . $kind . '_title', [], $lang),
            'icon' => $group['icon'],
            'archive_url' => reskin_i18n_link($group['base']),
            'archive_label' => reskin_i18n_t('updates_' . $kind . '_archive', [], $lang),
            'empty_label' => reskin_i18n_t('updates_empty', [], $lang),
            'items' => $items[$kind] // reskin_update_item_dates() already sets every date key
        ];
    }
    return ['label' => reskin_i18n_t('updates_block', [], $lang), 'cards' => $cards];
}

/**
 * Prepare data once for the shared metrics and stories presentations.
 * @return array{metrics:array{title:string,description:string,cards:array,highlights:array},stories:array{title:string,description:string,archive_url:string,archive_label:string,cta_label:string,prev_label:string,next_label:string,cards:array}}
 */
function reskin_home_feature_models(string $lang): array
{
    $cards = reskin_i18n_start_metric_cards($lang);
    $highlights = reskin_i18n_start_metric_highlights($lang);
    $stories = reskin_i18n_start_story_cards($lang);
    return [
        'metrics' => [
            'title' => reskin_i18n_t('quick_tiles_block', [], $lang),
            'description' => reskin_i18n_t('quick_tiles_desc', [], $lang),
            'cards' => $cards,
            'highlights' => $highlights
        ],
        'stories' => [
            'title' => reskin_i18n_t('stories_block', [], $lang),
            'description' => reskin_i18n_t('stories_desc', [], $lang),
            'archive_url' => reskin_i18n_link(RESKIN_PAGE_NEWS),
            'archive_label' => reskin_i18n_t('stories_all_news', [], $lang),
            'cta_label' => reskin_i18n_t('stories_cta', [], $lang),
            'prev_label' => reskin_i18n_t('stories_prev', [], $lang),
            'next_label' => reskin_i18n_t('stories_next', [], $lang),
            'cards' => $stories
        ]
    ];
}
