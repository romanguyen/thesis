<?php

if (!defined('DOKU_INC')) {
    die();
}

// Homepage outage rows: the sections of the outages page and the dates in their first field.

/** Recent update rows from a page's sections: the first (page title) and untitled sections are skipped, dates use the reader's language. */
function reskin_i18n_recent_headings(string $base, int $limit = 3, ?string $preferredLang = null): array
{
    $limit = max(1, $limit);
    $preferred = $preferredLang ?: reskin_i18n_current_lang();
    $resolved = reskin_resolve_page($base, $preferred);
    if (!$resolved['found'] || $resolved['id'] === '') {
        return [];
    }
    $sections = reskin_read_wiki_sections($resolved['id'], true, true);
    $items = [];
    $skipTitle = true;
    foreach ($sections as $section) {
        if ($skipTitle) {
            $skipTitle = false;
            continue;
        }
        $dates = reskin_i18n_heading_date_range($section['body'], $base, $resolved['lang']);
        $items[] =
            [
                'title' => trim((string) preg_replace('/\s+/u', ' ', $section['title'])),
                'url' =>
                    wl($resolved['id'], reskin_url_variant_params(reskin_variant_context()), false, '&') .
                    '#' .
                    $section['anchor'] // the archive's own anchor
            ] + reskin_update_item_dates($dates['start'], $dates['end'], $preferred);
        if (count($items) >= $limit) {
            break;
        }
    }
    return $items;
}

/**
 * Outage start plus an optional explicit end date; other pages have none.
 *
 * Outage ranges are recognized only directly after the field label:
 * English `2026-04-28 08:00 – 2026-05-02 16:00` (or `to`), Czech
 * `28. 4. 2026 08:00 – 2. 5. 2026`, `9.–12. 10. 2026` and `26. 6.–29. 6. 2026`.
 * A time-only range (`07:00–11:00`) is a single-day window. An invalid end,
 * or one not after the start, is dropped; the start is kept.
 *
 * @return array{start:string,end:string}
 */
function reskin_i18n_heading_date_range(string $section, string $base, string $sourceLang): array
{
    $none = ['start' => '', 'end' => ''];
    $iso = static function (int $year, int $month, int $day): string {
        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
    };
    $range = static function (string $start, string $end): array {
        if ($start === '') {
            return ['start' => '', 'end' => ''];
        }
        return ['start' => $start, 'end' => $end !== '' && $end > $start ? $end : ''];
    };
    $time = '(?:,?\s*\d{1,2}:\d{2})?';
    $dash = '\s*(?:[-–—]|to)\s*';

    if ($base !== RESKIN_PAGE_OUTAGES) {
        return $none;
    }

    if ($sourceLang === 'cs') {
        // Start month/year may be omitted when shared with the end date.
        if (
            preg_match(
                '/\*\*Term[ií]n:\*\*[^\r\n\d]*(\d{1,2})\.?(?:\s*(\d{1,2})\.)?(?:\s*(\d{4}))?' .
                    $time .
                    $dash .
                    '(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/u',
                $section,
                $match
            )
        ) {
            $endYear = (int) $match[6];
            $endMonth = (int) $match[5];
            $startMonth = $match[2] !== '' ? (int) $match[2] : $endMonth;
            $startYear = $match[3] !== '' ? (int) $match[3] : $endYear;
            return $range($iso($startYear, $startMonth, (int) $match[1]), $iso($endYear, $endMonth, (int) $match[4]));
        }
        if (!preg_match('/\*\*Term[ií]n:\*\*[^\r\n]*?(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/ui', $section, $match)) {
            return $none;
        }
        return $range($iso((int) $match[3], (int) $match[2], (int) $match[1]), '');
    }

    $day = '(?:[A-Za-z]{3}\s+)?(\d{4})-(\d{2})-(\d{2})';
    if (!preg_match('/\*\*Window:\*\*\s*' . $day . '(?:' . $time . $dash . $day . ')?/u', $section, $match)) {
        return $none;
    }
    $end = isset($match[4]) && $match[4] !== '' ? $iso((int) $match[4], (int) $match[5], (int) $match[6]) : '';
    return $range($iso((int) $match[1], (int) $match[2], (int) $match[3]), $end);
}
