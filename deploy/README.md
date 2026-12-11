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

The script is in the application repository, not in the content repository, so merging content cannot
change code that runs on the server. The log is in `journalctl -u thesis-content-pull`.

This folder is not served by the web server (`.htaccess`).
