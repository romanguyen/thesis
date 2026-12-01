<?php
if (!defined('DOKU_INC')) die();

/**
 * @return array<string, array<string, string>>
 */
function reskin_i18n_messages(): array
{
    return [
        'cs' => [
            'skip_to_content' => 'Přeskočit na obsah',
            'close' => 'Zavřít',
            'open_search' => 'Otevřít hledání',
            'close_search' => 'Zavřít hledání',
            'toggle_theme' => 'Přepnout motiv',
            'toggle_navigation' => 'Přepnout navigaci',
            'navigation' => 'Navigace',
            'more_navigation' => 'Více',
            'toc' => 'Obsah',
            'page_toc' => 'Na této stránce',
            'page_tools' => 'Nástroje stránky',
            'updates_block' => 'Novinky a odstávky',
            'updates_news_title' => 'Novinky',
            'updates_outages_title' => 'Odstávky',
            'updates_empty' => 'Zatím nejsou dostupné žádné záznamy.',
            'updates_news_archive' => 'Archiv novinek',
            'updates_outages_archive' => 'Archiv odstávek',
            'news_article_read' => 'Číst článek',
            'news_paging' => 'Stránky archivu novinek',
            'news_newer' => 'Novější',
            'news_older' => 'Starší',
            'quick_tiles_block' => 'Hlavní rozcestník',
            'quick_tiles_desc' => 'Ukázkové metriky prototypu, nikoli ověřený aktuální provozní stav.',
            'stories_block' => 'Akce a starší zprávy',
            'stories_desc' => 'Webináře, semináře a novinky MetaCentra převzaté z novinek MetaVO.',
            'stories_all_news' => 'Archiv novinek',
            'stories_prev' => 'Předchozí položka',
            'stories_next' => 'Další položka',
            'stories_cta' => 'Zjistit více',
            'language_switcher' => 'Přepínač jazyka',
            'layout_switcher' => 'Přepínač rozložení a stylu',
            'preferences' => 'Předvolby',
            'menu' => 'Menu',
            'appearance' => 'Vzhled',
            'dark_theme' => 'Tmavý motiv',
            'preference_language' => 'Jazyk',
            'preference_layout' => 'Rozložení',
            'layout_left' => 'Vlevo',
            'layout_top' => 'Nahoře',
            'layout_left_hint' => 'Levé menu',
            'layout_top_hint' => 'Horní menu',
            'preference_style' => 'Styl',
            'style_cesnet' => 'CESNET',
            'style_metacentrum' => 'MetaCentrum',
            'style_bootstrap5' => 'Bootstrap 5',
            'style_cesnet_hint' => 'Vzhled CESNET',
            'style_metacentrum_hint' => 'Design MetaCentrum',
            'style_bootstrap5_hint' => 'Bootstrap 5 (ComboStrap)',
            'translation_missing' => 'Překlad není dostupný, zobrazuje se náhradní jazyk',
            'fallback_notice' => 'Požadovaný obsah není dostupný v jazyce %s. Zobrazuje se jazyk %s.',
            'quick_links' => 'Rychlé odkazy',
            'hero_label' => 'Úvod',
            'hero_image_alt' => 'Infrastruktura MetaCentra',
            'breadcrumb' => 'Drobečková navigace',
            'footer_tagline' => 'Národní gridová infrastruktura provozovaná CESNETem pro českou akademickou komunitu.',
            'analytics_consent_title' => 'Smíme měřit návštěvnost?',
            'analytics_consent_text' => 'Zaznamenáme zobrazené stránky, odchozí odkazy a stažené soubory (jen doménu), přepnutí jazyka a otevření podrobností o clusterech. Měření nepoužívá cookies. Volbu můžete změnit v patičce.',
            'analytics_consent_allow' => 'Povolit',
            'analytics_consent_decline' => 'Odmítnout',
            'analytics_settings' => 'Nastavení měření návštěvnosti',
            'table_date' => 'Datum',
            'missing_title' => 'Stránka nenalezena',
            'missing_text' => 'Požadovaná stránka neexistuje nebo byla přesunuta. Zkuste vyhledávání nebo pokračujte na úvodní stránku.',
            'missing_home' => 'Přejít na úvodní stránku',
            'table_title' => 'Název',
        ],
        'en' => [
            'skip_to_content' => 'Skip to content',
            'close' => 'Close',
            'open_search' => 'Open search',
            'close_search' => 'Close search',
            'toggle_theme' => 'Toggle theme',
            'toggle_navigation' => 'Toggle navigation',
            'navigation' => 'Navigation',
            'more_navigation' => 'More',
            'toc' => 'Contents',
            'page_toc' => 'On this page',
            'page_tools' => 'Page tools',
            'updates_block' => 'News and outages',
            'updates_news_title' => 'News',
            'updates_outages_title' => 'Outages',
            'updates_empty' => 'No entries are available yet.',
            'updates_news_archive' => 'News archive',
            'updates_outages_archive' => 'Outages archive',
            'news_article_read' => 'Read article',
            'news_paging' => 'News archive pages',
            'news_newer' => 'Newer',
            'news_older' => 'Older',
            'quick_tiles_block' => 'Main entry points',
            'quick_tiles_desc' => 'Prototype sample metrics, not a verified current operational snapshot.',
            'stories_block' => 'Events and older updates',
            'stories_desc' => 'MetaCentrum webinars, seminars and updates taken from MetaVO news.',
            'stories_all_news' => 'News archive',
            'stories_prev' => 'Previous item',
            'stories_next' => 'Next item',
            'stories_cta' => 'Find out more',
            'language_switcher' => 'Language switcher',
            'layout_switcher' => 'Layout and style switcher',
            'preferences' => 'Preferences',
            'menu' => 'Menu',
            'appearance' => 'Appearance',
            'dark_theme' => 'Dark theme',
            'preference_language' => 'Language',
            'preference_layout' => 'Layout',
            'layout_left' => 'Left',
            'layout_top' => 'Top',
            'layout_left_hint' => 'Left menu',
            'layout_top_hint' => 'Top menu',
            'preference_style' => 'Style',
            'style_cesnet' => 'CESNET',
            'style_metacentrum' => 'MetaCentrum',
            'style_bootstrap5' => 'Bootstrap 5',
            'style_cesnet_hint' => 'CESNET look',
            'style_metacentrum_hint' => 'MetaCentrum design',
            'style_bootstrap5_hint' => 'Bootstrap 5 (ComboStrap)',
            'translation_missing' => 'Translation is missing, showing fallback language',
            'fallback_notice' => 'Requested content is not available in %s. Showing %s instead.',
            'quick_links' => 'Quick Links',
            'hero_label' => 'Introduction',
            'hero_image_alt' => 'MetaCentrum infrastructure',
            'breadcrumb' => 'Breadcrumb',
            'footer_tagline' => 'National Grid Infrastructure operated by CESNET for the Czech academic community.',
            'analytics_consent_title' => 'May we measure visits?',
            'analytics_consent_text' => 'We record page views, outbound links and downloads (domain only), language switches and opened cluster details. Measurement uses no cookies. You can change your choice in the footer.',
            'analytics_consent_allow' => 'Allow',
            'analytics_consent_decline' => 'Decline',
            'analytics_settings' => 'Analytics settings',
            'table_date' => 'Date',
            'missing_title' => 'Page not found',
            'missing_text' => 'The requested page does not exist or has moved. Try searching, or continue to the home page.',
            'missing_home' => 'Go to the home page',
            'table_title' => 'Title',
        ],
    ];
}

/**
 * @param string $key
 * @param array $vars
 * @param string|null $lang
 * @return string
 */
function reskin_i18n_t(string $key, array $vars = [], ?string $lang = null): string
{
    $lang = $lang ?: reskin_i18n_current_lang();
    if (!isset(RESKIN_I18N_LANGS[$lang])) $lang = RESKIN_I18N_FALLBACK_LANG;

    $messages = reskin_i18n_messages();

    $message = $messages[$lang][$key] ?? ($messages[RESKIN_I18N_FALLBACK_LANG][$key] ?? $key);
    if (!empty($vars)) {
        $message = vsprintf($message, $vars);
    }

    return $message;
}
