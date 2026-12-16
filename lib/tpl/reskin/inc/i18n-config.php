<?php

if (!defined('DOKU_INC')) {
    die();
}

const RESKIN_I18N_LANGS = ['cs' => 'Čeština', 'en' => 'English'];
const RESKIN_I18N_PRIMARY_LANG = 'cs';
const RESKIN_I18N_FALLBACK_LANG = 'en';
const RESKIN_I18N_EXCLUDED_ROOTS = ['wiki', 'playground'];

// Content page and media IDs the template depends on, without the language prefix.
const RESKIN_PAGE_NEWS = 'news:start';
const RESKIN_PAGE_OUTAGES = 'outages:start';
const RESKIN_PAGE_HARDWARE = 'resources:hardware:start';
const RESKIN_PAGE_VARIANT_NEWS = 'variants:news';
const RESKIN_PAGE_VARIANT_ELEMENTS = 'variants:it4i-elements';
const RESKIN_FRAGMENT_METRIC_CARDS = 'fragments:home_metric_cards';
const RESKIN_FRAGMENT_METRIC_HIGHLIGHTS = 'fragments:home_metric_highlights';
const RESKIN_FRAGMENT_STORIES = 'fragments:home_stories';
const RESKIN_MEDIA_HARDWARE_CATALOG = 'hardware:catalog.json';
// The only page names analytics may report (js/analytics.js reads them from JSINFO); every other page counts as "other".
const RESKIN_ANALYTICS_PAGES = [
    'start',
    'about:start',
    'about:contacts',
    'sluzby:start',
    'faq:start',
    RESKIN_PAGE_NEWS,
    RESKIN_PAGE_OUTAGES,
    'projekty:start',
    RESKIN_PAGE_HARDWARE,
    RESKIN_PAGE_VARIANT_ELEMENTS
];
