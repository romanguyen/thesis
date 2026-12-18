# gitonly plugin

Refuses page saves, media uploads and media deletions, so pages and media change only through the
Git content repository. Turned on with:

```php
$conf['plugin']['gitonly']['enforce'] = 1;   // conf/local.protected.php on the demo server
```

It cancels the `COMMON_WIKIPAGE_SAVE`, `MEDIA_UPLOAD_FINISH` and `MEDIA_DELETE_FILE` events. These cover
the entry points that `disableactions` does not: `lib/exe/mediamanager.php`, `lib/exe/ajax.php`
(`call=mediaupload`) and plugins that save pages, for superusers too, whom the ACL does not restrict.
On the demo server, `disableactions` also lists the editing actions, so the edit and media buttons are not
offered.

Not intercepted: restoring an old media revision and saving JPEG metadata in the media manager
(`media_restore()`, `media_metasave()`) fire none of these events. The content clone must therefore also be
read-only for the web server, and `conf/plugins.protected.php` must keep the plugin enabled so that an
administrator cannot switch it off in the Extension Manager.
