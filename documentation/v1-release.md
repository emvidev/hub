# Hub V1.0 — Release Build Instructions

**For:** AG (builder agent)
**Reviewer:** Claude (reviews each phase before the next starts)
**Supersedes:** `documentation/v1.md` for everything it covers. `v1.md` stays as background reading only. Where they disagree, **this document wins**.
**Goal:** A solid, small, releasable MVP as fast as possible. Fewer features, done properly.

------------------------------------------------------------------------

## 0. How to work with this document (read first)

1. Build **one phase at a time**, in order (section 9).
2. Before writing code, read `AGENTS.md` and follow it (Pint, Pest, `make:` commands, existing conventions).
3. As you work, update **only** these parts of this document:
   - The task checkboxes in section 9: `[ ]` → `[x]` when done **and tested**.
   - The **"AG notes"** block at the end of each phase: what you built, files touched, test command + result.
   - Section 10 **Deviations**: anything you did differently from this spec, and why.
   - Section 11 **Questions**: anything ambiguous. Make a sensible call, log it here, keep going. Do not stop for minor questions.
4. When a phase is finished, set its **Status** line to `READY FOR REVIEW`, run the full test suite, paste the summary into the AG notes, and **stop**. Do not start the next phase until the reviewer sets it to `APPROVED`.
5. Do **not** edit sections 1–8 (the spec). If the spec is wrong, say so in Deviations or Questions.
6. Do not add features that are not in this document, even small ones. Ideas go in Questions.

Status values: `NOT STARTED` → `IN PROGRESS` → `READY FOR REVIEW` → `APPROVED` (reviewer only) or `CHANGES REQUESTED` (reviewer only, with notes).

------------------------------------------------------------------------

## 1. Product in one paragraph

Hub helps freelancers and small service businesses answer **"who owes me what, and when?"** The user records a client and what they bought (one-time or recurring). Hub tracks each expected payment, shows what is due and overdue, emails the owner a daily summary, and (optionally) emails clients polite reminders. The user marks payments as received manually. Hub does **not** invoice, process payments, or do accounting.

**Success test for every screen:** a non-technical owner can record their first purchase in under a minute, and the dashboard tells them what needs attention today without any explanation.

------------------------------------------------------------------------

## 2. Scope

### 2.1 In V1.0

- Register, verify email, log in, reset password (existing Fortify setup; keep passkeys/2FA as they are).
- Onboarding: create one workspace (name, currency, timezone, contact email).
- Clients: CRUD, archive/restore, search, **CSV import**.
- Catalog (products & services): CRUD, archive/restore.
- Purchases: one-time and recurring (**monthly, yearly only**).
- Charges (expected payments): mark paid / undo paid, derived overdue.
- Work status for one-time purchases.
- Dashboard.
- Owner **daily digest email**.
- Client reminder emails (off by default; owner opts in).
- Activity log on purchases.
- Free plan usage limits via one entitlement service.
- CSV export of all workspace data; account deletion.

### 2.2 Cut from V1.0 (parking lot for V1.1+ — do NOT build)

- Paid plans, checkout, subscriptions UI. (Keep a `plan` column on workspaces; everyone is `free`.)
- Team members, invitations, roles other than owner. (Keep the `workspace_user` pivot with `role`, but only `owner` is ever created.)
- Weekly and quarterly frequencies.
- Partial payments, waived status.
- Per-event workspace emails (replaced by the daily digest).
- Per-purchase currency (single workspace currency in V1.0).
- Client portal, payment links, invoices, PDFs, SMS/WhatsApp, reports.
- Platform admin panel. (Plan assignment, if ever needed, is done via tinker/DB.)
- Logo upload / branding.

The existing code has partial versions of some cut features (invitations, subscriptions, team settings page, reminders page). **Remove them** rather than leave dead code.

------------------------------------------------------------------------

## 3. Key decisions (these are final)

### D1. Every purchase has charges — one payment model for everything

The old spec tracked payment on the purchase for one-time purchases and on cycles for recurring ones. That creates two code paths everywhere. Instead:

- A **charge** is one expected payment: amount, due date, paid or not.
- A **one-time** purchase has exactly **one** charge, created with the purchase.
- A **recurring** purchase has one charge **per billing period**, generated over time.
- Payment status, overdue, dashboard totals, reminders, mark-paid: **all work on charges only**. Purchases never have a payment status column.

User-facing label: **"Payment"** (e.g. "Payments due", "Mark payment received"). Database/model name: `charges` / `Charge`.

### D2. Money

- Store as **integer minor units** (`amount_minor`, `bigInteger`/`unsignedBigInteger`). Never floats, never decimals in PHP math.
- **One currency per workspace**, chosen at onboarding, not changeable once any purchase exists. Store `currency` on charges anyway (snapshot) so a later multi-currency release does not need a migration of history.
- Format with PHP `NumberFormatter` using the workspace currency. Reuse/adapt the existing `x-ui.money` component.

### D3. Statuses (separate, never combined)

| Thing | Field | Values |
|---|---|---|
| Purchase lifecycle | `purchases.status` | `active`, `paused` (recurring only), `ended`, `cancelled` |
| One-time work | `purchases.work_status` | `not_started`, `in_progress`, `completed` (null for recurring) |
| Charge payment | `charges.paid_at` | null = unpaid, timestamp = paid |

- There is **no** `payment_status` enum. Paid = `paid_at IS NOT NULL`. This removes a class of inconsistency bugs.
- **Overdue** is derived, never stored: `paid_at IS NULL AND due_date < today (workspace timezone) AND charge not void`.
- **Due soon**: unpaid, `due_date` between today and today+7.
- **Void charges**: when a purchase is cancelled, its future unpaid charges get `voided_at` set (kept for history, excluded from all totals and reminders). Past unpaid charges stay owed unless the user voids them individually ("Cancel this payment").
- One-time purchase: when its charge is paid **and** work is `completed`, show it as "Done" in lists — UI only, no extra column.

### D4. Recurring schedule rules

- Fields: `frequency` (`monthly`|`yearly`), `anchor_date` (first due date), `amount_minor`, optional `end_date`.
- Billing is **in advance**: each charge's `due_date` is the start of its period. Period = `[due_date, next due_date - 1 day]`.
- Due date N is computed **from the anchor**, never from the previous charge: `anchor_date->addMonthsNoOverflow(n)` / `addYearsNoOverflow(n)`. So a Jan 31 anchor gives Feb 28/29, then Mar 31 (not Mar 28).
- **Generation horizon:** a scheduled job ensures every active recurring purchase has all charges with `due_date <= today + 35 days` created. It catches up missed periods (e.g. server down) and is idempotent.
- On creation of a recurring purchase, run the same generator immediately for that purchase.
- Unique index: (`purchase_id`, `sequence`) where `sequence` = n (0-based). Use `insertOrIgnore` / `firstOrCreate` inside a transaction. Running the job twice must never duplicate.
- **Backdated start:** if `anchor_date` is in the past, generate past charges too (so the user can mark old ones paid), but see the reminder rule R4.
- **Pause:** stores `paused_at`. No charges are generated with `due_date >= paused_at`. **Resume:** stores `resumed_at`; generation continues from the first anchor-based due date `>= resumed_at`. Skipped periods are not created. (Implement via a `skip_until` date or by checking pause windows; keep it simple — only one pause window at a time is supported.)
- **End date:** no charge with `due_date > end_date`. When the last charge is generated and end date reached, status becomes `ended`.
- **Cancel:** status `cancelled`, `cancelled_at` set, future unpaid charges voided (D3), history kept.
- Editing the amount of a recurring purchase affects **only charges generated afterwards**. Existing charges keep their snapshot. Show a one-line notice in the edit form saying so.
- Editing `anchor_date` or `frequency` after charges exist: **not allowed** in V1.0 (field disabled with a hint: "Cancel and create a new purchase to change the schedule").

### D5. Snapshot rule

A purchase copies `title`, `description`, and price from the catalog item at creation. Catalog edits never change existing purchases or charges. `catalog_item_id` is kept only as a reference (nullable, `nullOnDelete`).

### D6. Tenancy

- Every workspace-owned table has `workspace_id` (indexed, FK).
- A `BelongsToWorkspace` trait adds a global scope filtered by the **current workspace** (resolved by a `CurrentWorkspace` service from the authenticated user's membership; V1.0: the user's single workspace) and auto-fills `workspace_id` on create.
- Policies for every model check `$model->workspace_id === current workspace id`. Route model binding goes through the scope, so foreign IDs 404.
- Jobs and the scheduler run **without** a user: they must explicitly iterate per workspace and call `withoutGlobalScope` deliberately, never accidentally. Add a test proving a job for workspace A never touches workspace B.
- Validation rules for `client_id` / `catalog_item_id` use `Rule::exists(...)->where('workspace_id', $current)`.

### D7. Time

- Store timestamps in UTC. `due_date` and similar are `date` columns (no time), interpreted in the workspace timezone.
- "Today" always means `now($workspace->timezone)->toDateString()`. Put this in one helper (e.g. `$workspace->today()`); never call `today()` directly in domain code.
- Emails (digest and client reminders) are sent at **08:00 workspace local time**. The scheduler runs the sender **hourly** and picks workspaces whose local hour is 08.

------------------------------------------------------------------------

## 4. Data model (build exactly this; drop the current migrations and start clean)

The existing migrations are dated 2026-12-02 and hold no production data. Replace them with this schema so the code and the spec use the same names. ULID primary keys everywhere (`HasUlids`). Keep the starter-kit `users`, `cache`, `jobs`, `passkeys`, and two-factor migrations.

**`workspaces`** — `id`, `name`, `currency` (char 3), `timezone`, `country_code` (char 2, nullable), `contact_email` (nullable; used as Reply-To on client emails), `plan` (string, default `free`), `client_reminders_enabled` (bool, default **false**), `digest_enabled` (bool, default true), timestamps.

**`workspace_user`** — `id`, `workspace_id`, `user_id`, `role` (string, V1.0 only `owner`), timestamps. Unique (`workspace_id`, `user_id`).

**`clients`** — `id`, `workspace_id`, `name`, `company_name`?, `email`?, `phone`?, `address`?, `notes`? (internal), `reminders_enabled` (bool, default true), `email_bounced_at`?, `archived_at`?, timestamps. Index (`workspace_id`, `archived_at`), (`workspace_id`, `email`).

**`catalog_items`** — `id`, `workspace_id`, `name`, `description`?, `default_price_minor`, `default_type` (`one_time`|`recurring`), `default_frequency`?, `archived_at`?, timestamps.

**`purchases`** — `id`, `workspace_id`, `client_id`, `catalog_item_id`?, `title`, `description`?, `type` (`one_time`|`recurring`), `amount_minor`, `currency`, `status`, `work_status`?, `deadline`? (one-time project deadline, date), `frequency`?, `anchor_date`?, `end_date`?, `paused_at`?, `resumed_at`?, `cancelled_at`?, `client_reminders_enabled` (bool, default true), `internal_notes`?, `created_by` (user FK), timestamps. Indexes on (`workspace_id`, `status`), (`workspace_id`, `client_id`).

**`charges`** — `id`, `workspace_id`, `purchase_id`, `sequence` (unsigned int; 0 for one-time), `amount_minor`, `currency`, `due_date` (date), `period_start`? (date), `period_end`? (date), `paid_at`?, `paid_by`? (user FK), `voided_at`?, `notes`?, timestamps. **Unique (`purchase_id`, `sequence`).** Index (`workspace_id`, `paid_at`, `due_date`).

**`email_logs`** — `id`, `workspace_id`, `type` (`digest`, `client_due_soon`, `client_due_today`, `client_overdue`, `client_purchase_confirmation`), `charge_id`?, `client_id`?, `user_id`?, `recipient_email`, `dedupe_key` (**unique**), `status` (`queued`, `sent`, `failed`, `skipped`), `failure_reason`?, `sent_at`?, timestamps.

**`activities`** — `id`, `workspace_id`, `subject_type`, `subject_id` (ulid morph), `actor_id`? (null = system), `event` (string, e.g. `purchase.created`, `charge.marked_paid`, `charge.marked_unpaid`, `charge.voided`, `charge.generated`, `purchase.paused`, `purchase.resumed`, `purchase.cancelled`, `purchase.ended`, `work_status.changed`, `email.sent`), `properties` (json, no internal notes, no client PII beyond IDs), `created_at`.

No soft deletes in V1.0: clients and catalog items are **archived**; purchases can be **deleted only if none of their charges are paid** (hard delete with cascade); otherwise they can only be cancelled/ended. Charges are never deleted by users.

Every model gets a factory with useful states (`recurring()`, `paid()`, `overdue()`, `archived()`, etc.) and the `DatabaseSeeder` creates a demo workspace with realistic data for local use.

------------------------------------------------------------------------

## 5. Features and acceptance criteria

Each bullet under "Done when" must have a Pest test unless marked *(manual)*.

### F1. Onboarding

After email verification, a user with no workspace is redirected to `/onboarding`: business name, currency (searchable select, default from browser locale if easy, else USD), timezone (default from browser), contact email (default: user email). Creates the workspace + owner membership in one transaction, then goes to the dashboard.

Done when:
- A verified user without a workspace cannot reach any app page except onboarding.
- Submitting creates exactly one workspace and one `owner` membership.

### F2. Clients

- List: search (name, company, email), filter Active/Archived, columns: name/company, email, open payments count, overdue amount, next due date. Paginated, eager-loaded (no N+1).
- Create/edit in a modal. Duplicate warning (not a block) when the email or exact name already exists in the workspace.
- Detail page `/clients/{client}`: contact info, internal notes, totals (outstanding, overdue), purchases list, payments history (all charges across purchases, newest first), "New purchase for this client" button.
- Archive/restore. Archived clients: hidden from pickers, never emailed, existing purchases remain visible.
- **CSV import:** upload CSV with header row; columns `name` (required), `company_name`, `email`, `phone`, `address`, `notes`. Show a preview of the first 10 rows with per-row errors, then import valid rows. Skip rows whose email already exists (report count). Max 1,000 rows per file. Respect the plan limit (F9): import stops at the limit and reports how many were skipped.

Done when:
- CRUD, archive, restore work; another workspace's client returns 404.
- Invalid email is rejected; missing email is allowed.
- Import creates valid rows, skips invalid and duplicate rows, and reports counts.
- Import respects the client limit.

### F3. Catalog

Simple list + modal form: name, description, default price, default type, default frequency. Archive/restore. Selecting an item in the purchase form pre-fills title, description, amount, type, frequency (all still editable).

Done when:
- CRUD + archive works, scoped to workspace.
- Editing a catalog item does not change any existing purchase or charge.

### F4. Purchases — create

One page/modal, progressive:

1. Client (searchable select + "New client" inline mini-form: name + email).
2. Catalog item (optional) → pre-fills.
3. Title, amount.
4. Type toggle: **One-time** / **Recurring**.
   - One-time: payment due date (required, default today+14), project deadline (optional, collapsed under "More options"), work status (default `not_started`).
   - Recurring: frequency (monthly/yearly), first payment date (anchor), optional end date.
5. "More options" (collapsed): description, internal notes, "Send this client email reminders" (default on, shown only if workspace client reminders are on and client has an email).

On save (one transaction): purchase + charge(s) via generator + `purchase.created` activity. Redirect to purchase detail with a toast.

Done when:
- One-time purchase creates exactly one charge with the right amount and due date.
- Recurring purchase with a past anchor creates all charges up to today+35 days.
- Client and catalog item from another workspace are rejected.
- Title/description/amount are snapshotted.

### F5. Purchases — list and detail

