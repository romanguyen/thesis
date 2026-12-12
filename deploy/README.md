# Server scripts

`content-pull.sh` keeps the demo server's clone of the content repository
(`romanguyen/thesis-content`) up to date. `thesis-content-pull.service` runs it as root every 5 minutes:

```bash
deploy/content-pull.sh /srv/metacentrum-wiki-content /var/www/dokuwiki ubuntu
```

On each run it:

1. stops with an error if the clone has local changes (pages and media change only through Git);
2. runs `git fetch` and `git merge --ff-only` as the clone's owner, who holds the read-only deploy key;
3. when new commits arrived, touches `data/cache/purgefile` as `www-data`, as a save in the browser does, so cached
   pages re-check which of their links exist;
4. runs `bin/indexer.php --loglevel warning` as `www-data`, also when nothing new was fetched, so a run that stopped
   after the merge is completed by the next one.

Arguments: `CONTENT_DIR DOKUWIKI_DIR GIT_USER [REMOTE] [BRANCH]` (defaults `origin`, `main`). `WEB_USER` (default
`www-data`) names the account that runs the indexer. The script switches users with `runuser` and reads the Git
user's home with `getent`, so it runs as root (or as one of those users). Exit status: 0 done, 1 local changes, 2 wrong
arguments; a failed Git or indexer step exits with that command's status.

## How the demo server runs it

The units are written by the server setup script (`rebuild/bootstrap.sh`), which is not in either repository:

- `thesis-content-pull.service`: `Type=oneshot`, `TimeoutStartSec=300`, runs
  `/bin/bash /var/www/dokuwiki/deploy/content-pull.sh /srv/metacentrum-wiki-content /var/www/dokuwiki ubuntu origin main`.
  A oneshot unit cannot start twice at once and the timeout stops a hung fetch, so the script has no lock or timeout
  of its own.
- `thesis-content-pull.timer`: `OnBootSec=2min`, `OnUnitActiveSec=5min`, `RandomizedDelaySec=30s`, `Persistent=true`.

Permissions of the clone: Git (`ubuntu`) is the only writer; `www-data` is the group and only reads. Folders are
`2755` and files `644`, except `data/pages` and `data/media`, which are `3775`: DokuWiki refuses to start unless they
are writable, and the sticky bit stops `www-data` from deleting or renaming files it does not own. The `gitonly`
plugin is the second layer: it refuses page saves and media uploads and deletions inside DokuWiki.

The script is in the application repository, not in the content repository, so merging content cannot
change code that runs on the server. The log is in `journalctl -u thesis-content-pull`.

This folder is not served by the web server (`.htaccess`).
