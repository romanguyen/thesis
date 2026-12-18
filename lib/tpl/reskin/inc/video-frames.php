<?php

if (!defined('DOKU_INC')) {
    die();
}

/**
 * Accessible name for vshare video frames ({{youtube>ID?WxH|Title}}, lib/plugins/vshare at fc10b2a, unmodified):
 * the plugin prints the title only as fallback content inside the <iframe> (`<h3>`), which assistive technology does
 * not read, so the frame has no name (WCAG 4.1.2). Copy that title to the frame's `title` attribute. The fallback
 * text is already escaped by the plugin; frames without a title or with their own `title` stay unchanged.
 */
function reskin_title_video_frames(string $html): string
{
    if (strpos($html, 'vshare') === false) {
        return $html;
    }
    return preg_replace_callback(
        '~<iframe\b([^>]*\sclass="vshare\b[^"]*"[^>]*)><h3>(.*?)</h3></iframe>~s',
        static function (array $m): string {
            if (trim($m[2]) === '' || preg_match('~\stitle=~', $m[1])) {
                return $m[0];
            }
            return '<iframe' . $m[1] . ' title="' . $m[2] . '"><h3>' . $m[2] . '</h3></iframe>';
        },
        $html
    ) ?? $html;
}

/**
 * TPL_CONTENT_DISPLAY (page body shown by main.php: Top, Left, MetaCentrum) and RENDERER_CONTENT_POSTPROCESS (combo
 * requests, registered in inc/plugin-controller.php: the Bootstrap 5 style never runs main.php).
 */
function reskin_title_video_frames_event($event): void
{
    if (is_string($event->data)) {
        $event->data = reskin_title_video_frames($event->data);
    } elseif (($event->data[0] ?? '') === 'xhtml' && is_string($event->data[1] ?? null)) {
        $event->data[1] = reskin_title_video_frames($event->data[1]);
    }
}

/** Register before tpl_content() runs. */
function reskin_register_video_titles(): void
{
    global $EVENT_HANDLER;
    $EVENT_HANDLER->register_hook('TPL_CONTENT_DISPLAY', 'BEFORE', null, 'reskin_title_video_frames_event');
}