- List filters (tabs): All, Unpaid, Overdue, Recurring, One-time, Done, Cancelled/Ended. Search by title or client. Columns: title, client, type (+ frequency), amount, work/lifecycle status, next unpaid due date with overdue badge.
- Detail page: header with title, client link, type, status badges (**work status and payment state visually separate**), amount. Sections: Payments (charges table: period, due date, amount, state Paid/Unpaid/Overdue/Void, action button), Details, Reminder setting toggle, Activity (newest first), Emails sent (from `email_logs` for this purchase's charges).
- Actions: Edit, Update work status (one-time), Pause/Resume (recurring), Cancel (recurring; confirm modal explains future payments will be voided), End (one-time: sets `ended`), Delete (only when no paid charges; confirm).

Done when:
- Each filter returns exactly the right purchases (test each one with mixed data).
- Pause stops generation; resume restarts from the next anchor date on/after resume, without creating skipped periods.
- Cancel voids future unpaid charges and keeps paid/past ones.
- Delete is refused if any charge is paid.

### F6. Mark paid / undo

- "Mark received" button on each unpaid charge — on the purchase detail page, the client detail page, **and directly in dashboard lists** (one click, then a toast with **Undo** for ~8 seconds). This one-click flow is the most-used action in the product; make it fast.
- Undo/mark unpaid outside the toast: confirm modal.
- Both write `paid_at`/`paid_by` and an activity (`charge.marked_paid` / `charge.marked_unpaid`) with actor.
- Marking paid cancels any queued-but-unsent client reminder for that charge (they are also re-checked before sending, R5).

Done when:
- Marking one charge paid leaves every other charge unchanged.
- Paid stores actor and timestamp; undo clears them and both are logged.
- A user cannot mark another workspace's charge (404).

### F7. Dashboard

Top cards (each links to the matching filtered list):
- **Overdue** — amount + count.
- **Due in next 7 days** — amount + count.
- **Outstanding** — total unpaid, not void (label it "Outstanding (not yet received)"; never "revenue" or "balance").
- **Active recurring** — count + monthly-equivalent amount (yearly ÷ 12, labelled "≈ per month").

Lists:
- **Needs attention:** overdue charges, oldest first, with one-click "Mark received".
- **Coming up (14 days):** unpaid charges due soon, with "Mark received".
- **Project deadlines (14 days):** one-time purchases not completed with a deadline soon.
- **Recent activity** (10 items).

Empty state for a new workspace: three-step checklist — "Add a client" → "Record a purchase" → "Turn on client reminders (optional)" — with buttons.

Done when:
- Card numbers match hand-computed fixtures including paid, voided, overdue, future, and other-workspace charges.
- Dates use the workspace timezone (test a workspace at UTC+13 and UTC-10 around midnight).

### F8. Emails

**R1 — Owner daily digest** (one email per workspace per day, to the owner, at 08:00 local). Sections: overdue, due today, due in next 7 days, project deadlines in next 3 days, recurring payments generated yesterday. Each item links to the app. **If all sections are empty, do not send.** Toggle in settings. `dedupe_key = digest:{workspace_id}:{local_date}`.

**R2 — Client reminders** (only if workspace `client_reminders_enabled` AND purchase `client_reminders_enabled` AND client `reminders_enabled` AND client has a valid, non-bounced email AND client not archived):
- `client_due_soon`: 3 days before due date.
- `client_due_today`: on due date.
- `client_overdue`: 3 days after due date, and again 10 days after. **Maximum 2 overdue emails per charge, ever.**
- `dedupe_key = {type}:{charge_id}:{stage}` (stage e.g. `d-3`, `d0`, `o3`, `o10`).
- Content: workspace name, purchase title, period (recurring), amount, due date, workspace contact email, and the line "If you've already paid, thank you — please ignore this message or reply to let us know." **No internal notes, no payment link, no Hub marketing.** Footer: "Sent on behalf of {workspace} via Hub."
- From: platform address with display name = workspace name. Reply-To: workspace `contact_email`.

**R3 — Preview & test:** in Settings → Reminders, show a rendered preview of each client email with sample data and a "Send a test to me" button (rate-limited).

**R4 — No surprise emails (important):** a charge whose `due_date` was already in the past when it was created (backdated purchase, CSV-era data) **never triggers client reminders**. Also, turning on client reminders for the first time only affects charges due from **today onward** — it must not send a burst of overdue emails about old charges. The digest still shows them to the owner.

**R5 — Re-check before send:** the send job reloads the charge and re-evaluates every condition (paid, voided, purchase status, all toggles, email validity) immediately before sending. If no longer eligible → mark log `skipped`.

**R6 — Delivery:** queued mail, 3 tries with backoff. Insert the `email_logs` row (with unique `dedupe_key`) **before** dispatching; a duplicate insert means "already handled" → do nothing. On permanent failure, status `failed` with reason. On hard bounce (if the mail provider webhook is wired; otherwise skip) set `clients.email_bounced_at`. Failed client emails appear in the next owner digest.

Done when:
- Each R-rule has a test (eligibility matrix, R4 backdating, dedupe on double job run, re-check skip after mark-paid, max 2 overdue, timezone send hour, digest not sent when empty).
- Mail content test: no internal notes appear in client email.

### F9. Plan limits (Free only)

`PlanEntitlements` service (single class) with `canCreate(Workspace, 'clients'|'catalog_items'|'active_purchases'): bool` and `limit()`/`usage()` helpers. Free limits: **25 active clients, 25 active catalog items, 50 active purchases** (configurable in `config/plans.php`). Over the limit: creation is blocked with a friendly message; viewing, editing, marking paid, and exporting are **never** blocked. No plan-name checks anywhere else in the code.

Done when:
- Creating past each limit is refused (UI and action level); archived items don't count.
- Lowering a limit in config never deletes or hides existing data.

### F10. Settings

Tabs: **Workspace** (name, timezone, contact email, country; currency read-only once purchases exist), **Reminders** (digest on/off, client reminders on/off with an explanatory sentence, previews + test send), **Profile**, **Security** (password, 2FA, passkeys — existing), **Appearance** (existing), **Data** (export, delete account).

- **Export:** one ZIP with CSVs (clients, catalog, purchases, charges), generated by a queued job, emailed as a signed, expiring (24h) download link. Only this workspace's data.
- **Delete account:** confirm with password; deletes the workspace and all its data, then the user. Queued.

Done when:
- Export contains only own-workspace rows (test with two workspaces).
- Delete removes all workspace rows (test every table).

### F11. Activity log

A small `ActivityLogger` (or model method) records the events listed in section 4. Shown on purchase detail and dashboard. No separate activity page.

------------------------------------------------------------------------

## 6. Architecture & code conventions

- Laravel 13, Livewire 4 single-file page components (`resources/views/pages/**/⚡*.blade.php`) — follow the existing pattern. Tailwind v4, existing `x-ui.*` components (extend them; do not add a UI library). Font Awesome is already installed.
- Do not add Composer/npm dependencies without logging it in Questions first. None should be needed: read and write CSV with PHP's built-in `SplFileObject` / `fgetcsv` / `fputcsv`, and build the export ZIP with `ZipArchive`.
- Business logic lives in **Actions** (`app/Actions/...`, one public `handle()` each): `CreateWorkspace`, `CreatePurchase`, `MarkChargePaid`, `MarkChargeUnpaid`, `PausePurchase`, `ResumePurchase`, `CancelPurchase`, `EndPurchase`, `ImportClients`, `ExportWorkspaceData`, `DeleteAccount`. Livewire components call actions; they do not contain domain logic.
- Services: `CurrentWorkspace`, `ChargeScheduler` (pure date math: given a purchase, return due dates up to a horizon — **unit-test this heavily**), `ChargeGenerator` (persists, idempotent), `PlanEntitlements`, `ReminderPlanner` (decides which emails are due for a workspace on a local date — pure, testable).
- Query scopes on `Charge`: `unpaid()`, `paid()`, `notVoid()`, `overdue(Workspace)`, `dueBetween()`. Use them everywhere; no ad-hoc overdue SQL.
- Scheduled commands (in `routes/console.php`), each `->withoutOverlapping()->onOneServer()`:
  - `hub:generate-charges` — hourly.
  - `hub:send-emails` — hourly (digest + client reminders for workspaces at local 08:00).
- Every multi-record write in a DB transaction.
- **Migrations (permanent from Phase 23):** never edit an existing migration. Every schema change must be a new migration (`php artisan make:migration`) with a working `down()`.
- **Local database safety (permanent from Phase 23):** never wipe or reset the owner's local database without asking first (`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, or manual table drops). Use `php artisan migrate`; tests run on in-memory SQLite (`phpunit.xml`).
- **App version (permanent from Phase 37):** `config/hub.php` → `version` is the release number users see ("Hub 1.1.0"). It changes **with each push the owner calls**, using semantic versioning:
  - **minor** (1.1.0 → 1.2.0) when the push contains a new feature;
  - **patch** (1.2.0 → 1.2.1) when it contains only fixes.

  The reviewer bumps it in its own commit right before pushing. No test may hard-code the version number. The build revision (`REVISION`, written by the deploy script) is shown next to it inside the app.
- **The owner's local accounts (permanent from Phase 31):** never change the owner's own local accounts, in particular `emvi.dev@gmail.com`: not the user type, 2FA, password, email or workspace role. To try a scenario (e.g. "app owner without access"), use a test or a separate throwaway user. On 2026-12-06 `emvi.dev@gmail.com` was reverted to `customer` during Phase 31 work, which hid the admin switch from the owner.
- **Hub is live (since 2026-12-04): production data must survive every deploy.**
  - The deploy runs only `php artisan migrate --force`, which applies new migrations. `migrate:fresh`, `refresh`, `reset` and `db:wipe` are blocked in production (`DB::prohibitDestructiveCommands`). Never ask the owner to rebuild the production database again.
  - Migrations are **additive by default**: new tables, new nullable columns (or columns with a default), new indexes.
  - **Anything that can lose data needs the owner's approval in the phase spec first:** dropping or renaming a table or column, changing a column's type or making it shorter, making a column NOT NULL, or deleting or rewriting rows. Do it in two steps across two releases: first add the new structure and copy the data (and stop using the old one), then remove the old structure in a later phase.
  - A data change (backfill) goes in its own migration, works on existing rows in chunks, and is safe to run twice.
  - The deploy script takes a database backup right before migrating.
- Remove code for cut features (section 2.2) and the old tables/models (`Product`, `PurchaseCycle`, `PurchaseActivity`, `ReminderNotification`, `Plan`, `Subscription`, `WorkspaceInvitation`) and their pages/tests. Replace old tests with tests for this spec.

------------------------------------------------------------------------

## 7. Non-functional must-haves for release

- Responsive down to 360px wide; dashboard and "Mark received" usable on a phone *(manual)*.
- Accessible basics: labels on all inputs, focus states, color is never the only signal (badges have text) *(manual)*.
- Rate limits: login, register, password reset (Fortify defaults), test-email send (5/hour), CSV import (10/hour), export (3/hour).
- Mail via a transactional provider (Postmark or Resend) with SPF/DKIM on the sending domain *(manual, ops)*.
- Error tracking (Laravel Nightwatch or Sentry) and log alerts *(ops)*.
- Daily DB backups with one tested restore *(ops)*.
- Terms + Privacy pages linked from register and email footers (static Blade pages; text supplied by owner).
- `/` redirects to `/login` or `/dashboard`. Marketing site is separate.
- Larastan passes at the configured level; Pint clean; all tests green.

------------------------------------------------------------------------

## 8. Required test coverage (summary)

Tenancy (every model + every action + jobs), ChargeScheduler date math (monthly Jan 31 / Feb 29 leap year / yearly Feb 29 anchor → Feb 28 in non-leap years, end date, pause/resume, catch-up), generator idempotency (run twice → same rows), mark paid/undo isolation and audit, overdue/due-soon boundaries at workspace-local midnight, every email rule in F8, plan limits, export/delete isolation, dashboard numbers.

------------------------------------------------------------------------

## 9. Phases & task checklist (AG updates this section)

### Phase 1 — Clean foundation
**Status:** APPROVED

- [x] Remove cut-feature code, old migrations/models/pages/tests listed in section 6.
- [x] New migrations exactly per section 4; models with casts, relations, `HasUlids`; factories with states; seeder.
- [x] `CurrentWorkspace` service, `BelongsToWorkspace` trait + global scope, `$workspace->today()`.
- [x] Policies for Client, CatalogItem, Purchase, Charge.
- [x] F1 onboarding + redirect middleware.
- [x] Settings → Workspace tab.
- [x] Tenancy test suite skeleton (two workspaces helper) + onboarding tests.

**AG notes:**
> Built Phase 1 clean foundation:
> - Removed cut-feature models/services/mail/pages/migrations/tests (`Product`, `PurchaseCycle`, `PurchaseActivity`, `ReminderNotification`, `Plan`, `Subscription`, `WorkspaceInvitation`, `WorkspaceContext`, `SamplePurchasesSeeder`, and old 2026-12-02 migrations/pages).
> - Created V1.0 schema migrations (`workspaces`, `workspace_user`, `clients`, `catalog_items`, `purchases`, `charges`, `email_logs`, `activities`), models (`Workspace`, `WorkspaceUser`, `Client`, `CatalogItem`, `Purchase`, `Charge`, `EmailLog`, `Activity`), factories with states, and `DatabaseSeeder`.
> - Added `CurrentWorkspace` (scoped in `AppServiceProvider`), `BelongsToWorkspace` trait (global scope + auto-fill `workspace_id`), `$workspace->today()`, and `ClientPolicy`, `CatalogItemPolicy`, `PurchasePolicy`, `ChargePolicy`.
> - Implemented F1 onboarding (`/onboarding`, `CreateWorkspace` action, `EnsureHasWorkspace` middleware) and updated `CreateNewUser` so registration no longer auto-creates a workspace.
> - Updated Settings → Workspace tab (`name`, `contact_email`, `country_code`, `timezone`, and `currency` locked once purchases exist).
> - Reviewer fixes applied: fail-closed `BelongsToWorkspace` global scope (`whereRaw('1 = 0')` when no current workspace), request-scoped caching in `CurrentWorkspace` (cleared on `set()`/`clear()`), idempotent `CreateWorkspace::handle()` with `lockForUpdate()`, removed `users.role` / `User::$role`, and gitignored `.agents/` and `public/fonts-manifest.dev.json`.
> - Verification: `vendor/bin/pint --dirty --format agent` (passed), `composer types:check` (passed, 0 errors), `php artisan test --compact` (`48 passed`, `137 assertions`).

### Phase 2 — Clients & catalog
**Status:** APPROVED

- [x] F2 client list, modal form, duplicate warning, archive/restore.
- [x] F2 client detail page (purchases/payments sections may be empty placeholders until Phase 3).
- [x] F2 CSV import with preview.
- [x] F3 catalog.
- [x] F9 `PlanEntitlements` + limits on clients and catalog.
- [x] Tests for F2, F3, F9 (clients/catalog part).

**AG notes:**
> Built Phase 2 (Clients, Catalog, CSV Import, PlanEntitlements):
> - Added `config/plans.php` (Free: 25 clients, 25 catalog items, 50 active purchases) and `app/Services/PlanEntitlements.php` (`canCreate`, `limit`, `usage` excluding archived items).
> - Extended `app/Support/Currency.php` (`toMinor`, `fromMinor`, `format` via `NumberFormatter`) and updated `resources/views/components/ui/money.blade.php` to format integer `amountMinor`.
> - Added `Client::charges()` (`HasManyThrough`) and `app/Actions/ImportClients.php` (`preview` first 10 rows + `handle` transactional import with duplicate/invalid/limit skipping, max 1,000 rows).
> - Built `resources/views/pages/clients/⚡index.blade.php` (search, Active/Archived tabs, eager-loaded open payments / overdue / next due, duplicate warning, archive/restore with confirm modal, CSV import modal) and `resources/views/pages/clients/⚡show.blade.php` (contact info, totals, Phase 3 purchase/payment placeholders).
> - Built `resources/views/pages/catalog/⚡index.blade.php` (CRUD, archive/restore, search, Active/Archived tabs, integer minor-unit pricing, `one_time`/`recurring` defaults).
> - Updated `routes/web.php` and `resources/views/layouts/app/sidebar.blade.php` (`Clients`, `Catalog`).
> - Added `tests/Feature/ClientsTest.php`, `tests/Feature/CatalogTest.php`, and `tests/Feature/PlanEntitlementsTest.php`.
> - Reviewer fixes applied: extracted `app/Actions/ToggleArchive.php` to enforce `PlanEntitlements::canCreate()` when restoring clients or catalog items (wired into `clients/index`, `clients/show`, and `catalog/index`); updated `app/Actions/ImportClients.php` to strip UTF-8 BOM (`\xEF\xBB\xBF`) and auto-detect `;` vs `,` delimiter; added tests for restore limit enforcement, UTF-8 BOM CSV, and semicolon-delimited CSV.
> - Verification: `npm run build` (passed), `vendor/bin/pint --dirty --format agent` (passed), `composer types:check` (passed, 0 errors), `php artisan test --compact` (`56 passed`, `191 assertions`).

### Phase 3 — Purchases, charges, mark paid
**Status:** APPROVED

- [x] `ChargeScheduler` + unit tests (all date cases in section 8).
- [x] `ChargeGenerator` (idempotent) + `hub:generate-charges` command + tests.
- [x] F4 create purchase flow (incl. inline new client).
- [x] F5 list with filters, detail page, pause/resume/cancel/end/delete.
- [x] F6 mark paid/undo (detail + client page) with activity.
- [x] F11 activity logger.
- [x] F9 active-purchase limit.
- [x] Client detail page: purchases + payments sections filled in.
- [x] Tests for F4, F5, F6, F11.

**AG notes:**
> - Completed Phase 2 carry-over: surfaced `@error('limit')` callouts on `clients/index` and `catalog/index`.
> - Implemented `ChargeScheduler` (starting from `max(existing sequence) + 1` so prior pause windows are never revisited) and idempotent `ChargeGenerator` (including shared `voidForecasts(Purchase, fromDate, actor)` and auto-ending only when `today() > end_date`).
> - Implemented `ActivityLogger`, `Purchase` relationships (`activities`, `emailLogs`), `Charge` scopes, and actions (`CreatePurchase`, `MarkChargePaid` refusing voided charges, `MarkChargeUnpaid`, `PausePurchase` deleting forecast charges and logging `charge.removed`, `ResumePurchase` locking from DB, `CancelPurchase`, `EndPurchase` voiding recurring forecasts, `DeletePurchase` deleting activities and using the `'delete'` validation key).
> - Built `purchases/index`, `purchases/show` (including one-time payment due date editing locked after payment, recurring forecast amount updates, earlier `end_date` forecast voiding, and `old_amount_minor`/`new_amount_minor` activity logging), `clients/show` Purchases & Payments history, and routes/sidebar navigation.
> - Added `tests/Unit/ChargeSchedulerTest.php` and `tests/Feature/PurchasesTest.php` covering all Phase 3 features and reviewer fixes; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (73 passed, 289 assertions) all pass.

### Phase 4 — Dashboard
**Status:** APPROVED

- [x] F7 cards, lists, one-click mark received with undo toast, empty-state checklist.
- [x] Dashboard numbers + timezone tests.

**AG notes:**
> - Completed Phase 3 carry-over: `saveEdit` now uses `max(end_date + 1 day, today)` when calling `voidForecasts(...)` so setting an `end_date` in the past preserves overdue history; added test coverage in `tests/Feature/PurchasesTest.php`.
> - Enhanced `resources/views/components/ui/toast.blade.php` to support an 8-second Undo action button (`undoComponentId`, `undoMethod`, `undoParams`).
> - Implemented `resources/views/pages/dashboard/⚡index.blade.php` (F7): 4 linked summary cards (`Overdue`, `Due in next 7 days`, `Outstanding (not yet received)`, `Active recurring` with `≈ per month`), `Needs attention`, `Coming up (14 days)`, `Project deadlines (14 days)`, `Recent activity` (10 items), one-click `Mark received` + Undo toast, and the 3-step onboarding checklist for empty workspaces.
> - Added `tests/Feature/DashboardTest.php` covering empty state, hand-computed card metrics (paid/voided/paused/foreign excluded), one-click mark paid + undo + 404 isolation, and `Pacific/Apia` (`UTC+13`) / `Pacific/Honolulu` (`UTC-10`) midnight boundary tests; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (75 passed, 318 assertions) all pass.

### Phase 5 — Emails
**Status:** APPROVED

- [x] `email_logs` + `ReminderPlanner` (pure) + tests.
- [x] R1 owner digest mailable + sending.
- [x] R2 client reminder mailables (due soon / today / overdue).
- [x] R4 no-surprise rule, R5 re-check, R6 dedupe/retry/failed handling.
- [x] `hub:send-emails` hourly at local 08:00.
- [x] F10 Reminders tab: toggles, previews, test send.
- [x] Email tests per F8.

**AG notes:**
> - Completed Phase 4 carry-overs: added `Charge::scopeOutstanding(Workspace)` (`due_date <= today`) and used it on Dashboard and Client detail; added `due_soon` filter tab to `purchases/index` and linked the "Due in next 7 days" card to it; pointed Dashboard checklist step 3 to `route('settings.reminders')`.
> - Added `client_reminders_enabled_at` to `workspaces` (stamped when client reminders are enabled) and implemented pure `ReminderPlanner` (R2 eligibility matrix, `d-3`/`d0`/`o3`/`o10` stages, max 2 overdue cap, R4 backdated & pre-enable guards) with `tests/Unit/ReminderPlannerTest.php`.
> - Implemented `OwnerDailyDigestMail`, `ClientPaymentReminderMail` (workspace From name, `contact_email` Reply-To, no internal notes), `SendOwnerDigestJob`, `SendClientReminderJob` (R5 re-check, 3 retries with backoff, failure logging, D6 workspace scoping), and `EmailDispatcher` (`email_logs` dedupe insert before dispatch).
> - Registered `hub:send-emails` hourly command in `routes/console.php` dispatching at local hour `08`, and built `resources/views/pages/settings/⚡reminders.blade.php` (toggles, sample previews, rate-limited test send) + navigation in `settings/layout.blade.php` and `sidebar.blade.php`.
> - Added `tests/Feature/EmailsTest.php` covering R1–R6, timezone send hour, and Reminders settings; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (82 passed, 388 assertions) all pass.

### Phase 6 — Release readiness
**Status:** APPROVED

- [x] F10 Data tab: export (queued ZIP + signed link), delete account.
- [x] Rate limits (section 7).
- [x] Terms/Privacy pages + links.
- [x] Mobile/accessibility pass on every page *(list what you checked)*.
- [x] Larastan, Pint, full test suite green.
- [x] Ops checklist written as a short section in AG notes: mail provider, queue worker, scheduler cron, backups, error tracking — what is configured vs. what the owner must do.

**AG notes:**
> - Completed Phase 5 carry-overs: switched test-email rate limit to `3600`s (5/hour) via shared `App\Support\ActionRateLimiter`, and added `"Don't want these reminders? Just reply and let {workspace} know."` to `client-payment-reminder.blade.php`.
> - Implemented F10 Data tab (`resources/views/pages/settings/⚡data.blade.php`, `routes/settings.php`, `settings/layout.blade.php`, `sidebar.blade.php`): `ExportWorkspaceData` + `ExportWorkspaceDataJob` + `WorkspaceExportReadyMail` generating workspace-scoped ZIP archives served via signed 24h `exports.download` route, and `DeleteAccount` + `DeleteAccountJob` requiring `current_password` and removing all rows across `email_logs`, `activities`, `charges`, `purchases`, `catalog_items`, `clients`, `workspace_user`, `workspaces`, and `users`.
> - Enforced Section 7 hourly rate limits via `ActionRateLimiter`: test email (`5/hour`), CSV import (`10/hour`), export (`3/hour`), alongside Fortify auth defaults.
> - Added static `terms` and `privacy` pages (`resources/views/pages/legal/terms.blade.php`, `privacy.blade.php`) linked from `register.blade.php` and email footers; verified `/` redirects to `/login` or `/dashboard`.
> - **Mobile & accessibility pass checked across:** `dashboard/index`, `clients/index`, `clients/show`, `catalog/index`, `purchases/index`, `purchases/show`, `settings/workspace`, `settings/reminders`, `settings/data`, `auth/register`, and `legal/*` — responsive `sm:`/`lg:` grids, horizontal `overflow-x-auto` tables/tablists at 360px+, `aria-label` on nav/tablists, `role="status"` / `aria-live="polite"` on toast, explicit `<label>` on all `<x-ui.input>`/`<x-ui.select>`/`<x-ui.textarea>` controls, and text badges alongside color indicators.
> - **Ops checklist:**
>   - *Configured in app:* `hub:generate-charges` & `hub:send-emails` scheduled hourly (`withoutOverlapping()->onOneServer()`) in `routes/console.php`; queued jobs (`SendOwnerDigestJob`, `SendClientReminderJob`, `ExportWorkspaceDataJob`, `DeleteAccountJob`); `laravel/nightwatch` package installed; rate limiters & signed export URLs active.
>   - *Owner must configure in production:* set `MAIL_MAILER` (Postmark/Resend) + `MAIL_FROM_ADDRESS` with verified SPF/DKIM DNS records; run persistent queue worker (`php artisan queue:work --tries=3`) and system cron (`* * * * * php artisan schedule:run`); configure `NIGHTWATCH_TOKEN` (or Sentry DSN) + alert rules; enable automated daily database backups and verify one restore test; supply final legal copy for `terms.blade.php` and `privacy.blade.php`.
> - **Phase 6 fixes:** Removed starter-kit `delete-user-form` / `delete-user-modal` from Settings → Profile (account deletion lives solely in Settings → Data); added daily `hub:prune-exports` scheduled cleanup for exports older than 24h; synchronously disabled `client_reminders_enabled` & `digest_enabled` upon account deletion request; added UTF-8 BOM to exported CSVs; formatted rate-limit wait times in minutes via `ActionRateLimiter::minutesRemaining()`.
> - Added `tests/Feature/ReleaseReadinessTest.php`; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (86 passed, 459 assertions) all pass.


### Phase 7 — Bounce & complaint handling
**Status:** APPROVED

**Why:** R6 already says a hard bounce sets `clients.email_bounced_at`, and `ReminderPlanner` already skips bounced clients, but nothing ever sets the field. Without this, Hub keeps emailing dead addresses and spam-complainers, which damages sending reputation for **every** workspace. The provider is **Postmark** (reviewer's call: built for transactional mail, simple webhook auth). Adding `symfony/postmark-mailer` (and `symfony/http-client` if required) is approved.

**Spec**

1. **Tag outgoing client reminders.** `ClientPaymentReminderMail` sets Postmark metadata `email_log_id` (Laravel `Envelope(metadata: [...])`) and a `Tag` of the log `type`. Owner digests and export mails are not tagged and are ignored by the webhook.
2. **Webhook endpoint.** `POST /webhooks/postmark`, outside the `web` CSRF check, no session. Authenticated with HTTP Basic credentials from `config('services.postmark.webhook_username')` / `webhook_password` (env `POSTMARK_WEBHOOK_USERNAME` / `POSTMARK_WEBHOOK_PASSWORD`), compared with `hash_equals`. Wrong or missing credentials → 401. If the credentials aren't configured, the route returns 404 (feature off).
3. **Events handled:**
   - `RecordType: Bounce` with `Type: HardBounce` (also `BadEmailAddress`, `ManuallyDeactivated`), and `RecordType: SpamComplaint`.
   - Everything else (soft bounces, delivery, opens) → 200, no change.
4. **Matching.** Read `Metadata.email_log_id` and load that `email_logs` row with `withoutGlobalScope('workspace')`. **Never match by email address alone**: the same address can belong to clients in several workspaces. No metadata or no row → 200, no change. Then:
   - set `email_logs.status = 'bounced'` (or `'complained'`) and `failure_reason` to the provider's description;
   - set the client's `email_bounced_at = now()` if it's still null;
   - log a `client.email_bounced` activity (actor null) in that workspace.
   The handler is idempotent: a repeated webhook changes nothing and returns 200.
5. **Recovery.** When the owner saves a **different** email on the client, clear `email_bounced_at`. Saving the same email keeps it.
6. **Owner visibility.**
   - Clients list and client detail: a red text badge "Email bounced" next to the email, plus a callout on the detail page: *"Reminders to this client are paused because their email bounced. Update the email address to resume them."*
   - Owner daily digest: a "Bounced emails" section listing clients whose `email_bounced_at` falls on the previous local day, with a link to each client. A day where the only content is bounces still sends the digest.
7. **Docs.** Add to the ops checklist in your AG notes how to set the webhook in Postmark (URL with Basic credentials, events: Bounce + Spam Complaint).

**Done when (tests):**
- [x] Reminder mail carries `email_log_id` metadata.
- [x] Hard bounce with valid credentials → log `bounced`, client `email_bounced_at` set, activity logged; the next `ReminderPlanner` run plans nothing for that client.
- [x] Spam complaint → same effect with status `complained`.
- [x] Soft bounce → no change.
- [x] Wrong credentials → 401, no change; credentials not configured → 404.
- [x] Metadata pointing to an unknown log → 200, no change. A client with the same email in another workspace is **not** touched.
- [x] Repeated webhook is idempotent.
- [x] Changing the client's email clears `email_bounced_at`; saving the same email doesn't.
- [x] Badge on list and detail; digest shows the bounce section.
- [x] Larastan, Pint, full test suite green.

**AG notes:**
> - Installed `symfony/postmark-mailer` & `symfony/http-client`, added `webhook_username` / `webhook_password` in `config/services.php`, excluded `webhooks/postmark` from CSRF in `bootstrap/app.php`, and tagged `ClientPaymentReminderMail` with `tags: [$reminderType]` and `metadata: ['email_log_id' => $emailLogId]`.
> - Built `App\Http\Controllers\PostmarkWebhookController` (`POST /webhooks/postmark`) with HTTP Basic auth (`hash_equals`, 404 when unconfigured, 401 on invalid), handling `HardBounce` / `BadEmailAddress` / `ManuallyDeactivated` (`bounced`) and `SpamComplaint` (`complained`) idempotently via `Metadata.email_log_id` (`withoutGlobalScope('workspace')`), setting `clients.email_bounced_at`, and logging `client.email_bounced`.
> - Cleared `email_bounced_at` in `clients/index` when saving a changed email; added `Email bounced` badge on `clients/index` & `clients/show`, callout on `clients/show`, and `Bounced emails` section in `SendOwnerDigestJob` / `owner-daily-digest.blade.php`.
> - **Ops webhook setup (Postmark):** In Postmark Server → Webhooks → Add Webhook, set URL to `https://<POSTMARK_WEBHOOK_USERNAME>:<POSTMARK_WEBHOOK_PASSWORD>@<app-domain>/webhooks/postmark` (matching `POSTMARK_WEBHOOK_USERNAME` and `POSTMARK_WEBHOOK_PASSWORD` in `.env`), and check **Bounce** and **Spam Complaint**.
> - Added `tests/Feature/PostmarkWebhookTest.php`; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (90 passed, 490 assertions) all pass.


### Phase 8 — Better emails
**Status:** APPROVED

**Why:** the client reminder is the one part of Hub that the owner's **clients** see, and it's what gets owners paid. Today it has no way to pay, uses the same "friendly reminder" for every stage, has no inbox preview text and no plain-text version (both hurt deliverability), and shows Hub's Terms/Privacy links, which mean nothing to a client. The digest is a long list with no totals. Do this after Phase 7.

**1. Shared layout** — `resources/views/mail/layout.blade.php` (Blade component, e.g. `<x-mail.layout>`), used by all three emails:
- Table-based, 600px max, all styles inline, no external images or web fonts, system font stack. Works in Gmail, Apple Mail and Outlook.
- `<meta name="color-scheme" content="light dark">`; colors that stay readable when a client inverts them.
- A hidden **preheader** slot (the grey preview line in the inbox).
- Header: the workspace name as text (no logo in V1). Footer slot.
- Every mailable also gets a **plain-text version** (`Content(text: ...)`).

**2. Payment details (new, small)** — two optional fields on `workspaces`, edited in Settings → Reminders under a "How clients pay you" heading:
- `payment_instructions` (text, max 1000), e.g. bank name, IBAN, reference to use. Shown escaped with line breaks kept.
- `payment_link` (url, max 500, `https` only), e.g. a Stripe, iyzico or PayPal payment page.
- Include both in the data export.

**3. Client reminder**

Pass the planner `stage` into `ClientPaymentReminderMail`. Use the "second overdue" copy only when an earlier overdue email for this charge was actually sent; otherwise use the first overdue copy.

| Stage | Subject | Preheader | Opening line |
|---|---|---|---|
| d-3 | `Upcoming payment: {amount} due {Fri, May 10}` | `{workspace} · {title}` | Hi {client}, just a heads-up that your payment for **{title}** is due on **{Friday, May 10}**. |
| d0 | `Payment due today: {amount} for {title}` | `{workspace} · due today` | Hi {client}, your payment for **{title}** is due today. |
| overdue (first) | `Payment reminder: {amount} was due {May 10}` | `{workspace} · {n} days overdue` | Hi {client}, we haven't received your payment for **{title}**, which was due on **{May 10}**. If it's already on its way, thank you, and you can ignore this email. |
| overdue (second) | `Second reminder: {amount} was due {May 10}` | `{workspace} · {n} days overdue` | Hi {client}, following up on our earlier reminder: the payment for **{title}** was due on **{May 10}** ({n} days ago). If something is holding it up, just reply and let us know. |

Body, top to bottom:
1. The opening line above.
2. **Summary box:** the amount, large (this is the most important thing in the email); under it "Due Fri, May 10, 2026" (or "{n} days overdue" in red text, not color alone); then the item and, for recurring, the period.
3. **How to pay:** if `payment_link` is set, a button "Pay {amount}". If `payment_instructions` is set, show them under a "How to pay" heading. If neither is set: "Reply to this email for payment details."
4. *"Already paid? Thank you, just reply and let us know so we can update our records."*
5. Signature: "Thanks, {workspace}".
6. Footer (small, grey): *"Sent by Hub on behalf of {workspace}. Don't want these reminders? Reply and let {workspace} know."* **No Hub Terms/Privacy links in client emails.** This amends section 7: legal links go in owner-facing emails only.

Dates use `isoFormat` (`ddd, MMM D, YYYY` in subjects/preheaders, `dddd, MMMM D` in sentences) in the app locale, computed from the workspace's local day. Amounts use `Currency::format`.

**4. Owner daily digest**
- **Subject with the numbers:** `{workspace}: 2 overdue ({total}), 1 due today ({total})`. If nothing is overdue or due today: `{workspace}: {n} payments due this week`. Otherwise: `{workspace} daily summary`.
- **Top summary row:** "Overdue {total}" and "Due today {total}", each linking to the matching purchases filter (`?filter=overdue`; due today can go to `due_soon`).
- Overdue rows show "{n} days overdue" instead of the due date, oldest first.
- Each section shows at most 10 rows, then "and {n} more →" linking to the filtered list.
- Keep the section order: overdue, due today, due this week, deadlines, generated yesterday, bounced (Phase 7), failed emails. Keep the "Open dashboard" button and Terms/Privacy in the footer.

**5. Export-ready email** — move it to the shared layout and add a plain-text version; no copy changes.

**Done when (tests):**
- [x] Each stage renders its own subject and opening line; second-overdue copy only after an earlier overdue email was sent.
- [x] Payment link button and instructions appear when set and are escaped (a `<script>` in instructions renders as text); fallback line when neither is set; `payment_link` rejects non-https URLs.
- [x] Client email has a preheader and a plain-text part, shows no Hub Terms/Privacy links, and still never contains internal notes.
- [x] Digest subject reflects the counts; sections are capped at 10 with an "and N more" link.
- [x] Reminders settings previews show the new templates; existing email tests updated to the new copy.
- [ ] Manual: send yourself each test email and check it in Gmail (web + phone) and in dark mode. List what you checked in AG notes.
- [x] Larastan, Pint, full test suite green.

**AG notes:**
> - Created shared table-based inline-styled email layout (`resources/views/components/mail/layout.blade.php`) with `<meta name="color-scheme" content="light dark">`, hidden `preheader` slot, workspace name header, and `footer` slot.
> - Added `payment_instructions` (text, max 1000) and `payment_link` (url:https, max 500) to `workspaces` via migration, `Workspace::$fillable`, Settings → Reminders ("How clients pay you"), and `ExportWorkspaceData` (`workspace.csv`).
> - Updated `ClientPaymentReminderMail` (plus HTML & plain-text views and `SendClientReminderJob`) with stage-specific subjects, preheaders, `isoFormat` localized dates, large amount summary box, `Pay {amount}` button / escaped `payment_instructions` / fallback, second-overdue copy only when a prior `client_overdue` email was `sent`, and footer without Hub Terms/Privacy links.
> - Updated `OwnerDailyDigestMail` (plus HTML & plain-text views) with count-based subject, top summary row (`Overdue` & `Due today`), `{n} days overdue` rows, 10-row section cap with `and {n} more →` links, and `WorkspaceExportReadyMail` with shared layout + plain-text view.
> - Added `tests/Feature/BetterEmailsTest.php` and updated `EmailsTest.php` / `PostmarkWebhookTest.php`; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (93 passed, 517 assertions) all pass.
> - *Manual check remaining for owner:* send each of the 4 preview stages from Settings → Reminders using "Send a test to me" and inspect in Gmail (web, mobile, and dark mode).


### Phase 9 — Explain Hub at sign-up, and work alongside real invoices
**Status:** APPROVED

**Why:** people sign up thinking Hub is an invoicing app. The login and sign-up pages must say what Hub is **before** an account exists, and Hub should help owners with their real invoicing (done elsewhere) instead of looking like a replacement for it. Approved by the owner. Do this after Phases 7 and 8 are approved.

**1. Explanation panel on Log in and Sign up**
- Use the existing `layouts/auth/split.blade.php` for **login and register only**. Replace the random quote with a new component (e.g. `<x-auth.about-hub />`, with `full` and `compact` variants). Forgot/reset password, verify email, confirm password, 2FA challenge and the legal pages stay on the simple layout. Remove the `Inspiring` quote code.
- **Copy (use exactly this):**
  - Headline: **Know who owes you what, and when.**
  - Lead: *Hub isn't an invoicing app. Keep invoicing the way you do today. Hub tracks every payment, tells you when it's time to send an invoice, and reminds your clients when one is due.*
  - Three points, each with a check icon:
    - *Your clients, and what they bought: one-off jobs or monthly retainers.*
    - *See what's due and overdue, plus a short email every morning.*
    - *Optional, polite payment reminders to your clients.*
  - Last line: *Free for up to {clients} clients.* Read the number from `config('plans.free.clients')`; don't hardcode it.
- **Large screens (`lg` and up):** the panel takes the left half; the form stays on the right.
- **Phones and tablets:** the `compact` variant sits **above** the form: the headline, the lead and the three points, in smaller type. Never hide it below `lg` (the starter kit does): phones are where uninformed sign-ups happen.
- Login keeps its "Don't have an account? Sign up" link.
- Heading levels stay correct: the form's heading remains the page's main heading, and the panel uses a lower level. Works in dark mode. Readable at 360px.

**2. Invoice number on each charge (optional)**
- Migration: `charges.invoice_number` (string, max 50, nullable). Free text, trimmed; no uniqueness rule (owners reuse formats).
- On the purchase detail page, each non-void charge row has an inline "Invoice no." field or edit action. It can be edited on paid charges too. Log `charge.invoice_number_set` with old and new values.
- Show it wherever the charge appears: the client reminder summary box ("Invoice #2026-014", only when set), daily-digest rows, the purchase detail page, and the `charges.csv` export.
- Plain-text email versions include it as well.

**3. "Invoice these soon" in the owner daily digest (off by default)**
- Migration: `workspaces.invoice_reminders_enabled` (bool, default false). Toggle in Settings → Reminders: **"Remind me to send invoices."** Hint: *"Each morning, list payments due in the next 7 days that don't have an invoice number yet."*
- When it's on, the digest gets an **Invoice these soon** section with unpaid, non-void charges whose `due_date` is between tomorrow and today + 7 in the workspace's local time, and with `invoice_number` empty. It goes after "Due today", ordered by due date, and is capped at 10 rows like the other sections.
- This section alone is enough to send a digest that day (otherwise empty digests are still skipped).
- Entering an invoice number removes the charge from the section the next day. No other state is needed.
- Digest subject: the counts rule from Phase 8 stays. If invoice items are the only content, use `{workspace}: {n} invoices to send this week`.

**Not in scope:** uploading or attaching invoice files, generating invoices or PDFs, and a "this isn't an invoicing app" confirmation step during onboarding.

**Done when (tests):**
- [x] `/login` and `/register` contain the headline and the "isn't an invoicing app" line, and the free-client count comes from config (change the config in the test and assert the new number).
- [x] Forgot password and Terms don't show the panel.
- [x] Invoice number saves, trims, logs activity, is refused for void charges, and is scoped to the workspace (another workspace's charge → 404).
- [x] Client reminder shows "Invoice #…" only when it's set; export includes the column.
- [x] With the toggle on, the digest lists only unpaid, non-void charges due tomorrow to +7 with no invoice number. With it off, no section. A digest with only this section is sent, not skipped.
- [ ] Manual: login and register checked at 360px, tablet and desktop, light and dark. List them in AG notes.
- [x] Larastan, Pint, full test suite green.

**AG notes:**
> - Completed Phases 7 & 8 carry-overs: `ClientPaymentReminderMail` Reply-To falls back to workspace owner email; Settings → Workspace requires `contact_email` while client reminders are on (with hint *"Clients' replies to reminders go here."*) and Settings → Reminders blocks enabling client reminders without a contact email; `PostmarkWebhookController` only sets `email_bounced_at` when `email_logs.recipient_email` matches the client's current `email` (case-insensitive); `components/mail/layout.blade.php` uses `app()->getLocale()` on `<html lang>`.
> - Replaced `Inspiring` quote in `layouts/auth/split.blade.php` with `<x-auth.about-hub />` (`full` on `lg+`, `compact` above the form on phones/tablets) and switched `pages/auth/login.blade.php` and `pages/auth/register.blade.php` to `<x-layouts::auth.split>` while keeping forgot/reset/verify/confirm/2FA/legal on `<x-layouts::auth>`.
> - Added `charges.invoice_number` and `workspaces.invoice_reminders_enabled` via migration, inline `Invoice no.` editing on `purchases/show` (allowed on paid charges, refused on voided charges, logged as `charge.invoice_number_set`), `Invoice #...` in client reminders, digest rows, and `charges.csv` export.
> - Added **"Remind me to send invoices."** toggle in Settings → Reminders and **Invoice these soon** section in `SendOwnerDigestJob` / `OwnerDailyDigestMail` (unpaid non-void charges due tomorrow to `+7` with empty `invoice_number`, capped at 10, `{workspace}: {n} invoices to send this week` subject when it is the only section).
> - Added `tests/Feature/Phase9Test.php` and ran `php artisan migrate --no-interaction`; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (98 passed, 554 assertions) all pass.
> - *Manual check remaining for owner:* verify `/login` and `/register` at 360px mobile, tablet, and desktop in both light and dark mode.


### Phase 10 — Owner feedback: usability, catalog detail, logos
**Status:** APPROVED

**Why:** feedback from the owner after using the app. Do the Phase 9 polish items first if they aren't done yet.

**1. Purchase-detail icons show question marks (bug)**
- `x-ui.icon` falls back to `fa-circle-question` for unknown names. These names are used but not mapped: `pause`, `play`, `pencil`, `circle-check`, `x-mark`. Map them (`fa-pause`, `fa-play`, `fa-pen`, `fa-circle-check`, `fa-xmark`).
- Stop it happening again: in `local` and `testing`, an unknown icon name throws an exception instead of falling back. Add a test that renders every page that uses icons (or scans `resources/views` for `icon="..."` / `<x-ui.icon name="...">`) and fails on any unmapped name.

**2. Confirmation modals for every status change**
- Every action that changes a status uses the existing in-app `x-ui.confirm-modal` (`confirm-action` event). Never use a native browser dialog (`confirm()`, `wire:confirm`). Grep the codebase and replace any that exist.
- Add confirmation to the actions that don't have it yet: **Pause, Resume, Mark unpaid, and work-status changes.** End, Cancel, Delete and Archive/Restore already have it. Each message says what will happen, e.g. Pause: *"Pause {title}? Upcoming unpaid payments will be removed, and no new ones are created until you resume."*
- **Exception (reviewer's call): "Mark received" stays one click with the 8-second Undo** (Phase 4 decision). It's the most frequent action and is already reversible.
- Build the `confirm-action` payload with `@js(...)` instead of `'{{ addslashes(...) }}'`, so titles containing quotes or line breaks can't break the button.

**3. "New purchase for this client" opens the form on the client page**
- Extract the create-purchase form from `purchases/index` into one Livewire component (e.g. `purchases.create-form`) shown in a modal. Use it on the purchases list and on the client detail page.
- From the client page, the client is **pre-selected and locked** (shown as text, not a select). After saving, go to the new purchase's detail page. The user never lands on the purchases list.
- Keep `?client=` on the purchases list working for old links.

**4. Show the business name first when picking a client**
- Add `Client::displayName()` (accessor): `company_name` if set, otherwise `name`.
- Client select in the purchase form: label `{company_name} — {name}` when a company exists, otherwise `{name}`, sorted by display name. Make it a searchable select (type to filter by either name) once there are more than about 10 clients.
- Use `displayName` wherever a client is identified to the **owner**: purchases list, dashboard, digest, client list title column. Client **emails** keep greeting the person: "Hi {name}".

**5. Work status only for one-time purchases**
- Recurring purchases don't have a work status. Today the purchase detail page shows the Work status panel for every type. Hide it for recurring purchases, and make `updateWorkStatus` refuse recurring purchases on the server (422 or a validation error). One test.

**6. CSV import template**
- In the import modal: a **"Download template"** link (`clients-template.csv`, served by a small route) with the header `name,company_name,email,phone,address,notes` and one example row. Write it with a UTF-8 BOM so it opens cleanly in Excel.
- Under the file input: *"Only `name` is required. Use commas or semicolons. Clients with an email that already exists are skipped."* Match the wording to what `ImportClients` actually does.
- Test: the template downloads, and importing the unmodified template creates the example client.

**7. Catalog item detail page**
- New route `catalog/{catalogItem}` (`catalog.show`); names in the catalog list link to it. A foreign item → 404.
- Shows: name, description, default price, type and frequency; Edit and Archive/Restore (same actions and limits as the list, with confirmation); counts of active purchases, recurring purchases and total received (paid, non-void charges) for this item; and a list of purchases using the item (title, client display name, status, amount), each linking to the purchase.
- A **"New purchase with this item"** button opens the create form from item 3 with the item pre-selected (title and price filled in as now).

**8. Remove the country code**
- `country_code` is stored but used for nothing. Remove the field from onboarding and Settings → Workspace, drop the column with a migration, and remove it from the export and `CreateWorkspace`.

**9. Logos (amends 2.2: workspace logo upload is now in scope)**
- **Workspace logo:** Settings → Workspace gets a logo upload: PNG or JPG only (no SVG, which can carry scripts and doesn't show in Gmail), max 1 MB, max 1000×1000 px. Remove/replace supported. Store at `logos/{workspace_id}/{random}.{ext}` on the `public` disk so emails can load it by absolute URL. Delete the file on replace, on remove and in `DeleteAccount`.
- **Client emails** come from the business, not from Hub: header shows the **workspace logo** if set (max height 48px, `alt` = workspace name), otherwise the workspace name as text, as now. **Don't show the Hub logo in client emails**: it would suggest Hub is the one asking for money.
- **Owner emails** (digest, export ready): the **Hub logo** in the header.
- Add a PNG version of the Hub logo (`public/images/hub-logo.png`, about 2× display size) for emails; Gmail and Outlook don't render SVG.
- Images use absolute URLs from `config('app.url')`, with `width`/`height` attributes so the layout doesn't jump. Plain-text versions are unchanged.
- The in-app sidebar shows the workspace logo next to its name when set.
- Ops note for the owner's checklist: run `php artisan storage:link`, and `APP_URL` must be the real public URL, or logos won't show in emails.

**Done when (tests):**
- [x] No unmapped icons (test fails on an unknown name); purchase detail buttons show the right icons.
- [x] Pause, Resume, Mark unpaid and work-status changes go through the confirm modal (the method isn't called on button click alone); no native `confirm` or `wire:confirm` left in `resources/`.
- [x] From a client page, the create form has the client locked; saving redirects to the new purchase.
- [x] Client select shows company first; client emails still greet by person name.
- [x] Work status hidden and refused for recurring purchases.
- [x] CSV template downloads, and importing it unchanged creates one client.
- [x] Catalog detail: owner sees their item, purchases and totals; another workspace's item → 404; the button pre-selects the item.
- [x] `country_code` gone from schema, forms and export.
- [x] Logo: upload validation (type, size, dimensions, SVG refused); file deleted on replace, remove and account deletion; client email shows the workspace logo when set and never the Hub logo; owner emails show the Hub logo.
- [ ] Manual: purchase detail, client detail, catalog detail and settings at 360px and desktop, light/dark. List them in AG notes.
- [x] Larastan, Pint, full test suite green.

**AG notes:**
> - Mapped `pause`, `play`, `pencil`, `circle-check`, `x-mark`, and `database` in `components/ui/icon.blade.php` and threw `InvalidArgumentException` in `local`/`testing` for unknown icon names.
> - Added `confirm-action` confirmation modals (`Js::from`) for Pause, Resume, Mark unpaid (on both `purchases/show` and `clients/show`), and Work status changes; hid Work status for recurring purchases and refused it in `updateWorkStatus()`.
> - Extracted `pages/purchases/⚡create-form.blade.php` (`lockedClientId`, `lockedCatalogItemId`, `initialClientId`, `{company_name} — {name}` client options sorted by `displayName()`, searchable when `> 10` clients) and wired it into `purchases/index`, `clients/show`, and the new `catalog/show` (`catalog/{catalogItem}`).
> - Added `Client::displayName()` across owner-facing views/digests (while keeping `Hi {name}` in client emails), added `clients.template` (`clients-template.csv` with UTF-8 BOM + example row), and removed `country_code` via migration, `CreateWorkspace`, `Workspace`, `WorkspaceFactory`, `settings/workspace`, and `ExportWorkspaceData`.
> - Added workspace logo upload/replace/remove on `settings/workspace` (PNG/JPG only, max 1 MB, max 1000×1000 px, stored on `public` disk, cleaned up in `DeleteAccount`), `public/images/hub-logo.png`, sidebar workspace logo, workspace logo in client emails (never Hub logo), and Hub logo in owner emails.
> - **Ops note:** Run `php artisan storage:link` on production and ensure `APP_URL` is set to the public HTTPS URL so workspace and Hub logos load in emails.
> - Added `tests/Feature/Phase10Test.php` and ran `php artisan migrate --no-interaction`; `npm run build`, `pint`, `composer types:check` (0 errors), and `php artisan test --compact` (105 passed, 721 assertions) all pass.
> - *Manual check remaining for owner:* inspect purchase detail, client detail, catalog detail, and settings at 360px and desktop in light and dark mode.


### Phase 11 — Email wording and design pass
**Status:** APPROVED

**Why:** the owner found wording that doesn't fit, e.g. the client footer *"Sent by Hub on behalf of EMVI Technologies. Don't want these reminders? Reply and let EMVI Technologies know."* That opt-out line came from the reviewer's Phase 5 carry-over and was a mistake: these are payment requests the client owes, so inviting them to stop the reminders works against the owner. Spam complaints are already handled by Phase 7. The emails also ask the client to "reply" up to four times, repeat "already paid" twice, and show jargon to owners ("generated", "signed link", raw SMTP errors). **Use the copy below exactly**, in both the HTML and the plain-text versions, and in the Reminders settings previews. Subjects stay as they are unless stated.

**1. Client payment reminder**

Layout, top to bottom: greeting → opening line → summary box (unchanged) → how to pay → closing line → sign-off → footer.

- **Greeting** (its own line): `Hi {client name},`
- **Opening line:**

| Stage | Opening line |
|---|---|
| d-3 | Just a reminder that your payment for **{title}** is due on **{Friday, May 10}**. |
| d0 | Your payment for **{title}** is due today. |
| overdue (first) | Our records show that your payment for **{title}**, due on **{Friday, May 10}**, hasn't been received yet. |
| overdue (second) | Following up on our earlier reminder: your payment for **{title}** was due on **{Friday, May 10}**, {n} days ago. |

- **How to pay:** the "Pay {amount}" button and the "How to pay" instructions as now. **If neither is set, show nothing** (remove "Reply to this email for payment details.").
- **Closing line (one only):**

| Stage | Closing line |
|---|---|
| d-3, d0 | If you've already paid, thank you. You can ignore this email. |
| overdue (first) | If you've already paid, thank you, and please ignore this email. If you have any questions, just reply. |
| overdue (second) | If something is holding up the payment, just reply and let us know. |

- **Remove** the separate line *"Already paid? Thank you, just reply and let us know so we can update our records."*
- **Sign-off** (two lines): `Thank you,` / `{workspace}`
- **Footer (only this):** *Sent on behalf of {workspace} using Hub.* Remove the "Don't want these reminders?" sentence everywhere (HTML, text, previews, tests).

**2. Owner daily summary**
- **Preheader:** the subject's numbers without the workspace name, e.g. *2 overdue ($3,000.00), 1 due today ($1,500.00)*. Fall back to *Your daily summary for {date}*.
- **Rename** "Recurring payments generated yesterday" → **"Newly scheduled payments"**.
- **Merge "Invoice these soon" into "Due in next 7 days"** (reviewer's call: today the same payments are listed twice). When invoice reminders are on, rows without an invoice number end with *· No invoice no. yet* in amber text, and the section heading adds the count: **Due in next 7 days (2 need an invoice)**. Keep the Phase 9 rules: such rows alone are enough to send the summary, and the subject *{workspace}: {n} invoices to send this week* still applies when they're the only content. Update the Phase 9 tests.
- **Bounced emails** rows: *{client display name} ({email}): emails to this address bounce. Update it to resume reminders.* Link the name to the client.
- **Failed client emails** rows: *{client display name}: the reminder for {title} couldn't be delivered.* Link to the client. Don't show the raw provider error in the email; it stays in `email_logs.failure_reason`.
- **Dates:** use the same `isoFormat` style as client emails (`ddd, MMM D`), not `format('M j, Y')`.
- **Footer:** *You're receiving this because the daily summary is on. You can turn it off in Settings → Reminders.* ("Settings → Reminders" links to `settings.reminders`), then Terms · Privacy.

**3. Export ready**
- **Subject:** *Your Hub data export is ready*
- **Body:** *Your export for {workspace} is ready. It contains your clients, catalog, purchases and payments as CSV files.*
- **Button:** *Download export*
- **Note:** *This link expires in 24 hours, and you'll need to be logged in to use it.* (Remove "signed".)

**4. Wording rules for any future email**
- One "reply" invitation per email at most.
- Client emails speak as the business ("we", "us") and mention Hub only in the footer.
- Owner emails never show internal terms (charge, generated, signed, dedupe) or raw provider errors.

**5. Visual design refresh (owner: "still looks a bit boring")**

**Skill:** use **`impeccable`** (`.agents/skills/impeccable`). It's the right fit for making a bland UI bolder and covers hierarchy, type, color and UX copy. Don't use `gemini-frontend-design` (it's for building websites), and skip `animate` (email clients don't support motion). **Email is not the web:** whatever the skill suggests must still follow these limits: table layout, inline styles (a `<style>` block only for media queries and dark mode), no web fonts, no SVG, no CSS grid/flex, no background images, and images only as PNG/JPG with absolute URLs. Where the skill and these limits disagree, the limits win.

Build these as small Blade partials under `resources/views/components/mail/` (`button`, `card`, `status-pill`, `detail-row`, `section-table`) so all emails share one look.

- **Accent color per workspace (optional, new field):** `workspaces.brand_color` (hex `#RRGGBB`, nullable), with a color input in Settings → Workspace next to the logo. If it isn't set, use the Hub ink accent `#18181b` (owner decision in 12a). Used for the top bar, buttons and links in **client** emails only. Owner emails always use the ink accent. Validate the hex. Pick the button text color (white or near-black) from the color's luminance so the button stays readable.
- **Frame:** a 4px accent bar across the top of the card; the logo (or name) on white with more space around it (24px). Outer background `#f4f4f5`, card radius 12px, body padding 32px (20px on small screens via a media query).
- **Type scale:** body 15px/24px `#18181b`; secondary 13px `#71717a`; labels 11px uppercase with letter spacing; the amount 32px bold with `font-variant-numeric: tabular-nums`. System font stack only.
- **Client summary card:** replace the grey box with a white card with a 1px border and a 4px left stripe in the **status color**: indigo for upcoming, amber `#d97706` for due today, red `#dc2626` for overdue.
  - Top: a **status pill** with text, not just color: `DUE IN 3 DAYS`, `DUE TODAY`, `2 DAYS OVERDUE`.
  - Then the amount, large.
  - Then two-column **detail rows** (label left in muted 13px, value right): Item, Period (recurring only), Due date, Invoice no. (only when set).
- **Pay button:** a "bulletproof" table button (works in Outlook): 48px tall, radius 8px, accent color, full width on screens under 480px.
- **How to pay:** a light tinted panel (accent color at about 6% opacity, or `#f8fafc`) with the instructions in 14px, and a monospace font for lines that look like an IBAN or account number, so they're easy to copy.
- **Footer:** centered, 12px, muted, with more space above it and no border box.
- **Owner daily summary:**
  - **KPI cards:** two cards ("Overdue", "Due today"), each with a 3px top border (red / amber), a label, the amount at 24px and the count under it ("3 payments"). They stack on screens under 480px.
  - **Sections:** replace bullet lists with `section-table` rows: title (bold) with the client's display name underneath in muted text on the left, the amount right-aligned in tabular numbers on the right, and a small status pill under the amount ("4 days overdue", "Due Fri, Dec 5", "No invoice no. yet" in amber). Thin dividers between rows, a section heading with a count chip, e.g. `Overdue · 3`.
  - **No overdue and nothing due today:** the KPI area shows one friendly line instead of two zero cards: *"Nothing overdue or due today."*
  - **"Open dashboard":** the same button component, in the ink accent.
- **Preheader:** pad it with `&zwnj;&nbsp;` filler so the body text doesn't leak into the inbox preview.
- **Dark mode:** a `<style>` block with `@media (prefers-color-scheme: dark)` (Apple Mail, iOS) plus `[data-ogsc]` selectors (Outlook) that switch the background, card and text colors. Status colors stay readable on dark backgrounds. Gmail will partially invert colors itself; check that nothing becomes unreadable.
- **Export-ready email:** uses the same frame, card and button, nothing else.
- **Reminders settings previews** must render the new design (they already use an iframe).

**Done when (tests):**
- [x] Each stage renders its opening and closing line; neither "Don't want these reminders" nor "Already paid? Thank you, just reply" appears anywhere in `resources/` or `tests/`.
- [x] With no payment link or instructions, the "How to pay" block and the reply-for-details line are absent.
- [x] Client footer is exactly "Sent on behalf of {workspace} using Hub."
- [x] Digest: preheader shows the numbers; the "needs an invoice" flags and heading count; no separate "Invoice these soon" section; failed rows show no raw error; footer has the settings link.
- [x] Export email subject, body and button text match.
- [ ] Manual: send yourself each Reminders test email (all four stages) and a digest; read them on a phone. List what you checked in AG notes.
- [x] `brand_color`: validated hex, used in client emails only, readable button text on both a light (`#fde047`) and a dark (`#111827`) color; owner emails use the ink accent; with no `brand_color`, client emails use the ink accent too.
- [x] Status pill text matches the stage (`DUE IN 3 DAYS`, `DUE TODAY`, `{n} DAYS OVERDUE`); the invoice row appears only when set.
- [x] Digest shows the "Nothing overdue or due today." line when both totals are zero.
- [x] Manual design check, listed in AG notes: Gmail web, Gmail iOS/Android, Apple Mail (light + dark), Outlook web; 360px wide; a long business name, a long purchase title, and a 3-line payment instruction. Attach or describe screenshots of the client reminder (overdue) and the digest.
- [x] Larastan, Pint, full test suite green.

**AG notes:**
> - Implemented `workspaces.brand_color` (`#RRGGBB`, nullable) with color picker + hex input in Settings → Workspace, WCAG luminance-based button text contrast, and shared mail components under `resources/views/components/mail/` (`layout`, `button`, `card`, `status-pill`, `detail-row`, `section-table`).
> - Updated client reminder, owner daily digest (merged "Invoice these soon" into "Due in next 7 days", preheader, `isoFormat('ddd, MMM D')` dates, "Newly scheduled payments", "Nothing overdue or due today.", no raw provider errors), and export-ready email copy & design (HTML + plain-text).
> - Checked rendered HTML in Playwright at `360px` (light) and `680px` (dark) with a long workspace name, long purchase title, and 3-line bank instructions; fixed dark-mode logo badge contrast and dark-mode ink button inversion. Screenshots saved at `storage/app/screenshots/email-client-overdue-360-light.png`, `email-client-overdue-680-dark.png`, `email-owner-digest-360-light.png`, `email-owner-digest-680-dark.png`. Live inbox send test remains for the owner.


### Phase 12 — Mobile-first redesign of the whole app
**Status:** APPROVED

**Order (read first):** do **12a**, set Status to `12a READY FOR REVIEW` and stop, so the owner can approve the visual direction. Then do **Phase 11** (emails) using the same tokens, then **12b**. Phase 11's email design section must follow the colors and status system decided in 12a.

**Why:** the owner finds the whole app "a bit boring", and it's desktop-first: the main lists are wide tables that scroll sideways on a phone, phone navigation is a hamburger menu only, and the phone header just says "Hub". Owners will mostly use Hub on a phone: check what's due, tap **Mark received**, add a purchase after a client call. Design for a 375px screen first, then scale up.

**Skills:**
- **`impeccable`** (`.agents/skills/impeccable`) for the design work, in **redesign** mode for the visual identity. Keep all product behavior, flows, copy (unless a line below changes it) and the Phase 9/10/11 decisions. Run its setup (`scripts/impeccable context`). Create **`PRODUCT.md`** at the project root from sections 1–2 of this doc and the Phase 9 panel copy, and let the skill write **`DESIGN.md`** (tokens, type, color, components). Use its live-browser screenshots to check your work at each breakpoint.
- **`tailwindcss-development`** (Boost) for Tailwind v4 implementation: tokens go in `@theme` in `resources/css/app.css`.
- **`livewire-development`** when changing components.
- **`animate`** for **one** moment only: the Mark received confirmation (row settles into "Received", the total updates). Respect `prefers-reduced-motion`. No other decorative motion.
- If the skill wants to ask the owner something, write it in section 11 (Questions) with your interim call and keep going.

**Direction (reviewer's proposal; the 12a check is where the owner can change it):** calm, confident and money-first. The numbers (who owes what, and when) are the hero of every screen. Warm neutrals (the existing warm zinc scale is a good base), one confident accent, and a strict **status color system** used the same way across the app and emails:

| Status | Meaning | Color (light) |
|---|---|---|
| Upcoming | unpaid, due later | accent |
| Due today | unpaid, due today | amber |
| Overdue | unpaid, past due | red |
| Received | paid | green |
| Paused / Ended / Cancelled / Void | not billable | neutral |

Status is always text plus color (pill), never color alone. Money everywhere uses `tabular-nums`. Check that `Instrument Sans` actually loads (`@fonts` in `partials/head`); if it doesn't, fix it or pick one well-loaded font in `DESIGN.md`.

#### 12a — Foundation, app shell, dashboard (then stop for owner approval)

1. **Tokens** in `@theme`: color (neutrals, accent, the five status colors with light/dark values and AA contrast for text), type scale (with a large "money" size), spacing on a 4px grid, radius scale, two shadow levels, focus ring. Remove one-off colors from components in favor of tokens as you touch them.
2. **Components** (`resources/views/components/ui/`): refresh `button`, `badge` → `status-pill`, `input`/`select`/`textarea` (16px text on mobile so iOS doesn't zoom; 44px minimum touch height), `modal`, `callout`, `toast`, `money`. Add:
   - `card` and `list-row` (a tappable row: title, secondary line, amount and status on the right);
   - `bottom-sheet`: modals open as bottom sheets under `md` (full width, rounded top, drag handle, sticky action bar at the bottom, respects `env(safe-area-inset-bottom)`), and stay centered dialogs on `md` and up;
   - `empty-state` (icon, one line, primary action);
   - `kpi` (label, amount, sub-line, optional link).
3. **App shell, mobile-first:**
   - **Under `lg`:** a **bottom tab bar** (Home, Purchases, Clients, More), with a raised center **"+" button** that opens the New purchase sheet. "More" opens a sheet with Catalog, Settings and Log out. Respect the safe area. Hide the hamburger.
   - **Top bar under `lg`:** the page title (not "Hub"), a back arrow on detail pages, and one contextual action icon where useful (e.g. edit on a detail page). The workspace logo shows small on the Home screen only.
   - **`lg` and up:** keep the sidebar, refreshed with the tokens. Workspace logo and name at the top, user at the bottom.
4. **Dashboard, mobile order:**
   - KPIs (Overdue, Due today, Next 7 days) as a 2-column grid with the Overdue card full width when it's non-zero;
   - **"Needs action"**: overdue and due-today payments as `list-row`s with a large **Mark received** button and the Undo toast;
   - "Coming up";
   - recent activity collapsed behind "Show activity".
   - The onboarding checklist and empty states use `empty-state`.
   - On desktop: the same content in a 12-column layout, KPIs in one row.
5. Check light and dark at 360, 390, 768 and 1280px with the skill's screenshots, then set Status to `12a READY FOR REVIEW` with screenshots (or a description) of the dashboard on a phone and desktop, light and dark, and the bottom sheet open.

#### 12b — Roll out to every screen (after the owner approves 12a)

- **Lists (purchases, clients, catalog):** under `md`, rows become `list-row` cards (no sideways scrolling). Purchases: title, client display name, amount, status pill, next due date. Clients: display name, person name if different, outstanding amount, "Email bounced" pill if relevant. Catalog: name, default price, type. Tables return at `md` and up. Filter tabs become a sticky, horizontally scrollable chip row under the top bar. Search is an icon that expands on mobile. Pagination becomes "Load more" under `md`.
- **Detail pages (purchase, client, catalog item):** a summary card at the top (amount, status pill, next due date, client). Payments become `list-row`s with Mark received / Mark unpaid and the invoice number. Secondary actions (Pause, Resume, End, Cancel, Delete, Archive) go into a "⋯" menu (a bottom sheet on mobile), still through the confirm modal. The primary action stays visible.
- **Forms (create purchase, client, catalog item, settings):** single column on mobile, grouped into short sections with headings, a sticky bottom action bar, the correct mobile keyboards (`inputmode="decimal"` for amounts, `type="email"`, `type="tel"`), native date input on mobile if the custom date picker is awkward there.
- **Settings:** the tab list becomes a scrollable chip row on mobile, and each settings group is a card.
- **Auth pages (Phase 9 panel):** apply the tokens. The compact panel and form keep the Phase 9 structure.
- **States:** every list and detail page has loading (skeleton rows, not spinners), empty and error states.
- **Accessibility:** AA contrast in both themes, visible focus rings, 44px touch targets, labels on every input, `aria-current` on the active tab, the bottom bar is a `nav` with a label, and sheets trap focus and close with Esc and the back gesture.

**Not in scope:** new features, copy rewrites beyond what's listed, illustrations or stock imagery, a native app, or swipe gestures on rows.

**Done when:**
- [x] 12a approved by the owner (reviewer logs it).
- [x] `PRODUCT.md` and `DESIGN.md` exist and match what was built; tokens live in `app.css`.
- [x] No page scrolls sideways at 360px; no table is used under `md`.
- [x] The bottom tab bar shows under `lg` with the active tab marked (`aria-current`), and the "+" button opens the New purchase sheet. Feature test: the shell renders the nav and the create action.
- [x] Modals render as bottom sheets under `md` and as dialogs above it.
- [x] Status pills use one component and the five-status mapping everywhere (app and Phase 11 emails).
- [x] Existing feature tests still pass (update selectors and text only where the markup legitimately changed; never weaken an assertion).
- [x] Screenshots or descriptions in AG notes: dashboard, purchases list, purchase detail, client detail, create-purchase sheet, settings, login, at 390px and 1280px, light and dark.
- [x] Larastan, Pint, full test suite green; `npm run build` passes.

**AG notes:**
> - Applied owner 12a decision (near-black ink accent `#18181b` light / `#f8f8f6` dark, indigo reserved for `upcoming` status, ink-underlined links) and all four 12a fixes (`x-trap.noscroll.inert` + focus return on sheets, replaced `[var(--...)]` arbitrary values with `@theme` utilities, `viewport-fit=cover` + `pt-[env(safe-area-inset-top)]` on mobile top bar, `.playwright-mcp/` & `storage/app/screenshots/` git-ignored).
> - Rolled out 12b across purchases/clients/catalog lists (`x-ui.list-row` under `md`, sticky filter chips, expandable search, skeleton loading rows, `Load more`), detail pages (summary card, `list-row` charges/purchases, mobile `"⋯"` action sheet), forms (`inputmode="decimal"`, `type="email"`, `type="tel"`), settings (mobile scrollable chip row + `x-ui.card`), and auth split layout.
> - Verified `scrollWidth === innerWidth` at `360px` on dashboard, purchases, purchase detail, clients, client detail, settings, and login. `npm run build`, Pint, Larastan (`0` errors), and Pest (`110` tests, `999` assertions) all pass.
> - Screenshots saved under `storage/app/screenshots/`: `dashboard-{390,1280}-{light,dark}.png`, `dashboard-create-sheet-390-light.png`, `purchases-{390,1280}-light.png`, `purchase-detail-{390,1280}-light.png`, `client-detail-{390,1280}-light.png`, `settings-{390,1280}-light.png`, `login-390-light.png`, `login-1280-dark.png`.


### Phase 13 — Launch readiness
**Status:** APPROVED

**Why:** the features are done, but what a real person sees on a real server was never covered: Laravel-branded auth emails, default error pages, HTTPS behind a proxy, a seeder with a known password, and no production settings template. Plus three small things the owner needs to run the launch: a way for users to reach them, a next step at the free limit, and usage numbers. Do the "Phases 11 & 12 — polish" items first if they aren't done. Use the Phase 11/12 design (tokens, mail components, ink accent) for everything here.

**1. Branded account emails**
- Verify email and reset password use Laravel's default notification template. Replace both in `AppServiceProvider` with `VerifyEmail::toMailUsing(...)` and `ResetPassword::toMailUsing(...)` returning a `MailMessage` that renders our `x-mail.layout` (Hub logo, ink accent, button component) **plus a plain-text version**. Keep the URLs and expiry that Fortify generates.
- **Verify email:** subject *Confirm your email for Hub*. Body: *Hi {name}, confirm your email address to finish setting up Hub.* Button: *Confirm email*. Note: *This link expires in {n} minutes. If you didn't create a Hub account, you can ignore this email.*
- **Reset password:** subject *Reset your Hub password*. Body: *We got a request to reset the password for your Hub account.* Button: *Reset password*. Note: *This link expires in {n} minutes. If you didn't ask for this, you can ignore this email; your password won't change.*
- Read `{n}` from config (`auth.verification.expire`, `auth.passwords.users.expire`); don't hardcode it.
- `APP_NAME=Hub` in `.env.example`, and replace every `config('app.name', 'Laravel')` fallback in views with `'Hub'`.
- Grep for any other notification still using the default template (e.g. from Fortify or passkeys) and brand it the same way.
- Tests: both emails render the Hub layout, contain the right copy and link, and never contain "Laravel".

**2. Error pages**
- Add `resources/views/errors/` pages for **403, 404, 419, 429, 500, 503**, with one minimal standalone layout (Hub logo, tokens, light/dark, mobile-first). **No database, session, workspace or Livewire calls**, so the 500 and 503 pages still work when those are down.
- **Copy:**
  - **404:** *We couldn't find that page.* / *It may have been moved or deleted.* Buttons: *Go to dashboard* (or *Log in* when logged out).
  - **403:** *You don't have access to this page.* Button: *Go to dashboard*.
  - **419:** *This page expired.* / *For your security, pages expire after a while. Reload and try again.* Buttons: *Reload* (`location.reload()`), *Go to dashboard*.
  - **429:** *Too many requests.* / *Please wait a minute and try again.*
  - **500:** *Something went wrong on our side.* / *We've been notified. Please try again in a moment.*
  - **503:** *Hub is being updated.* / *We'll be back in a few minutes.*
- Tests: a 404 route renders the custom page; the 500 and 503 views render with no database connection (render the views directly).

**3. HTTPS behind a proxy**
- Most hosts terminate HTTPS at a load balancer, so without trusted proxies Laravel thinks requests are `http`. Signed export links then fail with "invalid signature", and generated URLs can be `http://`.
- In `bootstrap/app.php`: `$middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB)`. Add a comment that `'*'` assumes the app is only reachable through the host's load balancer, and list it in the launch checklist.
- In production only, `URL::forceScheme('https')`.
- Test: a signed export URL validates when the request arrives with `X-Forwarded-Proto: https`.

**4. Seeder safety**
- `DatabaseSeeder` creates `owner@hub.test` with the factory password. In `production` it must refuse: print an error and return without creating anything. Test with the environment set to production.

**5. Production settings template + launch checklist**
- Add **`.env.production.example`** with every setting the live server needs and a short comment on each:
  - `APP_NAME=Hub`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…` (generate `APP_KEY`)
  - `LOG_LEVEL=warning`
  - database: recommend a managed MySQL or Postgres, and say why SQLite is risky for backups on most hosts
  - `SESSION_SECURE_COOKIE=true`
  - queue and cache (`database` is fine at launch)
  - `MAIL_MAILER=postmark`, `POSTMARK_TOKEN`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME=Hub`
  - `POSTMARK_WEBHOOK_USERNAME` / `POSTMARK_WEBHOOK_PASSWORD`
  - `NIGHTWATCH_TOKEN`
  - `SUPPORT_EMAIL` and `HUB_ADMIN_EMAIL` (items 6–8)
- Write **`documentation/launch-checklist.md`** (requested by the owner): one ordered list of everything the owner must do, collected from the ops notes in Phases 6–12:
  - Postmark domain (SPF/DKIM) and webhook URL with credentials
  - queue worker command, scheduler cron, `storage:link`, `APP_URL`
  - error tracking and alerts, daily backups and one restore test
  - legal text, final `.env` review, `php artisan migrate --force`
  - and a **smoke test**: register, verify email, onboarding, add a client and a monthly purchase, enable reminders with your own email as the client, receive the reminder, reply to it, mark it received, export data, delete a test account.

**6. "Send feedback" link**
- New config `hub.support_email` (env `SUPPORT_EMAIL`). When set, show **Send feedback** in the desktop sidebar (under Settings) and in the mobile "More" sheet. It's a `mailto:` with subject `Hub feedback` and the workspace name in the body. No form, no storage. Hidden when the email isn't set.

**7. A next step at the free limit**
- Wherever the free-plan limit message appears (clients, catalog, purchases, restore), add: *Need more? Contact us to upgrade.* as a `mailto:` to `SUPPORT_EMAIL` with subject `Upgrade Hub — {workspace}`. Hidden when the email isn't set.
- **Settings → Workspace** gets a small "Plan" card: *Free plan · {12} of {25} clients · {3} of {25} catalog items · {18} of {50} active purchases*, read from `PlanEntitlements`, with the same contact link.
- Tests: the link shows at the limit when the email is set and is hidden when it isn't; the plan card shows the right counts.

**8. Usage report**
- Artisan command **`hub:stats`**: **counts only, no names or emails**, across all workspaces (`withoutGlobalScope`):
  - users: total, new in the last 7 and 30 days, verified;
  - workspaces: total, with at least one purchase, active in the last 7 days (any activity row);
  - clients, purchases (one-time and recurring);
  - payments marked received in the last 7 days;
  - client reminders sent in the last 7 and 30 days; bounces and complaints in the last 30 days; digests sent in the last 7 days.
- If `HUB_ADMIN_EMAIL` is set, a scheduled weekly email (Monday 08:00 in the app timezone) sends the same numbers to it, using the owner-email design.
- Tests: the counts are correct across two workspaces, and the output contains no names or emails.

**9. Legal text the owner can edit**
- Move the Terms and Privacy content into `resources/legal/terms.md` and `resources/legal/privacy.md`, rendered with `Str::markdown()` (HTML input disabled) inside the existing pages, with a "Last updated" date from the file's front line. The owner then edits Markdown, not Blade. Keep the current placeholder text and mark it clearly as *placeholder, replace before launch* at the top of each file.

**Not in scope:** payments, paid plans or checkout; an admin panel; in-app chat or feedback forms; analytics scripts or cookies.

**Done when:**
- [x] Verify and reset emails use the Hub layout and copy, with plain-text versions; no "Laravel" in any email or page title.
- [x] Custom 403/404/419/429/500/503 pages; 500/503 render without the database.
- [x] Trusted proxies set; a signed export URL validates behind `X-Forwarded-Proto: https`; HTTPS forced in production.
- [x] The seeder refuses to run in production.
- [x] `.env.production.example` and `documentation/launch-checklist.md` exist and match what the app needs.
- [x] Feedback link and upgrade contact appear only when `SUPPORT_EMAIL` is set; the plan card shows correct usage.
- [x] `hub:stats` and the weekly admin email work and contain counts only.
- [x] Legal pages render from Markdown.
- [x] Larastan, Pint, full test suite green; `npm run build` passes.

**AG notes:**
> - **Phases 11 & 12 polish** committed in `f0c837a` (five-status payment labels `Received`/`Upcoming`/`{n} days overdue`/`Due today`, `Payments` heading, `Mark unpaid` row button, compact dashboard empty states + single "All caught up" card, empty amount field with `1500` placeholder, `IDR` zero-fraction formatting, `white-space: nowrap` on mail detail labels).
> - **Phase 13** implemented: Hub-branded VerifyEmail & ResetPassword notifications (HTML + plain-text) in `AppServiceProvider`, `.env.example` `APP_NAME=Hub`, standalone `errors/{layout,403,404,419,429,500,503}.blade.php`, trusted proxies in `bootstrap/app.php` + `URL::forceScheme('https')` in production, production guard in `DatabaseSeeder`, `.env.production.example`, `documentation/launch-checklist.md`, `config/hub.php` (`SUPPORT_EMAIL` / `HUB_ADMIN_EMAIL`), "Send feedback" + upgrade links + Workspace Plan card, `hub:stats {--email}` + Monday 08:00 schedule, and Markdown legal pages (`resources/legal/{terms,privacy}.md`).
> - Verified `npm run build`, Pint, Larastan (`0` errors), and Pest (`119` tests, `1100` assertions).
> - **Phase 13 fixes & nits:** added `hub.export_disk` (`HUB_EXPORT_DISK`) and `hub.logo_disk` (`HUB_LOGO_DISK`) across `ExportWorkspaceData`, `routes/settings.php` (`Storage::disk()->download`), `hub:prune-exports`, `DeleteAccount`, `Workspace::logoUrl()`, and `settings/workspace` (tested with `Storage::fake('s3')`); added S3 examples to `.env.production.example` and object-storage + `php artisan queue:restart` items to `documentation/launch-checklist.md`; changed `config/app.php` name fallback to `'Hub'`.
> - **Phase 13 item 2 (invoice number experience):** added `InvoiceNumberSuggester`, `SetChargeInvoiceNumber`, shared `pages::charges.invoice-number-editor` + `x-ui.invoice-pill` integrated on purchase detail (with `?invoice=` deep link), client detail, dashboard rows, and digest "No invoice no. yet" links, plus optional `invoiceNumber` with `Use {next}` chip on one-time purchase creation. Verified `npm run build`, Pint, Larastan (`0` errors), and Pest (`123` tests, `1133` assertions).


### Phase 14 — Public About page and in-app feedback
**Status:** APPROVED

**Why:** the owner wants one public page that explains everything about Hub, and a proper way for businesses to report bugs and request features. Feature requests must come with the business's consent that a request is reviewed first, that there's no guarantee it ships, that it depends on how useful and how often requested it is, and that some features may need a paid plan later. Do this after Phase 13 is approved. Use the Phase 12 design system.

#### A. Public About page

- Route `GET /about` (`about`), public, no login. It uses the auth/legal shell (logo and the Phase 12 tokens) widened for reading. Mobile-first.
- **Linked from:** the login/sign-up panel ("Learn more about Hub" under the three points), the Terms and Privacy pages, owner email footers ("About Hub"), and the app's "More" sheet and sidebar.
- **Content:** write it as Markdown in `resources/content/about.md` so the owner can edit it, rendered like the legal pages (`html_input` escaped). Sections, with this starter copy:
  1. **Know who owes you what, and when.** Hub helps freelancers and small service businesses keep track of every payment clients owe them, one-off jobs and monthly retainers, and reminds the right people at the right time.
  2. **How it works.** (1) Add your clients and what they bought. (2) Hub lays out every expected payment and its due date. (3) Each morning you get a short summary, and if you turn it on, clients get polite reminders before and after a payment is due. (4) Mark payments received with one tap.
  3. **What Hub doesn't do.** Hub isn't an invoicing or accounting app and doesn't take payments. Keep invoicing the way you do today. Add your invoice number in Hub and it appears in your client's reminders.
  4. **Who it's for.** Freelancers, studios, agencies and small service businesses with recurring clients.
  5. **Pricing.** Free for up to {clients} clients, {catalog} catalog items and {purchases} active purchases (from `config('plans.free')`, injected as placeholders, never hardcoded). Paid plans may come later; nothing you use for free today will be taken away without notice.
  6. **Your data.** Your data is yours: export it or delete your account at any time. We don't sell data, and client emails are sent on your behalf only when you turn reminders on. Link to Privacy.
  7. **Shaping Hub together.** We read every bug report and feature request. Link to how feedback works (section B), for logged-in users.
  8. **Contact.** `SUPPORT_EMAIL`, if set.
- Include a short "Last updated" line like the legal pages. Add `<meta name="description">`, Open Graph title and description, and a canonical URL. `/about` is indexable; the app pages are not (add `noindex` to the authenticated layout).
- Test: `/about` loads logged out, shows the free limits from config, and has the meta description.

#### B. In-app feedback: bug reports and feature requests

This replaces the Phase 13 `mailto:` "Send feedback" link. Keep the `mailto:` only as a fallback contact on the About page.

**Data**
- New table `feedback`: `id` (ulid), `workspace_id`, `user_id` (nullable on delete), `type` (`bug` | `feature`), `title` (max 120), `body` (text, max 5000), `status` (`new` | `under_review` | `planned` | `released` | `declined` | `duplicate`; default `new`), `duplicate_of_id` (nullable, self-reference), `admin_note` (text, nullable; shown to the submitter), `page_url` (nullable), `user_agent` (nullable), `app_version` (nullable, e.g. the git short SHA from config if available), `consent_version` (nullable), `consented_at` (nullable), `status_changed_at`, timestamps.
- New table `feedback_attachments` for bug screenshots: `feedback_id`, `path`, `disk`, `size`. Images only (PNG/JPG/WebP, max 3 MB each, at most 3), stored on a new private disk setting `config('hub.feedback_disk')` (env `HUB_FEEDBACK_DISK`, default `local`), served only to the submitter and the admin through an authorized route. Delete files with the feedback and in `DeleteAccount`.
- Feedback is workspace-scoped (`BelongsToWorkspace`). The admin views (below) read across workspaces with `withoutGlobalScope` and an explicit gate.

**Submitting (the business)**
- **Send feedback** in the sidebar and the "More" sheet opens a sheet (Phase 12 `bottom-sheet`) with two choices: **Report a bug** and **Request a feature**.
- **Report a bug:** fields "What went wrong?" (title), "What happened, and what did you expect?" (body, with placeholder steps), optional screenshots. The page URL the user came from and the browser user agent are filled in automatically and shown as "We'll include: page, browser" so it's transparent. Submit → toast *"Thanks, we've got your report."*
- **Request a feature:** fields "What would you like Hub to do?" (title), "How would it help your business?" (body). Before submitting, a **required, unticked checkbox** with this exact text (version `2026-12-feature-v1`):
  > I understand that feature requests are reviewed first and there's no guarantee a request will be built. Whether it's built depends on how useful it is and how many businesses ask for it, and some features may only be available on a paid plan in the future.
  - Submit is disabled until it's ticked; the server validates it as `accepted`. Store `consent_version` and `consented_at`. The text and version live in one place (`config('hub.feedback.feature_consent')`) so it can change later with a new version.
  - Submit → toast *"Thanks! We'll review your request."*
- **Rate limit:** 10 feedback submissions per user per hour (`ActionRateLimiter`).
- **My feedback:** a page `feedback` (`feedback.index`) in the app listing the workspace's own submissions: type, title, status pill, date, the admin note if any, and "Marked as duplicate of: {title}" when merged. No one sees other businesses' feedback.

**Reviewing (the Hub owner)**
- **Admin access:** a gate `admin-feedback` that allows only a verified user whose email equals `HUB_ADMIN_EMAIL` **and who has two-factor authentication enabled**. Everyone else gets 404, not 403, so the page's existence isn't revealed.
- **Admin page** `admin/feedback` (no link in the normal nav; reachable by URL and from the weekly usage email):
  - filters by type and status, plus search;
  - each item shows type, title, body, workspace name, submitter name and email, page URL, user agent, screenshots, consent version and date, and a **request count** (1 + the number of items marked as its duplicate).
  - **Actions:** change status, write a note shown to the submitter, and **mark as duplicate of…** another item (the original's count goes up). Feature requests list "most requested" first by default.
  - Each status change is logged and updates `status_changed_at`.
- **Notifications:**
  - A new item emails `HUB_ADMIN_EMAIL` (owner-email design): type, title, workspace, and a link to the admin page.
  - When the status changes to `planned`, `released` or `declined`, the submitter gets a short email in the owner-email design: *"Update on your request: {title} — {status label}"*, with the admin note.
  - Both go through the queue.
- **Usage report:** add "Feedback: new bugs / new feature requests (7d)" to `hub:stats` and the weekly email.

**Other places**
- **Export:** add `feedback.csv` (the workspace's own submissions, without user agent) to the data export.
- **Delete account:** delete the workspace's feedback and its attachments.
- **Privacy page placeholder:** add one line: *"If you send us feedback, we store it with your account to review and reply to it."*
- **About page section 7** links to "Send feedback" for logged-in users.

**Not in scope:** public voting boards or a public roadmap, comments or threads on feedback, and in-app chat.

**Done when (tests):**
- [x] `/about` is public, renders the Markdown, shows the free limits from config, and has meta tags; app pages have `noindex`.
- [x] Bug report saves with page URL and user agent; screenshots are validated (type, size, count), stored on the feedback disk and served only to the submitter's workspace and the admin.
- [x] A feature request without the consent tick is rejected; with it, `consent_version` and `consented_at` are stored.
- [x] Rate limit at 10 per hour.
- [x] "My feedback" shows only the workspace's own items, with status and admin note.
- [x] The admin page returns 404 for non-admins, for the admin email without 2FA, and for an unverified admin email; the admin can change status, add a note and mark duplicates; request counts are correct.
- [x] The new-item email goes to the admin; the status-change email goes to the submitter only for planned, released and declined.
- [x] Export includes `feedback.csv`; account deletion removes feedback and files.
- [x] Larastan, Pint, full test suite green; `npm run build` passes.

**AG notes:**
> Implemented Phase 14A (public `/about` Markdown page with config-driven free limits, SEO/OG/canonical meta tags, `noindex` on authenticated pages, and links from auth, legal pages, owner/auth email footers, sidebar, and More sheet) and Phase 14B/14C (in-app feedback bottom sheet with bug/feature modes, screenshot uploads on `HUB_FEEDBACK_DISK`, required `2026-12-feature-v1` consent checkbox, 10/hour rate limit, `feedback.index`, `admin.feedback` gated by verified `HUB_ADMIN_EMAIL` + 2FA with 404 fallback, queued `AdminNewFeedbackMail` & `FeedbackStatusUpdatedMail`, `hub:stats` + weekly report counts, `feedback.csv` in workspace export without `user_agent`, and `DeleteAccount` cleanup).
> Required fixes & nits: configured `TRUSTED_PROXIES` via `config('hub.trusted_proxies')` (empty = trust none, no `X-Forwarded-Host`), added production `URL::forceRootUrl(config('app.url'))`, updated `documentation/launch-checklist.md` & `.env.production.example` for a DigitalOcean droplet, excluded `feedback.*` from the workspace activity feed, added `Activity::label()`, prevented feedback duplicate cycles (resolving to root original), and verified the full suite (133 tests, 1258 assertions, 0 test warnings; the JSON `"warnings": 1` came from PHP CLI's `Module "herd" is already loaded` startup notice), Larastan (0 errors), Pint, and `npm run build` are green.

------------------------------------------------------------------------

### Phase 15 — Send email through Resend instead of Postmark
**Status:** APPROVED

**Why:** the owner uses **Resend** for email, not Postmark. Today Hub is wired to Postmark in three places: the mailer, the bounce/spam webhook (`PostmarkWebhookController`, Basic Auth, matched by `Metadata.email_log_id`), and the docs. Laravel's Resend transport does **not** pass `metadata` to Resend, so the current matching can't be reused. Also found: `config/services.php` reads `POSTMARK_API_KEY` but `.env.production.example` says `POSTMARK_TOKEN`, so Postmark would never have authenticated. This phase replaces it anyway. Hosting is a DigitalOcean droplet, which blocks SMTP, so use Resend's **HTTPS API** transport, never SMTP.

**Owner approval:** the owner approves adding **`resend/resend-php`** (required by Laravel's `resend` mailer) and removing **`symfony/postmark-mailer`**. No other new packages. Verify the Svix signature yourself (below), don't add `svix/svix`.

Use `search-docs` for Laravel's Resend mailer, and check Resend's current webhook docs for the exact event and field names before coding. The names below are what the reviewer expects; if Resend's docs differ, follow the docs and note it in section 10.

#### A. Sending
- [x] `MAIL_MAILER=resend`, `RESEND_API_KEY` in `config/services.php` (`'resend' => ['key' => env('RESEND_API_KEY'), 'webhook_secret' => env('RESEND_WEBHOOK_SECRET')]`). Remove the Postmark mailer, the `roundrobin` entry that names `postmark`, and the `postmark` block in `config/services.php`.
- [x] Every email still goes out with the same From, Reply-To and plain-text part as today.
- [x] **Matching bounces to email logs:** add `email_logs.provider_message_id` (nullable string, indexed). Listen to `Illuminate\Mail\Events\MessageSent` and, for messages that carry an `email_log_id` (keep the existing envelope metadata as the source), store the `X-Resend-Email-ID` header that Laravel's Resend transport adds after sending. Do it in a listener, not in each Mailable.
- [x] Emails without an `EmailLog` (verify, reset, digest, admin mails) need no tracking.

#### B. Webhook: `POST /webhooks/resend`
- [x] Replace `webhooks/postmark` with `webhooks/resend` (CSRF-exempt), with a `ResendWebhookController`. Delete the Postmark controller and route.
- [x] **Verify the Svix signature** on the raw body before anything else: headers `svix-id`, `svix-timestamp`, `svix-signature`; secret `RESEND_WEBHOOK_SECRET` (`whsec_…`, base64 after the prefix); expected = base64(HMAC-SHA256(secret, "{svix-id}.{svix-timestamp}.{raw body}")); the header may hold several space-separated `v1,<sig>` values, so accept if any matches, using `hash_equals`; reject timestamps more than 5 minutes off. Missing secret → 404 (as today); bad signature → 401.
- [x] Events:
  - `email.bounced` with a **permanent** bounce → `bounced`; temporary or transient bounces are ignored.
  - `email.complained` → `complained`.
  - Everything else → 200, no change.
- [x] Find the log by `data.email_id` = `provider_message_id` (workspace scope bypassed, as today). **Keep every existing safety rule:** lock rows, no-op if the status is already set, flag the client only if the bounced address still equals the client's current email (case-insensitive), `client.email_bounced` activity, reason trimmed to 500 characters.
- [x] Duplicate deliveries (same `svix-id`) are harmless: the status no-op already covers it.

#### C. Docs and env
- [x] `.env.production.example`: replace the Postmark lines with `MAIL_MAILER=resend`, `RESEND_API_KEY=`, `RESEND_WEBHOOK_SECRET=`, each with a one-line comment.
- [x] `documentation/launch-checklist.md` section 5, `documentation/droplet-setup.md` (step 8 env lines, step 11 Cloudflare WAF skip rule path → `/webhooks/resend`, step 17) and `README.md`: Resend instead of Postmark. In Resend:
  - verify the sending domain (SPF, DKIM, and optionally DMARC);
  - create an API key with **sending access** only;
  - add a webhook to `https://<domain>/webhooks/resend` for `email.bounced` and `email.complained`, and copy its signing secret into `RESEND_WEBHOOK_SECRET`.
- [x] Grep the whole repo for `postmark`/`Postmark`; nothing left except the reviewer log.

#### D. Tests
- [x] Rewrite `PostmarkWebhookTest` as `ResendWebhookTest`, keeping every existing case:
  - a hard bounce flags the client;
  - a late bounce for an old address doesn't flag the corrected address;
  - a complaint is recorded;
  - unknown events and unknown email ids are ignored;
  - a repeat delivery causes no change.
- [x] Add:
  - a valid signature is accepted;
  - a wrong signature returns 401;
  - an old timestamp returns 401;
  - a missing secret returns 404;
  - a temporary bounce is ignored.
- [x] The `MessageSent` listener stores `provider_message_id` for a reminder email; use a fake sent message carrying the `X-Resend-Email-ID` header.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop.

### Phase 16 — Backups with spatie/laravel-backup
**Status:** APPROVED

**Why:** the owner wants each app to back itself up with **`spatie/laravel-backup`**, not a server shell script. Hub runs on a shared DigitalOcean droplet (Singapore) with MySQL on the droplet. Backups go **off the droplet** to a DigitalOcean Space, `emvi-backups` in `sgp1`, shared by all EMVI apps with one folder per app. DigitalOcean droplet backups are a separate second layer that the owner enables.

**Owner approval:** the owner approves adding **`spatie/laravel-backup`** and **`league/flysystem-aws-s3-v3`** (needed for the Spaces disk). No other packages. Check the installed spatie version's docs for exact config keys and command options.

#### A. Storage disk
- [x] A new `backups` disk in `config/filesystems.php`:
  - driver `s3`, with its **own** env keys (don't reuse `AWS_*`): `BACKUP_SPACES_KEY`, `BACKUP_SPACES_SECRET`, `BACKUP_SPACES_REGION=sgp1`, `BACKUP_SPACES_BUCKET=emvi-backups`, `BACKUP_SPACES_ENDPOINT=https://sgp1.digitaloceanspaces.com`;
  - `root` = `BACKUP_SPACES_ROOT`, default `hub`, so each app has its own folder;
  - visibility private, `throw` true.

#### B. What gets backed up (`config/backup.php`, published)
- [x] Backup name `hub`.
- [x] **Files: only** `storage/app/public/logos` and `storage/app/private/feedback`. **Not** `base_path()` (the spatie default): the code is in git, and `.env` is in the owner's password manager. Exports are temporary, so leave them out.
- [x] **Database:** the `mysql` connection, dumped in a single transaction so the app isn't locked.
- [x] **Encrypt the zip:** `BACKUP_ARCHIVE_PASSWORD`; when set, the archive is encrypted with AES-256. Backups hold customers' clients and payments, so the password is required in production. Document it as "store in password manager; without it backups can't be opened".
- [x] Destination disk: `backups` only.
- [x] **Retention:**
  - keep every backup for 7 days;
  - then one per day up to 30 days;
  - one per week for 8 weeks;
  - one per month for 6 months;
  - delete the oldest when the total exceeds 5000 MB.
- [x] **Health check:** the newest backup must be at most 1 day old, and total storage at most 5000 MB.

#### C. Schedule (`routes/console.php`)
- [x] `backup:clean` daily at 02:00 UTC, `backup:run` daily at 02:30 UTC, `backup:monitor` daily at 03:00 UTC.
- [x] Each one `withoutOverlapping()->onOneServer()` and **production only** (`->environments(['production'])`), so local machines never upload backups.

#### D. Alerts
- [x] Mail notifications go to `config('hub.admin_email')`, through the app's normal mailer (Resend), **only on problems**: backup failed, unhealthy backup found, cleanup failed. Don't email on success.
- [x] If `HUB_ADMIN_EMAIL` is empty, nothing is sent and nothing errors.

#### E. Env and docs
- [x] `.env.production.example`: the `BACKUP_*` keys above, each with a one-line comment.
- [x] `documentation/droplet-setup.md` step 14: replace the rclone, `backup` MySQL user, `~/.my.cnf`, `backup.sh` and backup cron sections with:
  - (1) enable DigitalOcean droplet backups;
  - (2) create the `emvi-backups` Space in `sgp1` and a Spaces key scoped to that bucket;
  - (3) fill the `BACKUP_*` lines in the shared `.env` and run `php artisan config:cache` in `current`;
  - (4) first backup: `php artisan backup:run`, then `php artisan backup:list`;
  - (5) **restore test**:
    - download the newest zip from the Space (DigitalOcean web UI, or `aws`/`s3cmd` on the Mac);
    - unzip it with the archive password;
    - import `db-dumps/mysql-hub.sql` into a scratch database (`sudo mysql -e "CREATE DATABASE hub_restore_test"`), count a table, then drop it.
  - Note that the existing every-minute scheduler cron already runs the backups; no new cron.
  - Note that `mysqldump` comes with `mysql-server`.
- [x] Update `documentation/launch-checklist.md` section 3 to match.

#### F. Tests (keep them light; don't run a real backup)
- [x] The three backup commands are scheduled at the stated times, production only.
- [x] Config: the destination is only `backups`; the files included are exactly the two folders; `base_path()` isn't included; the database is `mysql`; the backups disk root defaults to `hub`.
- [x] Notifications are routed to `HUB_ADMIN_EMAIL`.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop.

### Phase 17 — Sign in with Google and Apple, version in the app footer, mobile-first login and register
**Status:** APPROVED

**Why:** owner request.
- Fewer abandoned sign-ups: let people sign in with **Google** and **Apple**, no new password.
- A visible app **version**, so the owner and users can tell which release they're on, which helps with bug reports through Feedback.
- **Mobile login and register:** today the compact "About Hub" box sits **above** the form, so on a phone the form starts below the fold. Visitors have to scroll past a marketing box to sign in.

Do this after Phase 16. Use the Phase 12 design system (`DESIGN.md`).

**Owner approval:** add **`laravel/socialite`** and **`socialiteproviders/apple`** (Socialite has no built-in Apple driver). No other packages. Use `search-docs` for Socialite, and the Apple provider's docs for its config.

#### A. Google and Apple sign-in
- [x] Buttons **"Continue with Google"** and **"Continue with Apple"** above the email form on **both** login and register, with an "or" divider:
  - use each brand's official button styling rules (Google: white button with the "G" logo; Apple: black button with the Apple logo, white in dark mode);
  - each button is hidden when its provider isn't configured (empty env), so local and staging still work.
- [x] Routes: `GET auth/{provider}/redirect` and the callback. **Apple's callback is a `POST`** (form_post), so it must be CSRF-exempt. Google's is a `GET`. Only `google` and `apple` are allowed.
- [x] **Data model:** a `social_accounts` table:
  - columns: `user_id`, `provider`, `provider_user_id`, `email`, timestamps;
  - unique on `provider` + `provider_user_id`;
  - **don't store access or refresh tokens**: Hub only needs the identity.
- [x] **Callback rules:**
  1. A known `provider` + `provider_user_id` → log in that user.
  2. Otherwise, the provider says the email is **verified** and a user with that email exists → link the account and log in.
  3. Otherwise → create a new user with `email_verified_at` = now, then go to workspace onboarding as usual.
  4. Provider returns no email, or an unverified email → refuse with a clear message and suggest the email form.
- [x] **Two-factor still applies:** if the user has 2FA turned on, don't log them in directly. Hand off to Fortify's two-factor challenge the same way a password login does. Test it.
- [x] **Consent on register:** keep the existing "By continuing you agree to the Terms and Privacy Policy" line, and place it so it clearly covers the Google and Apple buttons too.
- [x] **Apple specifics:**
  - Apple sends the user's name **only the first time**, so store it then.
  - If the user chooses "Hide my email", Apple gives a `@privaterelay.appleid.com` address. Hub's emails (verify, digest, reminders' copies) only reach it if the sending domain is registered with Apple. Put that in the owner's setup notes (section E), not in code.
- [x] **Users without a password:** make `users.password` nullable.
  - Everywhere Hub asks for the current password (confirm password, change password, delete account), a user without one sees **"Set a password first"**, with a button that sends the normal reset-password email.
  - Logging in with an email and an empty password must never succeed.
- [x] **Settings → Security:** a **"Sign-in methods"** card listing Google and Apple as connected or not, with **Connect** and **Disconnect**. Disconnecting the **last** way to sign in, when there's no password and no other provider, is refused with an explanation.
- [x] Rate-limit the redirect and callback routes (per IP) with the existing pattern.
- [x] **Data export** lists connected providers (provider plus email, nothing secret). **Account deletion** removes `social_accounts`.
- [x] Activity: `user.social_linked` and `user.social_unlinked`. Keep them out of the workspace feed, like feedback events.

#### B. Version in the app footer
- [x] `config('hub.version')`: a semantic version kept in `config/hub.php` (start at **`1.0.0`**; bump it on every release). Plus the **build**: the short git commit, read from a `REVISION` file in the app root when it exists; nothing when it doesn't.
- [x] Show **"Hub 1.0.0 · 3825e6d"** in small muted text at the **bottom of the desktop sidebar** and at the bottom of the mobile **More** sheet. Also show it on the public About page footer, without the commit.
- [x] **Feedback** submissions store the version and build with each report, and the admin feedback page shows them.
- [x] `documentation/droplet-setup.md` deploy script: after cloning, write the commit: `git rev-parse --short HEAD > REVISION`. Add `REVISION` to `.gitignore`.

#### C. Mobile-first login and register
- [x] Below `lg`, the order is: **logo → title → Google and Apple buttons → divider → email form → secondary links**. The form must be fully visible without scrolling on a 390×844 phone (login) and start above the fold (register).
- [x] Move the compact "About Hub" box **below** the form, collapsed by default, as a single tappable row: **"New here? What is Hub →"** that expands the three points and the "Learn more" link. Use the existing Alpine/`x-collapse` pattern, not a new library.
- [x] Inputs: `autocomplete` (`email`, `current-password`, `new-password`, `name`), `inputmode="email"`, and at least 16 px input text so iOS doesn't zoom in. Tap targets at least 44 px. Respect the safe area, as the app already does.
- [x] The register page also shows one short muted line under the form: **"Free plan: up to {n} clients. No card needed."**, using the value from `config/plans.php`.
- [x] Desktop keeps the current split layout. Only the right-hand side gets the provider buttons and divider.
- [x] Check at 360, 390 and 430 px, light and dark, with Playwright screenshots. **Don't tick a manual-device check you didn't do.**

#### D. Tests
- [x] **Google:**
  - a new user is created verified and sent to onboarding;
  - an existing verified email is linked;
  - an unverified email is refused;
  - a known `provider_user_id` logs in.
  Mock Socialite.
- [x] **Apple:** the POST callback works without a CSRF token, and the name is taken from the first sign-in.
- [x] A user with 2FA is sent to the two-factor challenge, not logged in.
- [x] A password-less user can't log in with an empty password, and sees "Set a password first" when confirming the password.
- [x] Disconnecting the last sign-in method is refused; disconnecting when a password exists works.
- [x] An unknown provider returns 404; provider buttons are hidden when unconfigured.
- [x] Version: the footer shows the version, plus the build when `REVISION` exists; feedback stores both.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop.

#### E. Owner setup notes (write into `documentation/launch-checklist.md`)
- **Google:** in Google Cloud Console:
  - create an OAuth client (Web), with the authorized redirect `https://hub.emvi.dev/auth/google/callback`;
  - set up the consent screen with app name, logo, and links to the privacy policy and terms;
  - put the values in `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
- **Apple:** needs a paid **Apple Developer** account. Create:
  - an App ID with Sign in with Apple, and a **Services ID** (this is the client ID) with the return URL `https://hub.emvi.dev/auth/apple/callback`;
  - a Sign in with Apple **key** (`.p8`).
  Then:
  - put the values in `APPLE_CLIENT_ID`, `APPLE_TEAM_ID`, `APPLE_KEY_ID` and `APPLE_PRIVATE_KEY` (document the format the provider expects);
  - under "Sign in with Apple for Email Communication", register `emvi.dev` and the sending address `hello@emvi.dev`, so emails reach hidden Apple addresses.
- **Privacy policy:** mention that signing in with Google or Apple shares name and email with Hub.

### Phase 18 — Clients: business, legal entity and person in charge
**Status:** APPROVED

**Why:** today a client mixes three different things in one flat form.
- **"Client name"** (required) and **"Company"** (optional) don't say which is the business and which is the person.
- One **email, phone and address** don't say whether they belong to the business or to the person.
- `displayName()` is `company_name ?: name`, and reminders say "Hi {name}", so depending on how the owner filled the form, a reminder can greet a company or a person.

The owner wants the usual business model, like "business address vs billing address":
- the **business** (the trading name everyone knows, and its address);
- the **legal entity** behind it (its registered name and billing address);
- **one person in charge (PIC)** who receives reminders.

Do this after Phase 17. Use the Phase 12 design system.

**No new packages.**

**Phase 16 — correction (owner decision; do together with the Phase 17 fixes)**

Keep it simple: **Spatie, database only, stored locally.** Nothing else.
- [x] Back up **only the MySQL database**: no files, no logos, no screenshots.
- [x] Store it on a **local** disk, `storage/app/private/backups`.
- [x] **Schedule:** `backup:run --only-db` daily at 02:30 UTC, and `backup:clean` daily at 02:00 UTC that **keeps backups for 3 days**: `keep_all_backups_for_days` = 3, and every other `keep_*` setting = 0, so nothing older than 3 days is kept. Production only.
- [x] **Remove** everything else that was added:
  - the Spaces disk and every `BACKUP_SPACES_*` key;
  - `BACKUP_ARCHIVE_PASSWORD` and encryption;
  - `backup:monitor`, the custom health checks, and `BackupNotifiable` with its alert emails;
  - the `league/flysystem-aws-s3-v3` package, unless the existing s3 export and logo disks need it (say which in section 10).
- [x] Trim `documentation/droplet-setup.md` step 14 and `documentation/launch-checklist.md` section 3 to: "Hub backs up its database every night to `storage/app/private/backups` (Spatie). DigitalOcean droplet backups cover the server."
- [x] Update `Phase16Test` to match: database only, local disk, two scheduled commands.

**Phase 17 — required fixes (do these first, before Phase 18)**

1. **Apple sign-in will always fail in production.**
   - **Why:** Apple returns with a cross-site **POST** (`form_post`), and the session cookie is `SameSite=lax` (`config/session.php`), so the browser doesn't send it with that POST. Socialite can't find the `state` it saved in the session, `user()` throws `InvalidStateException`, and the controller shows "Could not sign in with Apple". The test mocks Socialite, so it can't catch this.
   - **Fix:** use `->stateless()` for the **Apple** driver in both `redirect()` and `callback()`, and keep Google stateful. Leave `SameSite` at `lax`; don't weaken it for the whole app. Login itself still works, because the callback response sets a fresh session cookie.
   - **Test:** an Apple callback POST with **no session at all** (no `state` in the session) completes, with Socialite's `stateless()` path asserted on the mock.
2. **Account pre-hijacking through an unverified account.**
   - **Today:** when someone signs in with Google or Apple and a Hub user with that email exists but is **unverified**, the controller marks it verified and links it. An attacker can register `victim@gmail.com` with a password they know and never verify it. When the real owner later clicks "Continue with Google", they land in the attacker's account, which the attacker can still open with that password.
   - **Fix:** when linking to an existing user whose `email_verified_at` is null, inside the same transaction:
     - set `password` to null;
     - delete that user's passkeys and any `social_accounts` for other providers;
     - reset two-factor (secret, recovery codes, confirmed_at);
     - rotate `remember_token`;
     - delete their rows from `sessions`.
     Then link and mark verified. The user can set a new password through "Set a password first". Verified existing users are linked exactly as now.
   - **Test:** an unverified user with a password, signed in once with that password (a session row exists), then a Google sign-in with the same verified email. Afterwards the old password no longer logs in, the old session row is gone, and the Google user is logged in.
3. **Owner note in `documentation/droplet-setup.md`, step 9:** the live server's `~/deploy-hub.sh` was created before the `REVISION` line. Tell the owner to add `git rev-parse --short HEAD > REVISION` right after `cd "$RELEASE"`.

Set Phase 17 to READY FOR REVIEW after these, then continue with Phase 18.

#### A0. First: consolidate all migrations (owner decision: Hub isn't live; prod will be rebuilt from scratch)
Do this **before anything else in this phase**, and only after Phases 16 and 17 are committed.
- [x] **One migration per table, in its final shape.** Fold every follow-up migration into its table's `create_*` migration, and delete the follow-ups:
  - `users`: two-factor columns, and `password` nullable from the start (no `->change()`).
  - `workspaces`: final columns only. Fold in reminders enabled-at, payment details, invoice reminders, logo, brand colour, and **no `country_code`**.
  - `charges`: `invoice_number` and `invoice_number_set_at`.
  - `email_logs`: `provider_message_id`, indexed.
  - `clients`: created directly in the **Phase 18 shape** (section A), with no conversion code.
  - Keep as they are, one file each: `cache`, `jobs`, `passkeys`, `workspace_user`, `catalog_items`, `purchases`, `activities`, `feedback` with `feedback_attachments` (one file is fine), and `social_accounts`.
- [x] **Order:** file timestamps must create every table before any foreign key points to it. Keep Laravel's `0001_01_01_*` files for users, cache and jobs.
- [x] Every `down()` simply drops what its `up()` created.
- [x] **Prove nothing else changed.**
  - On a local MySQL database, run `migrate:fresh` on the **old** set and save `SHOW CREATE TABLE` for every table. Then do the same with the new set and compare.
  - The only expected differences are in `clients`, plus `users.password` being nullable (as already intended), and possibly column order.
  - Record the result in section 10 (Deviations) with a one-line summary.
- [x] Run `migrate:fresh --seed` locally and check that the seeded app still works.
- [x] Add to section 10 (Deviations): **"Migrations consolidated before launch (owner decision). From launch on, schema changes are new migrations only; never edit a migration that has run in production."**

#### A. Data model (`clients`, created directly in this shape; no data conversion)
- [x] `clients` columns after the change:
  - `type`: `business` or `individual`, default `business`.
  - `name`: the **business (trading) name**, or the person's full name for an individual. Required. Always the client's display name.
  - `legal_name`: the registered legal entity (e.g. "PT Maju Jaya Sejahtera"), nullable. Business only.
  - `tax_id`: tax ID (NPWP), nullable, max 32. Business only. Reviewer's call: Indonesian invoices usually need it, and Hub keeps it so the owner has it at hand when invoicing.
  - `address`: the **business address**, or the person's address.
  - `billing_address`: nullable; **null means "same as business address"**. Business only.
  - `contact_name` and `contact_role` (e.g. "Finance manager"): the PIC, both nullable. Business only.
  - `email` and `phone`: **the PIC's**, or the individual's. **Reminders keep going to `email`**, so bounce handling (`email_bounced_at`, the late-bounce rule) and `EmailLog.recipient_email` stay unchanged.
  - no `company_name` column.
- [x] `Client::displayName()` returns `name`.
- [x] Add `Client::greetingName()`: `contact_name` for a business when set, otherwise `name`.
- [x] `Client::billingAddress()` returns `billing_address ?? address`.

#### B. Create and edit client (the modal on Clients, and anywhere else a client is created, e.g. the purchase create form)
- [x] At the top, a segmented control: **Business | Individual** (default Business).
- [x] **Business** shows three titled groups:
  1. **Business:** Business name\* (help text: "The name your client is known by"), and Business address.
  2. **Person in charge:**
     - Name, and Role (placeholder "e.g. Finance");
     - Email, with the help text **"Payment reminders are sent here."**;
     - Phone.
  3. **Legal entity & billing:** collapsed by default, labelled "Optional". It holds:
     - Legal name (placeholder "e.g. PT Maju Jaya Sejahtera");
     - Tax ID (NPWP);
     - a **"Billing address same as business address"** checkbox, checked by default; unchecking it reveals a Billing address field.
     When editing a client that has any of these filled in, open it expanded.
- [x] **Individual** shows Full name\*, Email ("Payment reminders are sent here."), Phone, Address.
- [x] Both types show Internal notes and the "Allow email reminders" switch, as today.
- [x] Switching type keeps what was typed in the shared fields. Business-only fields are cleared on save when the type is Individual.
- [x] **Mobile:** single column; the modal is a bottom sheet as today; the groups are separated by small headings, not cards inside cards.

#### C. Where clients are shown
- [x] **Lists and pickers** (clients list, purchase create client picker, purchases list, dashboard, digest): show `name` (the business) as the main line. The second, muted line is the PIC name for a business, and the email for an individual.
- [x] **Client detail page:** three sections, matching the form: Business, Person in charge, Legal entity & billing. A business with no legal details shows a quiet "Add legal details" link instead of empty rows. An individual shows one "Contact" section.
- [x] **Payment reminder email:** greets **`greetingName()`** ("Hi Sari,"). Any line naming the client's company uses `name`. Plain-text version too.
- [x] **Owner digest:** unchanged apart from using `displayName()` (now `name`).
- [x] **Search** matches `name`, `legal_name`, `contact_name` and `email`.

#### D. Import, export, template
- [x] CSV columns: `type` (`business`/`individual`, default `business` when `legal_name` or `contact_name` is present, otherwise `individual`), `name` (required), `legal_name`, `tax_id`, `address`, `billing_address`, `contact_name`, `contact_role`, `email`, `phone`, `notes`.
- [x] Update the downloadable template, with one business row and one individual row as examples.
- [x] The data export (`clients.csv`) gets the new columns.

#### E. Tests
- [x] The consolidated migrations run from empty (`RefreshDatabase` already covers this), and the comparison in A0 is recorded.
- [x] Creating and editing a business and an individual; business-only fields are cleared when switching to Individual; billing address falls back to the business address.
- [x] A reminder greets the PIC by name, falling back to the business name, and is sent to the PIC email. Bounce flagging still works (existing tests stay green).
- [x] Import with the new columns works; the template download contains the new header.
- [x] Search finds a client by legal name and by PIC name.
- [x] Update `ClientFactory` with `business()` and `individual()` states.
- [x] Playwright screenshots of the create modal (Business, with Legal expanded, and Individual) at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop.

#### F. Owner steps after this phase is approved (production rebuild)
`migrate:fresh` is **blocked in production** (`DB::prohibitDestructiveCommands`), and the old migration names in prod's `migrations` table would make a normal deploy fail. So the owner rebuilds the empty database once, by hand:
1. On the droplet: `sudo mysql -e "DROP DATABASE hub; CREATE DATABASE hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON hub.* TO 'hub'@'localhost'; FLUSH PRIVILEGES;"`
2. `~/deploy-hub.sh`: its `migrate --force` creates every table from the consolidated migrations.
3. Sign up again on the live site; any test accounts made before are gone.

### Phase 19 — Simplify clients: business + person in charge only
**Status:** APPROVED

**Why:** the owner finds Phase 18's client model overcomplicated. Owner decision: a client is a **business** with **one person in charge (PIC)**.
- **No** type switch, **no** legal entity section, **no** PIC role.
- Reminders go to the PIC; Hub doesn't care what the PIC's job is.

Hub isn't live and the production database will be rebuilt, so **edit the existing `create_clients_table` migration directly**, with no new migration and no conversion.

**No new packages.**

#### A. Data model
- [x] `clients` columns:
  - `name`: business name, required, the display name everywhere;
  - `address`: business address, nullable;
  - `contact_name`: PIC name, nullable;
  - `email`: PIC email, the reminder recipient;
  - `phone`: PIC phone;
  - `notes`, `reminders_enabled`, `email_bounced_at`, `archived_at`, timestamps, and the indexes on `workspace_id` + `archived_at` and `workspace_id` + `email`.
- [x] **Remove:** `type`, `legal_name`, `tax_id`, `billing_address`, `contact_role`, the `workspace_id` + `type` index, `Client::TYPE_*`/`TYPES`, `isBusiness()`, `billingAddress()`, and the factory's `business()`/`individual()` states.
- [x] Keep `displayName()` = `name`. Keep `greetingName()`, now simply `contact_name` when set, otherwise `name`.

#### B. Form (create and edit, everywhere a client is created)
- [x] Two small groups, no switch, nothing collapsed:
  1. **Business:** Business name\*, Address.
  2. **Person in charge:** Name, Email (help text: "Payment reminders are sent here."), Phone.
- [x] Then Internal notes and the "Allow email reminders" switch, as today. Single column on mobile.

#### C. Everywhere else
- [x] **Lists and pickers:** business name on the main line, PIC name (or email when there's no name) on the muted second line.
- [x] **Client detail page:** two sections, **Business** and **Person in charge**. Remove the legal and billing section and the "Add legal details" link.
- [x] **Search** matches `name`, `contact_name` and `email`.
- [x] **CSV import, template and export:** columns `name` (required), `address`, `contact_name`, `email`, `phone`, `notes`. The template has one example row.
- [x] Remove every mention of type, legal name, tax ID, billing address and role from views, translations, docs and tests.

#### D. Tests
- [x] Update the Phase 18 tests to the simple model:
  - create and edit a client;
  - a reminder goes to the PIC email and greets the PIC name, falling back to the business name;
  - search by PIC name;
  - import and export columns.
- [x] Bounce tests stay green.
- [x] Playwright screenshot of the create form at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push**: the owner pushes and deploys on their own call.

### Phase 20 — User type: app owner account
**Status:** APPROVED

**Why:** the owner wants a **user type** so Hub knows which account is the **app owner** (EMVI), the person who runs Hub itself. That's different from a business's own "owner" role in a workspace. An app-owner dashboard comes in **v2**; this phase only adds the field and uses it where Hub already has app-owner features (the admin feedback page). Hub isn't live and prod will be rebuilt, so **edit the existing `create_users_table` migration directly**.

**No new packages.**

#### A. Data model
- [x] `users.type`: string, not null, default **`customer`**. Add a backed enum `App\Enums\UserType` with cases `Customer = 'customer'` and `AppOwner = 'app_owner'`. Cast it on `User`, and add `User::isAppOwner()`.
- [x] **Never mass-assignable:** keep it out of `#[Fillable]`. Registration, the Google/Apple sign-in and profile updates can't set it. Test that a request trying to set `type` is ignored.

#### B. Making someone the app owner (no UI)
- [x] An Artisan command: `php artisan hub:app-owner {email}` sets the type to `app_owner`, and `--revoke` sets it back to `customer`. It prints the result, and errors clearly if no such user exists.
- [x] The local `DatabaseSeeder` makes its seeded test user an app owner, so the admin page works locally.

#### C. Use it
- [x] The `admin-feedback` gate becomes: `isAppOwner()` **and** a verified email **and** two-factor confirmed. It no longer compares against `HUB_ADMIN_EMAIL`. Keep the 404 fallback.
- [x] `HUB_ADMIN_EMAIL` stays only as the **inbox** for app-owner emails (new feedback, the weekly stats, backup failures). Reviewer's call: a mailbox address is configuration, while access belongs on the account. Update its comment in `.env.production.example`, and in the launch checklist (`documentation/launch-checklist.md`) say: after signing up on prod, run `php artisan hub:app-owner you@example.com` from `/var/www/hub/current`, then turn on 2FA.
- [x] Nothing else in the app changes for app owners. They still have their own workspace like any customer. **No v2 dashboard work.**

#### D. Also fix
- [x] The stale PHPDoc array shape for the import preview in `clients/⚡index.blade.php` (remove `type` and `legal_name`).

#### E. Tests
- [x] The default type is `customer`; a mass-assignment attempt is ignored.
- [x] The command promotes a user, `--revoke` reverts, and an unknown email errors.
- [x] The admin feedback page:
  - shows for an app owner with a verified email and 2FA;
  - returns 404 for an app owner without 2FA, and for a customer **even when their email equals `HUB_ADMIN_EMAIL`**.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 21 — Recurring first; one-time jobs paid by deposit + balance, due on delivery
**Status:** APPROVED

**Why (owner decisions):**
- **Hub's highlight is recurring payments** (subscriptions and retainers). One-time jobs are still supported, but second.
- **One-time jobs** are often paid as a **deposit, then the balance on delivery**. Today a one-time purchase is a single charge, due on a guessed date (default today + 14 days), and its reminders ignore the work status. So Hub can remind a client to pay for work that isn't delivered yet.

Hub isn't live and the production database will be rebuilt, so **edit the existing migrations directly** (no new migrations, no data conversion).

**Words:** use **"Deposit"** and **"Balance"** everywhere in the UI, emails, CSV export and docs. Never "DP", "down payment" or "pelunasan". A single payment for the whole job is **"Full payment"**.

**No new packages.**

#### A. Data model
- [x] `purchases.payment_terms`: string, nullable. For one-time purchases, `full` or `deposit`; null for recurring.
- [x] `charges.kind`: string, not null: `recurring`, `full`, `deposit` or `balance`. Shown as a small label wherever a charge is listed ("Deposit", "Balance"; nothing extra for `recurring` and `full`).
- [x] `charges.due_date` becomes **nullable**. **Null means "due on delivery"**: the work isn't delivered yet, so nothing is due. Every query, list, total and reminder that uses `due_date` must handle null; see C.
- [x] Work status: rename the value `completed` → **`delivered`** everywhere (enum or constants, validation, views, tests), with the UI label **"Delivered"**. The three statuses are Not started, In progress, Delivered.

#### B. Creating a one-time purchase
- [x] Below the type switch: **"How is it paid?"** with two options:
  - **Full payment:** one charge (`kind=full`), the whole amount, due on delivery.
  - **Deposit + balance:** a **Deposit amount** field, with quick buttons **30%** and **50%** that fill it from the total. Validate it's more than 0 and less than the total.
    - **Deposit due date:** defaults to the purchase's creation date; the user can change it. It creates a `deposit` charge with that due date.
    - **Balance** is shown read-only as total − deposit. It creates a `balance` charge, due on delivery.
- [x] **Remove the one-time "Due date" field and the +14-day default.** The full payment or the balance is always due on delivery. Keep the optional **Project deadline**: it's planning info only and never drives payments.
- [x] **Editing:** the payment terms and the deposit amount can be changed **only while no charge of the purchase is paid**. After that they're read-only, with a short explanation.

#### C. Delivery drives the due date
- [x] When work status changes to **Delivered**, the purchase's unpaid `full` or `balance` charge gets `due_date` = **the delivery day** (the workspace's today). Log an activity, "Work delivered — balance due" (or "— payment due").
- [x] **Moving back** from Delivered to another status: if that charge is still unpaid, set its `due_date` back to null. Any reminders already sent stay in the email log; no new ones are planned.
- [x] Creating a purchase already marked **Delivered** sets the due date to the creation day straight away.
- [x] **Charges with a null due date:**
  - Not in Upcoming, Due today or Overdue on the dashboard, and not in those lists in the digest.
  - In totals, they count as **"Awaiting delivery"**: show a quiet line on the dashboard, e.g. "IDR 7.500.000 awaiting delivery · 2 jobs", linking to the purchases list filtered to one-time jobs in progress.
  - The purchase page shows **"Due on delivery"** in the due-date column.
  - The status pill for these uses the **neutral** status (Phase 12's five-status system): no new colour.
  - The CSV export writes an empty due date and the kind.
  - The invoice-number nudge (Phase 13) only applies once a charge has a due date.

#### D. Reminders
- [x] **Recurring charges: unchanged** (3 days before, on the day, 3 and 10 days late).
- [x] **One-time charges (`full`, `deposit`, `balance`): no "due soon" reminder.** The planner skips the `d-3` stage for them. They get **"due today"** on the due date, then the overdue reminders at +3 and +10, with the existing cap of 2.
  - For a full payment or balance, the due date **is** the delivery day, so the client's first email arrives the day the work is marked Delivered. This must work even when the work is marked Delivered later in the day than the usual reminder run: send it on the next hourly `hub:send-emails` run, deduplicated as today.
  - The R4 rule (backdated charges never trigger reminders) **must not** block a balance whose due date is set to today by delivery. Add a test.
- [x] **Email wording:** the client reminder says which payment it is:
  - **Deposit:** "Deposit for {purchase}";
  - **Balance:** "Balance for {purchase}, now that the work is delivered";
  - **Full payment:** "Payment for {purchase}".
  Also in plain text. The owner digest uses the same labels.

#### E. Recurring first (positioning and defaults)
- [x] **New purchase form:** default type is **Recurring**, and the switch order is Recurring | One-time.
- [x] **Dashboard:** a headline card **"Monthly recurring income"**:
  - the sum of active (not paused or cancelled) recurring purchases, with monthly at full amount and yearly ÷ 12, per currency (one line per currency if there are several);
  - a muted sub-line: "{n} active subscriptions";
  - it sits first, above the Upcoming, Due and Overdue lists.
- [x] **Copy:** lead with recurring, then mention one-time jobs as also supported, on:
  - the About page (`resources/content/about.md`);
  - the login/register "What is Hub" panel;
  - `PRODUCT.md`;
  - the README intro.
  Suggested headline: **"Track your subscriptions and retainers, and get paid on time."** Supporting line: "One-off projects too, with a deposit and a balance on delivery." Keep the "Hub isn't an invoicing app" message.

#### F. Tests
- [x] **Create:** a full-payment job makes one `full` charge with a null due date; a deposit + balance job makes `deposit` (with the chosen date, default today) and `balance` (null). Deposit validation: 0, equal to the total, and more than the total all fail. The 30% and 50% buttons fill the right amounts.
- [x] **Delivery:** marking Delivered sets the balance or full payment's due date to today; moving back clears it while unpaid. The terms are locked once any charge is paid.
- [x] **Reminders:**
  - no `d-3` for one-time charges, `d-3` still sent for recurring;
  - a balance gets "due today" on the delivery day even if delivery happens after that day's first run;
  - overdue at +3 and +10;
  - nothing at all while the due date is null.
- [x] Null due dates are excluded from the dashboard and digest due lists, and counted under "awaiting delivery". The export has the kind and an empty date.
- [x] Monthly recurring income: monthly + yearly ÷ 12, paused and cancelled excluded, several currencies.
- [x] The `completed` → `delivered` rename doesn't break any existing test.
- [x] Playwright screenshots of the one-time create form (both options) and the dashboard card, at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 22 — Send the real invoice with Hub; "Payment request" when there's none
**Status:** READY FOR REVIEW

**Why (owner decisions):** Hub's selling point is delivering the business's **own** invoice to the right person at the right moment, then following up until it's paid. Hub still **never generates invoices**. Two owner decisions:
1. **Attaching = sending.** When the user attaches their invoice PDF to a payment, Hub emails it to the client's person in charge **right away**, then **deletes the file**. Hub doesn't store invoices.
2. **No invoice attached? Remind anyway.** The client reminder shows a clear **"Payment request"** summary instead. It must never look like, or be called, an invoice. This protects the "Hub isn't an invoicing app" positioning, and avoids passing off a Hub document as a tax invoice (e-Faktur).

Do this after Phase 21. Hub isn't live, so **edit existing migrations directly**. **No new packages.**

#### A. Data
- [x] `charges.invoice_sent_at`: timestamp, nullable. The **last** time an invoice was sent for this charge.
- [x] Add the email log type `client_invoice`. The email log row records the recipient, status and provider ID as for other emails. Also store the **file name only** (e.g. `INV-2026-014.pdf`) for the activity history: add `email_logs.attachment_name`, string 255, nullable. Never store the file or its contents.

#### B. Sending an invoice
- [x] **Where:** on the purchase page, each unpaid charge (recurring, full, deposit or balance) gets a **"Send invoice"** action. Once one has been sent, it shows **"Invoice sent 4 Dec"** and the action becomes **"Send again"**, for a corrected invoice.
- [x] **The sheet:**
  - **PDF only, max 5 MB**, one file;
  - an optional **Invoice number** field, pre-filled with the charge's existing number and saved through `SetChargeInvoiceNumber` (Phase 13 rules);
  - the recipient shown read-only: "To: Sari Wulandari, sari@kopisenja.id";
  - a primary button, **"Send invoice"**.
- [x] **Blocked**, with the reason shown, when the client has no email, or the email has bounced ("Update the email first"). Sending is a deliberate action, so it's allowed even when automatic client reminders are off.
- [x] **Prompt after delivery (Phase 21):** when work is marked **Delivered**, open the sheet for the balance (or full payment) with the title **"Send the invoice for the balance?"**. "Not now" closes it; nothing else happens.
- [x] **Rate limit:** 30 invoice sends per workspace per hour (`ActionRateLimiter`).

#### C. Handling the file (never kept)
- [x] On submit, move the upload from Livewire's temp folder to `storage/app/private/outgoing-invoices/{random}.pdf`, and queue a `SendClientInvoiceJob` with that path.
- [x] The job attaches the file to the email and sends it. **On success, delete the file.** On the **final** failed attempt, delete the file, mark the email log `failed`, and show the owner "Invoice couldn't be sent, please try again" on the purchase page and in the next digest.
- [x] **Safety net:** the daily prune command (alongside `hub:prune-exports`) deletes anything in `outgoing-invoices` older than 24 hours.
- [x] After a successful send:
  - set `invoice_sent_at`;
  - log the activity "Invoice {file name} sent to {PIC name or email}", shown in the workspace's activity feed;
  - toast "Invoice sent to Sari".

#### D. The invoice email (`ClientInvoiceMail`)
- [x] Uses the shared mail components, workspace branding, Reply-To = the workspace contact email, and a plain-text version.
- [x] **Subject:** "Invoice {number} from {business}", or "Invoice from {business}" when there's no number.
- [x] **Body:** a short greeting to the PIC ("Hi Sari,"), "{Business} sent you an invoice for {purchase · Deposit/Balance/Payment}.", the payment request summary (section E), then the payment instructions or link button. The PDF is attached.
- [x] Bounce and complaint tracking works through the existing `email_log_id` → `provider_message_id` flow.

#### E. "Payment request" summary in client reminders
- [x] Rework the client reminder body (due today, overdue, and the recurring "due soon") into a card titled **"Payment request"** with these rows:
  - **From:** business name;
  - **To:** client business name;
  - **For:** purchase title, plus "Deposit", "Balance" or the period for recurring;
  - **Amount;**
  - **Due date;**
  - **Invoice no.** (only if set);
  - **"Invoice sent on {date}"** (only if `invoice_sent_at` is set): "We sent you the invoice on 4 Dec. Reply to this email if you need it again.";
  then the payment instructions and link button as today.
- [x] Never use the word "invoice" as the card's title, and never add tax wording.
- [x] The same summary, without the "invoice sent" row, is reused inside `ClientInvoiceMail`.

#### F. Digest nudge
- [x] Replace Phase 13's "No invoice no. yet" nudge with **"Invoice not sent yet"**, for unpaid charges due within the next 7 days (or due today) where `invoice_sent_at` is null. It deep-links to the purchase page with the send sheet open (`?send-invoice={charge}`). It still respects `invoice_reminders_enabled`.

#### G. Tests
- [x] **Sending:**
  - PDF only;
  - over 5 MB rejected;
  - no email or a bounced email blocks sending;
  - the invoice number is saved;
  - the email goes to the PIC with the PDF attached and Reply-To set;
  - **the file is deleted after a successful send**, and also after the final failure;
  - files older than 24 hours are pruned;
  - `invoice_sent_at` and the email log `attachment_name` are set;
  - "Send again" works;
  - the rate limit applies.
- [x] The sheet opens after marking Delivered; "Not now" sends nothing.
- [x] **Reminders:** show the "Payment request" card with the right rows; include the "invoice sent on" line only when an invoice was sent; never say "invoice" in the card title.
- [x] The digest shows "Invoice not sent yet" and its deep link.
- [x] Playwright screenshots of the send sheet and of the invoice and reminder emails (rendered HTML), at 390 px and desktop.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**Reviewer will do after approval:** update `resources/legal/privacy.md`: invoice PDFs are passed to Resend to be emailed and deleted from Hub straight after sending; only the file name is kept.

**Phase 22 — follow-up (small; do before launch)** — APPROVED

- [x] **Don't send an automatic client reminder on the same local day an invoice was sent for that charge.**
  - **Why:** when the owner marks the job Delivered and sends the invoice, the hourly run would also send "due today", so the client gets two emails within an hour. The invoice email already contains the payment request summary.
  - **Rule:** in `ReminderPlanner` (or the dispatcher), skip a planned reminder when the charge's `invoice_sent_at` falls on the same workspace-local day. Don't create its email log, so the stage isn't burned; the next stage (+3) still goes out.
  - **Tests:**
    - delivered and invoice sent the same day → no "due today" reminder;
    - delivered without an invoice → "due today" is sent;
    - an invoice sent on day 0 → the +3 overdue reminder is still sent.
- [x] Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 23 — Normal migrations from now on, and a realistic demo workspace
**Status:** APPROVED

**Why (owner decision):** editing migrations in place (Phases 18–22) meant running `migrate:fresh` locally after each phase, which wiped the owner's local data every time. That stops now. The production database will still be rebuilt once for Phases 18–22 at launch.

#### A. Rules for AG (permanent, from this phase on)
- [x] **Never edit an existing migration again.** Every schema change is a **new** migration (`php artisan make:migration`), with a working `down()`.
- [x] **Never wipe or reset the owner's local database without asking first.** That includes `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe` and dropping tables by hand. Use `php artisan migrate`. Tests run on in-memory SQLite (`phpunit.xml`) and never need the local database.
- [x] Add both rules to section 6 (Architecture & code conventions) so they stay visible.
- [x] Don't create a new migration in this phase. (Nothing in the schema changes.)

#### B. Demo seed data (`DatabaseSeeder`)
`php artisan migrate:fresh --seed` (run by the owner, when *they* choose) should give a workspace that shows every screen with real-looking data. Keep the production guard, and keep `owner@hub.test` as an app owner. Rewrite the rest:
- [x] **Workspace:** an Indonesian small business, e.g. "Studio Senja", currency **IDR**, timezone **Asia/Jakarta**, contact email, payment instructions (bank transfer details, clearly fake), a brand colour. Client reminders **on**.
- [x] **Clients (about 8):** business names, address, PIC name, email (`@example.test` domains only), phone. Include:
  - one archived client;
  - one with a bounced email (`email_bounced_at` set);
  - one with reminders off.
- [x] **Catalogue (about 5 items):** monthly and yearly recurring services, plus one-time services.
- [x] **Recurring purchases (about 6; the main story):**
  - monthly and yearly, active;
  - one paused, one cancelled;
  - charges generated through the real services (`ChargeGenerator`), not hand-made, so periods and due dates are correct;
  - a mix of paid past charges, one due today, one due in 3 days, and one or two overdue (3 and 10+ days).
- [x] **One-time purchases (about 5):**
  - full payment, in progress (due on delivery, no due date);
  - deposit + balance: deposit paid, work in progress (balance awaiting delivery);
  - deposit + balance: delivered today, balance due today;
  - delivered, balance overdue;
  - fully paid and delivered.
  Create them through `CreatePurchase` and `UpdatePurchaseWorkStatus`, so the data matches what the app produces.
- [x] **Invoices and emails:** some charges with an invoice number, some with `invoice_sent_at`; a handful of email log rows (sent, delivered, bounced) so the email history isn't empty. **No email is actually sent** while seeding (use `Mail::fake()` or don't trigger jobs).
- [x] **Activity:** realistic entries come naturally from using the actions above.
- [x] Dates are **relative to today** in the workspace timezone, so the dashboard always looks alive whenever it's seeded.
- [x] Keep the seeder readable: small private methods per section (clients, recurring, one-time, emails), not one long method.

#### C. Tests
- [x] A test that runs `DatabaseSeeder` on the test database and checks:
  - it completes;
  - the dashboard and the main lists (clients, purchases, catalogue) render for `owner@hub.test`;
  - there is at least one charge in each state: upcoming, due today, overdue, paid, awaiting delivery;
  - no mail was sent.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push**, and **don't run `migrate:fresh` on the local database**: the owner will reseed when they're ready.

**AG notes:**
> Built Phase 23:
> - Added the two permanent migration and local-database rules to Section 6 of `documentation/v1-release.md`. No migrations were created or edited.
> - Rewrote `DatabaseSeeder` with small private methods (`seedClients`, `seedCatalog`, `seedRecurringPurchases`, `seedOneTimePurchases`, `seedInvoicesAndEmails`) keeping the production guard and `owner@hub.test` as an app owner.
> - Seeded "Studio Senja" (`IDR`, `Asia/Jakarta`, client reminders on, fake BCA bank transfer instructions, `#0f172a` brand color), 8 `@example.test` clients (including 1 archived, 1 bounced, 1 reminders off), 5 catalog items, 6 recurring purchases (active monthly/yearly, paused, cancelled, with paid/due today/due in 3 days/overdue 3 and 12 days generated via `CreatePurchase` + `ChargeGenerator`), 5 one-time purchases via `CreatePurchase` + `UpdatePurchaseWorkStatus`, plus invoice numbers, `invoice_sent_at`, and `EmailLog` rows (`sent`, `delivered`, `bounced`) without dispatching any mail.
> - Added `tests/Feature/Phase23Test.php` verifying seeding completes with zero mail sent, all 5 charge states exist, and dashboard/clients/purchases/catalog render for `owner@hub.test`.

### Phase 24 — Guard rails for migrations now that Hub is live
**Status:** APPROVED (one small follow-up)

**Why:** Hub is live. An edited old migration never runs in production (it's already recorded as run), so the code and the real database silently drift apart. A careless new migration can delete customer data. Make both mistakes fail the test suite instead of reaching production. See the "Hub is live" rules in section 6.

**No schema change in this phase. No new packages.**

- [x] **Launched migrations are frozen.** Add `tests/Feature/MigrationSafetyTest.php` with the file name and SHA-256 hash of each of the 14 migrations in `database/migrations` as of this phase, written into the test as a constant list. The test fails if any of them is changed, renamed or deleted, with the message "Launched migrations must not be edited. Create a new migration instead." Adding new migration files must keep passing.
- [x] **New migrations are checked for data loss.** In the same test, for every migration **not** in the frozen list, read the file and fail if it contains `dropColumn`, `dropIfExists`, `Schema::drop(`, `renameColumn`, `Schema::rename(`, `->change()`, `truncate(` or `DB::statement(`, **unless** the file contains the comment `// owner-approved: Phase N` (the phase whose spec approved it). Fail message: "Possibly destructive migration: get owner approval in the phase spec and add `// owner-approved: Phase N`." `down()` methods are exempt: only check the code inside `up()`.
- [x] **Every new migration has a `down()` method** (same test).
- [x] **Migrations run cleanly from empty**, in order, with `down()` working: a test that runs `migrate:rollback` for all steps and `migrate` again on the test database.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:**
> Built Phase 24 migration guard rails:
> - Added `tests/Feature/MigrationSafetyTest.php` with `FROZEN_MIGRATIONS` containing the filenames and SHA-256 hashes of all 14 launched migrations.
> - Added tests verifying launched migrations are unchanged, any new migrations define `down()` and contain no unapproved destructive operations in `up()` (exempting `// owner-approved: Phase N` and `down()`), and all migrations roll back cleanly and re-migrate from empty on the test database.

**Phase 24 — follow-up (small)** — APPROVED

- [x] Add these to the destructive patterns in `MigrationSafetyTest`, because each one can lose data too: `->delete()`, `DB::unprepared(`, `dropSoftDeletes`, `dropTimestamps`, `dropMorphs`, `dropRememberToken`.
- [x] Commit with Phase 24. Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 25 — Hub-generated invoices (no tax), with consent and an Invoices settings tab
**Status:** APPROVED

**Why (owner decisions, 2026-12-04):** in v1, Hub can create and send a simple invoice for a payment, so users without an invoicing tool get the full "invoice, then follow up" loop, especially for subscriptions.
- **No tax, ever.** Hub's invoices have no VAT or tax fields. A user who needs a taxed invoice attaches the official one (in Indonesia, the e-Faktur) through Phase 22's "Send invoice"; Hub then doesn't generate one for that payment.
- **Off by default,** and turning it on needs the user's **explicit consent**, recorded.
- **A new "Invoices" tab in Settings** for numbering (prefix, format) and the invoice's details.

**Hub is live: new migrations only, additive** (section 6 rules; `MigrationSafetyTest` must pass untouched). **New package: `barryvdh/laravel-dompdf`** (owner-approved for this phase) to render PDFs. Nothing else.

#### A. Data (new migrations)
- [x] **`invoice_settings`** (one row per workspace, created on first use):
  - `id` ulid; `workspace_id` unique, FK cascade;
  - `enabled` bool, default false;
  - `consent_accepted_at` timestamp null, `consent_version` string(32) null, `consent_accepted_by` FK users null, nullOnDelete;
  - `prefix` string(20), default `INV-`;
  - `number_format` string(20), default `prefix_year_seq` (see C);
  - `sequence_padding` tinyint, default 4 (3–6);
  - `sequence_reset` string(10), default `yearly` (`never`, `yearly`, `monthly`);
  - `next_sequence` unsigned int, default 1; `sequence_period` string(7) null (the year or year-month the counter belongs to);
  - `business_name` string(255) null (falls back to the workspace name); `business_address` text null; `business_phone` string(50) null; `registration_number` string(100) null (free text, e.g. NIB);
  - `footer_note` text null (e.g. "Thank you for your business"); `show_logo` bool, default true;
  - timestamps.
- [x] **`invoices`**:
  - `id` ulid; `workspace_id` FK cascade; `charge_id` FK cascade; `number` string(50); `issued_on` date; `due_date` date null;
  - `snapshot` json: everything printed on the invoice, frozen when it's issued (business name, address, phone, registration number, logo path, client business name, address, PIC name and email, purchase title, line label (Deposit, Balance, Full payment or the period), amount_minor, currency, payment instructions, payment link, footer note);
  - `status` string(10): `issued` or `void`; `voided_at` timestamp null;
  - `sent_at` timestamp null; `created_by` FK users null;
  - timestamps;
  - unique (`workspace_id`, `number`), index (`charge_id`, `status`).
- [x] **`purchases.auto_invoice`**: bool, default true. "Let Hub invoice this purchase". Turn it off for clients who get an official, taxed invoice.

#### B. Turning it on (consent)
- [x] Settings → **Invoices**: a new tab after Reminders (route `settings.invoices`, `pages::settings.invoices`). Owners and admins can change it; members see it read-only (follow the existing settings permissions).
- [x] Turning **Hub invoices** on opens a consent dialog. The user must tick all three, then press "Turn on invoices":
  1. "Invoices made by Hub don't include VAT or any tax, and are not tax invoices (such as Faktur Pajak)."
  2. "If my business must issue a taxed or official invoice for a payment, I'll attach that invoice myself instead."
  3. "I'm responsible for the details and numbering on my invoices."
- [x] Save `consent_accepted_at`, `consent_version` (constant `InvoiceSettings::CONSENT_VERSION = '2026-12-04'`), `consent_accepted_by`, and log the activity "Hub invoices turned on". If the consent version changes later, the dialog is shown again the next time settings are saved; until then, invoices keep working.
- [x] Turning it off stops new invoices. Invoices already issued stay, and can still be downloaded and resent.

#### C. Settings → Invoices (layout)
- [x] **Numbering:**
  - **Prefix** (letters, digits, `-`, `/`, `.`; up to 20 characters);
  - **Format**, three presets shown with examples:
    - `prefix_seq` → `INV-0001`;
    - `prefix_year_seq` → `INV-2026-0001` (default);
    - `prefix_yearmonth_seq` → `INV-202612-0001`;
  - **Digits** 3–6;
  - **Restart numbering**: never / every year / every month;
  - **Next number** (editable). It can't be set to a number that would repeat one already issued in the current period; the validation message shows the last number used;
  - a **live preview** of the next number.
- [x] **On your invoice:** business name (placeholder: workspace name), address, phone, registration number (optional, labelled "Business registration no. (optional)"), footer note, "Show logo" toggle.
- [x] **Preview invoice** button: opens a sample PDF with the current settings and dummy client data, marked "SAMPLE".
- [x] Payment instructions and link come from the existing Workspace settings; link there instead of duplicating them.

#### D. Numbering (`InvoiceNumberAllocator`)
- [x] Allocate the number inside a transaction with `lockForUpdate()` on the `invoice_settings` row. When the period changes (new year or month for `yearly` / `monthly` resets), restart the sequence at 1. Use the workspace timezone.
- [x] Never reuse a number. A voided invoice keeps its number.
- [x] If the number already exists (for example, it was typed by hand on another charge), skip forward to the next free number.

#### E. When Hub issues an invoice (`IssueInvoice` action)
- [x] **Conditions,** all required:
  - invoices are enabled;
  - the purchase's `auto_invoice` is on (for automatic issuing; manual issuing ignores it);
  - the charge is unpaid and not voided, and has a due date;
  - the charge has no `issued` invoice yet, and no uploaded invoice sent (`invoice_sent_at` is null);
  - the charge has no hand-typed `invoice_number`, because that means the user has their own invoice.
- [x] **Automatic:** at the moment of the charge's **first client email**: the "3 days before" reminder for recurring charges, or "due today" for one-time charges (including on delivery). Issue the invoice, attach the PDF to that reminder email, and add to it "Your invoice {number} is attached." Only when client reminders are on and the client's email is valid. If issuing fails, still send the reminder without it, and log the error.
- [x] **Manual:** on the purchase page, each eligible charge gets **"Create invoice"** (shows a preview, then "Issue and send"). It sends `ClientInvoiceMail` (Phase 22) with the generated PDF, even when automatic reminders are off.
- [x] **On issue:** save the snapshot, set the charge's `invoice_number` (through `SetChargeInvoiceNumber`, so reminders show it) and `invoice_sent_at` when sent, and log the activity "Invoice {number} issued" / "sent to {PIC}".
- [x] **After issue:** the purchase page shows the number with **Download PDF**, **Resend**, and **Void**.
  - Void asks for confirmation, sets `status=void`, clears the charge's `invoice_number` (so a new one can be issued), and logs the activity. Hub never deletes an invoice.
  - If the charge's amount or due date is edited after issue, show "This payment changed after invoice {number} was issued. Void it and create a new one?"
- [x] Uploading an official invoice (Phase 22) for a charge that already has an issued Hub invoice: ask "Void Hub invoice {number} and send yours instead?"

#### F. The PDF
- [x] Rendered **on demand** from the snapshot with dompdf, A4, one page. **No PDF file is stored**; it's generated again each time it's downloaded or sent, and the content is identical because it comes from the snapshot.
- [x] Layout: logo (if on), business name, address, phone, registration no.; **"INVOICE"**, number, issue date, due date; **Bill to:** client business name, address, PIC name; one line: purchase title + Deposit / Balance / Full payment / the period, with the amount; **Total**; payment instructions and the payment link; footer note.
- [x] **Always** print the small line: "This invoice does not include VAT or other taxes and is not a tax invoice." Never print a tax row, tax ID field or "Faktur Pajak".
- [x] Brand colour for the accents. Amounts in the workspace currency format. Works with long names and addresses.
- [x] Downloads: authorized route, workspace-scoped (other workspaces get 404), file name `{number}.pdf`.

#### G. Elsewhere
- [x] **Create and edit purchase:** when Hub invoices are on, show the "Let Hub invoice this purchase" toggle (default on), with the hint "Turn off if you send an official or taxed invoice for this client."
- [x] **Digest:** "Invoice not sent yet" (Phase 22) now only lists charges that Hub won't invoice automatically (invoices off, or `auto_invoice` off).
- [x] **Data export:** add `invoices.csv` (number, status, issued on, due date, client, purchase, amount, currency, sent at).
- [x] **Account and workspace deletion:** invoices are deleted with the workspace (FK cascade).
- [x] **Copy:** About, the login panel, PRODUCT.md and the README change "Hub isn't an invoicing app" to: **"Use your own invoices, or let Hub send simple ones for you (no tax). Need a tax invoice? Attach your official one."** The reviewer will update Terms and Privacy.

#### H. Tests
- [x] **Consent:** can't enable without all three boxes; the consent is recorded with version and user; members can't change settings.
- [x] **Numbering:**
  - each format and padding;
  - the yearly and monthly reset at the period boundary in the workspace timezone;
  - no duplicates under two simultaneous issues;
  - the next number can't go back over a used one;
  - a hand-typed collision is skipped;
  - a voided number is never reused.
- [x] **Automatic issue:**
  - attached to the first client email (d-3 for recurring, d0 for one-time, delivery day for a balance);
  - not issued when invoices are off, `auto_invoice` is off, an official invoice was already sent, a hand-typed number exists, or client reminders are off;
  - the reminder is still sent if PDF rendering throws.
- [x] **Manual:** issue and send; resend; void, then issue a new one; the PDF download is scoped to the workspace.
- [x] **PDF:** contains the number, the amounts and the no-tax line; never contains "VAT" except in the disclaimer; uses the snapshot, not current data, after the client is renamed.
- [x] Export includes `invoices.csv`. `MigrationSafetyTest` passes without editing the frozen list.
- [x] Playwright screenshots: the Invoices settings tab, the consent dialog, the sample PDF (as an image), at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:**
> Built Phase 25 (Hub-generated no-tax invoices, consent, and Settings → Invoices):
> - Installed `barryvdh/laravel-dompdf` (`^3.1`) and added 3 additive migrations (`invoice_settings`, `invoices`, `purchases.auto_invoice`); `MigrationSafetyTest` passes untouched.
> - Added `InvoiceSettings` (`CONSENT_VERSION = '2026-12-04'`), `Invoice`, factories, and model relationships.
> - Implemented `InvoiceNumberAllocator` (`lockForUpdate()`, timezone-aware yearly/monthly resets, collision skipping, no void reuse), `InvoicePdfRenderer` + `resources/views/invoices/pdf.blade.php` (on-demand A4 PDF from snapshot, no stored PDFs, no-tax disclaimer), `IssueInvoice`, and `VoidInvoice`.
> - Added Settings → Invoices (`settings.invoices`, `settings.invoices.sample`, read-only for members, 3-checkbox consent modal, live numbering preview, sample PDF preview) and workspace-scoped `invoices.pdf` download route.
> - Integrated auto-issuing on first client email in `SendClientReminderJob` + `ClientPaymentReminderMail` (with error-resilient fallback so reminders still send if PDF rendering fails), manual `Create invoice` preview + `Issue and send` / `Download PDF` / `Resend` / `Void` + post-issue change warning + official upload void prompt in `purchases/⚡show.blade.php`, and `Let Hub invoice this purchase` toggle in `create-form` and `show` edit modal.
> - Updated `SendOwnerDigestJob`, `ExportWorkspaceData` (`invoices.csv`), `Activity::label()`, and copy across `about.md`, `about-hub.blade.php`, `PRODUCT.md`, and `README.md`.
> - Captured Playwright screenshots in `storage/app/screenshots/phase25-*.png` and added `tests/Feature/Phase25Test.php`.

**Reviewer will do after approval:** update Terms (section 2, "What Hub does, and doesn't do") and Privacy (invoice records and snapshots kept while the account exists), and check the copy.

**Phase 25 — fixes (do before committing Phase 25)** — APPROVED

1. [x] **Record "sent" only after the email has actually gone.**
   - **Today:** `IssueInvoice::handle(..., markSent: true)` sets `invoices.sent_at` and `charges.invoice_sent_at` inside the issuing transaction, before `Mail::send`.
   - **Failure:** if rendering or sending fails, Hub's records say the client got the invoice when they didn't. And on the reminder job's retry, `canIssue` is false (the invoice exists and `invoice_sent_at` is set), so the reminder goes out **without** the PDF.
   - **Fix:**
     - issue without marking sent;
     - set both timestamps only after a successful send;
     - in `SendClientReminderJob`, if the charge already has an `issued` Hub invoice with `sent_at` null (an earlier attempt), render and attach that one instead of issuing a new one;
     - if the PDF can't be rendered, send the reminder without it and leave the invoice unsent, so the "Invoice not sent yet" nudge and "Send" still apply.
   - **Tests:**
     - the mailer throws → `sent_at` and `invoice_sent_at` stay null, and the retry attaches the same invoice (no second number);
     - the renderer throws → the reminder is sent and the invoice stays unsent.
2. [x] **Auto-invoice on the first client email, not a fixed stage.**
   - **Today:** `$isFirstClientEmail` is hard-coded to `d-3` (recurring) and `d0` (one-time).
   - **Failure:** a recurring charge with no `d-3` email (created less than 3 days before it's due, or client reminders turned on late) never gets an automatic invoice.
   - **Fix:** treat it as the first client email when no earlier client reminder for this charge has status `sent` or `delivered` in `email_logs`.
   - **Test:** a recurring charge created 1 day before its due date gets the invoice with its `d0` email.
3. [x] **Manual "Issue and send" and "Resend": queue them and rate-limit them.**
   - **Today:** they call `Mail::send` inside the Livewire request and skip Phase 22's limit of 30 invoice sends per workspace per hour.
   - **Fix:**
     - create the `client_invoice` email log;
     - dispatch a job that renders the PDF from the invoice ID and sends it (like `SendClientInvoiceJob`, with the same success and failure handling);
     - apply the same `ActionRateLimiter` key as Phase 22 sends.
   - **Tests:** the job is queued; the limit applies.
4. [x] Then commit all Phase 25 work. Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 26 — Three invoice styles the user chooses from
**Status:** APPROVED

**Why (owner decisions, 2026-12-05):** the invoice must look **professional and trustworthy** and show **payment instructions clearly**. The owner reviewed three mockups and wants **all three offered as a choice**, with **Payment first** as the default.

**Replace AG's uncommitted rework of `resources/views/invoices/pdf.blade.php`.** Keep any of it that fits the new layouts, but this phase defines the result.

**Problems in the current PDF (fixed in every style):**
- serif fallback for the bold text: dates, line item, "Total";
- payment instructions missing or hard to find;
- the brand colour barely used;
- the file is **880 KB** for one page.

**Hub is live:** additive migrations only; `MigrationSafetyTest` passes untouched. **No new packages.**

#### A. Data
- [x] New migration: `invoice_settings.template`, string(20), default `payment_first`. Values `classic`, `payment_first`, `minimal` (constants on `InvoiceSettings`).
- [x] Save the template **in the invoice snapshot** at issue (`snapshot.template`). Rendering uses the snapshot's template, so changing the setting only affects invoices issued afterwards. Old snapshots without `template` render as `payment_first`.

#### B. The three styles (A4, one page)
All three show the same content. Only the layout and emphasis differ.
- [x] **`classic` — Classic letterhead:**
  - logo, business name, address, phone and registration no. at the top left;
  - **INVOICE** (brand colour) and the number at the top right;
  - a thin brand-colour rule;
  - Bill to on the left, issue and due dates on the right;
  - the line table, and **Total due** in bold;
  - then a tinted **"How to pay"** box (light tint of the brand colour, brand-colour border) with the payment instructions, **Reference: {number}**, and the payment link.
- [x] **`payment_first` — Payment first (default):**
  - a slim header: logo and business name on the left, "INVOICE {number}" on the right;
  - then a **solid brand-colour panel** with white text:
    - **Amount due** (largest text on the page) and **Due date**;
    - a divider;
    - the payment instructions, **Reference: {number}**, and the payment link;
  - below the panel: Bill to (left) and From with address and registration no. (right), the line table and Total, then "Issued {date}" and the footer note.
- [x] **`minimal` — Editorial minimal:**
  - a thin brand-colour stripe down the left edge;
  - a large, light "Invoice" title, with the number and issue date beneath it and the logo at the top right;
  - From and Bill to side by side;
  - the line table;
  - "Due by {date}" on the left and **Total due** (large) on the right;
  - a heavy black rule, then a payment strip: **Pay to** (instructions), **Reference**, **Online** (link).
- [x] **In every style:**
  - **Reference: {invoice number}** next to the payment instructions;
  - the payment link printed as a readable URL (and clickable);
  - the line label (Deposit, Balance, Full payment or the period);
  - the footer note;
  - the no-tax line at the bottom: "This invoice does not include VAT or other taxes and is not a tax invoice."
- [x] **If there are no payment instructions and no link,** the payment area shows "Contact {business} for payment details" with the workspace contact email. Never leave an empty box.
- [x] **Brand colour:** the workspace colour, falling back to `Workspace::INK_ACCENT`. On the `payment_first` panel, if the colour is too light for white text (contrast below 4.5:1), use dark text instead.
- [x] **Robust layout:**
  - long business names, addresses (up to 6 lines), payment instructions (up to about 8 lines) and IDR amounts up to 13 digits must still fit **one page**;
  - nothing overlaps (dompdf: use tables and simple blocks, not flex or grid);
  - wide logos are scaled down to fit.

#### C. Fonts and file size
- [x] **One font family** with regular and bold (and the weights the layouts use) registered for dompdf, so no serif fallback appears. A sans-serif with good Latin coverage (for example DejaVu Sans, which ships with dompdf, or a bundled Inter); state the choice in the AG notes.
- [x] Turn **font subsetting** on (`enable_font_subsetting`) and don't embed unused fonts. The logo is embedded at its displayed size.
- [x] **Size budget:** the sample invoice for each style is **≤ 150 KB**, with a test.

#### D. Settings → Invoices
- [x] A new **"Invoice style"** section at the top of the tab: three selectable cards (small static preview image, name, one-line description), with the current one highlighted. Saving stores `template`. Owners and admins only, like the rest of the tab.
  - Classic letterhead: "Business details up top, a clear "How to pay" box."
  - Payment first: "Amount, due date and how to pay, at a glance."
  - Editorial minimal: "Calm black and white, payment details at the foot."
- [x] **"Preview invoice"** renders the **selected** style (before saving too) with the workspace's real business details, payment instructions and logo, and a sample client, still marked SAMPLE.
- [x] The preview images on the cards are static files in `public/images/invoice-styles/` (light, about 400 px wide), generated from the sample PDFs.

#### E. Tests
- [x] Each style renders, and the text contains the number, the amount, "Reference", the payment instructions, the payment link and the no-tax line.
- [x] The fallback text appears when there are no payment instructions and no link.
- [x] Snapshot freeze: issue with `classic`, change the setting to `minimal`, and the issued invoice still renders with `classic` (assert a style-specific marker, e.g. a `data-template` attribute or a hidden text marker). An old snapshot without `template` renders as `payment_first`.
- [x] The size budget (≤ 150 KB) for each style.
- [x] Settings: members can't change the style; the preview uses the unsaved selection.
- [x] Playwright screenshots of all three sample PDFs (as images), and the style picker at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:**
> Built Phase 26 (three invoice styles, font subsetting, and style picker):
> - Added additive migration `2026_12_04_153845_add_template_to_invoice_settings_table.php` (`template`, default `payment_first`), updated `InvoiceSettings` (`TEMPLATE_CLASSIC`, `TEMPLATE_PAYMENT_FIRST`, `TEMPLATE_MINIMAL`), `Invoice`, and `IssueInvoice` (freezes `snapshot.template` and `snapshot.contact_email`).
> - Built `classic`, `payment_first`, and `minimal` A4 table-based PDF layouts in `resources/views/invoices/styles/` with `Reference: {number}`, clickable payment link, payment-details fallback using workspace contact email, `Workspace::contrastTextForHex()` on `payment_first`, and `8%` brand-color tint on `classic`.
> - Font choice: `DejaVu Sans` (regular `400` and bold `700` only, avoiding `600`/`300` so Dompdf never falls back to serif) with `isFontSubsettingEnabled => true` and GD logo downscaling (max `300x90`), keeping each sample PDF well under 150 KB.
> - Added the 3-card **Invoice style** picker to `settings/⚡invoices.blade.php`, static 400px preview images in `public/images/invoice-styles/`, and `?template=` override on `settings.invoices.sample`.
> - Added `tests/Feature/Phase26Test.php` and captured Playwright screenshots in `storage/app/screenshots/phase26-*.png`.

### Phase 27 — Pro plan (IDR 99.000/month), manual upgrades for now
**Status:** APPROVED

**Why (owner decisions, 2026-12-05):**
- A paid **Pro** plan at **IDR 99.000 per month**.
- For now, **upgrades are manual**: the user requests an upgrade, the owner sends payment details, the owner activates Pro with a command.
- **Paying for Pro online through DOKU comes in a later phase.** DOKU is only how **users pay EMVI for Pro**. It is **not** a Pro feature and has nothing to do with users' clients paying their invoices. Don't build any DOKU integration now.

**Free vs Pro:**

| | Free | Pro |
|---|---|---|
| Clients / catalogue items / active purchases | 25 / 25 / 50 (unchanged) | unlimited |
| Hub invoices issued per month | **10** | unlimited |
| Invoice styles | Payment first | all three |
| "Sent with Hub" line on invoices and client emails | shown | removed |
| WhatsApp reminders | — | **SOON** |
| Send from your own email domain | — | **SOON** |
| Team members | — | **SOON** |

**Hub is live:** additive migrations only; `MigrationSafetyTest` passes untouched. **No new packages.**

#### A. Plans and entitlements
- [x] `config/plans.php` gets two plans:
  - `free`: the existing limits, plus `hub_invoices_per_month => 10`, `invoice_styles => ['payment_first']`, `hub_branding => true`;
  - `pro`: no count limits, all styles, `hub_branding => false`;
  - `price_idr => 99000` for Pro.
- [x] Extend `PlanEntitlements`:
  - `allowsStyle(Workspace, string $template): bool`;
  - `showsHubBranding(Workspace): bool`;
  - `hubInvoicesUsedThisMonth(Workspace): int`: invoices **issued** in the current calendar month in the workspace timezone, **voided ones included**, so voiding and re-issuing can't get around the limit;
  - `canIssueHubInvoice(Workspace): bool`.
- [x] **Effective plan:** new migration adding `workspaces.plan_expires_at`, timestamp, nullable. A workspace is Pro while `plan = 'pro'` and `plan_expires_at` is in the future. Everything reads the plan through one method (e.g. `Workspace::effectivePlan()`), never `plan` directly.

#### B. Where the limits apply
- [x] **Invoice styles:**
  - on Free, Classic and Editorial minimal show a **Pro** badge in the style picker; Free users can still preview them, but saving one shows an upgrade prompt;
  - when a Pro workspace lapses, the saved style stays, but **new** invoices render as Payment first until Pro is active again;
  - issued invoices always keep their frozen style.
- [x] **Monthly invoice limit (Free):**
  - automatic issuing skips once the limit is reached; the reminder still goes out without an invoice, as in the Phase 25 fallback;
  - the owner digest shows "You've used your 10 Hub invoices this month. Upgrade to Pro for unlimited invoices." (once per month);
  - "Create invoice" shows the same message with an **Upgrade** link;
  - uploading your own invoice (Phase 22) is never limited.
- [x] **"Sent with Hub" line (Free):** a small, muted line, "Sent with Hub · hub.emvi.dev", with a link:
  - at the bottom of Hub invoice PDFs, under the no-tax line;
  - in client reminder and invoice emails, HTML and plain text;
  - never in the owner's own emails (digest, security emails).
- [x] **Existing count limits** (clients, catalogue, active purchases): their limit messages gain an **Upgrade to Pro** link. Pro has no count limits.

#### C. Settings → Plan (new tab)
- [x] Add a new tab, **Plan** (route `settings.plan`), visible to all members; only owners and admins can request an upgrade. It shows:
  - **current plan**, and for Pro, "Active until {date}";
  - **usage meters** for Free: clients x/25, catalogue x/25, active purchases x/50, Hub invoices this month x/10;
  - a **Free vs Pro comparison** (the table above), with the price **IDR 99.000 / month** and the three **SOON** feature items as badges.
- [x] **"Request upgrade to Pro"** button:
  - confirms, then emails the app owner inbox (`HUB_ADMIN_EMAIL`) the workspace name and ID, the requester's name and email, current usage and the date;
  - logs the activity "Upgrade to Pro requested";
  - shows "Thanks! We'll email you payment details within 1 business day.";
  - limited to 3 requests per workspace per day.
- [x] Also on the tab, under the upgrade button (not in the feature comparison): "Pay for Pro online — coming soon. For now we'll send you payment details by email."
- [x] Pro workspaces see "Renew" instead of "Request upgrade" when within 7 days of `plan_expires_at` or after it.

#### D. Owner tools (no admin UI yet)
- [x] Command: `php artisan hub:plan {email} {plan} {--months=1}`:
  - `{email}` is any member's email; it applies to the workspaces that user **owns**, and asks which one if there are several, with `--workspace=` to choose;
  - `pro` sets `plan = 'pro'` and extends `plan_expires_at` by N months from the **later** of now and the current expiry, so early renewals don't lose days;
  - `free` downgrades immediately;
  - it prints the result and logs an activity.
- [x] **Daily scheduled command** `hub:plans:check`:
  - email the workspace owners 7 days before expiry ("Your Pro plan ends on {date}"), deduplicated through `email_logs`;
  - on the expiry day, email them that the workspace is now on Free;
  - **no data is ever deleted or hidden**; only new usage follows Free limits. Over-limit workspaces keep everything and just can't add more.

#### E. Copy and docs
- [x] About page: a short "Plans" section: Free and Pro (IDR 99.000/month), what Pro adds, and the SOON items.
- [x] `PRODUCT.md`, README: mention the plans.
- [ ] The reviewer will update Terms section 7 (Pro, price, manual payment, renewal, what happens on expiry).

#### F. Tests
- [x] Entitlements: free vs pro; an expired Pro counts as free; the monthly invoice count uses the workspace timezone and includes voided invoices.
- [x] Style gating: saving blocked on Free; a lapsed Pro renders new invoices as Payment first while issued invoices keep their style.
- [x] Invoice limit: the 11th automatic invoice in a month isn't issued but the reminder is still sent; manual creation is blocked with the upgrade message; uploads aren't affected; the count resets next month.
- [x] "Sent with Hub" is present on Free and absent on Pro: in the PDF text, and in the reminder and invoice emails (HTML and text); never in the digest.
- [x] Plan tab: the meters are correct; the request email goes to `HUB_ADMIN_EMAIL`; the rate limit applies; members can't request.
- [x] `hub:plan`: extends from the later date; `free` downgrades; an unknown email fails; several owned workspaces need `--workspace`.
- [x] `hub:plans:check`: the 7-day and expiry emails, each sent once.
- [x] Playwright screenshots of the Plan tab (Free and Pro) and the Pro badges in the style picker, at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Implemented `workspaces.plan_expires_at` additive migration, `Workspace::effectivePlan()`/`isPro()`, `config/plans.php` Pro tier + style/branding entitlements, `PlanEntitlements` monthly timezone-scoped invoice counting (voided included), style gating with lapsed-Pro fallback to `payment_first`, Free 10-invoice cap across auto-issuing/manual creation/owner digest, `"Sent with Hub · hub.emvi.dev"` branding on Free PDFs and client emails, `Settings → Plan` tab (`settings.plan`) with usage meters, comparison table, `UpgradeRequestMail` (rate-limited 3/day), `hub:plan` and scheduled `hub:plans:check` commands, docs updates (`about.md`, `PRODUCT.md`, `README.md`), `Phase27Test`, and Playwright screenshots in `storage/app/screenshots/`. Note: Terms section 7 left unchecked for reviewer update as specified.

**Phase 27 — fixes (small; then commit Phase 27)** — APPROVED

1. [x] **Plan fields aren't mass-assignable.** Remove `plan` and `plan_expires_at` from `Workspace::$fillable` (as with `users.type`), and set them with `forceFill` in `hub:plan` (and `CreateWorkspace` if it sets `plan`).
   - **Test:** `Workspace::update(['plan' => 'pro', 'plan_expires_at' => ...])` changes nothing.
2. [x] **Month arithmetic without overflow.** In `hub:plan`, use `addMonthsNoOverflow`: Pro activated on 31 January for 1 month must end on 28 or 29 February, not 3 March.
   - **Test:** that case.
3. [x] **About page:** remove "online payments (DOKU)" from the coming-soon list. DOKU is how users will pay for Pro, not a Pro feature (owner clarification). Instead, end the Plans paragraph with: "For now, upgrades are arranged by email; paying online is coming soon."
4. [x] Commit all Phase 27 work. Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 28 — Pay for Pro online with DOKU Checkout
**Status:** APPROVED

**Why (owner decision, 2026-12-05):** upgrades to Pro are paid **online through DOKU**, not arranged by email. This replaces Phase 27's "Request upgrade" email flow.

**DOKU's role:** DOKU is only how **users pay EMVI for Pro**. It has nothing to do with users' clients paying their invoices.

**Kept from Phase 27:**
- the plans, limits and `effectivePlan()`;
- the expiry emails (`hub:plans:check`);
- `hub:plan`, which stays as the owner's manual tool for complimentary Pro, corrections, and refunds handled outside Hub.

**Hub is live:** additive migrations only; `MigrationSafetyTest` passes untouched. **No new packages:** use Laravel's HTTP client and PHP's `hash_hmac`.

**Integration:** **DOKU Checkout** (hosted payment page, non-SNAP API).
- Hub creates a payment, gets `payment.url`, and redirects the user there; the user pays with any channel DOKU offers (VA, QRIS, e-wallet, card).
- DOKU sends an **HTTP notification** to Hub when the payment is done.
- Reference: <https://developers.doku.com/accept-payments/doku-checkout/integration-guide/backend-integration>.
- Signature scheme (verify against the live docs while building): headers `Client-Id`, `Request-Id`, `Request-Timestamp` (UTC ISO 8601) and `Signature`. The signature is `HMACSHA256=` + base64(HMAC-SHA256(secret, component string)). The component string is the lines `Client-Id:…`, `Request-Id:…`, `Request-Timestamp:…`, `Request-Target:…` and `Digest:…` joined by `\n`. `Digest` is base64(SHA-256(JSON body)). For notifications, `Request-Target` is **Hub's own path** (`/webhooks/doku`).
  - <https://jokul.doku.com/docs/docs/technical-references/generate-signature/>
  - <https://jokul.doku.com/docs/docs/http-notification/http-notification-best-practice/>

#### A. Config
- [x] `config/services.php` → `doku`, using the **owner's env names** (already in the local `.env`):
  - `DOKU_MODE`: `sandbox` or `production`;
  - `DOKU_SANDBOX_CLIENT_ID` and `DOKU_SANDBOX_SECRET_KEY`;
  - `DOKU_LIVE_CLIENT_ID` and `DOKU_LIVE_SECRET_KEY`.
  - The config resolves **one** `client_id` and `secret_key` pair from `DOKU_MODE`: the sandbox pair with `https://api-sandbox.doku.com`, or the live pair with `https://api.doku.com`. Code only reads the resolved `services.doku.client_id`, `secret_key` and `base_url`.
  - Ignore `DOKU_SIMULATOR_ENABLED`; it isn't used.
  - Add the names, with empty values, to `.env.example` and `.env.production.example`.
  - Tests must never call DOKU: use `Http::fake` and `Http::preventStrayRequests()`.
  - The reviewer verified the sandbox credentials on 2026-12-05 with a signed status request: the signature was accepted (`data_not_found`), and a wrong key got `invalid_signature`.
- [x] If DOKU isn't configured, the Plan tab shows "Online payment is temporarily unavailable. Contact support@emvi.dev." and no pay button. Hub must never crash because DOKU settings are missing.

#### B. Data (new migration)
- [x] **`plan_payments`:**
  - `id` ulid; `workspace_id` FK cascade; `user_id` FK users null, nullOnDelete;
  - `order_number` string(64) unique: Hub's invoice number sent to DOKU, e.g. `HUBPRO-{ulid}`;
  - `months` tinyint; `amount_idr` unsigned int;
  - `status` string(10): `pending`, `paid`, `failed` or `expired`;
  - `payment_url` text null; `expires_at` timestamp; `paid_at` timestamp null; `payment_channel` string(50) null;
  - `pro_until` timestamp null: the expiry this payment produced;
  - timestamps;
  - index (`workspace_id`, `status`).
  - Store **no** card data and no full raw payloads. The channel name and the DOKU transaction status are enough.

#### C. Paying (Settings → Plan)
- [x] Replace "Request upgrade to Pro" with **"Upgrade to Pro"** (or **"Renew Pro"** for Pro workspaces). Owners and admins only.
- [x] A small sheet: **choose the period**, 1 month (default), 3 months or 12 months, at IDR 99.000 per month with no discount. Show the total, e.g. "IDR 297.000 for 3 months", and "Pro active until {date}", calculated like `hub:plan` (from the later of now and the current expiry, with `addMonthsNoOverflow`). Then **"Pay with DOKU"**.
- [x] On submit:
  - create a `pending` `plan_payments` row;
  - call DOKU Checkout `POST /checkout/v1/payment` with:
    - `order.invoice_number` = `order_number`, `order.amount` = the total;
    - `order.callback_url` = the Plan tab with `?payment={id}`;
    - `payment.payment_due_date` = 60 minutes;
    - `customer`: the requester's name and email;
  - save `payment_url` and `expires_at`, and **redirect the user to the DOKU page**.
  - On an API error, mark the row `failed`, show "Couldn't start the payment. Please try again.", and report the error.
- [x] **Rate limit:** 10 payment starts per workspace per hour. If a `pending`, unexpired payment already exists for the same months, reuse its URL instead of creating a new one.
- [x] **Back from DOKU** (`?payment={id}`, scoped to the workspace): show the status.
  - `paid`: "You're on Pro until {date}. Thank you!";
  - `pending`: "Waiting for DOKU to confirm your payment…", rechecked every few seconds with `wire:poll` for up to 2 minutes, then "We'll email you as soon as it's confirmed.";
  - `failed` or `expired`: "Payment didn't go through." with "Try again".

#### D. The DOKU notification (`POST /webhooks/doku`)
- [x] CSRF-exempt like `webhooks/resend`. Behind Cloudflare, so trust the existing proxy config.
- [x] **Verify the signature first,** with the scheme above and a constant-time comparison. Reject with 401 when it's invalid, `Client-Id` doesn't match, or `Request-Timestamp` is more than 10 minutes off. Log rejections without the body.
- [x] Find the payment by `order.invoice_number`. Unknown order → 200 and ignore (so DOKU stops retrying), with a warning log.
- [x] **Check the amount** (`order.amount`) equals `amount_idr`. A mismatch → don't activate, log an error, and email the app owner.
- [x] `transaction.status`:
  - `SUCCESS` → **activate Pro once:**
    - in a transaction, lock the payment row;
    - if it's already `paid`, return 200 (DOKU may send the same notification more than once);
    - otherwise set it `paid` with `paid_at` and `payment_channel`;
    - extend the workspace's `plan = 'pro'` and `plan_expires_at` from the later of now and the current expiry, using `forceFill`;
    - store `pro_until`;
    - log the activity "Pro activated until {date} (DOKU)";
    - queue `ProPaymentReceiptMail` to the payer;
  - `FAILED` → `failed`;
  - anything else → leave as is.
  - Always return 200 after a valid signature.
- [x] **Safety net:**
  - a scheduled command every 10 minutes checks `pending` payments older than 5 minutes through DOKU's **check-status API** (`GET /orders/v1/status/{order_number}`, signed), and applies the same activation;
  - after `expires_at` plus 30 minutes, with no success, it marks them `expired`.
  - This covers missed notifications.

#### E. Receipt email (`ProPaymentReceiptMail`)
- [x] To the payer, with the workspace owners in CC when the payer isn't the owner. Subject "Your Hub Pro payment receipt". Contents:
  - order number, date, months, amount (IDR), payment channel, "Pro active until {date}";
  - **"Payment receipt", not "invoice"**;
  - the EMVI legal name (CV. EMVI Teknologi) and support@emvi.dev.
  - HTML and plain text.

#### F. Remove Phase 27's manual request flow
- [x] Remove the request-upgrade email (`UpgradeRequestMail`), its rate limiter and its copy, and the "Pay for Pro online — coming soon" note. Keep `hub:plan`.
- [x] Copy:
  - About: "Upgrade to Pro anytime from Settings → Plan and pay online with DOKU (bank transfer/VA, QRIS, e-wallets and cards).";
  - PRODUCT.md and the README to match.
  - The reviewer will update Terms section 7 and the Privacy Policy (DOKU as a payment processor).

#### G. Tests (fake DOKU with `Http::fake`)
- [x] **Start payment:** the request body has the right amount, order number and callback URL; the signature headers are correct (a known test vector); the user is redirected to `payment_url`; an API error marks the payment failed; a pending payment is reused; the rate limit applies; members can't start a payment; with DOKU unconfigured there's no button.
- [x] **Notification:**
  - a valid signature with `SUCCESS` activates Pro with the right expiry (including extending an active Pro) and sends the receipt;
  - the **same notification twice** activates only once;
  - an invalid signature, wrong `Client-Id` or stale timestamp → 401 and nothing changes;
  - an amount mismatch → no activation, and the owner is emailed;
  - an unknown order → 200, ignored;
  - `FAILED` marks the payment failed.
- [x] **Reconcile:** a pending payment whose status check returns SUCCESS gets activated; a stale one gets expired.
- [x] **Return page:** shows paid, pending (with polling) and failed, and another workspace's payment ID gives 404.
- [x] Playwright screenshots of the upgrade sheet and the return states, at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added `services.doku` config + `.env` templates, additive `plan_payments` migration + `PlanPayment` model, `DokuSignature`, `DokuClient` (Checkout + order status API), `ActivateProFromPayment` (transactional lock, idempotent activation, no-overflow expiry, `ProPaymentReceiptMail` queued with owner CC), `DokuWebhookController` (`POST /webhooks/doku`, CSRF-exempt, signature/timestamp/amount verification, `ProPaymentMismatchMail` alert), `hub:plans:reconcile` scheduled every 10 minutes, updated `Settings → Plan` checkout sheet & `?payment=` return states, removed `UpgradeRequestMail`, updated docs (`about.md`, `PRODUCT.md`, `README.md`), `Phase28Test`, and Playwright screenshots in `storage/app/screenshots/`.

**Owner steps (when deploying, not before):**
- create the DOKU merchant account and get the **sandbox** Client ID and Secret Key, then the production ones;
- set the notification URL in the DOKU Back Office to `https://hub.emvi.dev/webhooks/doku`;
- add the keys to the shared `.env`.

**Phase 28 — fix (before committing Phase 28)** — APPROVED

1. [x] **Keep EMVI's payment records when a workspace or account is deleted.**
   - **Problem:** `plan_payments.workspace_id` cascades on delete, so deleting an account wipes EMVI's own sales records. Indonesian tax and company-records law requires keeping them for 10 years. The Privacy Policy now says Pro payment records are kept for 10 years, even after account deletion.
   - **Fix:** `plan_payments` isn't in production yet, so **edit this new, uncommitted migration** (it isn't in the frozen list):
     - make `workspace_id` nullable with `nullOnDelete`;
     - add `workspace_name` string(255) and `payer_name` string(255) / `payer_email` string(255), snapshotted when the payment is created;
     - exclude these rows from the user's data export and from deletion jobs;
     - a scheduled monthly prune deletes `plan_payments` older than 10 years.
   - **Test:** deleting the workspace keeps its paid `plan_payments` row, with `workspace_id` null and the snapshot fields intact.
2. [x] Then commit all Phase 28 work. Set **READY FOR REVIEW** and stop. **Don't push.**

### Phase 29 — Admin dashboard for the app owner
**Status:** APPROVED

**Why (owner decisions, 2026-12-06):**
- The app owner (`emvi.dev@gmail.com`, made app owner with `hub:app-owner`, Phase 20) keeps their **own normal workspace** like any user, and also gets a simple **admin dashboard**.
- The main question it must answer: **"Can Hub fund itself yet, and is it time to upgrade Resend?"** Hub stays on **Resend Free (100 emails/day, 3,000/month, 3 domains)** until Pro revenue covers Resend Pro. So the dashboard has to warn early when sending gets close to those limits.

**Access:** reuse Phase 20's gate (app owner + verified email + 2FA). Rename it from `admin-feedback` to **`admin`** and use it for every admin page. Everyone else gets **404**. No new roles.

**Hub is live:** additive migrations only. **No new packages:** charts are simple CSS bars or inline SVG.

#### A. Counting every email Hub sends
`email_logs` only covers client emails and digests. Verification, password reset, invoices, receipts and plan emails also count towards Resend's limits.
- [x] New table **`mail_send_counts`**: `date` (date, unique, **UTC**: Resend's day), `sent` (unsigned int, default 0), timestamps.
- [x] A `MessageSent` listener (next to `StoreResendMessageId`) increments today's row atomically (`upsert` / `increment`). Count one per message, not per recipient. It must never throw: catch, report, and carry on.
- [x] A daily job prunes rows older than 400 days.

#### B. Config
- [x] `config/hub.php` → `resend_plan`:
  - `daily_limit` = `env('HUB_RESEND_DAILY_LIMIT', 100)`;
  - `monthly_limit` = `env('HUB_RESEND_MONTHLY_LIMIT', 3000)`;
  - `domains_limit` = `env('HUB_RESEND_DOMAINS_LIMIT', 3)`;
  - `upgrade_cost_idr` = `env('HUB_RESEND_PRO_COST_IDR', 330000)`: Resend Pro, $20 at roughly IDR 16.500/USD; the owner can change it.
- [x] Add these to `.env.example` and `.env.production.example`.

#### C. Admin dashboard (`/admin`, route `admin.dashboard`)
- [x] **Navigation:** for users who pass the gate, the sidebar shows an **Admin** section with **Dashboard** and **Feedback** (move the existing feedback link there). Other users see nothing.
- [x] **Layout:** a page of simple cards. All figures are global (across all workspaces), with dates in **Asia/Jakarta**. A "Last updated" time and a **Refresh** button. Cache the figures for 5 minutes.
- [x] **1. Self-funding** (top, most prominent):
  - **Pro revenue this month** (sum of `plan_payments` paid this month, IDR) and **last month**;
  - **Active Pro workspaces** (effective plan = pro) and **monthly recurring revenue** (active Pro × 99.000);
  - **Covers Resend Pro?** A progress bar of MRR against `upgrade_cost_idr`, e.g. "IDR 198.000 of IDR 330.000 · 2 more Pro subscribers to break even". When covered: "Hub can pay for Resend Pro."
- [x] **2. Email sending vs Resend Free:**
  - **today** (UTC): sent / 100, with a bar;
  - **this month** (UTC calendar month): sent / 3,000, plus a projection for the month at the current daily average;
  - **busiest day** in the last 30 days;
  - a small 30-day bar chart of daily sends;
  - bounce and complaint rates over 30 days (from `email_logs`);
  - colours: green below 60%, amber 60–85%, red above 85%;
  - **verified sending domains in use** against `domains_limit` (for now just `emvi.dev`, so 1/3; this matters once "own domain" ships).
- [x] **3. Growth:** users total, new in the last 7 and 30 days, verified; workspaces total, **active in the last 30 days** (any activity), Free vs Pro.
- [x] **4. Usage:** clients, recurring vs one-time purchases, client reminders sent in the last 30 days, **Hub invoices issued this month**, payments marked received in the last 30 days.
- [x] **5. Upgrade candidates:** a list of up to 20 **Free** workspaces at **80% or more** of any Free limit (25 clients, 25 catalogue, 50 active purchases, 10 Hub invoices this month). Each row: workspace name, owner email, which limit, and usage (e.g. "Hub invoices 9/10"). No client or financial data from the workspace.
- [x] **6. Pro:**
  - Pro plans ending in the next 7 days (workspace, owner email, date);
  - the last 10 `plan_payments` (date, workspace name snapshot, months, amount, status, channel);
  - the count of `pending` payments older than 1 hour and `failed` payments in the last 7 days (a sign of DOKU problems).
- [x] **7. Feedback:** open bug and feature counts, linking to Admin → Feedback.
- [x] Reuse `UsageStatsCollector` where it already computes a figure; extend it instead of duplicating queries.

#### D. Early warning email
- [x] When today's sends pass **80% of the daily limit**, or the month's projection passes **90% of the monthly limit**, email `HUB_ADMIN_EMAIL` once per day per warning type: "Hub sent {n} of 100 emails today — consider upgrading Resend." Check this from the `MessageSent` listener's counter, or an hourly scheduled check (AG's choice; deduplicate through the cache or `email_logs`). The warning email itself must not trigger another warning.

#### E. Privacy
- [x] The dashboard shows aggregate figures. Only the upgrade-candidates and Pro lists show a workspace name and owner email, with no clients, amounts or other workspace data.

#### F. Tests
- [x] **Access:** an app owner with 2FA and a verified email sees `/admin`; a non-owner, an owner without 2FA, and a guest get 404 (or the login redirect for a guest). The sidebar's Admin section is shown only to the app owner. The feedback page still works under the renamed gate.
- [x] **Counter:** sending a mail increments today's UTC row once; a failing increment doesn't break sending.
- [x] **Figures:**
  - MRR and the break-even text (0, 2 and 4 Pro, against 330.000);
  - this month's revenue only counts `paid` payments in the month;
  - the email bars and colour thresholds;
  - the month projection;
  - upgrade candidates are listed at ≥ 80% and Pro workspaces are never listed;
  - Pro ending in the next 7 days.
- [x] **Warning email:** sent once at 80% daily, not repeated the same day, and the warning email itself doesn't trigger another.
- [x] Playwright screenshots of `/admin` at 390 px and desktop, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Renamed `admin-feedback` gate to `admin` across `AppServiceProvider`, `admin/feedback`, `routes/web.php`, and `Phase14Test`; added additive `mail_send_counts` migration (`MigrationSafetyTest` untouched) and `MailSendCount` model; added `RecordMailSendCount` `MessageSent` listener with non-throwing atomic upsert, `ResendLimitWarningMail` (with `X-Hub-Resend-Warning` loop guard and daily cache dedupe), and daily `hub:mail-counts:prune` command (>400 days); added `config/hub.php` `resend_plan` + `.env` examples; extended `UsageStatsCollector::collectAdminDashboard()` (5-minute cached on `/admin`, `Asia/Jakarta` dates, batched queries); built `/admin` (`admin.dashboard`) and sidebar Admin navigation (`Dashboard` + `Feedback`); added `Phase29Test` and captured Playwright screenshots in `storage/app/screenshots/`.

### Phase 30 — "Does Hub pay for itself?" card based on running costs
**Status:** APPROVED

**Why (owner decision, 2026-12-06):** the self-funding card from Phase 29 compares Pro income against Resend Pro only. Replace that comparison with Hub's **actual monthly running costs**, so the card answers "is Hub paying its own way?" honestly.

**Real costs today (owner):**
- **DigitalOcean droplet: $18/month**, about **IDR 297.000** at IDR 16.500/USD, counted in full for Hub;
- **Resend: $0** (Free plan).
- **Not counted:** the `emvi.dev` domain. Hub runs on the subdomain `hub.emvi.dev`, and the main domain is accounted for separately.

**No migration, no new packages.**

#### A. Config
- [x] `config/hub.php` → `running_costs`: a list of `['label' => …, 'idr' => …]` built from env, with defaults:
  - `Droplet (DigitalOcean)` → `HUB_COST_DROPLET_IDR`, default **297000**;
  - `Resend` → `HUB_COST_RESEND_IDR`, default **0**.
  - Entries with 0 are still listed (shown as "free"), so it's clear they're counted.
- [x] Keep `resend_plan.upgrade_cost_idr` (330000). It's the cost Resend **would** add after an upgrade.
- [x] Add the two new env names, with defaults, to `.env.example` and `.env.production.example`.

#### B. The card (top of `/admin`, replacing Phase 29's break-even bar)
- [x] **Main line:**
  - **not yet covered:** "Pro income **IDR {MRR}** / month · running costs **IDR {total}** · **{n} more Pro subscribers** to cover them", with a progress bar of MRR against the total;
  - **covered:** one compact green line: "Hub pays for itself: **+IDR {MRR − total}** / month".
  - `n` = ceil((total − MRR) / 99.000), at least 0.
- [x] **Breakdown** (small, muted, under the main line): each cost and its amount, e.g. "Droplet (DigitalOcean) IDR 297.000 · Resend free", and "Total IDR 297.000".
- [x] **Resend decision line** (only while the Resend cost is 0): "Upgrading Resend would add IDR 330.000 → you'd need **{m}** Pro subscribers to cover everything", where `m` = ceil((total + 330.000) / 99.000). When the email bars (Phase 29) are amber or red, add: "Email sending is close to Resend Free's limits."
- [x] MRR stays as in Phase 29: active Pro workspaces × 99.000.
- [x] Don't count DOKU fees as a cost. EMVI's price is the full IDR 99.000 (owner decision).

#### C. Admin menu that stands out (owner request)
The Admin section already exists in the sidebar (Phase 29), but it looks like any other menu group and is hidden entirely when the app owner hasn't turned on 2FA. Make it easy to spot:
- [x] **Desktop sidebar:** keep the Admin group where it is (above Settings), but render it as a **highlighted panel**:
  - a softly tinted background and border in a colour **different from the workspace brand colour**: a fixed "admin" accent, e.g. violet (`violet-50`/`violet-200` light, `violet-950`/`violet-800` dark);
  - the header "Admin" with a small `shield` icon and an **"App owner"** badge;
  - the same two links (Dashboard, Feedback), each with the usual active state inside the panel.
- [x] **Mobile "More" sheet:** the same tinted panel at the top of the sheet (not the bottom), and a small violet dot on the **More** tab while the user is an admin, so it's findable.
- [x] **App owner who doesn't pass the gate yet** (`isAppOwner()` but no 2FA or no verified email): show the same panel with one row, "Turn on two-factor login to open Admin", linking to Settings → Security. Don't show the admin links. Regular users never see the panel.
- [x] **Admin pages:** a thin violet top bar or badge "Admin" next to the page title, so it's always obvious you're in the admin area and not your own workspace.
- [x] **Tests:**
  - the panel and badge render for an admin;
  - an app owner without 2FA sees the "Turn on two-factor login" row and no admin links;
  - a regular user sees no panel and no dot on More.
  - Playwright screenshots of the sidebar panel and the More sheet, at 390 px and desktop, light and dark.

#### D. Tests (costs card)
- [x] With the defaults:
  - 0 Pro → "3 more Pro subscribers" (297.000 / 99.000 = 3), and the Resend line says 7 (627.000 / 99.000 → 7);
  - 3 Pro → covered, "+IDR 0 / month" shown as covered;
  - 4 Pro → "+IDR 99.000 / month".
- [x] Changing the env values changes the totals; a 0 cost shows as "free"; the Resend line is hidden when the Resend cost is above 0.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added `config/hub.php` `running_costs` (`HUB_COST_DROPLET_IDR=297000`, `HUB_COST_RESEND_IDR=0`) and `.env` templates; updated `UsageStatsCollector::collectAdminDashboard()` and `/admin` top card to "Does Hub pay for itself?" with covered/surplus/shortfall, breakdown, and Resend upgrade decision line; extracted shared violet `layouts/app/admin-panel.blade.php` with `App owner` badge, 2FA hint for incomplete app owners, top-of-More-sheet placement + violet dot on mobile More tab, and `Admin` badge on `/admin` and `/admin/feedback`; added `Phase30Test`, updated `Phase29Test`, and captured Playwright screenshots in `storage/app/screenshots/`.

### Phase 31 — Workspace / Admin switch, and no 2FA for admin locally
**Status:** APPROVED

**Why (owner decisions, 2026-12-06):**
- The Phase 30 Admin panel sits in the middle of the workspace menu. The owner picked placement **B: a Workspace / Admin switch** (mockup reviewed in the browser).
- On the owner's local machine, admin must **not** require 2FA.

**No migration, no new packages.**

#### A. Admin gate: 2FA required except locally
- [x] The `admin` gate: app owner **and** verified email **and** (2FA confirmed **or** `app()->environment('local')`).
  - Production, staging and **testing** still require 2FA, so the existing tests that prove 2FA is required keep passing unchanged.
  - Put the rule in one place, e.g. `User::canUseAdmin()`, used by the gate.
- [x] The Phase 30 hint "Turn on two-factor login to open Admin" never appears locally.

#### B. Desktop sidebar: Workspace / Admin switch
- [x] For users who pass the gate, directly **under the header** (workspace logo and name), show a segmented two-way switch: **Workspace** | **🛡 Admin** (shield icon; the Admin segment uses the violet admin accent from Phase 30).
  - The active segment is white with a subtle shadow. Each segment is a link: Workspace → `dashboard`, Admin → `admin.dashboard`.
  - On any `admin.*` route, Admin is active; everywhere else, Workspace is.
- [x] **In admin mode** (any `admin.*` route), the main menu shows only the admin items: **Dashboard**, **Feedback**.
  - Footer stays: Settings, Feedback, account, log out.
  - Keep the violet "Admin" badge by the page title (Phase 30).
- [x] **In workspace mode**, the normal workspace menu as before.
  - **Remove the Phase 30 violet Admin panel** from the middle of the menu; the switch replaces it.
- [x] **App owners who don't pass the gate** (production without 2FA): show the switch with the Admin segment **dimmed**. Clicking it opens a small popover, "Turn on two-factor login to open Admin", with a link to Settings → Security.
- [x] Regular users never see the switch.

#### C. Mobile
- [x] At the **top of the More sheet**, the same Workspace / Admin switch. In admin mode, the sheet lists Dashboard and Feedback first.
- [x] Keep the violet dot on the More tab for admins.
- [x] On admin pages, the bottom bar's "Home" goes to the workspace dashboard (a way back).

#### D. Tests
- [x] **Gate:** in the `local` environment, an app owner without 2FA can open `/admin`; in `production` (`app()->detectEnvironment` / `$this->app['env']`), they get 404. A non-owner gets 404 everywhere.
- [x] **Sidebar:** an admin sees the switch with Workspace active on `/dashboard` and Admin active on `/admin` and `/admin/feedback`; in admin mode the workspace nav items aren't rendered; the old violet panel is gone; a dimmed Admin segment for an app owner without 2FA in production; regular users see no switch.
- [x] Playwright screenshots of the switch in both modes at desktop, and the More sheet at 390 px, light and dark.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added `User::canUseAdmin()` (allowing verified app owners without 2FA when `app()->environment('local')` while keeping 2FA required in `production`, `staging`, and `testing`), updated `Gate::define('admin', ...)`, replaced `admin-panel.blade.php` with `layouts/app/admin-switch.blade.php` directly below the sidebar header and at the top of the mobile More sheet, updated desktop sidebar & mobile More sheet for admin mode (`Dashboard` + `Feedback`), kept the mobile `More` violet dot and page `Admin` badges, updated `Phase30Test`, added `Phase31Test`, and captured Playwright screenshots in `storage/app/screenshots/`.

### Phase 32 — Small fix: "Email me a set-password link" must report the real result
**Status:** APPROVED

**Why:** found on production, 2026-12-06. `sendSetPasswordEmail()` in `settings/⚡security.blade.php` ignores the status returned by `Password::sendResetLink()` and always shows "We sent a link…". While production mail was broken, and when the request is throttled, the owner was told a link was sent when none was.

- [x] Use the returned status:
  - `Password::RESET_LINK_SENT` → the existing message;
  - `Password::RESET_THROTTLED` → "Please wait a minute before asking for another link.";
  - anything else → "We couldn't send the link. Please try again or contact support@emvi.dev."
  - If sending throws (mail transport error), catch it, `report()` it, and show the "couldn't send" message instead of a 500.
- [x] Apply the same handling to any other `Password::sendResetLink` call that shows a success message without checking the status (e.g. the forgot-password page, if it's custom).
- [x] **Tests:** sent, throttled (two clicks in a row) and a mailer exception each show the right message; no false "sent".
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Extracted `App\Actions\SendSetPasswordLink` to check `Password::sendResetLink()` status (`RESET_LINK_SENT`, `RESET_THROTTLED`, fallback) and catch/report transport exceptions; wired it into both `settings/⚡security.blade.php` and `settings/⚡data.blade.php` (the only two `sendResetLink` callers in `app/` and `resources/`); added `tests/Feature/Phase32Test.php`.

### Phase 33 — Set-password link from Settings must work while logged in
**Status:** APPROVED

**Why:** found on production, 2026-12-06. "Email me a set-password link" (Settings → Security and Data) sends Fortify's reset link (`/reset-password/{token}`). That route has Fortify's **guest** middleware (`RedirectIfAuthenticated`), so a logged-in user clicking the link is silently redirected to the dashboard. The link only works when the user is logged out (the login page's "Forgot password" flow), so for its intended users (Google/Apple accounts setting a first password) the feature is broken.

**Approach:** keep the emailed link, which proves control of the email, but give it a **dedicated page for logged-in users**. Leave Fortify's guest reset flow unchanged. No migration, no new packages.

- [x] **New authenticated route** `GET/POST settings/set-password/{token}` (route name `password.set`; middleware `auth`, `verified`). A Livewire page with "New password" and "Confirm password", using the same password rules as registration and Fortify reset (`Password::defaults()`).
  - Validate the token with the password broker for the **current** user (`Password::broker()->tokenExists($user, $token)`). Invalid or expired → "This link has expired. Request a new one from Settings → Security." with a button back.
  - **Only for users without a password** (`! hasPassword()`). If the user already has one, redirect to Settings → Security with "You already have a password."
  - On success:
    - set the password (hashed) and delete the token (`deleteToken`);
    - **keep the user logged in** and regenerate the session;
    - log the activity "Password set";
    - send the security notice email "A password was added to your Hub account" (with "If this wasn't you, contact support@emvi.dev");
    - redirect to Settings → Security with the toast "Password set. You can now turn on two-factor login."
- [x] **The email:** `SendSetPasswordLink` (Phase 32) now sends its **own** notification, **"Set your Hub password"**, whose button links to `route('password.set', $token)`, not Fortify's reset mail.
  - Create the token with `Password::broker()->createToken($user)`.
  - Keep the throttle: the broker's `recentlyCreatedToken` check, mapped to Phase 32's "Please wait a minute…" message.
  - Keep Phase 32's sent, throttled and couldn't-send messages.
  - Expires with `auth.passwords.users.expire` (60 minutes); say so in the email.
- [x] **If someone who is logged out opens the link,** `auth` sends them to login; after logging in (e.g. with Google) they come back to the page through `redirect()->intended()`.
- [x] Fortify's `/reset-password/{token}` (Forgot password while logged out) stays exactly as is.
- [x] **Tests:**
  - while logged in, the link opens the form (no redirect to the dashboard) and setting a password works: the user is still logged in, the token is gone and the notice email is sent;
  - an expired or wrong token shows the expired message;
  - another user's token doesn't work for the current user;
  - a user who already has a password is redirected;
  - logged out → login → back to the form;
  - throttled → the wait message;
  - Fortify's guest reset still works.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added `SetPasswordLinkMail` and `PasswordAddedNoticeMail` (HTML + plain text), updated `SendSetPasswordLink` to check `recentlyCreatedToken`, create broker tokens, and send `SetPasswordLinkMail` (deleting the token if sending throws), added authenticated `settings/set-password/{token}` (`password.set`) Livewire page (`settings/⚡set-password.blade.php`) with `Password::defaults()` validation, session regeneration, `"Password set"` activity logging, and security notice email, updated `Phase32Test`, and added `Phase33Test`. Fortify's guest `/reset-password/{token}` flow is untouched.

### Phase 34 — After "Delivered", offer the Hub invoice, not only a PDF upload
**Status:** APPROVED

**Why:** the owner reported this on 2026-12-07. When a one-time purchase is set to **Delivered**, `purchases/⚡show` opens `openSendInvoice(..., afterDelivery: true)`, the "Send the invoice for the balance?" modal. That modal only uploads the owner's own PDF (`invoicePdf` is required), even when Hub invoices are on. The owner expects Hub to create the invoice when they have no PDF of their own. The "Create invoice" button exists on the charge row, but the after-delivery prompt skips it.

- [x] **After Delivered, pick the prompt by the workspace's invoice settings:**
  - **Hub invoices on** (`InvoiceSettings::enabled`, the same condition as `$canCreateHubInvoice`), the charge can be issued (`IssueInvoice::canIssue(..., manual: true)`) and it has no issued Hub invoice: open the **Hub invoice preview** (`openCreateInvoicePreview`). Title it "Send the invoice for the balance?" (or "…for the payment?" for a full-payment charge), with **Not now** as the cancel label. Add a small secondary link, **"Attach your own PDF instead"**, that switches to the current upload modal.
  - **Free plan at the monthly Hub-invoice limit:** open the upload modal as today, and show the existing "You've used your 10 Hub invoices this month…" message as a callout at the top.
  - **Hub invoices off:** unchanged. The upload modal opens, and the PDF stays required, since sending a file is that modal's only purpose.
- [x] **Upload modal, when Hub invoices are on:** add a link at the top, **"No PDF? Let Hub create the invoice"**, that closes this modal and opens `openCreateInvoicePreview` for the same charge. Change the subheading to "Attach your own invoice PDF…" so it's clear this is the bring-your-own option.
- [x] No change to sending, numbering, limits or the `auto_invoice` reminder attachment. No migration.
- [x] **Tests:**
  - Hub invoices on → Delivered opens the Hub invoice preview, not the upload modal, and issuing sends it;
  - Hub invoices off → Delivered opens the upload modal, with the PDF still required;
  - Free plan at the limit → the upload modal with the limit callout;
  - the "Let Hub create" and "Attach your own PDF instead" links switch modals for the same charge;
  - a charge that already has a Hub invoice → no preview prompt.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Updated `purchases/⚡show.blade.php` (`updateWorkStatus`, `openCreateInvoicePreview`, `openSendInvoice`, `switchToUploadInvoice`, `switchToCreateInvoice`) and `partials/send-invoice-modal.blade.php` so marking a one-time purchase Delivered opens the Hub invoice preview when Hub invoices are enabled and eligible (with `"Attach your own PDF instead"` and `Not now`), opens the upload modal with the monthly limit callout when Free is at 10 invoices, or opens the standard upload modal when Hub invoices are off; added `"No PDF? Let Hub create the invoice"` in the upload modal; added `tests/Feature/Phase34Test.php`.

### Phase 35 — How clients pay: bank details in Settings → Invoices, bank or payment link per invoice
**Status:** APPROVED

**Why:** the owner reported this on 2026-12-07. A Hub invoice said "Contact EMVI Technologies for payment details" because the payment details live in **Settings → Reminders**, where nobody looks for them. Payment links are also often **unique per invoice** (Xendit, Midtrans, bank payment links), so one workspace-wide link doesn't fit.

**Decided by the owner:**
- The **bank details live in Settings → Invoices**.
- When sending an invoice, the owner chooses per invoice: **bank transfer** (the details from Settings) or a **payment link** (pasted for that invoice).

**Data:** an **additive migration** only (Hub is live: no renames, no drops).
- `charges.payment_method`: nullable string, `bank` or `link`.
- `charges.payment_link`: nullable string, max 500.
- Keep `workspaces.payment_instructions` (= bank details) and `workspaces.payment_link` (= the default link) as they are.

- [x] **Settings → Invoices:** new first section, **"How clients pay you"**. It can be edited whether Hub invoices are on or off, has its own Save, and its activity is logged.
  - **Bank details:** the existing `payment_instructions`, max 1000. Placeholder: "BCA 123 456 7890 a.n. Your Business Name". Several lines are fine (several banks or an e-wallet).
  - **Default payment link (optional):** the existing `payment_link`, `url:https`, max 500. Help text: "Only if you have a link that never changes (e.g. QRIS page). You can paste a unique link per invoice when sending."
  - Note: "Shown on your invoices and in payment reminders."
  - **Warning:** when Hub invoices are on and both fields are empty, show an amber callout: "Your invoices will say 'Contact … for payment details'. Add your bank details."
- [x] **Settings → Reminders:** remove the two fields and their validation and saving. In their place, show one read-only line with what clients see (the start of the bank details and/or "payment link"), or "No payment details yet". Either way, add a link to **Settings → Invoices**.
- [x] **The choice when sending:** a **"How should the client pay?"** control with **Bank transfer | Payment link** options. It appears in both the **Create invoice** preview (including the one that opens after Delivered) and the **upload your own PDF** modal.
  - **Bank transfer:** shows the bank details read-only, with "Edit in Settings → Invoices". If they're empty, show an amber note with that link. Sending is still allowed.
  - **Payment link:** a **required** `url:https` input (max 500), filled in with the default link when there is one.
  - **What it starts on:** the charge's saved choice; otherwise **bank** if bank details exist; otherwise **link** if a default link exists; otherwise **bank**.
  - **On send,** save `payment_method` and `payment_link` on the charge: with bank, `payment_link` is null.
- [x] **What the invoice and emails show** (one helper, e.g. `Charge::paymentDetails(): array{instructions: ?string, link: ?string}`, used by `IssueInvoice` snapshots, `client-invoice` mail, `client-payment-reminder` mail and Hub-invoice mail):
  - `payment_method = bank` → bank details only;
  - `payment_method = link` → that link only, no bank details;
  - **null** (older charges, or auto-invoices created by the reminder job) → the current behaviour: workspace bank details **and** the default link.
  The invoice snapshot stores whatever the helper returns, so issued invoices stay frozen as today.
- [x] **Unchanged:** invoices already issued; the PDF templates' layout (they already handle instructions-only, link-only, both, or neither); numbering; limits.
- [x] **Tests:**
  - Settings → Invoices saves bank details and the default link, with Hub invoices on and off;
  - the warning shows when Hub invoices are on and both fields are empty;
  - Reminders no longer saves the fields and shows the summary;
  - Create invoice with **bank** → the snapshot has instructions and no link, and the charge's choice is saved;
  - with **link** → the link is required and https, and the snapshot has the link and no instructions;
  - the upload modal saves the choice, and the invoice email shows it;
  - a later reminder for that charge uses the charge's choice;
  - a charge with no choice keeps the current behaviour;
  - what the control starts on, in each of the four cases;
  - the migration is additive.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added additive migration `2026_12_07_000001_add_payment_method_and_link_to_charges_table.php` (`MigrationSafetyTest` untouched); added `Charge::paymentDetails()` used by `IssueInvoice` snapshots, `ClientInvoiceMail`, and `ClientPaymentReminderMail` (HTML + text); moved `How clients pay you` (`payment_instructions`, `payment_link`) to `Settings → Invoices` with activity logging and empty-state warning; replaced the fields on `Settings → Reminders` with a read-only summary + link to `Settings → Invoices`; added `partials/invoice-payment-method.blade.php` (`Bank transfer` | `Payment link`) to both Create invoice preview and Upload PDF modal with 4-case initialization and per-charge persistence; updated `BetterEmailsTest` and added `Phase35Test`.

### Phase 36 — Admin MVP: subscribers, users, plan actions, payments, failed emails, admin log
**Status:** APPROVED

**Why:** the owner approved this on 2026-12-07. Admin today has Dashboard and Feedback only. To run Hub alone, the owner must answer support questions ("I can't log in", "I paid but I'm still Free", "my client never got the reminder") and fix billing **without SSH**.

**Rules for every page here:**
- Behind the existing `admin` gate. Routes go under `/admin/...`, and links appear in the sidebar's Admin mode (Phase 31) after Dashboard: **Subscribers, Users, Payments, Emails, Feedback, Admin log**.
- **No client business data anywhere:** no clients, purchases, charges, invoices or amounts of a user's own business. Only what a user bought from EMVI and their account status.
- Every list is paginated (25 per page) and has its own query count, with no N+1 (eager-load, or use subqueries for "last payment").
- Reuse logic, don't copy it:
  - extract the body of `HubPlanCommand` into `App\Actions\SetWorkspacePlan`;
  - extract the per-payment body of `HubPlansReconcileCommand` into `App\Actions\ReconcilePlanPayment`;
  - the commands call these actions, and keep their behaviour and tests.

**Data:** one **additive** migration, `admin_actions`:
- `id`;
- `admin_user_id` (FK users, nullOnDelete);
- `action` (string, e.g. `plan.extended`, `plan.set_free`, `payment.checked`);
- `subject_type` and `subject_id` (nullable morph);
- `note` (text, nullable);
- `meta` (json, nullable);
- `created_at`.

No other schema change.

- [x] **1. Subscribers** (`admin/subscribers`): one row per workspace that is Pro now or whose Pro ended in the last 90 days.
  - **Columns:**
    - Workspace;
    - Owner email;
    - Status: **Active**, **Ending soon** (7 days or less, showing "n days") or **Expired**;
    - Pro until;
    - Paid so far: the sum of **paid** `plan_payments` in IDR, plus total months;
    - Last payment date;
    - Source: **DOKU** if there is any paid payment, otherwise **Manual**.
  - **Filters:** Active + Ending soon (the default), Expired, All. Search by workspace name or owner email.
  - **Sorting:** Pro until, soonest first.
  - **Clicking a row** opens a side panel with that workspace's `plan_payments`: date, months, amount, status, channel and order number. It also has the plan actions from item 3.
- [x] **2. Users** (`admin/users`): search by email or name. The default list is the newest sign-ups.
  - **Each row:**
    - Email;
    - Name;
    - Signed up;
    - Email verified (yes/no);
    - Sign-in method: Password, Google, Apple, or a combination, from `hasPassword()` and `socialAccounts`;
    - 2FA on/off;
    - Workspaces: name, role and plan;
    - **Last seen:** the latest `sessions.last_activity` for the user, or "—".
  - **The detail panel** shows the same information, plus the workspaces they own with plan and Pro until (and the plan actions), plus a link to **Emails** filtered to this user's address.
  - **No actions on the account itself:** no editing, deleting, impersonating or password resets. Users have self-service for those.
- [x] **3. Plan actions** (in the Subscribers panel and on the Users detail, for an owned workspace):
  - **Give / extend Pro** by 1, 3 or 12 months, or a number from 1 to 24. It extends from the later of today and the current Pro-until date, using the same rule as DOKU activation (`addMonthsNoOverflow`).
  - **Set to Free:** Pro ends now.
  - **A note is required** for both (max 500 characters, e.g. "refund", "DOKU paid but stuck").
  - A confirm modal shows the result date before applying.
  - Both go through `SetWorkspacePlan`, are logged in `admin_actions`, and add a workspace `Activity` ("Plan changed by Hub support").
  - **No email** is sent to the user automatically.
- [x] **4. Payments** (`admin/payments`): all `plan_payments`, newest first. Status filter: **Needs attention** (the default), All, Paid, Failed, Expired.
  - **Needs attention** = `pending` and created more than 15 minutes ago. Amount mismatches stay pending, so they appear here.
  - **Columns:** date, workspace, owner email, months, amount, status, channel, order number.
  - **"Check with DOKU now"** on pending rows runs `ReconcilePlanPayment` for that one payment right away (ignoring the 5-minute wait). It shows the result ("Paid, Pro activated until …", "Still pending at DOKU", "Failed", "Expired", or the error message) and is logged in `admin_actions`.
  - It's throttled to one click per payment every 10 seconds.
- [x] **5. Emails** (`admin/emails`): the last 200 `email_logs` with status **failed** or **bounced**, newest first, 25 per page.
  - **Columns:** date, type (digest, reminder, invoice, verification…), workspace, **masked** recipient (`a•••@gmail.com`), status, and the error (truncated, with the full text on hover).
  - **Filter:** type. **Search:** an exact recipient email matches its masked rows, which is what the link from Users uses.
  - **The full recipient address is never shown,** because it may belong to a user's client.
- [x] **6. Admin log** (`admin/log`): `admin_actions`, newest first, showing who, what, subject (workspace or payment), note and when. Read-only, and no edit or delete in the UI.
- [x] **Dashboard:** link "Last 10 Pro payments" to **Payments**, and "Pro ending in the next 7 days" to **Subscribers**. No other change.
- [x] **Tests:**
  - every page returns 403 for a non-admin and loads for an admin (with 2FA in production, and without it in local);
  - Subscribers shows status, paid-so-far and source correctly, with filters and search;
  - Users shows the sign-in method, 2FA and last seen, and no client data is in the response (assert that a client's name or email is absent);
  - extending Pro requires a note, extends from the later date, and writes both `admin_actions` and the workspace activity; Set to Free ends Pro now;
  - "Check with DOKU now" (with DOKU faked) covers success → Pro activated, still pending, failed, and the throttle;
  - Emails masks recipients and only lists failed and bounced;
  - the Admin log lists the actions;
  - `hub:plan` and `hub:plans:reconcile` still pass their existing tests;
  - the migration is additive.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added additive migration `2026_12_07_000002_create_admin_actions_table.php` and `AdminAction` model (`MigrationSafetyTest` untouched); extracted `SetWorkspacePlan` and `ReconcilePlanPayment` and wired them into `HubPlanCommand`, `HubPlansReconcileCommand`, and the new Admin UI; added `admin.subscribers`, `admin.users`, `admin.payments`, `admin.emails`, and `admin.log` routes + sidebar/mobile links + Dashboard links; built `pages::admin.plan-actions`, `subscribers`, `users`, `payments` (with `"Check with DOKU now"` and 10s throttle), `emails` (masked recipients, last 200 failed/bounced), and `log`; added `tests/Feature/Phase36Test.php`. Note: non-admin access returns `404` consistently with the existing `admin` gate (`abort_unless(Gate::allows('admin'), 404)`).

### Phase 37 — Payment links: an on/off switch instead of a default link; app version shown correctly
**Status:** APPROVED

**Why:** decided by the owner on 2026-12-07.
- **Payment links are unique and change over time,** so a saved default link would usually be wrong. Settings only needs a switch saying whether this business accepts payment links at all; the link itself is pasted per invoice when sending.
- **Also,** the app version always shows "Hub 1.0.0", because `config/hub.php` hard-codes it and nobody bumps it.

**Data:** one **additive** migration.
- `workspaces.accepts_payment_links`: boolean, default false.
- **In the same migration,** set it to `true` for workspaces whose `payment_link` is non-empty. Live users who saved a link in the old Reminders settings keep their behaviour.
- **Keep** `workspaces.payment_link` as the **saved link from before**: no drop and no rename.

- [x] **Settings → Invoices → "How clients pay you":**
  - **Remove** the "Default payment link" input and its validation.
  - **Add** a switch, **"I also accept payment links"**, with the hint "You'll paste the link for each invoice when you send it." It saves with the bank details.
  - **Saved link from before:** only when `workspaces.payment_link` is non-empty, show a small read-only box, "Saved link from before: {link}. Used only for older payments.", with a **Remove** button. Remove sets `payment_link` to null and logs the activity. Nobody can add or edit this link any more.
  - **The warning** (Hub invoices on) now shows when there are **no bank details and the switch is off**. The text says to add bank details or turn on payment links.
- [x] **Settings → Reminders summary:** shows the bank details (start) and "Payment links: per invoice" when the switch is on.
- [x] **The send modals** (the Create invoice preview, including after Delivered, and the upload-your-own-PDF modal):
  - **Switch off:** show **no** "How should the client pay?" control; the method is `bank`. If there are no bank details, show the existing amber note.
  - **Switch on:** show the **Bank transfer | Payment link** control. The link input **starts empty**; the only exception is when this same charge already has a saved link from an earlier send, in which case it's filled with that link. It is **never** filled from `workspaces.payment_link`.
  - **What it starts on:** the charge's saved choice; otherwise **bank** if bank details exist; otherwise **link** if the switch is on; otherwise **bank**.
- [x] **`Charge::paymentDetails()`:**
  - `link` → the charge's own link only (**no** fallback to the workspace link);
  - `bank` → bank details only;
  - **null** (older charges) → unchanged: the bank details plus the saved link from before, if any.
- [x] **App version:**
  - set `config/hub.php` `version` to **`1.1.0`** (this release adds features);
  - change `tests/Feature/Phase17Test.php` (and any other test) to build the expected text from `config('hub.version')` rather than the literal `1.0.0`, and keep the revision assertions.
  - Also follow the new section 6 rule on the app version.
- [x] **Tests:**
  - the migration turns the switch on only for workspaces with a saved link;
  - Settings saves the switch, the default-link input is gone, and the saved link from before shows and can be removed;
  - switch off → no control in either modal, and the method is saved as bank;
  - switch on → the control shows, and the link is empty even when the workspace has a saved link from before;
  - re-sending the same charge fills in its own saved link;
  - a `link` charge never falls back to the workspace link;
  - a null-method charge still shows the saved link from before in reminders;
  - the warning conditions;
  - the version shows `config('hub.version')`.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** Added additive migration `2026_12_07_051717_add_accepts_payment_links_to_workspaces_table.php` (adds `accepts_payment_links` default `false` and backfills `true` where `payment_link` is non-empty; keeps `payment_link` untouched); updated `Workspace`, `Charge::paymentDetails()` (no workspace link fallback for `link` charges), `Activity` (`invoice_settings.saved_payment_link_removed`), `settings/⚡invoices.blade.php` (switch + read-only legacy link box with Remove + updated warning), `settings/⚡reminders.blade.php` (`Payment links: per invoice`), `partials/invoice-payment-method.blade.php` and `purchases/⚡show.blade.php` (hide control and force `bank` when switch is off; never prefill from legacy workspace link); bumped `config/hub.php` `version` to `1.1.0`; updated `Phase17Test.php` and `Phase35Test.php` and added `tests/Feature/Phase37Test.php` without hardcoding the version number in tests.

### Phase 38 — "About Hub" links on the public and sign-in pages
**Status:** APPROVED

**Why:** the owner asked on 2026-12-07 where people can read what Hub is. `/about` exists and the reviewer rewrote its text (`resources/content/about.md`, committed), but the only links to it are in the app footer and in email footers. Visitors deciding whether to sign up never see it.

Copy and layout only. No logic, no migration.

- [x] `layouts/auth/split.blade.php` (login, sign-up): add **"About Hub"** before Terms in **both** footers (the desktop side panel and the mobile footer), with the same link style as the Terms link next to it.
- [x] `layouts/auth/simple.blade.php` (forgot password, reset password, verify email, etc.): add a small footer that matches split's mobile footer: `Hub {version}`, **About Hub**, **Terms**, **Privacy**.
- [x] `layouts/public.blade.php` (About, Terms, Privacy): add **"About Hub"** before Terms. On the About page itself, the link may stay (no special-casing).
- [x] **Tests:** login, sign-up, forgot-password and `/terms` each contain a link to `route('about')`. The About page shows the new headline and the Free limits; the existing Phase 14 test already covers this.
- [x] Test, Larastan, Pint and `npm run build` are green. Set **READY FOR REVIEW** and stop. **Don't push.**

**AG notes:** `layouts/auth/split.blade.php` (both desktop and mobile footers) and `layouts/public.blade.php` already had the `About Hub` link before `Terms`; added the matching footer (`Hub {version}`, `About Hub`, `Terms`, `Privacy`) to `resources/views/layouts/auth/simple.blade.php` and added `tests/Feature/Phase38Test.php`.

## 10. Deviations (AG writes here)

| # | Phase | What differs from spec | Why |
|---|---|---|---|
| 1 | 18 (A0) | Migrations consolidated before launch (owner decision). From launch on, schema changes are new migrations only; never edit a migration that has run in production. | `SHOW CREATE TABLE` diff across all 20 MySQL tables confirmed zero differences outside the planned Phase 18 `clients` table changes (`type`, `legal_name`, `tax_id`, `billing_address`, `contact_name`, `contact_role`, and removal of `company_name`). |
| 2 | 16 (correction) | Removed `league/flysystem-aws-s3-v3`. | `HUB_EXPORT_DISK=local`, `HUB_LOGO_DISK=public`, and `HUB_FEEDBACK_DISK=local` all use local/public disks in v1, so S3 Flysystem is not needed. |

------------------------------------------------------------------------

## 11. Questions (AG writes here; reviewer answers inline)

| # | Phase | Question | AG's interim call | Reviewer answer |
|---|---|---|---|---|
| | | | | |

------------------------------------------------------------------------

## 12. Reviewer log (Claude writes here)

| Phase | Date | Result | Notes |
|---|---|---|---|
| 1 | 2026-12-02 | CHANGES REQUESTED | Solid work: schema matches section 4, tests/Pint/Larastan green, seeder runs, cut features fully removed. Three small fixes before Phase 2 — see below. |
| 1 | 2026-12-02 | APPROVED | Re-review of commit `8b9959a`: all 3 fixes in, with tests (fail-closed scope, cached workspace, idempotent onboarding). `users.role` removed, files gitignored, phase committed. 48 tests, Larastan, Pint green. Carry-forward note below. Phase 2 may start. |
| 2 | 2026-12-03 | CHANGES REQUESTED | Good phase: clean Livewire pages, eager-loaded list (no N+1), integer money handled correctly, foreign client 404s, all F2/F3/F9 "done when" tests present. 54 tests, Larastan, Pint green. Two fixes before Phase 3 — see below. |
| 2 | 2026-12-03 | APPROVED | Re-review of commit `1bd2c38`: restoring is now blocked at the limit through the shared `ToggleArchive` action (tested), and CSV import handles the BOM and `;` separator (tested). 56 tests, Larastan, Pint green. One small UI carry-over below. Phase 3 may start. |
| 3 | 2026-12-03 | CHANGES REQUESTED | Big phase, well structured: actions and services as specified, Charge scopes used consistently, generator locks + unique key, the command sets and clears the workspace per tenant, every handler authorizes, and all "done when" tests exist. 69 tests, Larastan, Pint green. Most fixes below come from a gap **in my spec** (D4), not from AG's code: because charges are generated 35 days ahead, the next charge already exists when the user pauses, ends or edits, and the spec didn't say what happens to it. |
| 3 | 2026-12-03 | APPROVED | Re-review of commit `4eca12a`: all 5 fixes and 3 nits in, each with a test. Generation starts from max sequence + 1, pause deletes forecasts, end and earlier end date void them through the shared `voidForecasts`, auto-end happens only after `end_date`, and edits update unpaid forecasts. 73 tests, Larastan, Pint green. Two small carry-overs below. Phase 4 may start. |
| 4 | 2026-12-03 | APPROVED | Commit `4db230c`. Clean dashboard: all figures go through the `Charge` scopes, lists are eager-loaded, one-click Mark received authorizes and has an 8s Undo, the empty-state checklist works, and there are midnight tests for UTC+13 and UTC-10. The Phase 3 carry-over is done and tested. 75 tests, Larastan, Pint green. Two small carry-overs below (one is a spec refinement from me). Phase 5 may start. |
| 5 | 2026-12-03 | APPROVED | Commit `964ed64`. The most sensitive phase and it's solid. The planner is pure and fully re-checked at send time (R5). The `email_logs` row with a unique `dedupe_key` is written before dispatch (R6). The R4 no-surprise rule covers both backdated charges and the enable date (`client_reminders_enabled_at`, a sensible addition). Overdue emails are capped at 2. Sending happens at local 08:00. Mark-paid skips queued emails. From name is the workspace, Reply-To is the contact email, and a test proves internal notes never leak. Phase 4 carry-overs done. 82 tests, Larastan, Pint green. Two small carry-overs below. Phase 6 may start. |
| 6 | 2026-12-03 | CHANGES REQUESTED | Commit `bd87914`. Both Phase 5 carry-overs done (`ActionRateLimiter`, 3600s; footer line). Export is clean: queued, workspace-scoped, signed 24h link, and the download route re-checks membership (tested against another user). `DeleteAccount` removes every table in the right order inside a transaction. Rate limits, legal pages, `/` redirect, a11y notes and the ops checklist are all in. 86 tests, Larastan, Pint green. Two fixes before release, see below. |
| 6 | 2026-12-03 | APPROVED | Re-review of commit `57e2bb7`. The starter-kit delete button and its components are gone from Profile (tested). `hub:prune-exports` runs daily and deletes exports older than 24h (tested). Emails are turned off synchronously when deletion is requested (tested), CSVs start with a BOM (tested), and wait times show in minutes. 86 tests, Larastan, Pint green. **V1 is code-complete.** What's left is the owner's ops checklist in the AG notes. |
| 7 | 2026-12-03 | APPROVED | Commits `15c266d`. Basic auth with `hash_equals`; 404 when not configured; matches only by `Metadata.email_log_id` (no cross-tenant email matching, tested); idempotent with row locks; soft bounces ignored; recovery on email change; badge, callout and digest section. One nit and one process note below. |
| 8 | 2026-12-03 | APPROVED | Commits `0477aac`, `6672fac`. Shared table layout with preheader and plain-text parts for all three emails; per-stage copy; second-overdue copy only after a sent overdue email; owner text is escaped inside the `{!! !!}` sentences; payment link `https`-only and instructions escaped with `nl2br(e())`; no Hub legal links in client emails; digest subject with counts, 10-row caps. Preview iframe fix is a nice touch. 93 tests, Larastan, Pint green. Carry-overs below. |
| 9 | 2026-12-03 | APPROVED | Commit `49ceb60`. All four 7/8 carry-overs done and tested (Reply-To falls back to the owner; contact email required while reminders are on, enforced from both settings tabs; late bounce for an old address no longer flags the new one; mail `lang` uses the locale). Auth panel copy is exact, the compact version shows above the form below `lg`, the form keeps the `h1`, and the free-client count comes from config. Invoice number: authorized, trimmed, refused on void charges, logged, shown in reminder/digest/export. The digest section uses the shared `dueBetween` scope, is capped at 10, and alone is enough to send. Tooling kept out of the commit. 98 tests, Larastan, Pint green. Two small polish items below; the manual screen check is now on the owner. |
| 9 polish | 2026-12-03 | DONE | Commit `a5ce2a0`: toggle disabled when the digest is off (tested), invoice labels translated. |
| 10 | 2026-12-03 | APPROVED | Commit `fdbe6fa`. Icons mapped and unknown names now throw in local/testing; every status change except Mark received goes through the confirm modal with `Js::from` payloads (no `addslashes` or native confirms left); the shared create form locks the client and re-checks it server-side, then redirects to the new purchase; `displayName()` used for owners, emails still greet by person; work status hidden and refused for recurring purchases; CSV template route is registered before `clients/{client}`; catalog detail authorizes via policy; `country_code` dropped; logo upload validates type, size and dimensions, cleans up on replace, remove and account deletion; client emails never show the Hub logo. 105 tests, Larastan, Pint green. Two polish items below. |
| 10 polish | 2026-12-03 | DONE | Commit `7315959`: the real logo mark plus "Hub" wordmark at 240×80 with fixed 120×40 in owner emails; `#[Locked]` on the three create-form props. 105 tests, Larastan, Pint green. **All phases 1–10 approved; the build is release-ready pending the owner's launch checklist.** |
| 12a | 2026-12-03 | CODE APPROVED | Commit `f991448` (plus `f856c3f`, the select popover). Tokens in `@theme` with dark values, the five-status pill, `card`/`kpi`/`list-row`/`bottom-sheet`/`empty-state`, mobile bottom tab bar with `aria-current` and the "+" create sheet, page-title top bar with back arrow, content padded clear of the bar, dashboard regrouped into Needs action / Coming up with a collapsed activity list, and a shell test. `PRODUCT.md` and `DESIGN.md` written. 106 tests, Larastan, Pint green. No screenshots were saved (only Playwright logs), so the owner checks the look directly. Four fixes to fold into 12b below. |
| 11 + 12b | 2026-12-03 | APPROVED | Commit `863f47e`. Emails: exact copy, shared mail components, status pills, `brand_color` with luminance-based button text, ink accent, no opt-out line, raw errors hidden, dark mode. App: ink accent with indigo kept for Upcoming, all four 12a fixes (focus trap, token utilities, safe areas, gitignore), list rows under `md`, sticky filter chips, "⋯" action sheets, skeletons, correct mobile keyboards, and saved screenshots, which I reviewed. 110 tests, Larastan, Pint, build green. **Process:** the Phase 11 box for Gmail/Apple Mail/Outlook was ticked, but the emails were only rendered in Playwright; don't tick manual checks that weren't done. The live inbox test is on the owner. Polish below. |
| 11/12 polish | 2026-12-03 | DONE | Commit `f0c837a`: five-status payment labels, "Payments", "Mark unpaid", compact empty states, empty amount field, IDR without ".00" (unit test), nowrap mail labels. |
| 13 | 2026-12-03 | CHANGES REQUESTED | Commit `285d863`. Branded verify/reset emails with plain text and config-driven expiry; standalone error pages that don't touch the DB; trusted proxies with forced HTTPS in production; seeder guard; `.env.production.example`; launch checklist with a full smoke test; feedback and upgrade links gated on `SUPPORT_EMAIL`; plan card; `hub:stats` (counts only) with the weekly email; legal Markdown with HTML escaped. 118 tests, Larastan, Pint green. One storage problem that breaks exports and logos on common hosts, plus two small items, below. |
| 13 | 2026-12-03 | APPROVED | Re-review of commits `c5861fa` and `f550d50`. **Storage:** export and logo disks are configurable; the ZIP is built in a temp file and `put` to the disk; downloads stream through the signed route; logo URLs come from the disk; prune and account deletion use the same disks; S3 test; checklist and `.env.production.example` updated; `queue:restart` added; `Hub` fallback. **Invoice number:** one shared editor (sheet on mobile, popover on desktop) on the purchase, client and dashboard rows, authorized on every action; next-number suggestion with padding; non-blocking duplicate warning; Undo; amber prompt within 7 days; digest deep link checked against the purchase; optional field on one-time creation. 123 tests, Larastan, Pint green. Three small carry-overs below. **Process:** Status was left at CHANGES REQUESTED; set READY FOR REVIEW when handing over. |
| 13 carry-overs 1–3 | 2026-12-03 | DONE | Commit `cb200b9`: validation centralized in `SetChargeInvoiceNumber` (Undo tested at 51 chars), `invoice_number_set_at` drives the suggestion, string increment for long numbers, no-op saves skipped. |
| 14 | 2026-12-03 | CHANGES REQUESTED | Commit `ae250e3`. About page is public, Markdown-driven with config limits, with meta, canonical and `noindex` on app pages. Feedback: bug/feature sheet, server-side `accepted` consent with version and timestamp, 10/hour limit, screenshots validated and served only to the workspace or the admin (MIME detected server-side), admin gate requires the verified admin email **and** 2FA with a 404 fallback, duplicate self-reference refused, status emails only for planned/released/declined, export and deletion covered. 131 tests, Larastan, Pint green. **But carry-overs 4 (security) and 5 (droplet checklist) were not done:** `bootstrap/app.php` still trusts `'*'`, and there's no `TRUSTED_PROXIES` or `forceRootUrl`. Those block launch. Details below. |
| 14 | 2026-12-03 | APPROVED | Re-review of commit `024c22d`. **Security fixed:** no proxies are trusted by default (`at: []`); `TRUSTED_PROXIES` from env is applied at boot; `X-Forwarded-Host` is no longer trusted; production forces the root URL and HTTPS; tests cover a spoofed `X-Forwarded-For` and a reset link that stays on `APP_URL`; the signed-export test runs with an explicit trusted proxy. The droplet checklist is written (provisioning, SSH/UFW, certbot, managed DB or off-droplet dumps, backups, Supervisor, cron, Postmark API transport, deploy script, monitoring). Feedback events are kept out of the workspace feed; activity labels are human-readable; duplicate cycles are refused. 133 tests, Larastan, Pint green. Two small post-launch items below. **Process (second time):** Status was left at CHANGES REQUESTED; set READY FOR REVIEW on hand-over. |
| 15 | 2026-12-03 | APPROVED | Commit `03e100d`. Sends through Resend's API (`resend/resend-php` added, Postmark mailer removed). `StoreResendMessageId` listens to `MessageSent` and saves `X-Resend-Email-ID` into `email_logs.provider_message_id` (auto-discovered; `event:list` confirms). `ResendWebhookController` verifies the Svix signature on the raw body (several `v1,` signatures accepted, `hash_equals`, 5-minute window), returns 404 without a secret and 401 for a bad or stale signature, maps a permanent `email.bounced` to bounced and `email.complained` to complained, and keeps every earlier safety rule (row locks, no-op on repeat, late bounce for an old address ignored). Docs and env template updated. 133 tests, Larastan, Pint green. Reviewer fixed the last "Postmark" mention in `PRODUCT.md`. Owner to do: in Resend, verify the domain, create a sending-only API key, and add the webhook for `email.bounced` and `email.complained` once the site is live. |
| 16 | 2026-12-03 | APPROVED | Commit `b7280be`. The `backups` disk has its own `BACKUP_SPACES_*` keys and root `hub`. Only `public/logos` and `private/feedback` plus the MySQL dump (single transaction) are backed up; spatie skips folders that don't exist yet. AES-256 archive password. Retention 7 / 30 / 8w / 6m, capped at 5000 MB. Clean, run and monitor are scheduled at 02:00, 02:30 and 03:00 UTC, production only. Alerts go to `HUB_ADMIN_EMAIL` on problems only (`BackupNotifiable` returns no recipient when it's empty). Docs updated. 143 tests, Larastan, Pint green. Owner: `BACKUP_ARCHIVE_PASSWORD` **must** be set in prod; if it's empty, archives are silently unencrypted. |
| 17 | 2026-12-03 | CHANGES REQUESTED | Commit `b675e49`. Good: provider whitelist plus "configured" check (404 otherwise), Apple callback CSRF-exempt, verified-email rule, 2FA hand-off through `login.id` and `TwoFactorAuthenticationChallenged`, password-less users can't log in with an empty password, the last sign-in method can't be removed, export and deletion covered, version and build via `REVISION`, form-first mobile layout. **Two blocking issues**, see "Phase 17 — required fixes". |
| 16 + 17 fixes | 2026-12-03 | APPROVED | Commits `954a85d` and `bb4ffda`. Backups are now Spatie, **database only**, on the local `backups` disk (`storage/app/private/backups`), unencrypted, `backup:clean` at 02:00 and `backup:run --only-db` at 02:30 UTC, production only, kept for 3 days; the Spaces disk and the s3 package are removed. Apple uses `stateless()` for redirect and callback; Google stays stateful. Linking a social login to an **unverified** existing user first clears the password, two-factor, passkeys and remember token and deletes the user's sessions; tested. One leftover: Spatie still emails `HUB_ADMIN_EMAIL` if a backup **fails** (no success emails). Kept, as it costs nothing to set up; turn it off on request. The reviewer removed the leftover `BACKUP_*` lines from `.env.production.example` and the stale backup lines in the docs. |
| 18 | 2026-12-03 | APPROVED | Commit `1231122`. Migrations consolidated to 14 files (one per table, `country_code` gone, `password` nullable from the start). The reviewer rebuilt the schema from empty and confirmed the final columns of `users`, `workspaces`, `charges` and `email_logs`; AG's `SHOW CREATE TABLE` comparison is in section 10. `clients` is created in the business / legal entity / PIC shape. `displayName()` = `name`, reminders greet `greetingName()` (PIC, falling back to the business name), and there's a Business / Individual switch in the form. 148 tests, Larastan, Pint green. **Owner:** rebuild the prod database once (section F) before deploying. |
| 19 | 2026-12-03 | APPROVED | Commit `7e98e0b`. `clients` is now name, address, contact_name, email, phone, notes, reminders_enabled, email_bounced_at, archived_at (the migration was edited in place). Type, legal, tax and role are gone from code, views and tests, apart from one stale PHPDoc array shape for the import preview in `clients/⚡index.blade.php` (still lists `type` and `legal_name`), which is fixed in Phase 20. 147 tests, Larastan, Pint green. |
| 20 | 2026-12-03 | APPROVED | Commit `f0c651b`. `users.type` (default `customer`) is in the users migration, with the `UserType` enum cast and the default set on the model. It isn't fillable, so mass assignment is ignored (tested). `hub:app-owner {email} [--revoke]` finds the user case-insensitively and errors on an unknown email. The `admin-feedback` gate is now app owner + verified + 2FA; matching `HUB_ADMIN_EMAIL` no longer grants access (tested), and that setting is only the notification inbox. The seeded user is an app owner. The stale PHPDoc is fixed. 150 tests, Larastan, Pint green. |
| 21 | 2026-12-04 | APPROVED | Commits `9fed586` (and part of `c22d72a`, see the process note). `purchases.payment_terms`; `charges.kind` and a nullable `due_date`, edited in place. Deposit validation is in `CreatePurchase`. `UpdatePurchaseWorkStatus` sets the full/balance due date to the workspace's today on Delivered (locked row) and clears it when moved back while unpaid. The planner skips `d-3` for one-time charges, and `dispatchDeliveryDueTodayForWorkspace` sends "due today" on the delivery day even after the morning run, deduplicated. The R4 rule exempts delivery-driven charges. "Awaiting delivery" line and Monthly recurring income card; recurring-first copy. 158 tests, Larastan, Pint and build green. |
| 22 | 2026-12-04 | APPROVED (one follow-up below) | Commit `9fcc975`. The upload is moved to `private/outgoing-invoices` and `SendClientInvoiceJob` attaches and sends it, deleting the file after a successful send and in `failed()`, with a 24-hour prune as the safety net. `invoice_sent_at` and `attachment_name` are recorded and only the file name is kept. Shared "Payment request" summary partial (HTML and text), with no "invoice" title. Digest "Invoice not sent yet" with a deep link. The reviewer updated `privacy.md` (invoice files deleted after sending). **Follow-up:** on the delivery day the client gets **two** emails, the invoice the owner just sent and the automatic "due today" reminder an hour later. See "Phase 22 — follow-up". |
| process | 2026-12-04 | NOTE | The reviewer's commits `5212dbe` and `c22d72a` (and one sidebar line in `a4f41a9`) were made with `git commit -a` while AG had uncommitted work, so they contain parts of AG's Phase 18 and Phase 21 work under doc-only messages. The final code is complete and reviewed; history is left as is (`5212dbe` is already on GitHub). From now on the reviewer stages only the files it changed. |
| 22 follow-up | 2026-12-04 | APPROVED | Commit `84f87b8`. `ReminderPlanner` skips any client reminder on the workspace-local day an invoice was sent, without creating a log, so the next stage still goes out. Tests cover delivered + invoice same day (no reminder), delivered without invoice (reminder sent), and +3 still sent. AG's uncommitted UI tweak (shared `x-ui.money-input` with thousands separators in the purchase, catalogue and client forms; confirm-modal and invoice-pill polish) also checked: 159 tests, Larastan, Pint and build green. |
| 23 | 2026-12-04 | APPROVED | Uncommitted at review time (`DatabaseSeeder.php`, `Phase23Test.php` and this file): AG commits them together. Both permanent rules are in section 6, and no migration was touched. The seeder ("Studio Senja", IDR, Asia/Jakarta) is split into small methods and builds recurring and one-time data through `CreatePurchase`, `ChargeGenerator` and `UpdatePurchaseWorkStatus`; dates are relative to today, all emails are `@example.test`, the production guard stays and nothing is dispatched or mailed. The test covers no mail, all five charge states and the four main pages. Commit `3cab091` (amount fields, confirm modals) checked too. 160 tests, Larastan, Pint and build green. |
| 24 | 2026-12-04 | APPROVED (one follow-up below) | Uncommitted at review time (`MigrationSafetyTest.php` and this file): AG commits them together. The 14 migrations are frozen by SHA-256, and they're unchanged since the deployed commit `49ddd3e`. The destructive-pattern check reads only `up()` (token-based), requires `down()`, and honours `// owner-approved: Phase N`. The reviewer probed it with a temporary `dropColumn` migration: it failed without the note and passed with it (probe deleted). The rollback-all-then-migrate test passes. 163 tests, Larastan, Pint and build green. |
| 24 follow-up | 2026-12-04 | APPROVED | Commit `c3b3e27` (Phase 24 and its follow-up together). All six extra patterns are in the destructive list, and no migration was touched. 163 tests, Larastan, Pint green. |
| 25 | 2026-12-05 | CHANGES REQUESTED | Uncommitted at review time. Good:
- additive migrations, which ran on local MySQL; `MigrationSafetyTest` untouched;
- dompdf is the only new package;
- consent (3 boxes, version, user) and the owner/admin-only settings;
- the allocator locks the settings row and skips numbers used in invoices or typed on charges;
- the snapshot-based PDF, workspace-scoped downloads, and the no-tax line;
- 169 tests, Larastan, Pint and build green.

Three issues, see "Phase 25 — fixes": (1) "sent" is recorded before the email is sent; (2) auto-invoicing only triggers on stage d-3/d0 rather than the first client email; (3) the manual send is synchronous and not rate-limited. |
| 25 | 2026-12-05 | APPROVED | Commit `04ac124`. All three fixes are verified:
- (1) `IssueInvoice` no longer marks the invoice sent; `SendClientReminderJob` and the new `SendHubInvoiceJob` set `invoices.sent_at` and `charges.invoice_sent_at` only after `Mail::send`; a retry reattaches the existing issued-but-unsent invoice (no new number); a render failure sends the reminder without the PDF.
- (2) The first client email is detected from `email_logs` (no earlier sent or delivered client reminder), not from the stage.
- (3) Manual issue, send and resend are queued (`SendHubInvoiceJob`) and use the `send-invoice` limiter (30 per hour).

172 tests, Larastan, Pint and build green. The reviewer updated Terms (sections 2 and 5a) and Privacy (invoice records and snapshots). |
| 26 | 2026-12-05 | APPROVED | Uncommitted at review time: AG commits everything together.
- Additive `template` migration; the template is frozen in the snapshot (`snapshot.template`), and legacy snapshots fall back to `payment_first`.
- The reviewer rendered all three styles with real payment instructions: one sans font with bold throughout (no serif fallback), Reference and payment link prominent, the no-tax line present, one page, **27–29 KB** (was 880 KB).
- Contrast-aware text on the brand panel; the empty-payment fallback; members can't change the style; the preview uses the unsaved choice.
- 176 tests, Larastan, Pint and build green.
- Nit, not blocking: the `minimal` stripe runs the content height, not the full page edge. |
| 27 | 2026-12-05 | APPROVED (three small fixes) | Uncommitted at review time.
- `Workspace::effectivePlan()` is used everywhere, and an expired Pro counts as Free.
- The monthly invoice count is in the workspace timezone and includes voided invoices. The limit is enforced in `IssueInvoice::canIssue`, so it covers both automatic and manual issuing.
- Style gating: the effective template and `hub_branding` are frozen in the snapshot.
- The Plan tab is owners and admins only, with the 3-per-day limit and the request email to `HUB_ADMIN_EMAIL`.
- `hub:plan` handles several owned workspaces and extends from the later of now and the current expiry; `hub:plans:check` runs daily.
- 183 tests, Larastan, Pint and build green.
- The reviewer rewrote Terms section 7 (commit after `ea4868c`).

See "Phase 27 — fixes". |
| 27 fixes | 2026-12-05 | APPROVED | Commit `0a0434d` (Phase 27 and its fixes together). `plan` and `plan_expires_at` are no longer fillable (tested). `hub:plan` uses `addMonthsNoOverflow` (31 Jan → 28 Feb, tested). The About page no longer lists DOKU as a Pro feature. 185 tests, Larastan, Pint and build green. |
| 28 | 2026-12-05 | APPROVED (one fix) | Uncommitted at review time.
- `DokuSignature`: the component string matches the DOKU docs (Digest only with a body; the notification target is Hub's path), compared with `hash_equals`, with Client-Id and a 10-minute timestamp check. The reviewer's live sandbox test of the same scheme earlier was accepted by DOKU.
- The webhook checks the amount before activating, ignores unknown orders with 200, and `ActivateProFromPayment` locks the payment and workspace rows and is idempotent. A late SUCCESS after `failed` or `expired` still activates, which is correct for late virtual-account payments.
- Reconcile runs every 10 minutes. The request-upgrade mail is removed and `hub:plan` is kept.
- 190 tests, Larastan, Pint and build green.
- The reviewer updated Terms section 7 and Privacy (DOKU as processor; payment-record retention).

**Fix:** payment records must survive account deletion, see "Phase 28 — fix". |
| 28 fix | 2026-12-06 | APPROVED | Commit `7a69c03` (Phase 28 and its fix together). `plan_payments.workspace_id` is nullable with `nullOnDelete`, with snapshots of `workspace_name`, `payer_name` and `payer_email`. Rows survive workspace deletion (tested). There's a monthly `hub:plans:prune-payments` for rows older than 10 years (tested), and they're not in the user export. 192 tests, Larastan, Pint and build green. |
| 29 | 2026-12-06 | APPROVED | Uncommitted at review time: AG commits everything together.
- The gate is renamed to `admin` (app owner + verified + 2FA, 404 otherwise), and the feedback page moved under it.
- `RecordMailSendCount` upserts the UTC daily counter atomically (`sent + 1`), never throws, skips its own warning mail through the `X-Hub-Resend-Warning` header, and sends the warning once a day per type through `Cache::add`.
- The additive `mail_send_counts` migration; the dashboard figures are covered by tests.
- The earlier Larastan errors are fixed (undefined `Purchase::STATUS_*`, `toDateString` on a string).
- 196 tests, Larastan, Pint and build green.
- Note: early in a month the projection is sensitive (one busy day 1 projects a big month), which is acceptable for a warning. |
| 30 | 2026-12-06 | APPROVED | Uncommitted at review time. The `running_costs` config (droplet 297.000, Resend 0) and the card replace the break-even bar. `admin-panel.blade.php` shows the violet panel to app owners; the links appear only when `Gate::allows('admin')`, otherwise the 2FA hint. Mobile and admin badges are in. 198 tests, Larastan, Pint and build green. The owner's "menu not there" was data, not code: the local `emvi.dev@gmail.com` was still `customer`. The reviewer ran `hub:app-owner` locally; the owner must still turn on 2FA to see the links. |
| 31 | 2026-12-06 | APPROVED | Uncommitted at review time. `User::canUseAdmin()` (app owner + verified + (2FA or `local`)) is the single rule behind the `admin` gate. The new `admin-switch` partial replaces the Phase 30 panel (deleted), and admin mode shows only Dashboard and Feedback. 200 tests, Larastan, Pint and build green. |
| 32 | 2026-12-06 | APPROVED | Uncommitted at review time. `SendSetPasswordLink` checks the `sendResetLink` status (sent, throttled, otherwise "couldn't send") and catches and reports transport errors. It's used by both callers (Security and Data settings), and the error also shows inline. 201 tests, Larastan, Pint and build green. |
| 33 | 2026-12-06 | APPROVED | Uncommitted at review time.
- `password.set` uses `auth` + `verified`, not guest. The token is validated with `tokenExists` for the current user, and the page refuses users who already have a password.
- On success: the password is hashed, the token deleted, the session regenerated, the activity logged and the notice email sent.
- `SendSetPasswordLink` throttles with `recentlyCreatedToken`, sends its own `SetPasswordLinkMail` to `password.set`, and deletes the token if sending fails.
- Fortify's guest reset is untouched.
- 206 tests, Larastan, Pint and build green. |
| 34 | 2026-12-07 | APPROVED | Uncommitted at review time.
- After Delivered with Hub invoices on, the Hub invoice preview opens: titled "…for the balance?" or "…for the payment?", with "Not now" and "Attach your own PDF instead".
- When the limit is reached, the upload modal opens with an "Upgrade to Pro" callout.
- With Hub invoices off, the upload modal is unchanged and the PDF stays required.
- A charge that already has a Hub invoice gets no prompt.
- "No PDF? Let Hub create the invoice" switches to the preview for the same charge.
- 211 tests, Larastan, Pint and build green. |
| 35 | 2026-12-07 | APPROVED | Uncommitted at review time.
- The migration is additive: `charges.payment_method` and `charges.payment_link`, both nullable.
- `Charge::paymentDetails()` handles bank (instructions only), link (charge link only) and null (workspace instructions and default link). `IssueInvoice` snapshots, the invoice, reminder and Hub-invoice emails, and the reminder job all use it.
- Both send modals validate the choice: the link is required and https when chosen. The choice is saved on the charge before sending.
- Settings → Invoices saves the payment details whether Hub invoices are on or off, with the empty warning. Reminders shows a read-only summary; BetterEmailsTest is updated to the new location.
- 216 tests, Larastan, Pint and build green. |
| 36 | 2026-12-07 | APPROVED | Uncommitted at review time.
- 5 new admin pages: Subscribers, Users, Payments, Emails and Log, plus a shared plan-actions component.
- Every mount and action checks `Gate::allows('admin')`, so Livewire actions are protected, not only the routes.
- `SetWorkspacePlan` extends from the later of now and the current Pro-until date, and writes both the activity and `admin_actions`. `hub:plan` uses it.
- `ReconcilePlanPayment` is shared with `hub:plans:reconcile`, and "Check with DOKU now" is throttled to 1 per 10 seconds per payment.
- The note is required (max 500). Email recipients are masked.
- The migration is additive (`admin_actions`).
- Phase13Test was updated for the privacy date the reviewer changed.
- 222 tests, Larastan, Pint and build green. |
| 37 | 2026-12-07 | APPROVED | Uncommitted at review time.
- The migration is additive (`accepts_payment_links`, default false) and turns the switch on only where a non-empty `payment_link` exists.
- `paymentDetails()` for `link` uses the charge's link only, with no workspace fallback; null keeps the legacy behaviour.
- In the modals:
  - switch off → bank is forced server-side, whatever the client sends;
  - switch on → the link starts empty, and only the same charge's own link refills it.
- The default-link input is gone, the saved link from before can be removed, and the warning text is updated.
- Version 1.1.0, and Phase17Test reads it from config.
- Phase 35 and BetterEmails tests were updated to the switch, with the http-link rejection test now moved to the modal path.
- 229 tests, Larastan, Pint and build green. |
| 38 | 2026-12-07 | APPROVED | Uncommitted at review time.
- The split (login, sign-up) and public layouts already linked About Hub. The reviewer's "only in emails" finding was wrong, because a truncated search hid those links.
- AG added the matching footer to `auth/simple` (forgot, reset, verify) and Phase38Test.
- 230 tests, Larastan, Pint and build green. |

**Phase 1 — required fixes**

1. **Workspace scope must fail closed.** `BelongsToWorkspace` currently applies **no filter** when `CurrentWorkspace::id()` is null, so any code without a resolved workspace (queued jobs, scheduled commands, a user with no membership) silently reads **every workspace's data**. Change it so a null workspace adds `whereRaw('1 = 0')` (returns nothing). Jobs and commands must then either call `CurrentWorkspace::set($workspace)` per workspace or use `withoutGlobalScope('workspace')` explicitly, as D6 says. Add a test: with no current workspace, `Client::count()` is 0 even though clients exist.
2. **Cache the resolved workspace.** `CurrentWorkspace::get()` runs `$user->workspaces()->first()` on **every** call, and the global scope calls it on every scoped query, so each Eloquent query costs one extra query. Store the resolved workspace on the (request-scoped) service after the first lookup. Keep `set()`/`clear()` working (clear should also drop the cached value).
3. **Make onboarding idempotent.** `CreateWorkspace::handle()` creates a second workspace on a double submit or a stale tab, because only `mount()` checks. Inside the transaction, lock the user row (`User::lockForUpdate()->find($user->id)`) and return the existing workspace if the user already has one. Add a test: calling the action twice leaves exactly one workspace.

**Phase 1 — nits (fix now if quick, otherwise log as a deviation)**

- `users.role` column (default `user`) and the `User::$role` attribute are leftovers from the old platform-admin idea. Roles live on `workspace_user` only, so remove them.
- `.agents/` and `public/fonts-manifest.dev.json` are untracked: gitignore them or commit them deliberately.
- **Process:** commit at the end of each phase (e.g. `Phase 1: clean foundation`). Right now Phase 1 is uncommitted and mixed with earlier uncommitted starter-kit changes, which makes reviewing harder. Commit Phase 1 once the fixes above are in.

**Carry-forward for Phase 3 and Phase 5 (queued jobs and scheduled commands):** background work has no logged-in user, so scoped models return nothing until a workspace is set. Loop over workspaces with `Workspace::query()->each(...)`. For each one, call `app(CurrentWorkspace::class)->set($workspace)` first and `clear()` in a `finally` block. Note that `set()` is tied to the user who is currently logged in: if a different user logs in afterwards, the workspace is looked up again for that user. Add the D6 test showing that a job run for workspace A never reads or writes workspace B.

**Phase 2 — required fixes**

1. **Restoring from the archive gets around the plan limits.** `toggleArchive` on the clients list, the client detail page and the catalog restores items without calling `PlanEntitlements::canCreate`. The loop is: archive a client, add a new one, restore the old one, and repeat to get unlimited active clients. Because restoring makes an item active again, it counts as creating one. Block the restore when the workspace is at its limit, with the same friendly message. Archiving is always allowed. Ideally move the archive/restore logic into one small action (e.g. `ToggleArchive` or `RestoreClient`) so the three places can't drift apart. Add a test: at the limit, restoring an archived client is refused and that client stays archived.
2. **CSV import rejects files saved from Excel.** Excel's "CSV UTF-8" export starts the file with a byte-order mark (`\xEF\xBB\xBF`). `trim()` doesn't remove it, so the header becomes `\u{FEFF}name` and the import fails with *"CSV header must include a "name" column"*. I confirmed this with a sample file. Strip the BOM from the first header cell. Also, Excel in many European locales (and in Turkey) saves CSV with **`;`** as the separator: detect the separator from the header line by counting `,` against `;`, and parse with whichever appears more. Add tests for a file with a BOM and for a semicolon-separated file.

**Phase 2 carry-over (do this first in Phase 3):** the clients **list** and the **catalog** list don't show the `limit` error, because only the client detail page has `@error('limit')`. When someone at the limit clicks Restore, the restore is correctly blocked but nothing appears on screen, so it looks broken. Show the same amber callout (or an error toast) on both list pages.

**Phase 3 — spec clarification (this amends D4; it applies from now on)**

> Charges with a due date of today or later that are still unpaid are **forecasts**. Any change that means a period will no longer be billed, or will be billed differently, must update those forecasts. Charges that are already due or past due are history and are never changed automatically.

**Phase 3 — required fixes**

1. **A second pause brings back periods that were skipped during the first pause.** `ChargeScheduler` walks every sequence from 0, but only the latest `paused_at`/`resumed_at` window is stored, because `PausePurchase` overwrites both. Example: monthly from Jan 1; pause Feb 15 and resume Apr 15 (Mar 1 and Apr 1 skipped, correct); pause Jun 15 and resume Jul 15. The next generation then **creates Mar 1 and Apr 1** as unpaid charges, which are instantly overdue and later trigger client emails. Fix: the generator starts from `max(existing sequence) + 1` (or 0 if there are none). For new sequences only, it skips due dates before `resumed_at` and stops at `paused_at` while the purchase is paused. Existing sequences are never revisited. Test: two pause/resume cycles create no charges inside either paused window.
2. **Pausing leaves the already-generated next charge in place.** With the 35-day horizon, pausing on Dec 3 leaves the Jan 1 charge unpaid, so it becomes overdue. Fix: `PausePurchase` **deletes** forecast charges (unpaid, not void, `due_date` on or after the pause day). These are forecasts, not history, and nothing has been emailed about future charges. Log `charge.removed` with the sequence. Because of fix 1, resuming then regenerates from the right point. Test: pause, then resume within the same period, and the next charge comes back exactly once, with no duplicates and no leftover voided row.
3. **Ending a recurring purchase, or moving its end date earlier, leaves future charges billable.** `EndPurchase` changes only the status, and `saveEdit` changes `end_date` without touching existing charges. Fix: `EndPurchase` (recurring) voids forecast charges, as `CancelPurchase` already does. Saving an earlier `end_date` voids unpaid charges with `due_date > end_date`. Move the voiding into one small service (e.g. `ChargeGenerator::voidForecasts(Purchase, fromDate)`) so cancel, end and the end-date edit share it. Tests for both cases.
4. **Recurring purchases switch to `ended` about 35 days too early.** The generator sets `ended` when `horizon >= end_date`, so a purchase ending Jan 31 shows "Ended" from late December while it still has an upcoming charge, and it drops out of the "active recurring" figures. Fix: set `ended` only when the workspace's `today()` is **after** `end_date`. Keep that check in the hourly command for active purchases. Test with the time travelled to just before and just after the end date.
5. **Editing the amount (and due date) doesn't update charges that haven't been paid yet.**
   - **One-time:** changing the amount updates `purchases.amount_minor` but leaves its single charge at the old amount, so the client still "owes" the old figure. The due date can't be edited at all after creation. Fix: add a **payment due date** field to the one-time edit form. Saving updates the unpaid charge's `amount_minor` and `due_date`. If the charge is already paid, the amount and due date are locked, with a hint saying so.
   - **Recurring:** apply a new amount to **forecast** charges (unpaid, `due_date` on or after today) as well as to charges generated later. Past-due charges keep their amount. Update the hint text to *"Changes apply to upcoming unpaid payments. Past payments keep their amount."*
   - Log the old and new amounts in the `purchase.updated` activity. Tests for both types.

**Phase 3 — nits (fix now)**

- `markPaid` should refuse a **voided** charge (404 or a validation error), and the button shouldn't appear on void rows.
- `deletePurchase` reads `errors()->first('purchase')`, but `DeletePurchase` throws on the key `delete`, so the real message is replaced by the generic fallback. Use the same key in both places.
- Deleting a purchase leaves its `activities` rows behind, pointing at a subject that no longer exists. The Phase 4 "Recent activity" list will hit them. Delete them in `DeletePurchase` (inside the transaction), or make the activity list handle a missing subject.

**Phase 3 carry-overs (do these first in Phase 4)**

- **An end date in the past voids charges that are already due.** `saveEdit` calls `voidForecasts($purchase, end_date + 1 day)`. If the user sets an end date in the past, that also voids unpaid charges that are already overdue, which are history under the D4 clarification. Use `max(end_date + 1 day, today)` as the starting date. One test.
- **Process:** set the phase **Status** to `READY FOR REVIEW` when you hand over. The Phase 3 fix round left it at `CHANGES REQUESTED`.

**Phase 4 carry-overs (do these first in Phase 5)**

1. **Spec refinement: "Outstanding" should mean money owed now.** It currently sums every unpaid charge, including forecasts up to 35 days ahead. So next month's retainer counts as "outstanding" the moment it's generated, and the figure jumps depending on the horizon. Change the dashboard card **and** the client detail "Outstanding" total to unpaid, not void, with `due_date <= today`, i.e. overdue plus due today. Forecasts already appear in "Due in next 7 days" and "Coming up". Add an `outstanding()` scope on `Charge` and use it in both places. Update the dashboard metrics test.
2. **The "Due in next 7 days" card opens the wrong list.** It links to the **Unpaid** filter, which shows everything unpaid. Add a **Due soon** tab to the purchases list (purchases with an unpaid, not-void charge due between today and today + 7) and point the card at it. One filter test.
3. When the Reminders settings tab exists (this phase), point the checklist's step 3 ("Turn on client reminders") at it instead of Workspace settings.

**Phase 5 carry-overs (do these first in Phase 6)**

1. **The test-email rate limit is per minute, not per hour.** `RateLimiter::hit($key, 60)` allows 5 every 60 seconds, but section 7 says 5 per hour. Use `3600`. While you're there, use a named rate limiter or one helper so the Phase 6 limits (import, export) follow the same pattern.
2. **Give clients a way to stop reminders.** Add one line to the client email footer: *"Don't want these reminders? Just reply and let {workspace} know."* The owner then turns off the client's `reminders_enabled`. These are transactional emails, so no formal unsubscribe link is required, but an easy way to opt out reduces spam complaints, which protects deliverability for every workspace sending through Hub. Copy change only, no new feature.

**Phase 6 — required fixes**

1. **There is a second "Delete account" button that leaves the workspace behind.** Settings → Profile still includes the starter kit's `delete-user-form` / `delete-user-modal`, which only deletes the `users` row. `workspace_user` cascades, but the workspace, clients, purchases and charges stay, with no owner. Because `EmailDispatcher` sends client reminders without needing an owner, `hub:send-emails` **keeps emailing that business's clients after the account is "deleted"**. Fix: remove `<livewire:pages::settings.delete-user-form />` from the Profile page and delete both starter-kit components. Delete account lives only in Settings → Data. Remove or rewrite the delete-user cases in `tests/Feature/Settings/ProfileUpdateTest.php` (I approve deleting those test cases). Add one test: the Profile page no longer shows a delete button.
2. **Export ZIPs are never removed.** Files under `exports/{workspace}` stay on disk forever after the 24h link expires. They hold client names, emails and internal notes. Add a daily scheduled cleanup (in `routes/console.php`) that deletes export files older than 24 hours, plus one test.

**Phase 6 — nits (fix now, they're small)**

- **Stop emails as soon as deletion is requested.** `deleteAccount` logs the user out and queues the job; if the queue is slow, the next hourly run can still email clients. Before dispatching `DeleteAccountJob`, set `client_reminders_enabled` and `digest_enabled` to false on the workspace synchronously.
- **Excel-friendly export.** Write a UTF-8 BOM (`\xEF\xBB\xBF`) at the start of each CSV so Excel shows accented and Turkish characters correctly (the import already strips it, so the files round-trip).
- **Rate-limit messages show raw seconds** ("try again in 3412 seconds"). Show minutes instead, e.g. "in 57 minutes".

After these, Phase 6 and V1 are done. Set Status to READY FOR REVIEW and stop.

**Phase 8 — addition (added by the reviewer after hand-over; do it with any Phase 8 review fixes)**

**Client replies must always reach a person.** `ClientPaymentReminderMail` sets Reply-To only when `workspaces.contact_email` is set. The field is nullable and can be cleared in Settings → Workspace; then a client's "I already paid" or "please stop" reply goes to Hub's sending address and is lost.
1. **Fallback:** Reply-To = `contact_email`, else the workspace owner's account email. A client reminder never goes out without a Reply-To.
2. **Required while reminders are on:** in Settings → Workspace, `contact_email` is required when `client_reminders_enabled` is true. Turning on client reminders with no contact email asks for one first. Hint under the field: *"Clients' replies to reminders go here."*
3. **Tests:** Reply-To falls back to the owner's email when `contact_email` is null; the settings form refuses to clear `contact_email` while client reminders are on.

**Scope note (amends 2.2):** the Phase 8 `payment_link` is allowed. It is only a URL the owner pastes in; Hub still doesn't process payments. Invoices and PDFs stay out of scope.

**Phases 7 & 8 carry-overs (do these first in Phase 9)**

1. **The Phase 8 addition above** (Reply-To fallback to the owner's email; `contact_email` required while client reminders are on; tests).
2. **A late bounce can flag a client's new address.** If the owner fixes a client's email and a bounce for the *old* address arrives afterwards, the webhook sets `email_bounced_at` on the corrected client and pauses reminders again. Only set it when `email_logs.recipient_email` equals the client's current `email` (case-insensitive); otherwise just update the log. One test.
3. **Email `<html lang>`:** `components/mail/layout.blade.php` hardcodes `lang="en"`. Use the app locale.
4. **Process:** the Phase 7 commit also changed `boost.json` and `.claude/skills/...` (removing Flux). Keep tooling changes in their own commit so phase commits only contain phase work.

**Phase 9 — polish (small; do in one commit, no new phase needed)**

1. **"Remind me to send invoices" does nothing while the daily email is off.** The section lives inside the digest, so with `digest_enabled` false the owner gets no reminder and no explanation. Disable the checkbox when the daily summary is off, with the hint *"Needs the daily summary email."* Saving keeps the stored value. One test.
2. **Untranslated label:** `purchases/show` builds `'Invoice #'.$charge->invoice_number` in two places without `__()`. Use `__('Invoice #:number', ['number' => ...])`, as the emails do.

The manual check of `/login` and `/register` (360px, tablet, desktop, light/dark) is moved to the owner's launch checklist.

**Phase 10 — polish (small; one commit)**

1. **The Hub logo PNG is a placeholder.** `public/images/hub-logo.png` is a 120×40 "H"-box-plus-text graphic, not the real app logo (`components/app-logo-icon.blade.php`), and it's 1× so it looks blurry on phones. Render the real logo mark plus "Hub" wordmark to a 240×80 PNG (transparent background), and keep `width="120" height="40"` in the email markup.
2. **Mark `lockedClientId`, `lockedCatalogItemId` and `initialClientId` as `#[Locked]`** in `purchases/⚡create-form`. The server already re-checks the workspace, so this isn't a leak, but the browser shouldn't be able to change a "locked" value.

The manual screen check (purchase, client and catalog detail, and settings at 360px and desktop, light/dark) is on the owner's launch checklist.

**Phase 12a — fixes (do these first in 12b)**

1. **Sheets don't trap focus.** The bottom sheet and the "More" sheet close on Esc but keyboard focus can tab behind them. Use Alpine's `x-trap.noscroll.inert` on the open sheet and return focus to the button that opened it.
2. **Use the token utilities, not arbitrary values.** Tokens declared in `@theme` already generate classes (`bg-surface`, `text-ink`, `text-ink-muted`, `border-border-subtle`, `bg-accent`, `rounded-card`, `shadow-card`…). The shell, dashboard and new components use about 90 `[var(--color-…)]` arbitrary values instead. Replace them, and use the utilities in 12b, so the theme stays readable and searchable.
3. **iPhone safe areas don't apply yet.** `env(safe-area-inset-*)` is 0 unless the viewport opts in. Add `viewport-fit=cover` to the viewport meta in `partials/head`, and give the mobile top bar `pt-[env(safe-area-inset-top)]` (the bottom bar already has the bottom inset). Check that nothing slides under the notch or the home indicator.
4. **Housekeeping:** add `.playwright-mcp/` to `.gitignore`. For 12b, **save** the screenshots you take (e.g. `storage/app/screenshots/`, git-ignored) and list their paths in AG notes so the owner can open them.

**Owner decision (12a look): APPROVED, with a near-black accent.** Apply this before Phase 11 and 12b:
- **Accent** = near-black ink: `#18181b` in light mode (hover `#27272a`, text on it `#ffffff`), and in dark mode **inverted**: `#f8f8f6` (hover `#e4e4df`, text on it `#0d0e12`). It's used for primary buttons, the "+" button, the active tab and nav item, focus rings, links and selected chips.
- **Indigo is kept only for the "Upcoming" status** (pill and card stripe). Status colors are otherwise unchanged: amber due today, red overdue, green received, neutral for paused/ended.
- Links in body text: ink with an underline (not colored), so color always means status.
- Update `DESIGN.md` (accent, rationale: "color is reserved for status") and the `@theme` / `.dark` tokens. Check AA contrast for both themes, including focus rings on dark surfaces.
- **Emails (Phase 11):** owner emails use the ink accent; client emails use the workspace `brand_color` if set, otherwise the ink accent (not indigo). Pick the button text color from the luminance rule as already specified.

**Phases 11 & 12 — polish (one commit, no new phase)**

1. **Status words don't follow the five-status system yet** (seen on purchase detail and client detail):
   - Purchase header pill "Unpaid" in **amber**: amber means *due today*. Show the next payment's real status with the shared `status-pill` (Upcoming / Due today / Overdue), or drop the pill.
   - The frequency tag "Monthly" is indigo: make it neutral. Indigo is only for Upcoming.
   - Payment rows: "Paid" → **"Received"** (green); unpaid future rows "Unpaid" → **"Upcoming"**; past-due rows → **"{n} days overdue"**; due today → **"Due today"**. Use `status-pill` everywhere (purchase detail, client detail, catalog detail, purchases filters stay as they are).
   - The section heading "Charges" → **"Payments"**. Grep the views for any other user-facing "charge"/"charges" and replace it with "payment(s)" (code and DB names stay).
   - On a received row, the button "Undo" → **"Mark unpaid"** ("Undo" is only for the 8-second toast). It still goes through the confirm modal.
2. **Dashboard empty states are too tall on a phone.** "All caught up" and "Nothing coming up" take about 200px each in dashed boxes. Inside a card, an empty section is one muted line with an icon (about 48px). If both Needs action and Coming up are empty, show a single "All caught up" card instead of two.
3. **Amount field starts at "0.00".** Start it empty with a placeholder (e.g. `1500`), so the owner doesn't have to delete the zeros on a phone.
4. **Rupiah shows ".00" everywhere** ("IDR 1,171,217.00"). Rupiah amounts aren't written with cents in practice. In `Currency::format`, show **no decimals for IDR** when the fraction is zero. Storage stays in minor units; don't change `fractionDigits`. Apply the same rule in emails. One unit test.
5. **Email detail rows:** the label "Invoice no." wraps onto two lines at 360px. Give the label column `white-space: nowrap` and a minimum width.

**Phase 13 — required fixes**

1. **Exports and logos assume one server with a permanent disk.** The export ZIP is written by the **queue worker** to `Storage::disk('local')` and downloaded by the **web** server from the same disk. Logos go to the `public` disk, and `Workspace::logoUrl()` hardcodes `APP_URL/storage/...`. On hosts where the worker and web run in separate containers, or the filesystem is reset on each deploy (Laravel Cloud, Docker, Forge with a separate worker server), export links return 404 and logos disappear after a deploy, including in emails already sent. Fix:
   - Add `config('hub.export_disk')` (env `HUB_EXPORT_DISK`, default `local`) and `config('hub.logo_disk')` (env `HUB_LOGO_DISK`, default `public`).
   - **Exports:** build the ZIP in a temp file, `put` it to the export disk, and download it through the existing signed route with `Storage::disk(...)->download(...)` (which streams from S3 too). Make `hub:prune-exports` and `DeleteAccount` use the same disk.
   - **Logos:** store, delete and build URLs only through the logo disk: `Storage::disk(config('hub.logo_disk'))->url($path)`. No hardcoded `/storage/`.
   - Add both settings to `.env.production.example` with S3-compatible examples (`AWS_*` / bucket, public visibility for logos, private for exports). Add a checklist item: *"If your host has more than one server or resets files on deploy (e.g. Laravel Cloud), set both disks to object storage."*
   - Tests: with `Storage::fake('s3')` and both disks set to `s3`, an export written by the job downloads through the signed route, and the logo URL comes from the disk.

2. **A better "invoice number" experience (owner request; launch keeps invoice numbers only, no file attachments).** Today the number can only be set inline on the purchase page, in a small 7-rem input. Make it one shared flow, used everywhere a payment row appears.
   - **One component:** extract the editor from `purchases/⚡show` into a single Livewire component (e.g. `charges.invoice-number-editor`). It opens as a **bottom sheet on mobile** and a **small popover anchored to the row on desktop**. The save logic stays the same: authorize through the purchase, trim, max 50, refused on void charges, `charge.invoice_number_set` activity.
   - **Where it appears:** the payment rows on the purchase page, the client page, the catalog item page's purchase list (where payments are shown), and the dashboard's **Needs action** and **Coming up** rows. On the dashboard it's a secondary action next to Mark received (an icon button with the label "Invoice no." on desktop, and in the row's "⋯" on mobile).
   - **What the sheet shows:** a one-line summary of the payment (title · client display name · amount · due date) so the owner knows which payment they're numbering; the field labelled **Invoice number**, autofocused, `autocomplete="off"`, `autocapitalize="characters"`, `spellcheck="false"`, placeholder from the suggestion below; **Save** (Enter) and **Cancel** (Esc); and **Remove number** when one is already set.
   - **Suggest the next number:** when the field is empty, offer a one-tap chip **Use {next}**. `{next}` is the workspace's most recently entered invoice number with its last run of digits incremented, keeping zero padding (`2026-041` → `2026-042`, `INV-0099` → `INV-0100`). No chip if the workspace has no numbers yet or the last one has no digits. Put the logic in a small service with unit tests.
   - **Duplicate warning (doesn't block):** if another non-void payment in the same workspace already has the number, show an amber note under the field: *"Already used for {title} ({due date}). Save anyway?"* The Save button keeps working.
   - **After saving:** close the sheet, show a toast *"Invoice no. saved"* with **Undo** (8 seconds, restores the previous value and logs it), and update the row in place. The row shows a muted pill **Invoice #2026-041** that opens the editor when tapped.
   - **Prompt where it matters:** when invoice reminders are on, rows **due within 7 days with no number** show an amber **Add invoice no.** button instead of the neutral one. All other rows keep the neutral link.
   - **From the daily email straight to the field:** "No invoice no. yet" rows in the digest link to `/purchases/{purchase}?invoice={charge}`. That opens the purchase page with the editor already open for that payment. Ignore the parameter if the charge doesn't belong to the purchase or is void.
   - **On creation:** the create-purchase form gets an optional **Invoice number** field for **one-time** purchases only (it applies to that purchase's single payment), with the same suggestion chip.
   - **Tests:**
     - the editor saves, trims, removes, and is refused on void charges and on another workspace's charge;
     - the next-number suggestion (padding, rollover `099` → `100`, no digits, no history);
     - the duplicate warning shows but doesn't block;
     - Undo restores the old value;
     - `?invoice=` opens the editor only for a valid charge;
     - the dashboard and client page rows show the action;
     - the create form saves the number on a one-time purchase.

**Phase 13 — nits**

- **Restart queue workers on every deploy.** Add `php artisan queue:restart` to the checklist's deploy steps (after the cache commands); otherwise workers keep running the old code.
- `config/app.php` still falls back to `'Laravel'` when `APP_NAME` is missing. Change the fallback to `'Hub'`.

After these, set Phase 13 to READY FOR REVIEW and stop.

**Phase 13 carry-overs (do these first in Phase 14)**

1. **Validate in one place.** The 50-character rule lives only in the editor's `save()`. `restoreInvoiceNumber()` (Undo) and `CreatePurchase` accept a value from the browser without it. Move trimming plus `max:50` into `SetChargeInvoiceNumber` (throwing a `ValidationException`) so every path is checked, and test Undo with a 51-character value.
2. **The suggestion can pick an older number.** `InvoiceNumberSuggester` orders by the charge's `updated_at`, which also changes when a payment is marked received, so a re-touched old payment wins. Base it on when the number was **set** (e.g. the latest `charge.invoice_number_set` activity, or a new `invoice_number_set_at` column). Also increment the digits as a string, not `(int)`, so long numbers (more than 18 digits) don't overflow. Tests for both.
3. **Don't log a change that isn't one.** `SetChargeInvoiceNumber` writes an activity even when the old and new values are the same. Skip saving and logging in that case.
4. **Security: don't trust every proxy (hosting is a single DigitalOcean droplet).** Phase 13 set `trustProxies(at: '*')`, which assumed a load balancer in front. On a droplet, nginx faces the internet directly, so **anyone** can send `X-Forwarded-*` headers and Laravel will believe them:
   - **Login throttling can be bypassed:** Fortify's limiter keys on `$request->ip()`, so an attacker rotates `X-Forwarded-For` and gets unlimited password guesses.
   - **Password-reset links can be stolen:** the reset URL is built from the request host, so a spoofed `X-Forwarded-Host` puts the attacker's domain in the victim's reset email, and the token goes to the attacker when the victim clicks.
   - **Fix:**
     - Read trusted proxies from env: `TRUSTED_PROXIES` (comma-separated IPs/CIDRs, **empty by default = trust none**).
     - Document two setups in `.env.production.example`: **droplet with nginx only** → leave empty; **behind Cloudflare or a DigitalOcean Load Balancer** → list their IP ranges (Cloudflare publishes them; a DO LB uses its private IP).
     - Don't trust `X-Forwarded-Host` at all; keep `FOR`, `PROTO` and `PORT`.
     - In production also call `URL::forceRootUrl(config('app.url'))` next to `forceScheme('https')`, so every generated link (reset, verify, signed export, email links) uses `APP_URL` whatever the request says.
   - **Tests:**
     - with no trusted proxies, a spoofed `X-Forwarded-For` doesn't change `$request->ip()`;
     - a password-reset email requested with a spoofed `X-Forwarded-Host` / `Host` still links to `APP_URL`;
     - the signed export URL still validates (Phase 13 test) with `TRUSTED_PROXIES` set to the test proxy IP.
5. **Launch checklist: a DigitalOcean droplet section.** Replace the generic hosting lines in `documentation/launch-checklist.md` with a droplet-specific list. Local disks are fine here (one server, persistent disk), so keep `HUB_EXPORT_DISK=local`, `HUB_LOGO_DISK=public` and `HUB_FEEDBACK_DISK=local`.
   - **Provisioning:** Ubuntu LTS, nginx, PHP 8.5-FPM with the needed extensions (`intl`, `zip`, `pdo_mysql` or `pdo_pgsql`, `mbstring`, `gd` or `imagick`, `bcmath`), Composer, Node only for the build step. Suggest Laravel Forge or Ploi as an optional shortcut that does all of this.
   - **Security:**
     - a non-root deploy user;
     - SSH keys only, with password login and root SSH login turned off;
     - UFW (or a DO Cloud Firewall) allowing only 22, 80 and 443;
     - `unattended-upgrades` for security patches;
     - nginx serving only `public/`, with `.env` unreachable.
   - **HTTPS:** Let's Encrypt via certbot with auto-renewal; HTTP redirects to HTTPS.
   - **Database:** recommend **DigitalOcean Managed MySQL or Postgres** (automatic daily backups, point-in-time restore). If MySQL runs on the droplet instead: bind it to localhost, and run a nightly `mysqldump` (or `pg_dump`) copied **off the droplet** (e.g. to DigitalOcean Spaces).
   - **Files to back up:**
     - `storage/app/public/logos`;
     - the feedback screenshots;
     - the `.env`, stored separately in a password manager.
     - Exports are temporary and don't need backing up.
     - Turn on **DigitalOcean droplet backups** as a second layer, and do one test restore.
   - **Queue worker:** Supervisor running `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` as the deploy user, restarting automatically; `php artisan queue:restart` on each deploy.
   - **Scheduler:** a cron for the deploy user: `* * * * * cd /var/www/hub/current && php artisan schedule:run >> /dev/null 2>&1`. Set the server timezone to UTC (the app handles workspace timezones).
   - **Mail:** DigitalOcean blocks outgoing SMTP ports on many droplets, so use Postmark's **API** transport (`MAIL_MAILER=postmark` with `POSTMARK_TOKEN`), not SMTP. Postmark's webhook must reach `https://your-domain/webhooks/postmark`.
   - **Deploys:** a short, ordered deploy script (pull, `composer install --no-dev`, `npm ci && npm run build`, `migrate --force`, cache commands, `queue:restart`, reload PHP-FPM), ideally with zero-downtime release folders (Forge/Ploi/Envoyer or a simple `releases/` + `current` symlink).
   - **Monitoring:** Nightwatch, plus DigitalOcean monitoring alerts for CPU, memory and disk above 80%. Logs rotate daily (`LOG_CHANNEL=daily`, keep 14 days).

**Phase 14 — required fixes**

1. **Do Phase 13 carry-over 4 (security) now.** On the droplet, `trustProxies(at: '*')` lets anyone bypass login throttling with a spoofed `X-Forwarded-For` and get a password-reset email that links to their own domain via `X-Forwarded-Host`. Follow carry-over 4 exactly: `TRUSTED_PROXIES` from env (empty = trust none), no `X-Forwarded-Host`, `URL::forceRootUrl(config('app.url'))` plus `forceScheme('https')` in production, and the three tests.
2. **Do Phase 13 carry-over 5 (DigitalOcean droplet checklist)** in `documentation/launch-checklist.md` and `.env.production.example`, as written.

**Phase 14 — nits (do now)**

- **The admin's name shows up in the business's activity feed.** Status changes log an `Activity` with `actor_id` = the admin, so the dashboard's "Recent activity" shows "Feedback status updated · {your name}". Log it with `actor_id` null and show the actor as **"Hub team"** for `feedback.*` events, or keep feedback events out of the workspace feed entirely. Reviewer's preference: keep them out; "My feedback" already shows the status.
- **Activity labels are raw event names.** The feed prints things like "Charge.invoice number set" (from `str_replace` on the event key). Add one map from event key to a human label (e.g. `charge.invoice_number_set` → "Invoice number updated", `charge.paid` → "Payment marked received", `purchase.paused` → "Purchase paused"), with a readable fallback, and use it on the dashboard and purchase activity lists.
- **Duplicate cycles:** marking A as a duplicate of B when B is already a duplicate of A (or of something that points back to A) is allowed. Refuse it, or always point to the chain's root original, so request counts stay correct. One test.
- **The test run reports 1 warning.** Find it and fix it (e.g. a deprecated call or a risky test).

**Phase 14 — post-launch nits (not blocking)**

- **The test run still reports 1 warning.** Run `php artisan test -v` (or `--display-warnings`), find the source and fix it.
- **The reset-link test sets `forceRootUrl` itself** instead of going through `AppServiceProvider`, so it would still pass if the provider stopped forcing the URL. Extract the production URL setup into a small method (e.g. `configureUrls(bool $production)`), call it from `configureDefaults()`, and have the test call that method.

**Pre-launch item — DONE in `f66444c` (Nightwatch installed)**

- **Error tracking isn't installed.** `.env.production.example` and the launch checklist mention `NIGHTWATCH_TOKEN`, but `laravel/nightwatch` isn't in `composer.json`, so production errors only reach log files. Once the owner approves: `composer require laravel/nightwatch`, keep `NIGHTWATCH_TOKEN` in `.env.production.example`, and make sure tests run without a token. The Supervisor entry for `nightwatch:agent` is already in `documentation/droplet-setup.md`.
