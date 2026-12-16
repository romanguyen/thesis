<?php

/**
 * Image detail page (lib/exe/detail.php): DokuWiki's own page from lib/tpl/dokuwiki, unchanged, in the language of the
 * wiki page it was opened from (`id`), as doku.php shows pages. The Translation plugin sets the interface language from
 * the page ID only for page actions; detail.php has none, so it used the session's last language or the default (cs).
 */

if (!defined('DOKU_INC')) {
    die();
}

global $conf, $ID;

require_once __DIR__ . '/inc/i18n-config.php';

$reskinDetailLang = explode(':', (string) $ID, 2)[0];
if (
    str_contains((string) $ID, ':') &&
    isset(RESKIN_I18N_LANGS[$reskinDetailLang]) &&
    $reskinDetailLang !== $conf['lang']
) {
    $conf['lang'] = $reskinDetailLang;
    init_lang($reskinDetailLang); // core strings; plugins load theirs on first use from $conf['lang']
}

// Its CSS (css.php?t=), language strings, images and includes are resolved through $conf['template'].
$conf['template'] = 'dokuwiki';
include DOKU_INC . 'lib/tpl/dokuwiki/detail.php';
