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

## 7. Next deploy: Phases 24–31 (open items, check before and after)

Production runs commit `49ddd3e` (Phase 23 and earlier). Everything below is local until the owner says "push" and "deploy".

**Before pushing or deploying**
- [ ] Local DOKU simulator test (owner): Settings → Plan → Upgrade to Pro → Pay with DOKU → pay the VA with DOKU's sandbox simulator → wait about 5 minutes → `php artisan hub:plans:reconcile`. Expect: Settings → Plan shows "Pro until …", a receipt email in the local mail catcher, and Admin → Dashboard shows IDR 99.000 under Pro income. (The reviewer already confirmed that sandbox checkout creation and the status lookup are accepted by DOKU, 2026-12-06.)
- [ ] Remove `DOKU_LIVE_CLIENT_ID` / `DOKU_LIVE_SECRET_KEY` from the **local** `.env`. Live keys belong on the server only.
- [ ] PPN on Pro: confirm with an accountant whether EMVI must charge tax. The Terms say "including any tax we're required to charge", which is fine either way.

**Server, before running the deploy**
- [ ] `~/deploy-hub.sh`: add `php artisan backup:run --only-db --disable-notifications` directly above `php artisan migrate --force`.
- [ ] Shared `.env`: add `DOKU_MODE=sandbox`, the `DOKU_SANDBOX_*` and `DOKU_LIVE_*` keys, and optionally `HUB_COST_DROPLET_IDR=297000`, `HUB_COST_RESEND_IDR=0` and the `HUB_RESEND_*` limits (the defaults match Resend Free).
- [ ] DOKU **sandbox** Back Office: set the notification URL to `https://hub.emvi.dev/webhooks/doku`.
- [ ] Short note to existing users: free client emails and Hub invoices will now carry a small "Sent with Hub" line (Terms §7, "reasonable notice").

**Deploy and right after**
- [ ] Run `~/deploy-hub.sh`. It applies the new, additive migrations (invoices, invoice settings, auto_invoice, template, plan_expires_at, plan_payments, mail_send_counts); no data is lost.
- [ ] `sudo supervisorctl restart hub:*`, then confirm `hub:worker` and `hub:nightwatch` are RUNNING.
- [ ] `php artisan hub:app-owner emvi.dev@gmail.com`, then turn on **2FA** for that account on the live site (required for Admin in production).
- [ ] Open Admin → Dashboard: the figures load, the email bars show, and "3 more Pro subscribers to cover running costs" appears.
- [ ] Live DOKU sandbox payment: upgrade once with `DOKU_MODE=sandbox`. Pro must switch on **within seconds** through the notification, without the 10-minute check. Check the receipt email.
- [ ] Hub invoices: turn them on in Settings → Invoices (consent), pick a style, preview, then "Create invoice" on a test charge and send it to yourself. Check the PDF (one page, about 30 KB, no-tax line, "Sent with Hub" on Free).

**Going live with payments**
- [ ] DOKU **production** Back Office: set the notification URL to `https://hub.emvi.dev/webhooks/doku`.
- [ ] Server `.env`: `DOKU_MODE=production`, then `php artisan config:cache` (or redeploy).
- [ ] One small real payment to confirm, then refund it outside Hub and correct the plan with `php artisan hub:plan <email> free` if needed.

**Watch after launch**
- [ ] Admin → Dashboard email bars: move to Resend Pro when they turn amber or red, or once Pro income covers running costs plus Resend (7 Pro subscribers).
- [ ] First Resend limit warning email: it goes to `HUB_ADMIN_EMAIL`.
