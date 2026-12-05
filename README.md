# Hub

**Track your subscriptions and retainers, and get paid on time.** One-off projects too, with a deposit and a balance on delivery.

Record your clients and what they bought (monthly/yearly recurring retainers and subscriptions, or one-off projects). Hub lays out every expected payment and due date, sends you a daily morning summary, optionally sends polite payment reminders to clients, and lets you mark payments received with one tap. Use your own invoices, or let Hub send simple ones for you (no tax). Need a tax invoice? Attach your official one.

## Plans

- **Free:** up to 25 clients, 25 catalogue items, 50 active purchases, and 10 Hub invoices/month (Payment first style).
- **Pro (IDR 99.000/month):** unlimited clients, catalogue items, active purchases, and Hub invoices, all three invoice styles, and no "Sent with Hub" branding. Upgrade anytime from Settings → Plan and pay online with DOKU (bank transfer/VA, QRIS, e-wallets, and cards). WhatsApp reminders, custom email domains, and team members are coming soon.

## Local Setup (Laravel Herd)

1. Clone the repository into your Herd directory (e.g. `~/Herd/hub`) and run initial setup:
   ```bash
   composer setup
   ```
2. Configure `.env` for your local database (MySQL or SQLite) and run migrations if needed:
   ```bash
   php artisan migrate
   ```
3. Link the workspace logo storage directory:
   ```bash
   php artisan storage:link
   ```
4. Serve the app via Herd (e.g. `https://hub.test` or `herd link`) and run the Vite dev server / queue worker:
   ```bash
   composer dev
   ```

## Checks & Tests

Run the full check suite (config clear, Pint style check, Larastan static analysis, and Pest tests):

```bash
composer test
```

Or run each tool individually:

```bash
php artisan test              # Pest test suite
composer types:check          # Larastan / PHPStan (0 errors)
vendor/bin/pint --dirty       # Laravel Pint code formatter
npm run build                 # Production Vite asset build
```

## Documentation

| Document | Purpose |
| --- | --- |
| [PRODUCT.md](PRODUCT.md) | Product purpose, target users, positioning, and v1 scope |
| [DESIGN.md](DESIGN.md) | Visual direction, color tokens, typography, and component system |
| [documentation/droplet-setup.md](documentation/droplet-setup.md) | Copy-paste server setup: nginx, PHP 8.5, MySQL, Cloudflare, deploy script, worker, cron, backups |
| [documentation/launch-checklist.md](documentation/launch-checklist.md) | Ordered DigitalOcean droplet production launch & smoke-test checklist |
| [documentation/v1-release.md](documentation/v1-release.md) | V1 implementation plan, phase specs, and release status |

## Deploy

Hub is configured for a single **DigitalOcean Droplet** (Ubuntu LTS, nginx, PHP 8.5-FPM, Supervisor queue worker, minute-level scheduler cron, and Resend HTTPS API mail).

Start from [.env.production.example](.env.production.example) and follow [documentation/launch-checklist.md](documentation/launch-checklist.md) step by step.
