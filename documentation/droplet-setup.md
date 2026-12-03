# Hub — DigitalOcean droplet setup (manual)

**This droplet is shared by EMVI's apps.** Hub is the first; others can be added later. So the guide has two kinds of steps:

- **Server-wide, done once:** steps 1–5, the PHP-FPM reload rule in step 9, the origin certificate in step 11, rclone and the backup user in step 14, and step 15. Named generically (`emvi` user, `freemium-droplet.sgp1.emvi` hostname, `99-apps.ini`, `origin.pem`, `emvi-backups`), never after one app.
- **Per app, repeated for each app:** its database and DB user (step 6), folder `/var/www/<app>` and GitHub deploy key (7), `.env` (8), deploy script `~/deploy-<app>.sh` (9–10), nginx site (11), Supervisor worker (12), cron line (13) and a line in the backup script (14). Below they're written for `hub`; for another app, replace `hub` with its name.

Watch memory as apps are added: each app's queue worker uses ~50–100 MB. 2 GB with swap is fine for a few small apps; resize when DigitalOcean's memory alert fires.

Step-by-step commands to run Hub on **one DigitalOcean droplet** with **MySQL on the droplet** and **Cloudflare proxying the site** (orange cloud). Follow it top to bottom. It pairs with [`launch-checklist.md`](launch-checklist.md); the smoke test at the end of that file is the last step.

**Replace these everywhere:**

| Placeholder | Meaning |
|---|---|
| `hub.example.com` | The domain or subdomain Hub will live on |
| `DROPLET_IP` | Your droplet's public IPv4 address |
| `you@example.com` | Your own email, for monitoring alerts |

**Conventions:** `$` lines run as the **emvi** user, `#` lines run as **root**. Copy one block at a time and check that it finished without errors before the next.

---

## 0. Before you start

