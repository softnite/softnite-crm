#!/usr/bin/env bash
# Runs ON THE NEW SERVER (AWS in Dec 2026, then DigitalOcean) as ubuntu, with sudo; copied to /tmp by
# copy-crm-ntt-to-aws.sh or copy-crm-aws-to-do.sh and removed at the end:
#   code                        tar.gz of the app (no data) on stdin → the app folder, owned by crm
#   import <central> <prefix>   database dump on stdin (gzip) → MySQL; the "crm" database user gets those databases
#   files                       tar.gz of storage/app on stdin → the app folder
#   env [test|final]            the old .env on stdin → kept as .env.old (root only); the app's .env gets this
#                               server's database login (on the day test also the test address, mail only into the
#                               log and the database queue, so the copy never mails or calls a real customer)
#   counts <central> <prefix>   row count per table, like copy-crm-ntt-side.sh counts
# The same as the ERP's copy-aws-side.sh (softnite-erp repo), for the CRM's folder and database user.
set -euo pipefail
APP=/home/crm/public_html
TEST_URL="https://crm-new.softnite.in"

case "${1:-}" in
  code)
    sudo install -d -o crm -g crm -m 750 "$APP"
    sudo -u crm tar -xzf - -C "$APP"
    echo "    code unpacked ($(sudo du -sh "$APP" | cut -f1))"
    ;;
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
    MODE="${2:-final}"
    [[ "$MODE" =~ ^(test|final)$ ]] || { echo "Not a mode: $MODE" >&2; exit 1; }
    sudo tee "$APP/.env.old" >/dev/null
    sudo chmod 600 "$APP/.env.old"
    DROP='^(DB_HOST|DB_PORT|DB_USERNAME|DB_PASSWORD)='
    [[ "$MODE" == test ]] && DROP='^(DB_HOST|DB_PORT|DB_USERNAME|DB_PASSWORD|APP_URL|MAIL_MAILER|QUEUE_CONNECTION)='
    {
      sudo grep -Ev "$DROP" "$APP/.env.old"
      echo "DB_HOST=127.0.0.1"
      echo "DB_PORT=3306"
      echo "DB_USERNAME=crm"
      echo "DB_PASSWORD=$(sudo cat /root/crm-db.txt)"
      if [[ "$MODE" == test ]]; then
        echo "APP_URL=$TEST_URL"
        echo "MAIL_MAILER=log"
        echo "QUEUE_CONNECTION=database"
      fi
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
