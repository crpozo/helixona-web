#!/bin/bash
# Helixona theme deploy. Runs on the web server every minute (cron), as the
# site's cPanel user. It reads the GitHub repo and, when a branch has a new
# commit, copies the child theme to the site that branch belongs to:
#
#   main         -> live site
#   staging      -> /staging
#   development  -> /development
#
# The branch -> folder list is in ~/helixona-deploy/config (written by
# install.sh). Nothing here needs a password or a key: the repo is read over
# https. The copy on the server is installed once and is not replaced by
# pushes to the repo.

set -u

BASE="${HX_DEPLOY_HOME:-$HOME/helixona-deploy}"
REPO="$BASE/repo.git"
THEME="wp-content/themes/hello-theme-child-master"
KEEP_BACKUPS=10

mkdir -p "$BASE/state" "$BASE/backups"

# One run at a time.
exec 9>"$BASE/lock"
flock -n 9 || exit 0

log() { echo "$(date '+%F %T') $*" >> "$BASE/deploy.log"; }

if ! git --git-dir="$REPO" fetch --quiet --prune origin '+refs/heads/*:refs/heads/*' 2>>"$BASE/deploy.log"; then
  log "could not read the repo"
  exit 1
fi

while IFS='=' read -r branch target; do
  case "$branch" in ''|\#*) continue ;; esac
  [ -n "$target" ] || continue

  sha=$(git --git-dir="$REPO" rev-parse --verify -q "refs/heads/$branch") || continue
  last=$(cat "$BASE/state/$branch" 2>/dev/null || true)
  failed=$(cat "$BASE/state/$branch.failed" 2>/dev/null || true)
  [ "$sha" = "$last" ] && continue
  [ "$sha" = "$failed" ] && continue

  dest="$target/$THEME"
  if [ ! -f "$dest/functions.php" ]; then
    log "$branch ${sha:0:7}: $dest is not the theme folder, nothing copied"
    echo "$sha" > "$BASE/state/$branch.failed"
    continue
  fi

  tmp=$(mktemp -d "$BASE/tmp.XXXXXX")
  new="$tmp/$THEME"

  if ! git --git-dir="$REPO" archive "$sha" "$THEME" 2>>"$BASE/deploy.log" | tar -x -C "$tmp" \
     || [ ! -f "$new/functions.php" ] || [ ! -f "$new/style.css" ]; then
    log "$branch ${sha:0:7}: the theme is missing from this commit, nothing copied"
    echo "$sha" > "$BASE/state/$branch.failed"
    rm -rf "$tmp"
    continue
  fi

  # A PHP syntax error would take the site down: refuse the commit instead.
  if command -v php >/dev/null 2>&1; then
    bad=""
    while IFS= read -r -d '' f; do
      php -l "$f" >/dev/null 2>&1 || bad="$bad ${f#"$new"/}"
    done < <(find "$new" -name '*.php' -print0)
    if [ -n "$bad" ]; then
      log "$branch ${sha:0:7}: PHP syntax error in:$bad -- nothing copied"
      echo "$sha" > "$BASE/state/$branch.failed"
      rm -rf "$tmp"
      continue
    fi
  fi

  # Keep the theme as it was, so a deploy can be undone.
  backup="$BASE/backups/$branch-$(date +%Y%m%d-%H%M%S)-${last:0:7}.tgz"
  if ! tar -czf "$backup" -C "$target/wp-content/themes" "$(basename "$THEME")"; then
    log "$branch ${sha:0:7}: could not save a backup, nothing copied"
    rm -rf "$tmp" "$backup"
    continue
  fi

  if rsync -a --delete "$new/" "$dest/"; then
    echo "$sha" > "$BASE/state/$branch"
    rm -f "$BASE/state/$branch.failed"
    log "$branch ${sha:0:7}: deployed to $dest (backup $(basename "$backup"))"
  else
    log "$branch ${sha:0:7}: copy failed, will try again"
  fi

  rm -rf "$tmp"
  ls -1t "$BASE/backups/$branch-"*.tgz 2>/dev/null | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm -f
done < "$BASE/config"
