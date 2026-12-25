#!/bin/bash
# ECHOO - deploy/server-update.sh
# Runs ON THE SERVER, started by GitHub Actions or deploy/update-live.bat.
#   1. checks the new code (needed files exist, no PHP syntax errors)
#   2. backs up the current code and the live database (keeps the last 5)
#   3. copies the new code over; never touches the database, config.local.php,
#      the encryption key, receipts or uploaded photos
#   4. checks the site; if it is broken, the old code is put back
set -euo pipefail
STAGE=${1:?missing folder}
APP=${APP:-/var/www/echoo}
BACKUPS=${BACKUPS:-/var/backups/echoo}
SITE=${SITE:-echo-uni.com}
trap 'rm -rf "$STAGE"' EXIT

for f in index.php backend/bootstrap.php api/index.php; do
    [ -f "$STAGE/$f" ] || { echo "STOPPED: $f is missing. Live site not changed."; exit 1; }
done
while IFS= read -r -d '' f; do
    php -l "$f" >/dev/null 2>&1 || { echo "STOPPED: PHP error in ${f#"$STAGE"/}. Live site not changed."; php -l "$f" 2>&1 | head -3; exit 1; }
done < <(find "$STAGE" -name '*.php' -print0)
echo "1/4 New code checked"

umask 077
mkdir -p "$BACKUPS"
NOW=$(date +%Y%m%d-%H%M%S)
tar -czf "$BACKUPS/code-$NOW.tgz" -C "$APP" .
mariadb-dump --routines --triggers --single-transaction echoo | gzip > "$BACKUPS/db-$NOW.sql.gz"
for kind in code db; do ls -1t "$BACKUPS/$kind-"* | tail -n +6 | xargs -r rm -f; done
umask 022
echo "2/4 Backup saved: $BACKUPS (*-$NOW)"

copy_code() {
    rsync -rltc --delete --chown=root:root --chmod=D755,F644 \
        --exclude=/backend/config.local.php --exclude=/backend/storage --exclude=/backend/tests \
        --exclude=/api/install.php --exclude=/deploy --exclude=/run.sh --exclude=/README.md \
        --exclude=/DEPLOYMENT.txt --exclude=/.git --exclude=/.github --exclude=/.gitignore --exclude=/.vscode "$1/" "$APP/"
}
site_ok() {
    # The answers are read in full first: "curl | grep -q" reports a false
    # error on big pages, because grep stops reading at the first match.
    local health page
    health=$(curl -fsS -m 20 --resolve "$SITE:443:127.0.0.1" "https://$SITE/api/health.php") || return 1
    page=$(curl -fsS -m 20 --resolve "$SITE:443:127.0.0.1" "https://$SITE/") || return 1
    [[ $health == *'"status":"ok"'* && $page == *'id="app"'* ]]
}
RESULT=0
copy_code "$STAGE" || RESULT=1
echo "3/4 New code copied"

if [ "$RESULT" = 0 ] && site_ok; then
    echo "4/4 Site is healthy"
    echo "DONE: https://$SITE is updated."
else
    OLD=$(mktemp -d)
    tar -xzf "$BACKUPS/code-$NOW.tgz" -C "$OLD"
    copy_code "$OLD"; rm -rf "$OLD"
    echo "PROBLEM: the new code did not work, so the previous version was put back."
    site_ok && echo "The old version is running again." || echo "The site still fails its check. Look at /var/log/apache2/echoo-error.log"
    exit 1
fi
