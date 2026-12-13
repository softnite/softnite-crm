#!/usr/bin/env bash
# Runs ON THE AWS SERVER (as ubuntu, with sudo), copied to /tmp by copy-crm-ntt-to-aws.sh and removed at the end:
#   import <central> <prefix>   database dump on stdin (gzip) → MySQL; the "crm" database user gets those databases
#   files                       tar.gz of storage/app on stdin → the app folder
#   env                         the NTT .env on stdin → kept as .env.ntt (root only); the app's .env gets this
#                               server's database login
#   counts <central> <prefix>   row count per table, like copy-crm-ntt-side.sh counts
# The same as the ERP's copy-aws-side.sh (softnite-erp repo), for the CRM's folder and database user.
set -euo pipefail
APP=/home/crm/public_html

case "${1:-}" in
  import)
    CENTRAL_ESC=${2//_/\\_}
    LIKE=${3//_/\\_}
    gunzip | sed -E -e 's/DEFINER=`[^`]+`@`[^`]+`/DEFINER=CURRENT_USER/g' -e '/^\/\*M!999999\\- enable the sandbox mode \*\/$/d' \
      -e 's/utf8mb4_uca1400_ai_ci/utf8mb4_unicode_ci/g' | sudo mysql
    sudo mysql -e "GRANT ALL PRIVILEGES ON \`$CENTRAL_ESC\`.* TO 'crm'@'localhost'; GRANT ALL PRIVILEGES ON \`$LIKE%\`.* TO 'crm'@'localhost'; FLUSH PRIVILEGES;"
    echo "    databases imported"
    ;;
  files)
    sudo -u crm tar -xzf - -C "$APP"
    echo "    files unpacked ($(sudo du -sh "$APP/storage/app" | cut -f1))"
    ;;
  env)
    sudo tee "$APP/.env.ntt" >/dev/null
    sudo chmod 600 "$APP/.env.ntt"
    {
      sudo grep -Ev '^(DB_HOST|DB_PORT|DB_USERNAME|DB_PASSWORD)=' "$APP/.env.ntt"
      echo "DB_HOST=127.0.0.1"
      echo "DB_PORT=3306"
      echo "DB_USERNAME=crm"
      echo "DB_PASSWORD=$(sudo cat /root/crm-db.txt)"
    } | sudo tee "$APP/.env.new" >/dev/null
    sudo chown crm:crm "$APP/.env.new"
    sudo chmod 600 "$APP/.env.new"
    sudo mv "$APP/.env.new" "$APP/.env"
    sudo -u crm -H bash -c "cd $APP && php artisan storage:link --force >/dev/null 2>&1; php artisan optimize:clear >/dev/null \
      && php artisan migrate --force --no-interaction | tail -1 && php artisan tenants:migrate --force --no-interaction 2>&1 | tail -1 \
      && php artisan optimize >/dev/null && echo '    app ready'"
    ;;
  counts)
    CENTRAL="$2"
    LIKE=${3//_/\\_}
    sudo mysql -N -e "SELECT CONCAT('SELECT ''', table_schema, '.', table_name, ''', COUNT(*) FROM \`', table_schema, '\`.\`', table_name, '\`;')
         FROM information_schema.tables WHERE table_type = 'BASE TABLE' AND (table_schema = '$CENTRAL' OR table_schema LIKE '$LIKE%')
         AND table_name NOT IN ('sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches')" \
      | sudo mysql -N | LC_ALL=C sort
    ;;
  *)
    echo "Unknown step: ${1:-}" >&2
    exit 1
    ;;
esac
