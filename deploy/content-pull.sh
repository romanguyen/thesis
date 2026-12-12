#!/usr/bin/env bash
# Update the server's clone of romanguyen/thesis-content and DokuWiki's search index.
# thesis-content-pull.service runs this as root every 5 minutes.
#
#   content-pull.sh CONTENT_DIR DOKUWIKI_DIR GIT_USER [REMOTE] [BRANCH]
#
# 1. Stop if the clone has local changes. Pages and media change only through Git.
# 2. git fetch, then git merge --ff-only (as GIT_USER, who owns the clone and its read-only deploy key).
# 3. Run DokuWiki's indexer (as www-data) on every run, also when nothing new was fetched, so a run
#    that stopped after the merge is completed by the next one. The indexer only re-reads pages
#    whose file is newer than their index entry.
# When new commits arrived, it also touches data/cache/purgefile, as a save in the browser does, so cached pages
# re-check which of their links exist (assumes the default savedir, DOKUWIKI_DIR/data).
set -euo pipefail
umask 022   # new files 644, new folders 755: www-data (group) can read them, not change them

if [[ $# -lt 3 || $# -gt 5 ]]; then
  echo "usage: $0 CONTENT_DIR DOKUWIKI_DIR GIT_USER [REMOTE] [BRANCH]" >&2
  exit 2
fi
content=$1 wiki=$2 git_user=$3 remote=${4:-origin} branch=${5:-main}
web_user=${WEB_USER:-www-data}

as_user() {
  local user=$1; shift
  if [[ $(id -un) == "$user" ]]; then "$@"; else runuser -u "$user" -- "$@"; fi
}
git_c() {
  as_user "$git_user" env HOME="$(getent passwd "$git_user" | cut -d: -f6)" git -C "$content" "$@"
}

changes=$(git_c status --porcelain --untracked-files=all)
if [[ -n $changes ]]; then
  echo "content-pull: stopped, $content has local changes (commit them upstream or discard them):" >&2
  printf '%s\n' "$changes" >&2
  exit 1
fi

before=$(git_c rev-parse HEAD)
git_c fetch --quiet "$remote" "$branch"
git_c merge --ff-only --quiet "$remote/$branch"
after=$(git_c rev-parse HEAD)
if [[ $before == "$after" ]]; then
  echo "content-pull: no new commits ($after)"
else
  echo "content-pull: $before -> $after"
  as_user "$web_user" touch "$wiki/data/cache/purgefile"
fi

as_user "$web_user" php "$wiki/bin/indexer.php" --loglevel warning
echo "content-pull: indexer run done (per-page indexing errors, if any, are in the warnings above)"
