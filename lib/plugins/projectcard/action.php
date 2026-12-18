<?php

use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\Event;
use dokuwiki\Extension\EventHandler;

/**
 * Card labels follow the UI language (getLang()), but DokuWiki's XHTML cache name does not include it.
 * Without this, a page rendered once in the other language (e.g. do=export_xhtml with a session language)
 * would keep those labels for every reader until the next edit.
 */
class action_plugin_projectcard extends ActionPlugin
{
    public function register(EventHandler $controller)
    {
        $controller->register_hook('PARSER_CACHE_USE', 'BEFORE', $this, 'cacheByLanguage');
    }

    public function cacheByLanguage(Event $event): void
    {
        global $conf;
        $cache = $event->data;
        if ($cache->mode !== 'xhtml') {
            return;
        }
        $cache->key .= '|lang=' . $conf['lang'];
        $cache->cache = getCacheName($cache->key, $cache->ext);
    }
}
