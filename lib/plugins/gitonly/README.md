# gitonly plugin

Refuses page saves and media uploads, restores and deletions, so pages and media change only through the
Git content repository. Turned on with:

```php
$conf['plugin']['gitonly']['enforce'] = 1;   // conf/local.protected.php on the demo server
```

It cancels the `COMMON_WIKIPAGE_SAVE`, `MEDIA_UPLOAD_FINISH` and `MEDIA_DELETE_FILE` events. These cover
the entry points that `disableactions` does not: `lib/exe/mediamanager.php`, `lib/exe/ajax.php`
(`call=mediaupload`) and plugins that save pages, for superusers too, whom the ACL does not restrict.
On the demo server, `disableactions` also lists the editing actions, so the edit and media buttons are not
offered.
