#!/bin/bash
# One-time setup of the automatic theme deploy on the web server.
# Run it as the cPanel user that owns helixona.com (not as root):
#
#   curl -fsSL https://raw.githubusercontent.com/crpozo/helixona-web/main/deploy/install.sh | bash
#
# It can be run again at any time; it does not deploy anything by itself.
# Options (environment variables):
#   HX_SITE_ROOT   folder of the live site        (default: ~/public_html)
#   HX_REPO_URL    repo to read                   (default: the GitHub repo)

set -eu

REPO_URL="${HX_REPO_URL:-https://github.com/crpozo/helixona-web.git}"
BASE="${HX_DEPLOY_HOME:-$HOME/helixona-deploy}"
ROOT="${HX_SITE_ROOT:-$HOME/public_html}"
THEME="wp-content/themes/hello-theme-child-master"

if [ "$(id -u)" = "0" ]; then
  owner=$(grep -m1 '^helixona.com:' /etc/userdomains 2>/dev/null | awk '{print $2}' || true)
  echo "Do not run this as root. Run it as the site's user${owner:+ ($owner)}:"
  echo "  su - ${owner:-USER} -s /bin/bash"
  exit 1
fi

for tool in git rsync flock tar crontab; do
  command -v "$tool" >/dev/null 2>&1 || { echo "Missing on this server: $tool"; exit 1; }
done

mkdir -p "$BASE/state" "$BASE/backups"
chmod 700 "$BASE"

if [ -d "$BASE/repo.git" ]; then
  git --git-dir="$BASE/repo.git" remote set-url origin "$REPO_URL"
else
  git clone --quiet --bare "$REPO_URL" "$BASE/repo.git"
fi
git --git-dir="$BASE/repo.git" fetch --quiet --prune origin '+refs/heads/*:refs/heads/*'

# Which branch goes to which site. Only sites that exist here are listed.
: > "$BASE/config.new"
add() {
  if [ -f "$2/$THEME/functions.php" ]; then
    echo "$1=$2" >> "$BASE/config.new"
    echo "  $1 -> $2"
  else
    echo "  $1 -> NOT FOUND ($2/$THEME), left out"
  fi
}
echo "Sites:"
add main "$ROOT"
add staging "$ROOT/staging"
add development "$ROOT/development"
if [ ! -s "$BASE/config.new" ]; then
  rm -f "$BASE/config.new"
  echo "No site found under $ROOT. Run again with HX_SITE_ROOT=/path/to/live/site"
  exit 1
fi
mv "$BASE/config.new" "$BASE/config"

git --git-dir="$BASE/repo.git" show main:deploy/sync.sh > "$BASE/sync.sh"
chmod 700 "$BASE/sync.sh"

# Start from what the repo has now: only commits made after this are deployed.
while IFS='=' read -r branch _; do
  [ -f "$BASE/state/$branch" ] && continue
  sha=$(git --git-dir="$BASE/repo.git" rev-parse --verify -q "refs/heads/$branch" || true)
  [ -n "$sha" ] && echo "$sha" > "$BASE/state/$branch"
done < "$BASE/config"

line="* * * * * /bin/bash $BASE/sync.sh >/dev/null 2>&1"
# Some servers do not let a script change the cron list (for example when this
# runs from a cron job itself). Then the line has to be added by hand.
if ! ( crontab -l 2>/dev/null | grep -vF "$BASE/sync.sh" || true; echo "$line" ) | crontab - 2>/dev/null; then
  echo
  echo "Installed, but the cron job could not be added from here."
  echo "Add it in cPanel > Cron Jobs (Once Per Minute) with this command:"
  echo "  /bin/bash $BASE/sync.sh >/dev/null 2>&1"
  exit 0
fi

echo
echo "DONE. The server checks the repo every minute."
echo "Log:      $BASE/deploy.log"
echo "Backups:  $BASE/backups"
echo "To stop:  crontab -e   and delete the line with helixona-deploy/sync.sh"
