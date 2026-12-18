#!/usr/bin/env bash
# =============================================================================================================
#  Softnite CRM on the ERP server, next to the ERP: AWS since 13 Dec 2026, DigitalOcean from 19 Dec. Run as ubuntu:
#
#    sudo bash aws-crm-setup.sh base [release.zip]   # user, database login, PHP pool, Nginx backend (no cron, no
#                                                    # certificate yet); the code from the zip, or with no zip from
#                                                    # the copy (copy-crm-aws-to-do.sh brings it)
#    sudo bash aws-crm-setup.sh site <name>          # Caddy site only, e.g. crm-new.softnite.in for the day test
#    sudo bash aws-crm-setup.sh switch               # after crm.softnite.in points here: Caddy site + cron ON
#
#  Layout, the same as the ERP's (softnite-erp deploy/server/erp-web-setup.sh):
#    Internet :443 -> Caddy (certificate) -> Nginx 127.0.0.1:8082 -> PHP-FPM pool "crm" -> /home/crm/public_html
#  The data comes with copy-crm-ntt-to-aws.sh (13 Dec) or copy-crm-aws-to-do.sh (19 Dec). Database password:
#  /root/crm-db.txt (root only).
# =============================================================================================================
set -euo pipefail
APP_USER=crm
HOME_DIR=/home/crm
APP=/home/crm/public_html
PHP=8.3
SOCK=/run/php/php$PHP-fpm-crm.sock
PORT=8082
[[ $EUID -eq 0 ]] || { echo "Run with sudo."; exit 1; }

