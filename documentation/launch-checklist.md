# Hub Launch Checklist

Ordered checklist for deploying and verifying Hub in production.

## 1. Environment & Infrastructure
- [ ] Copy `.env.production.example` to `.env` on the server and set all secrets.
- [ ] Run `php artisan key:generate --force` if `APP_KEY` is empty.
- [ ] Verify `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, and `SESSION_SECURE_COOKIE=true`.
- [ ] Confirm your reverse proxy / load balancer is the **only** public entry point to PHP (trusted proxies in `bootstrap/app.php` use `'*'` assuming traffic arrives only through your load balancer).
- [ ] Provision a managed MySQL or PostgreSQL database and configure automated daily backups.
- [ ] Run at least **one backup restore test** into a staging database to verify backups are valid.

## 2. Application Setup
- [ ] Run `composer install --no-dev --optimize-autoloader`.
- [ ] Run `npm ci && npm run build`.
- [ ] Run `php artisan migrate --force` (never run `db:seed` in production).
- [ ] Run `php artisan storage:link` so uploaded workspace logos are served cleanly (when using local `public` disk).
- [ ] If your host has more than one server or resets files on deploy (e.g. Laravel Cloud), set both `HUB_EXPORT_DISK=s3` and `HUB_LOGO_DISK=s3` to object storage.
- [ ] Run `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
- [ ] Run `php artisan queue:restart` on every deploy so queue workers pick up the new code.

## 3. Workers & Scheduler
- [ ] Start a supervised queue worker: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`.
- [ ] Configure the cron job to run the Laravel scheduler every minute:
  `* * * * * cd /path/to/hub && php artisan schedule:run >> /dev/null 2>&1`

## 4. Email & Webhooks (Postmark)
- [ ] Verify your sending domain in Postmark (SPF, DKIM, and custom Return-Path).
- [ ] Configure Postmark Bounce & Spam Complaint webhooks to `POST https://your-domain/webhooks/postmark` with HTTP Basic Auth matching `POSTMARK_WEBHOOK_USERNAME` and `POSTMARK_WEBHOOK_PASSWORD`.
- [ ] Set `SUPPORT_EMAIL` (enables "Send feedback" and free-plan upgrade contact links) and `HUB_ADMIN_EMAIL` (weekly `hub:stats` Monday 08:00 summary).

## 5. Monitoring & Legal
- [ ] Configure Nightwatch (`NIGHTWATCH_TOKEN`) and verify error alerts are delivered.
- [ ] Replace the placeholder copy in `resources/legal/terms.md` and `resources/legal/privacy.md` with your final legal text and update the `Last updated:` line.

## 6. Post-Deploy Smoke Test
- [ ] Register a new account and confirm the **Verify email** message arrives with Hub branding.
- [ ] Complete workspace onboarding.
- [ ] Add a client (using your own email address) and a monthly recurring purchase.
- [ ] Enable client reminders in **Settings → Reminders**, trigger/receive a reminder email, and reply to it to verify `Reply-To` reaches your contact email.
- [ ] Mark the payment received on the dashboard and verify the Undo toast works.
- [ ] Request a data export in **Settings → Data**, click the email download link, and verify the ZIP downloads cleanly over HTTPS.
- [ ] Delete the smoke-test account in **Settings → Data** and confirm all workspace data is removed.
