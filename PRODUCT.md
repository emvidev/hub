# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Freelancers and small service businesses (solo owners and small studios) who need to track what clients owe them and when payments are expected, often checking status or recording a payment on their phone right after a client call.

## Product Purpose

**Track your subscriptions and retainers, and get paid on time.**

Users record clients and what those clients bought — monthly or yearly recurring subscriptions and retainers, plus one-off projects with full payment or a deposit and a balance on delivery. Hub tracks each expected payment (charge), surfaces what is due today and overdue, emails the owner a daily morning summary, and optionally sends polite payment reminders to clients. Users mark payments as received manually.

**Success test for every screen:** a non-technical owner can record their first purchase in under a minute, and the dashboard tells them what needs attention today without any explanation.

## Positioning

Use your own invoices, or let Hub send simple ones for you (no tax). Need a tax invoice? Attach your official one. Hub tracks every payment, tells you when it's time to send an invoice, and reminds clients when one is due.

## Core Capabilities & Boundaries

- **In scope:** Auth (register, login, email verification, 2FA, passkeys), single-workspace onboarding (name, currency, timezone, contact email), Clients (CRUD, archive/restore, CSV import & template), Catalog (CRUD, archive/restore, detail stats), Purchases (one-time & recurring monthly/yearly, work status on one-time), Charges (mark received with undo, mark unpaid, optional invoice number), Dashboard, Owner daily digest (with optional "Invoice these soon"), Client payment reminders (with payment link/instructions, Resend bounce/complaint handling), Free plan usage limits, Data export (ZIP + signed 24h link) and account deletion.
- **Out of scope:** Invoicing/PDF generation, payment processing/checkout, paid subscriptions UI, multi-user team roles, quarterly/weekly billing, partial payments, per-purchase currency, SMS/WhatsApp, native mobile apps.