base() {
  local zip="$1"
  [[ -z "$zip" || -f "$zip" ]] || { echo "Release zip not found: $zip"; exit 1; }

  echo "==> 1/6  User $APP_USER (home 750, the web server reads it through the group)"
  id -u "$APP_USER" >/dev/null 2>&1 || useradd --create-home --home-dir "$HOME_DIR" --shell /bin/bash "$APP_USER"
  chmod 750 "$HOME_DIR"
  usermod -aG "$APP_USER" www-data
  # Pushes come in as this user with the same key as the ERP's (softnite_aws)
  install -d -m 700 -o "$APP_USER" -g "$APP_USER" "$HOME_DIR/.ssh"
  install -m 600 -o "$APP_USER" -g "$APP_USER" /home/erp/.ssh/authorized_keys "$HOME_DIR/.ssh/authorized_keys"
  local conf
  conf=$(grep -rl '^AllowUsers' /etc/ssh/sshd_config /etc/ssh/sshd_config.d/ 2>/dev/null | head -1)
  if [[ -n "$conf" ]] && ! grep -q "^AllowUsers.*\b$APP_USER\b" "$conf"; then
    sed -i "s/^AllowUsers .*/& $APP_USER/" "$conf"
    sshd -t && systemctl reload ssh
  fi

  echo "==> 2/6  Code (release zip: last commit + built screens) and Composer packages"
  install -d -o "$APP_USER" -g "$APP_USER" -m 750 "$APP"
  if [[ -z "$zip" ]]; then
    echo "    no release zip: the code comes with the copy (copy-crm-aws-to-do.sh, vendor included)"
  elif [[ ! -f "$APP/artisan" ]]; then
    local tmp
    tmp=$(mktemp -d)
    unzip -q "$zip" -d "$tmp"
    cp -a "$tmp/softnite-crm/." "$APP/"
    rm -rf "$tmp"
  fi
  install -d "$APP/storage/app/public" "$APP/storage/framework/cache" "$APP/storage/framework/sessions" \
    "$APP/storage/framework/views" "$APP/storage/logs" "$APP/bootstrap/cache"
  # after the folders above: "install -d" makes the folders in between as root
  chown -R "$APP_USER:$APP_USER" "$APP"
  [[ -z "$zip" ]] || sudo -u "$APP_USER" -H bash -c "cd $APP && composer install --no-dev --optimize-autoloader --no-interaction --quiet"

  echo "==> 3/6  Database login (password only in /root/crm-db.txt; the copy gives it the CRM's databases)"
  if [[ ! -s /root/crm-db.txt ]]; then
    (umask 077; openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 32 > /root/crm-db.txt)
  fi
  mysql -e "CREATE USER IF NOT EXISTS 'crm'@'localhost' IDENTIFIED BY '$(cat /root/crm-db.txt)';"

  echo "==> 4/6  PHP-FPM pool \"$APP_USER\""
  cat > "/etc/php/$PHP/fpm/pool.d/$APP_USER.conf" <<CONF
; Softnite CRM: its own pool, as user $APP_USER, locked to the app folder (made by aws-crm-setup.sh).
[$APP_USER]
user = $APP_USER
group = $APP_USER
listen = $SOCK
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = dynamic
pm.max_children = 12
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
pm.max_requests = 500
request_terminate_timeout = 300s

php_admin_flag[display_errors] = off
php_admin_flag[display_startup_errors] = off
php_admin_flag[log_errors] = on
php_admin_value[error_log] = $APP/storage/logs/php-fpm.log
php_admin_flag[expose_php] = off

php_admin_value[open_basedir] = $APP/:/tmp/:/usr/share/zoneinfo/
php_admin_value[upload_tmp_dir] = /tmp
; training videos up to 100 MB
php_admin_value[upload_max_filesize] = 100M
php_admin_value[post_max_size] = 110M
php_admin_value[max_execution_time] = 300
php_admin_value[memory_limit] = 512M

php_admin_value[disable_functions] = exec,passthru,shell_exec,system,popen,pcntl_exec,dl,show_source,highlight_file,posix_kill,posix_setuid,posix_setgid
php_admin_flag[allow_url_include] = off

php_admin_flag[session.cookie_httponly] = on
php_admin_flag[session.cookie_secure] = on
php_admin_flag[session.use_strict_mode] = on
CONF
  php-fpm$PHP -t
  systemctl reload "php$PHP-fpm"

  echo "==> 5/6  Nginx behind Caddy (127.0.0.1:$PORT only)"
  cat > /etc/nginx/conf.d/softnite-crm-ratelimit.conf <<'CONF'
# Softnite CRM — request limits per visitor IP (the real IP comes from Caddy)
limit_req_zone $binary_remote_addr zone=crm_login:10m   rate=10r/m;
limit_req_zone $binary_remote_addr zone=crm_general:20m rate=300r/m;
# built files: kept a year by the browser; the limit stops a server that pulls them in a loop (14 Dec 2026: two
# outside servers pulled the ERP's files ~260 times a second, 6 TB out of AWS)
limit_req_zone $binary_remote_addr zone=crm_assets:10m  rate=60r/m;
CONF
  cat > /etc/nginx/sites-available/softnite-crm-backend.conf <<CONF
# Softnite CRM — Nginx BEHIND Caddy (made by aws-crm-setup.sh). Only Caddy reaches 127.0.0.1:$PORT.
server {
    listen 127.0.0.1:$PORT;
    server_name _;

    root $APP/public;
    index index.php;
    charset utf-8;

    set_real_ip_from 127.0.0.1;
    real_ip_header X-Forwarded-For;

    server_tokens off;
    client_max_body_size 110M;
    client_body_timeout 120s;
    client_header_timeout 15s;
    keepalive_timeout 30s;
    send_timeout 120s;

    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header X-Robots-Tag "noindex, nofollow" always;

    if (\$request_method !~ ^(GET|HEAD|POST|PUT|PATCH|DELETE)$) { return 405; }

    location ~ /\.(?!well-known) { deny all; return 404; }
    location ~* \.(env|log|sql|sqlite|bak|old|orig|swp|ini|sh|git|zip|tar|gz|lock|yml|yaml|md|json|xml)$ {
        deny all; return 404;
    }

    location ^~ /build/ {
        limit_req zone=crm_assets burst=600 nodelay;
        limit_req_status 429;
        location ~* \.(json|map)$ { return 404; }
        expires 1y;
        add_header Cache-Control "public, immutable";
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }

    location ^~ /storage/ {
        location ~* \.(php|phtml|phar|pl|py|cgi|sh|html?|svg|js)$ { deny all; return 404; }
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }

    location = /login {
        limit_req zone=crm_login burst=5 nodelay;
        limit_req_status 429;
        try_files \$uri /index.php?\$query_string;
    }

    location / {
        limit_req zone=crm_general burst=60 nodelay;
        limit_req_status 429;
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /index.php {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:$SOCK;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 300s;
        fastcgi_param HTTPS on;
        fastcgi_param SERVER_PORT 443;
        fastcgi_buffer_size 32k;
        fastcgi_buffers 16 16k;
        fastcgi_busy_buffers_size 64k;
    }
    location ~ \.php$ { deny all; return 404; }

    access_log /var/log/nginx/softnite-crm.access.log;
    error_log  /var/log/nginx/softnite-crm.error.log warn;
}
CONF
  ln -sf /etc/nginx/sites-available/softnite-crm-backend.conf /etc/nginx/sites-enabled/softnite-crm-backend.conf
  nginx -t
  systemctl reload nginx

  echo "==> 6/6  Log rotation"
  cat > /etc/logrotate.d/softnite-crm <<CONF
$APP/storage/logs/*.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
    su $APP_USER $APP_USER
    create 0640 $APP_USER $APP_USER
}
CONF
  echo "CRM base ready. Next: the data copy (copy-crm-aws-to-do.sh), then: sudo bash aws-crm-setup.sh site|switch"
}

# The Caddy site for this name (its DNS must point here: Caddy fetches the certificate now).
site() {
  local name="$1"
  [[ "$name" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ ]] || { echo "Not a host name: $name"; exit 1; }
  echo "==> Caddy: $name -> 127.0.0.1:$PORT"
  cat > /etc/caddy/crm.caddy <<CONF
# Softnite CRM (made by aws-crm-setup.sh)
$name {
	encode zstd gzip
	header -Server
	reverse_proxy 127.0.0.1:$PORT {
		header_up X-Forwarded-Proto https
		# The real visitor's address, also behind Cloudflare (the ERP's Caddyfile trusts Cloudflare's ranges).
		header_up X-Forwarded-For {client_ip}
	}
}
CONF
  grep -q '^import /etc/caddy/crm.caddy' /etc/caddy/Caddyfile || printf '\nimport /etc/caddy/crm.caddy\n' >> /etc/caddy/Caddyfile
  caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
  systemctl reload caddy
}

switch() {
  site crm.softnite.in
  echo "==> Cron: the CRM's scheduler every minute"
  cat > /etc/cron.d/softnite-crm <<CONF
# Softnite CRM — billing at night, lead import, call scoring, notifications (made by aws-crm-setup.sh switch)
* * * * * $APP_USER cd $APP && php artisan schedule:run >> /dev/null 2>&1
CONF
  chmod 644 /etc/cron.d/softnite-crm
  echo "CRM switched: Caddy site + cron ON."
}

case "${1:-}" in
  base) base "${2:-}" ;;
  site) site "${2:-}" ;;
  switch) switch ;;
  *) echo "Usage: sudo bash aws-crm-setup.sh base [release.zip] | site <name> | switch"; exit 1 ;;
esac
