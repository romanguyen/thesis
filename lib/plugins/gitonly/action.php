<?php

use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\Event;
use dokuwiki\Extension\EventHandler;

/**
 * Refuses page saves, media uploads and media deletions when the wiki's content comes from Git.
 *
 * DokuWiki's disableactions setting does not cover the media endpoints (lib/exe/mediamanager.php,
 * lib/exe/ajax.php?call=mediaupload), and the ACL does not apply to superusers. Restoring an old media
 * revision and saving JPEG metadata in the media manager trigger none of these events, so they are not
 * refused here; read-only file permissions on the content clone are what stops them.
 */
class action_plugin_gitonly extends ActionPlugin
{
    /** @inheritdoc */
    public function register(EventHandler $controller)
    {
        if (!$this->getConf('enforce')) {
            return;
        }
        foreach (['COMMON_WIKIPAGE_SAVE', 'MEDIA_UPLOAD_FINISH', 'MEDIA_DELETE_FILE'] as $event) {
            $controller->register_hook($event, 'BEFORE', $this, 'refuse');
        }
    }

    /**
     * Cancel the write and tell the user where content is edited.
     *
     * @param Event $event
     */
    public function refuse(Event $event)
    {
        $event->preventDefault();
        $event->stopPropagation();
        msg($this->getLang('refused'), -1);
    }
}