- **Droplet:** Ubuntu **24.04 LTS**, at least **2 GB RAM** (MySQL + PHP + the asset build). On 1 GB, step 1's swap file is required. If your existing droplet runs another OS or version, stop and check before continuing.
- **Domain in Cloudflare:** the domain's nameservers point to Cloudflare.
- **Your SSH key** is on the droplet (DigitalOcean adds it when you pick it at creation). Check: `ssh root@DROPLET_IP` logs in without a password.
- **GitHub access** to `emvidev/hub` (you'll add a read-only deploy key in step 7).
- **Keep one root SSH session open** until step 2 is confirmed working, so you can't lock yourself out.

---

## 1. Update the system, timezone, swap

```bash
# apt update && apt -y upgrade
# timedatectl set-timezone UTC
# hostnamectl set-hostname freemium-droplet.sgp1.emvi
```

Swap (needed on 1 GB droplets, harmless on bigger ones):

```bash
# fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
# echo '/swapfile none swap sw 0 0' >> /etc/fstab
# sysctl vm.swappiness=10 && echo 'vm.swappiness=10' > /etc/sysctl.d/99-swap.conf
```

Reboot if the upgrade asked for it: `# reboot`, then log back in as root.

---

## 2. Server user (`emvi`) and SSH lock-down

```bash
# adduser --disabled-password --gecos "" emvi
# usermod -aG www-data emvi
# mkdir -p /home/emvi/.ssh && cp /root/.ssh/authorized_keys /home/emvi/.ssh/
# chown -R emvi:emvi /home/emvi/.ssh && chmod 700 /home/emvi/.ssh && chmod 600 /home/emvi/.ssh/authorized_keys
# passwd emvi            # set a sudo password; save it in your password manager
# usermod -aG sudo emvi
```

**In a new terminal on your computer**, confirm `ssh emvi@DROPLET_IP` works **and** `sudo whoami` prints `root`. Only then lock SSH down (still as root):

```bash
# cat > /etc/ssh/sshd_config.d/00-hardening.conf <<'EOF'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
EOF
# sshd -t && systemctl restart ssh
```

The file is named `00-…` on purpose: SSH uses the **first** value it reads, and DigitalOcean's `50-cloud-init.conf` may turn password login back on. Check what SSH actually uses: `# sshd -T | grep -E '^(permitrootlogin|passwordauthentication|kbdinteractiveauthentication)'` must print `no` for all three.

From now on, log in as `emvi` and use `sudo` for root commands.

---

## 3. Firewall (DigitalOcean Cloud Firewall)

Because Cloudflare proxies the site, the droplet should accept web traffic **only from Cloudflare**. Otherwise people can bypass Cloudflare by visiting the IP directly.

In **DigitalOcean → Networking → Firewalls → Create Firewall**, add these **inbound** rules and apply the firewall to the droplet:

| Type | Port | Sources |
|---|---|---|
| SSH | 22 | Your home/office IP (or "All IPv4/IPv6" if your IP changes often) |
| HTTPS | 443 | Cloudflare IP ranges (below) |
| HTTP | 80 | Cloudflare IP ranges (below) |

Keep the default outbound rules (all allowed).

**Cloudflare IP ranges.** Copy them from **https://www.cloudflare.com/ips/**, which is the source of truth (they change rarely). At the time of writing:

- IPv4: `173.245.48.0/20, 103.21.244.0/22, 103.22.200.0/22, 103.31.4.0/22, 141.101.64.0/18, 108.162.192.0/18, 190.93.240.0/20, 188.114.96.0/20, 197.234.240.0/22, 198.41.128.0/17, 162.158.0.0/15, 104.16.0.0/13, 104.24.0.0/14, 172.64.0.0/13, 131.0.72.0/22`
- IPv6: `2400:cb00::/32, 2606:4700::/32, 2803:f800::/32, 2405:b500::/32, 2405:8100::/32, 2a06:98c0::/29, 2c0f:f248::/32`

You'll paste the same list into `TRUSTED_PROXIES` in step 8.

---

## 4. Automatic security updates

```bash
$ sudo apt -y install unattended-upgrades
$ sudo dpkg-reconfigure -plow unattended-upgrades   # answer "Yes"
```

---

## 5. Install nginx, PHP 8.5, MySQL, Composer, Node, Supervisor

```bash
$ sudo apt -y install software-properties-common curl git unzip supervisor nginx mysql-server
$ sudo add-apt-repository -y ppa:ondrej/php && sudo apt update
$ sudo apt -y install php8.5-fpm php8.5-cli php8.5-mysql php8.5-mbstring php8.5-xml \
    php8.5-curl php8.5-zip php8.5-intl php8.5-bcmath php8.5-gd
$ php -v    # must say PHP 8.5.x
```

If apt can't find a `php8.5-*` package, stop and check before carrying on (package names can differ slightly).

Composer:

```bash
$ curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
$ composer --version
```

Node (LTS, only used to build assets during deploys):

```bash
$ curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt -y install nodejs
$ node -v && npm -v
```

PHP upload limits (server-wide). Hub's logos are up to 1 MB and feedback has up to 3 × 3 MB screenshots, so allow 12 MB:

```bash
$ sudo tee /etc/php/8.5/fpm/conf.d/99-apps.ini >/dev/null <<'EOF'
upload_max_filesize = 12M
post_max_size = 14M
memory_limit = 256M
expose_php = Off
EOF
$ sudo systemctl restart php8.5-fpm
```

---

## 6. MySQL (install once, then one database and user per app)

```bash
$ sudo mysql_secure_installation   # remove anonymous users, disallow remote root, remove test DB: answer Yes
```

Create the database and user. Generate a strong password and save it in your password manager:

```bash
$ openssl rand -base64 24          # copy the output; this is DB_PASSWORD
$ sudo mysql <<'EOF'
CREATE DATABASE hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'hub'@'localhost' IDENTIFIED BY 'PASTE_DB_PASSWORD_HERE';
GRANT ALL PRIVILEGES ON hub.* TO 'hub'@'localhost';
FLUSH PRIVILEGES;
EOF
```

MySQL on Ubuntu listens on `127.0.0.1` only by default. Confirm with `$ sudo ss -ltnp | grep 3306`; it must show `127.0.0.1:3306`.

---

## 7. App folder and GitHub deploy key (per app)

```bash
$ sudo mkdir -p /var/www/hub/{releases,shared}
$ sudo chown -R emvi:emvi /var/www/hub
$ mkdir -p /var/www/hub/shared/storage/{app/public,app/private,framework/{cache/data,sessions,views},logs}
```

PHP-FPM runs as `emvi` (set once, server-wide), the same user that deploys and runs the worker and cron, so every file in `storage` has one owner and there are no "permission denied" errors on logs or cache:

```bash
$ sudo sed -i 's/^user = www-data/user = emvi/; s/^group = www-data/group = emvi/' /etc/php/8.5/fpm/pool.d/www.conf
$ grep -E '^(user|group|listen.owner|listen.group) =' /etc/php/8.5/fpm/pool.d/www.conf
$ sudo systemctl restart php8.5-fpm
```

`user`/`group` must say `emvi`; `listen.owner`/`listen.group` stay `www-data` so nginx can still talk to PHP.

Deploy key (read-only access to this one repository). GitHub won't accept the same deploy key on two repositories, so each app gets its own key and an SSH alias (`github-hub`) that picks it:

```bash
$ ssh-keygen -t ed25519 -C "emvi-apps hub" -f ~/.ssh/deploy_hub -N ""
$ cat >> ~/.ssh/config <<'EOF'
Host github-hub
    HostName github.com
    User git
    IdentityFile ~/.ssh/deploy_hub
    IdentitiesOnly yes
EOF
$ chmod 600 ~/.ssh/config
$ cat ~/.ssh/deploy_hub.pub
```

On GitHub: **emvidev/hub → Settings → Deploy keys → Add deploy key**. Paste the key and leave "Allow write access" **off**. Then test it:

```bash
$ ssh -T github-hub    # answer "yes"; expect "successfully authenticated"
```

---

## 8. The production `.env`

Get the template from the repository and fill it in on the server. The real `.env` never goes into git:

```bash
$ git clone --depth 1 github-hub:emvidev/hub.git /tmp/hub-template
$ cp /tmp/hub-template/.env.production.example /var/www/hub/shared/.env && rm -rf /tmp/hub-template
$ chmod 640 /var/www/hub/shared/.env
$ nano /var/www/hub/shared/.env
```

Set at least:

```dotenv
APP_URL=https://hub.example.com
APP_KEY=base64:PASTE_KEY_HERE  # generate: php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"

# Cloudflare is in front: trust only Cloudflare's ranges (step 3 list, comma-separated, no spaces needed)
TRUSTED_PROXIES=173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22,2400:cb00::/32,2606:4700::/32,2803:f800::/32,2405:b500::/32,2405:8100::/32,2a06:98c0::/29,2c0f:f248::/32

DB_HOST=127.0.0.1
DB_PASSWORD=PASTE_DB_PASSWORD_HERE

LOG_CHANNEL=daily
LOG_DAILY_DAYS=14

MAIL_FROM_ADDRESS="hello@hub.example.com"
RESEND_API_KEY=                # from Resend (sending access only; launch checklist, section 5)
RESEND_WEBHOOK_SECRET=         # whsec_... from Resend webhook (launch checklist, section 5)

SUPPORT_EMAIL=support@hub.example.com
HUB_ADMIN_EMAIL=you@example.com
```

Leave `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` and the `HUB_*_DISK` values as they are in the template. **Save a copy of the finished `.env` in your password manager.**

If Cloudflare ever changes its IP list, update both the firewall (step 3) and `TRUSTED_PROXIES`, then run `php artisan config:cache` from `/var/www/hub/current`.

---

## 9. The deploy script

Each deploy builds a fresh folder in `releases/`, links the shared `.env` and `storage`, and switches the `current` link only when everything succeeded. The live site never runs half-built code.

Allow `emvi` to reload PHP-FPM without a password (server-wide, once; that one command only):

```bash
$ echo 'emvi ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.5-fpm' | sudo tee /etc/sudoers.d/deploy-php-reload
$ sudo chmod 440 /etc/sudoers.d/deploy-php-reload && sudo visudo -c
```

Create the script:

```bash
$ cat > ~/deploy-hub.sh <<'EOF'
#!/usr/bin/env bash
set -euo pipefail

APP=/var/www/hub
RELEASE="$APP/releases/$(date +%Y%m%d%H%M%S)"

echo "→ Cloning into $RELEASE"
git clone --depth 1 --branch master github-hub:emvidev/hub.git "$RELEASE"
cd "$RELEASE"

echo "→ Linking shared .env and storage"
rm -rf storage
ln -s "$APP/shared/storage" storage
ln -s "$APP/shared/.env" .env

echo "→ Installing dependencies and building assets"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules

echo "→ Migrating and caching"
php artisan storage:link --force
php artisan migrate --force
php artisan optimize

echo "→ Switching to the new release"
ln -sfn "$RELEASE" "$APP/current"
php artisan queue:restart
sudo /usr/bin/systemctl reload php8.5-fpm

echo "→ Removing old releases (keeping 5)"
ls -1dt "$APP"/releases/* | tail -n +6 | xargs -r rm -rf

echo "✓ Deployed $(git rev-parse --short HEAD)"
EOF
$ chmod +x ~/deploy-hub.sh
```

**Never run `php artisan db:seed` on the server.** The seeder refuses in production anyway.

---

## 10. First deploy

```bash
$ ~/deploy-hub.sh
```

It should end with `✓ Deployed <commit>`. If any step fails, the live site isn't touched; fix the error and run it again.

**Never change `APP_KEY` after launch:** it would log everyone out and break encrypted values (2FA secrets).

---

## 11. HTTPS: Cloudflare origin certificate + nginx

With Cloudflare proxied, the simplest secure setup is a **Cloudflare Origin Certificate** (valid for 15 years, trusted by Cloudflare) on the droplet, plus SSL mode **Full (strict)**.

**In Cloudflare (your domain):**

1. **DNS:** an `A` record `hub.example.com` → `DROPLET_IP`, **Proxied** (orange cloud). Add an `AAAA` record too if the droplet has IPv6.
2. **SSL/TLS → Overview:** set mode to **Full (strict)**.
3. **SSL/TLS → Edge Certificates:** turn on **Always Use HTTPS** and **Automatic HTTPS Rewrites**. Minimum TLS version: **1.2**.
4. **SSL/TLS → Origin Server → Create Certificate:** RSA, hostnames `example.com` and `*.example.com` (one certificate covers every app on a subdomain), 15 years. Copy the **certificate** and the **private key** (the key is shown only once).
5. **Security → WAF → Custom rules:** add a rule *"Skip for Resend webhook"*: when `URI Path equals /webhooks/resend`, action **Skip** (all remaining custom rules, Bot Fight Mode / Super Bot Fight Mode, and managed rules). Otherwise Cloudflare may block Resend's bounce reports. The endpoint is still protected by Svix signature verification.
6. **Caching:** leave the defaults (Cloudflare doesn't cache HTML). Don't add "Cache Everything" rules: Hub pages are per user.

**On the droplet**, save the certificate and key (once; every app's nginx site reuses them):

```bash
$ sudo mkdir -p /etc/ssl/cloudflare
$ sudo nano /etc/ssl/cloudflare/origin.pem    # paste the Origin Certificate
$ sudo nano /etc/ssl/cloudflare/origin.key    # paste the private key
$ sudo chmod 600 /etc/ssl/cloudflare/origin.key
```

nginx site:

```bash
$ sudo tee /etc/nginx/sites-available/hub >/dev/null <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name hub.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name hub.example.com;

    root /var/www/hub/current/public;
    index index.php;

    ssl_certificate     /etc/ssl/cloudflare/origin.pem;
    ssl_certificate_key /etc/ssl/cloudflare/origin.key;
    ssl_protocols TLSv1.2 TLSv1.3;

    client_max_body_size 14M;
    charset utf-8;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.*)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known).* { deny all; }

    error_page 404 /index.php;
}
EOF
$ sudo ln -sf /etc/nginx/sites-available/hub /etc/nginx/sites-enabled/hub
$ sudo rm -f /etc/nginx/sites-enabled/default
$ sudo tee /etc/nginx/sites-available/00-reject >/dev/null <<'EOF'
# Once, server-wide: requests for unknown hostnames (or the bare IP) reach no app
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    listen 443 ssl default_server;
    listen [::]:443 ssl default_server;
    ssl_certificate     /etc/ssl/cloudflare/origin.pem;
    ssl_certificate_key /etc/ssl/cloudflare/origin.key;
    return 444;
}
EOF
$ sudo ln -sf /etc/nginx/sites-available/00-reject /etc/nginx/sites-enabled/00-reject
$ sudo nginx -t && sudo systemctl reload nginx
```

`root` points at `current/public`, so `.env`, `storage` and the code are never served. Only `public/` is reachable.

Check: `https://hub.example.com` shows the Hub login page with a valid padlock, and `https://hub.example.com/up` returns 200.

---

## 12. Queue worker (Supervisor)

```bash
$ sudo tee /etc/supervisor/conf.d/hub-worker.conf >/dev/null <<'EOF'
[program:hub-worker]
command=php /var/www/hub/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=emvi
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/hub/shared/storage/logs/worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
EOF
$ sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

`hub-worker` must show `RUNNING`. The deploy script's `queue:restart` makes it pick up new code after each deploy.

---

## 13. Scheduler (cron)

```bash
$ crontab -e
```

Add this line, then save:

```cron
* * * * * cd /var/www/hub/current && php artisan schedule:run >> /dev/null 2>&1
```

Check: `$ cd /var/www/hub/current && php artisan schedule:list` shows `hub:generate-charges`, `hub:send-emails`, `hub:prune-exports` and the weekly `hub:stats`.

---

## 14. Backups

Three layers:

1. **DigitalOcean droplet backups:** in DigitalOcean → droplet → **Backups → Enable** (weekly or daily, about 20–30% of the droplet price). This restores the whole server.
2. **Nightly database and file backup, copied off the droplet** to **DigitalOcean Spaces** (S3-compatible storage). Create one Space for all apps (e.g. `emvi-backups`, **private**, same region as the droplet: `sgp1`), then **API → Spaces Keys → Generate** a key pair.
3. **`.env` in your password manager** (from steps 8 and 10).

Install rclone and connect it to Spaces:

```bash
$ sudo apt -y install rclone
$ rclone config
#   n (new remote) → name: spaces → storage: s3 → provider: DigitalOcean
#   access_key_id / secret_access_key: your Spaces key pair
#   endpoint: <region>.digitaloceanspaces.com  (e.g. sgp1.digitaloceanspaces.com)
#   accept the other defaults
$ rclone lsd spaces:    # should list emvi-backups
```

A read-only MySQL user for backups that can dump **every** app's database (so new apps need no new credentials):

```bash
$ openssl rand -base64 24          # BACKUP_DB_PASSWORD
$ sudo mysql -e "CREATE USER 'backup'@'localhost' IDENTIFIED BY 'PASTE_BACKUP_DB_PASSWORD'; GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER, PROCESS ON *.* TO 'backup'@'localhost'; FLUSH PRIVILEGES;"
$ cat > ~/.my.cnf <<'EOF'
[mysqldump]
user=backup
password=PASTE_BACKUP_DB_PASSWORD
EOF
$ chmod 600 ~/.my.cnf
```

Backup script for all apps. Each app is one line in `APPS`: its name, its database, and the folders under `storage/app` to keep. Add a line when you add an app:

```bash
$ cat > ~/backup.sh <<'EOF'
#!/usr/bin/env bash
set -euo pipefail
STAMP=$(date +%Y%m%d-%H%M)

# app-name | database | folders under /var/www/<app>/shared/storage/app
APPS=(
  "hub|hub|public/logos private/feedback"
)

for entry in "${APPS[@]}"; do
  IFS='|' read -r APP DB DIRS <<< "$entry"
  TMP=$(mktemp -d)
  mysqldump --single-transaction --quick --routines "$DB" | gzip > "$TMP/db-$STAMP.sql.gz"
  ROOT="/var/www/$APP/shared/storage/app"
  for d in $DIRS; do mkdir -p "$ROOT/$d"; done
  tar -czf "$TMP/files-$STAMP.tar.gz" -C "$ROOT" $DIRS
  rclone copy "$TMP" "spaces:emvi-backups/$APP/daily/"
  rclone delete "spaces:emvi-backups/$APP/daily/" --min-age 30d
  rm -rf "$TMP"
done
EOF
$ chmod +x ~/backup.sh && ~/backup.sh && rclone ls spaces:emvi-backups/hub/daily/
```

Run it every night at 02:30 UTC (`crontab -e`):

```cron
30 2 * * * /home/emvi/backup.sh >> /home/emvi/backup.log 2>&1
```

**Test a restore once** before launch, into a scratch database:

```bash
$ rclone copy spaces:emvi-backups/hub/daily/ /tmp/restore --include "db-*" --max-age 2d
$ sudo mysql -e "CREATE DATABASE hub_restore_test"
$ gunzip -c /tmp/restore/db-*.sql.gz | sudo mysql hub_restore_test
$ sudo mysql -e "SELECT COUNT(*) FROM hub_restore_test.users; DROP DATABASE hub_restore_test;"
$ rm -rf /tmp/restore
```

The `hub` user can't create other databases, which is why the restore test uses `sudo mysql`.

---

## 15. Monitoring

- **DigitalOcean → Monitoring → Create alert policy:** CPU > 80% for 5 min, Memory > 80% for 5 min, Disk > 80%. Send them to `you@example.com`. Install the agent if prompted: `$ curl -sSL https://repos.insights.digitalocean.com/install.sh | sudo bash`.
- **Uptime:** in DigitalOcean → Monitoring → **Uptime**, add a check on `https://hub.example.com/up` with an email alert.
- **Error tracking:** not installed yet, see "Open item" below.
- **Logs:** `/var/www/hub/shared/storage/logs/laravel-YYYY-MM-DD.log` (14 days kept), plus `worker.log`; backups log to `/home/emvi/backup.log`.

---

## 16. Everyday commands

```bash
$ ~/deploy-hub.sh                                        # deploy the latest master
$ cd /var/www/hub/current && php artisan hub:stats   # usage numbers
$ tail -f /var/www/hub/shared/storage/logs/laravel-$(date +%F).log
$ sudo supervisorctl status                          # worker running?
$ php artisan down --retry=60                        # maintenance page (from /var/www/hub/current)
$ php artisan up
```

**Rolling back a bad deploy:** point `current` at the previous release, then restart:

```bash
$ ls -1t /var/www/hub/releases | head -3
$ ln -sfn /var/www/hub/releases/<previous> /var/www/hub/current
$ cd /var/www/hub/current && php artisan queue:restart && sudo systemctl reload php8.5-fpm
```

This doesn't undo database migrations. If a deploy included a migration, check before rolling back.

---

## 17. Finish

Continue with [`launch-checklist.md`](launch-checklist.md): **section 5** (Resend: domain verification, sending-only API key, and the webhook to `https://hub.example.com/webhooks/resend` with `RESEND_WEBHOOK_SECRET`) and **section 6** (smoke test).

---

## Error tracking (Nightwatch)

`laravel/nightwatch` is installed in the app. After the first deploy, the Nightwatch **agent** must run alongside the worker:

```bash
$ sudo tee /etc/supervisor/conf.d/hub-nightwatch.conf >/dev/null <<'EOF'
[program:hub-nightwatch]
command=php /var/www/hub/current/artisan nightwatch:agent
user=emvi
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/www/hub/shared/storage/logs/nightwatch.log
stdout_logfile_maxbytes=10MB
EOF
$ sudo supervisorctl reread && sudo supervisorctl update
```

Then set `NIGHTWATCH_TOKEN` in the shared `.env`, run `php artisan config:cache` in `current`, and set up alerts in the Nightwatch dashboard.
