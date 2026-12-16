<?php

if (!defined('DOKU_INC')) {
    die();
}

// The template's date formatting, shared by news, outages, story cards and page info.

/**
 * Update-card row date fields, numeric (see reskin_i18n_format_update_range).
 * Range rows add `date_range_start`, `end_date` and the dash between them.
 *
 * @return array{date:string,date_iso:string,end_date:string,end_date_iso:string,date_range_start:string,date_range_separator:string}
 */
function reskin_update_item_dates(string $startIso, string $endIso, string $lang): array
{
    $range = reskin_i18n_format_update_range($startIso, $endIso, $lang);
    $hasEnd = $range['end'] !== '';
    return [
        'date' => reskin_i18n_format_card_date($startIso, $lang),
        'date_iso' => $startIso,
        'end_date' => $range['end'],
        'end_date_iso' => $hasEnd ? $endIso : '',
        'date_range_start' => $hasEnd ? $range['start'] : '',
        'date_range_separator' => $range['separator']
    ];
}

/** The template's one date format: ISO `2026-04-14` in English, `14. 4. 2026` in Czech. */
function reskin_i18n_format_card_date(string $iso, string $lang): string
{
    if ($iso === '') {
        return '';
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
    if (!$date) {
        return '';
    }
    return $lang === 'cs' ? $date->format('j. n. Y') : $date->format('Y-m-d');
}

/**
 * Numeric card range labels. Czech shares trailing parts with the end:
 * `16.–17. 4. 2026`, `28. 4. – 2. 5. 2026`; English stays full ISO:
 * `2026-04-28 – 2026-05-02`. Without a valid later end, only `start` is set.
 *
 * @return array{start:string,end:string,separator:string}
 */
function reskin_i18n_format_update_range(string $startIso, string $endIso, string $lang): array
{
    $full = reskin_i18n_format_card_date($startIso, $lang);
    $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $startIso);
    $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $endIso);
    if ($full === '' || !$start || !$end || $end <= $start) {
        return ['start' => $full, 'end' => '', 'separator' => ''];
    }

    $endLabel = reskin_i18n_format_card_date($endIso, $lang);
    if ($lang !== 'cs') {
        return ['start' => $full, 'end' => $endLabel, 'separator' => ' – '];
    }
    if ($start->format('Y-n') === $end->format('Y-n')) {
        return ['start' => $start->format('j.'), 'end' => $endLabel, 'separator' => '–'];
    }
    $label = $start->format('Y') === $end->format('Y') ? $start->format('j. n.') : $full;
    return ['start' => $label, 'end' => $endLabel, 'separator' => ' – '];
}
