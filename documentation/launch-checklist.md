# Hub Launch Checklist

Ordered checklist for deploying and verifying Hub on a **DigitalOcean Droplet** (single server, persistent disk). Exact commands for sections 1–4: [`droplet-setup.md`](droplet-setup.md). Local disks are fine here, so keep `HUB_EXPORT_DISK=local`, `HUB_LOGO_DISK=public`, and `HUB_FEEDBACK_DISK=local`.

## 1. Provisioning & Security (DigitalOcean Droplet)
- [ ] Provision Ubuntu LTS with nginx, PHP 8.5-FPM (`intl`, `zip`, `pdo_mysql` or `pdo_pgsql`, `mbstring`, `gd` or `imagick`, `bcmath`), Composer, and Node (for the build step only). *(Optional shortcut: Laravel Forge or Ploi handles provisioning and deploys automatically.)*
- [ ] Create a non-root deploy user.
- [ ] Configure SSH keys only, with password login and root SSH login disabled.
- [ ] Enable UFW (or a DigitalOcean Cloud Firewall) allowing only ports `22`, `80`, and `443`.
- [ ] Enable `unattended-upgrades` for automatic security patches.
- [ ] Configure nginx to serve only `public/`, with `.env` and `storage/` (outside `storage/app/public`) unreachable.
- [ ] Configure HTTPS via Let's Encrypt (`certbot`) with auto-renewal and HTTP → HTTPS redirects.

## 2. Environment & Database
- [ ] Copy `.env.production.example` to `.env` on the server and set all secrets.
- [ ] Run `php artisan key:generate --force` if `APP_KEY` is empty.
- [ ] Verify `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, and `SESSION_SECURE_COOKIE=true`.
- [ ] Set `TRUSTED_PROXIES`: leave empty on a droplet where nginx faces the internet directly; if behind Cloudflare or a DigitalOcean Load Balancer, list only their IP ranges / private LB IP.
- [ ] Keep `HUB_EXPORT_DISK=local`, `HUB_LOGO_DISK=public`, and `HUB_FEEDBACK_DISK=local` (if you ever move to multi-server or ephemeral containers, switch to S3-compatible object storage).
- [ ] MySQL runs on the droplet, bound to `127.0.0.1` (see `droplet-setup.md` step 6).

## 3. Backups
- [ ] Hub backs up its database every night to `storage/app/private/backups` (Spatie). DigitalOcean droplet backups cover the server.

## 4. Deploys, Workers & Scheduler
- [ ] Run an ordered deploy script (ideally with zero-downtime `releases/` + `current` symlink via Forge/Ploi/Envoyer):
  1. `git pull` / release checkout
  2. `composer install --no-dev --optimize-autoloader`
  3. `npm ci && npm run build`
  4. `php artisan storage:link` (first deploy, when using local `public` disk)
  5. `php artisan backup:run --only-db --disable-notifications`, then `php artisan migrate --force` (never run `db:seed`, and never rebuild the database: Hub is live)
  6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
  7. `php artisan queue:restart`
  8. Reload PHP-FPM
- [ ] Configure Supervisor to run `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` as the deploy user with automatic restart.
- [ ] Set the server timezone to `UTC` (the app handles workspace timezones) and add the scheduler cron for the deploy user:
  `* * * * * cd /var/www/hub/current && php artisan schedule:run >> /dev/null 2>&1`

## 5. Email (Resend) & Monitoring
- [ ] DigitalOcean blocks outgoing SMTP ports on many droplets, so use Resend's **HTTPS API** transport (`MAIL_MAILER=resend` with `RESEND_API_KEY`), not SMTP.
- [ ] Verify your sending domain in Resend (SPF, DKIM, and optionally DMARC).
- [ ] Create a Resend API key with **sending access** only and set `RESEND_API_KEY`.
- [ ] Add a Resend webhook to `https://your-domain/webhooks/resend` for `email.bounced` and `email.complained`, and copy its signing secret (`whsec_...`) into `RESEND_WEBHOOK_SECRET`.
- [ ] Set `SUPPORT_EMAIL` (shown on `/about` and at free-plan limits) and `HUB_ADMIN_EMAIL` (inbox for new feedback, weekly Monday 08:00 `hub:stats` summary, and backup failure alerts).
- [ ] After signing up on production, promote your account to app owner from `/var/www/hub/current` (`php artisan hub:app-owner you@example.com`) and turn on two-factor authentication.
- [ ] Configure Nightwatch (`NIGHTWATCH_TOKEN`), daily log rotation (`LOG_CHANNEL=daily`, keep 14 days), and DigitalOcean monitoring alerts for CPU, memory, and disk above 80%.
- [ ] Replace the placeholder copy in `resources/legal/terms.md`, `resources/legal/privacy.md`, and `resources/content/about.md`, and update their `Last updated:` lines.
- [ ] **Google Sign-In (optional):** in Google Cloud Console, create a Web OAuth client with redirect `https://hub.emvi.dev/auth/google/callback`, configure the consent screen (app name, logo, Privacy & Terms links), and set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
- [ ] **Apple Sign-In (optional, requires paid Apple Developer account):** create an App ID + Services ID (`APPLE_CLIENT_ID`) with return URL `https://hub.emvi.dev/auth/apple/callback`, generate a Sign in with Apple `.p8` key (`APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` as PEM string with `\n`), and register `emvi.dev` + `hello@emvi.dev` under **Sign in with Apple for Email Communication** so hidden `@privaterelay.appleid.com` addresses receive Hub emails.
- [ ] Ensure your Privacy Policy notes that signing in with Google or Apple shares your name and email address with Hub.

## 6. Post-Deploy Smoke Test
- [ ] Register a new account and confirm the **Verify email** message arrives with Hub branding.
- [ ] Complete workspace onboarding.
- [ ] Add a client (using your own email address) and a monthly recurring purchase.
- [ ] Enable client reminders in **Settings → Reminders**, trigger/receive a reminder email, and reply to it to verify `Reply-To` reaches your contact email.
- [ ] Mark the payment received on the dashboard and verify the Undo toast works.
- [ ] Request a data export in **Settings → Data**, click the email download link, and verify the ZIP downloads cleanly over HTTPS.
- [ ] Delete the smoke-test account in **Settings → Data** and confirm all workspace data is removed.
