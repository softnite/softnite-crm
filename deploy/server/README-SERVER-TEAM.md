# Softnite CRM — install guide for the server team

Live address: **https://crm.softnite.in** · Master Admin login: **crm@softnite.in**

The zip has the application (Laravel 13, PHP 8.3) with the screens already built. It has **no passwords, no keys and no
data**. `vendor/` is not inside; Composer installs it. Node.js is **not** needed on the server.

## 1. What the server needs

- Linux with SSH (Ubuntu 22.04 / 24.04 recommended), 4 vCPU, 8 GB RAM, 100 GB SSD to start
- Nginx (or Apache with mod_rewrite), HTTPS certificate with automatic renewal
- PHP **8.3** (web and command line) with: `pdo_mysql mbstring intl gd zip bcmath curl xml fileinfo openssl`
- MySQL **8**, Composer 2, `unzip`
- PHP settings: `upload_max_filesize = 100M`, `post_max_size = 110M`, `memory_limit = 512M`, `max_execution_time = 300` (training videos up to 100 MB)
- Firewall: only SSH, 80 and 443 open. MySQL must listen on 127.0.0.1 only.

## 2. Database

The application creates **one database per customer** (`crm_t_<code>`), so its user needs rights on those names too:

```sql
CREATE DATABASE softnite_crm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'softnite_crm'@'localhost' IDENTIFIED BY '<long random password>';
GRANT ALL PRIVILEGES ON `softnite_crm`.* TO 'softnite_crm'@'localhost';
GRANT ALL PRIVILEGES ON `crm\_t\_%`.*   TO 'softnite_crm'@'localhost';
FLUSH PRIVILEGES;
```

If your hosting panel forces a prefix on database names, set that prefix in `.env` → `TENANT_DB_PREFIX`
(for example `TENANT_DB_PREFIX=crm_crm_t_`) and give the same rights on it.

## 3. Code

```bash
cd /var/www && unzip ~/softnite-crm-<date>.zip          # makes /var/www/softnite-crm
cd softnite-crm
cp .env.production.example .env
nano .env                                               # DB_PASSWORD, MAIL_… (see the notes in the file)
composer install --no-dev --optimize-autoloader --no-interaction
php artisan key:generate --force
chmod 640 .env
```

**The website's root folder must be `softnite-crm/public`** — never the project folder itself.

## 4. First start

```bash
php artisan migrate --force
php artisan db:seed --class=PackageSeeder --force
php artisan storage:link
php artisan crm:create-master crm@softnite.in           # prints the Master password ONCE
php artisan optimize
```

Send that password to the owner **by phone or another safe way, not by email**. It must be changed at the first login.

Write access for the web user (`www-data` here) only where it is needed:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

## 5. Nginx

`deploy/server/nginx-crm.softnite.in.conf` in the zip is a ready site file (change the paths of the certificate and
the PHP socket if yours differ). Then `nginx -t && systemctl reload nginx`.

## 6. Cron (needed: billing at night, lead import, call scoring, notifications)

```
* * * * * cd /var/www/softnite-crm && php artisan schedule:run >> /dev/null 2>&1
```

As the web user: `sudo crontab -u www-data -e`. No queue worker is needed.

## 7. Check

```bash
php artisan crm:security-check
curl -I https://crm.softnite.in/up                      # must answer 200
curl -I https://crm.softnite.in/.env                    # must answer 403 or 404
```

`crm:security-check` lists what is still to do. Until the owner has logged in and the operator has given its IPs, these
lines are normal: *no 2-step verification* and *VI_ALLOWED_IPS is empty*. Everything else must be fixed.

## 8. Please send back to the owner

1. The server's **public IP** (for the telephone operator)
2. **SSH**: IP, port, user and the project folder — later updates come over SSH
3. The Master password (safe way)
4. The output of `php artisan crm:security-check`

## 9. Backups

Daily: all databases (`softnite_crm` and every `crm_t_*`), the folder `storage/app`, and one safe copy of `.env`.
Keep 14 days on another machine. Without the `APP_KEY` of `.env` the saved API keys cannot be opened.

## Good to know

- Forgotten Master password: `php artisan crm:create-master crm@softnite.in` gives a new one.
- After every change of `.env`: `php artisan optimize`.
- Errors: `storage/logs/`.
- Video calls between strict networks need a TURN server (coturn). It can be added later (`CRM_TURN_…` in `.env`).
