#!/usr/bin/env bash
# Runs ON THE OLD SERVER (NTT in Dec 2026, then AWS), sent through stdin by copy-crm-ntt-to-aws.sh or
# copy-crm-aws-to-do.sh (nothing is left there).
# The same as the ERP's copy-ntt-side.sh (softnite-erp repo); only the default business prefix differs.
#   bash -s -- probe | code | dump | files [@epoch] | env | counts | down
# The database login is read from the live .env into a private temp file that is removed at the end; no password is
# ever printed. CRM_DIR: the app folder when it does not run as the app's own user (root on AWS, or a laptop try).
set -euo pipefail
cd "${CRM_DIR:-$HOME/public_html}"
umask 077
CNF=$(mktemp)
trap 'rm -f "$CNF"' EXIT

read -r CENTRAL PREFIX < <(php -r '
require "vendor/autoload.php";
$e = Dotenv\Dotenv::createArrayBacked(getcwd())->load();
$q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
file_put_contents($argv[1], "[client]\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")
    ."\nhost=".$q($e["DB_HOST"] ?? "127.0.0.1")."\nport=".((int) ($e["DB_PORT"] ?? 3306))."\n");
echo ($e["DB_DATABASE"] ?? ""), " ", ($e["TENANT_DB_PREFIX"] ?? "crm_t_"), "\n";
' -- "$CNF")

# tr: a Windows mysql client ends lines with \r (only when trying it on a laptop)
sql() { mysql --defaults-extra-file="$CNF" -N -e "$1" | tr -d '\r'; }
LIKE=${PREFIX//_/\\_}
DBS=$(sql "SELECT schema_name FROM information_schema.schemata WHERE schema_name = '$CENTRAL' OR schema_name LIKE '$LIKE%' ORDER BY schema_name")
IN=$(printf "'%s'," $DBS)
IN=${IN%,}

case "${1:-}" in
  probe)
    echo "Database server: $(sql 'SELECT VERSION()')"
    echo "Central database: $CENTRAL   Business prefix: $PREFIX   Databases: $(wc -w <<<"$DBS")"
    echo "Database size: $(sql "SELECT ROUND(SUM(data_length + index_length) / 1048576) FROM information_schema.tables WHERE table_schema IN ($IN)") MB"
    echo "Files (storage/app): $(du -sh storage/app | cut -f1)"
    echo "Free disk: $(df -h . | awk 'NR==2 {print $4}')"
    echo "NAMES $CENTRAL $PREFIX"
    ;;
  code)
    # the app itself, as it runs here (vendor and the built screens included), without its data: the .env, the
    # uploads (the "files" step), logs and caches stay behind, and so does the maintenance mode of the move night
    tar -czf - --exclude='./.env*' --exclude=./storage/app --exclude='./storage/logs/*' \
      --exclude=./storage/framework/down --exclude=./storage/framework/maintenance.php \
      --exclude='./storage/framework/cache/data/*' --exclude='./storage/framework/sessions/*' \
      --exclude='./storage/framework/views/*' --exclude='./bootstrap/cache/*.php' --exclude=./node_modules .
    ;;
  dump)
    GTID=""
    mysqldump --help 2>/dev/null | grep -q -- '--set-gtid-purged' && GTID="--set-gtid-purged=OFF"
    # shellcheck disable=SC2086
    mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --triggers --hex-blob --no-tablespaces $GTID --databases $DBS | gzip -1
    ;;
  files)
    # $2 = "@<epoch seconds>": only files changed since then (a top-up after an earlier copy)
    tar -czf - ${2:+--newer-mtime="$2"} storage/app
    ;;
  env)
    cat .env
    ;;
  counts)
    sql "SELECT CONCAT('SELECT ''', table_schema, '.', table_name, ''', COUNT(*) FROM \`', table_schema, '\`.\`', table_name, '\`;')
         FROM information_schema.tables WHERE table_type = 'BASE TABLE' AND table_schema IN ($IN)
         AND table_name NOT IN ('sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches')" \
      | mysql --defaults-extra-file="$CNF" -N | tr -d '\r' | LC_ALL=C sort
    ;;
  down)
    php artisan down --retry=60
    ;;
  *)
    echo "Unknown step: ${1:-}" >&2
    exit 1
    ;;
esac
