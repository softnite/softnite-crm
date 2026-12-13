#!/usr/bin/env bash
# =============================================================================================================
#  Nightly CRM backup on the AWS server, off-site to Cloudflare R2 (13 Dec 2026). Run once as ubuntu:
#    sudo bash aws-crm-backup.sh install     # puts /usr/local/bin/softnite-crm-backup + cron 02:45, runs it once
#
#  Each night: every CRM database (softnite_crm + crm_t_*), storage/app and the .env (its APP_KEY opens the saved
#  API keys) → one crm-<date>.tar.gz. 7 nights stay on the server (/root/crm-backups, root only); the same file goes
#  to R2 as erp/_crm/crm-<date>.tar.gz through the ERP's own off-site settings (Master → Backups → Off-site copy),
#  so no R2 key is written anywhere new, and the ERP's nightly clean-up deletes it after the keep-days.
#  Result of the last run: /var/lib/softnite-crm-backup/last
# =============================================================================================================
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Run with sudo."; exit 1; }

install_it() {
  cat > /usr/local/bin/softnite-crm-backup <<'RUN'
#!/usr/bin/env bash
# Softnite CRM nightly backup — see softnite-crm deploy/server/aws-crm-backup.sh
set -euo pipefail
APP=/home/crm/public_html
KEEP=/root/crm-backups
STATE=/var/lib/softnite-crm-backup
STAMP=$(date +%Y%m%d-%H%M%S)
NAME="crm-$STAMP.tar.gz"
install -d -m 700 "$KEEP" "$STATE"
WORK=$(mktemp -d /tmp/softnite-crm-backup.XXXXXX)
trap 'rm -rf "$WORK"' EXIT

CENTRAL=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"')
PREFIX=$(grep -E '^TENANT_DB_PREFIX=' "$APP/.env" | cut -d= -f2- | tr -d '"')
PREFIX=${PREFIX:-crm_t_}
LIKE=${PREFIX//_/\\_}
DBS=$(mysql -N -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name = '$CENTRAL' OR schema_name LIKE '$LIKE%' ORDER BY schema_name")
[[ -n "$DBS" ]] || { echo "$STAMP failed: no CRM database found" > "$STATE/last"; exit 1; }

# shellcheck disable=SC2086
mysqldump --single-transaction --quick --triggers --routines --hex-blob --no-tablespaces --set-gtid-purged=OFF \
  --databases $DBS > "$WORK/databases.sql"
cp "$APP/.env" "$WORK/env.txt"
printf 'Softnite CRM backup %s\nDatabases: %s\nRestore: mysql < databases.sql; storage/app into the app folder; env.txt is the .env (keep its APP_KEY).\n' \
  "$STAMP" "$(echo $DBS)" > "$WORK/README.txt"
tar -czf "$KEEP/$NAME" -C "$WORK" databases.sql env.txt README.txt -C "$APP" storage/app
chmod 600 "$KEEP/$NAME"
ls -1t "$KEEP"/crm-*.tar.gz | tail -n +8 | xargs -r rm -f

# Off-site: the ERP uploads it with its saved R2 settings (runs as the ERP's user, reads a copy in /tmp)
install -m 640 -o root -g erp "$KEEP/$NAME" "$WORK/$NAME"
chmod 750 "$WORK"; chgrp erp "$WORK"
cat > "$WORK/upload.php" <<'PHP'
<?php
chdir('/home/erp/public_html');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo (new App\Services\OffsiteBackup)->upload($argv[1], '_crm/'.basename($argv[1]));
PHP
chgrp erp "$WORK/upload.php"; chmod 640 "$WORK/upload.php"
RESULT=$(sudo -u erp php "$WORK/upload.php" "$WORK/$NAME" 2>/dev/null | tail -1)
SIZE=$(du -h "$KEEP/$NAME" | cut -f1)
echo "$STAMP $NAME $SIZE off-site=$RESULT" > "$STATE/last"
cat "$STATE/last"
[[ "$RESULT" == uploaded ]]
RUN
  chmod 750 /usr/local/bin/softnite-crm-backup
  cat > /etc/cron.d/softnite-crm-backup <<'CRON'
# Softnite CRM — nightly backup + R2 copy (made by softnite-crm deploy/server/aws-crm-backup.sh)
45 2 * * * root /usr/local/bin/softnite-crm-backup >> /var/log/softnite-crm-backup.log 2>&1
CRON
  chmod 644 /etc/cron.d/softnite-crm-backup
  echo "Installed. First run now:"
  /usr/local/bin/softnite-crm-backup
}

case "${1:-}" in
  install) install_it ;;
  *) echo "Usage: sudo bash aws-crm-backup.sh install"; exit 1 ;;
esac
