---
name: Hub
description: Calm, confident, money-first payment tracking for freelancers and small service businesses.
colors:
  surface-page: "#f8f8f6"
  surface-card: "#ffffff"
  surface-subtle: "#f1f1ee"
  border-subtle: "#e4e4df"
  text-primary: "#0d0e12"
  text-secondary: "#52555d"
  text-muted: "#6b6e75"
  accent: "#18181b"
  accent-hover: "#27272a"
  status-upcoming-bg: "#eef2ff"
  status-upcoming-text: "#3730a3"
  status-due-today-bg: "#fef3c7"
  status-due-today-text: "#92400e"
  status-overdue-bg: "#fee2e2"
  status-overdue-text: "#b91c1c"
  status-received-bg: "#dcfce7"
  status-received-text: "#166534"
  status-neutral-bg: "#f1f1ee"
  status-neutral-text: "#52555d"
typography:
  money-hero:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 600
    lineHeight: 1.15
    letterSpacing: "-0.025em"
  heading-xl:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "-0.02em"
  body:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.5
    letterSpacing: "0em"
rounded:
  md: "0.75rem"
  lg: "1rem"
  pill: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
components:
  button-primary:
    backgroundColor: "{colors.accent}"
    textColor: "#ffffff"
    rounded: "{rounded.md}"
    height: "44px"
    padding: "0 16px"
  status-pill:
    rounded: "{rounded.pill}"
    padding: "4px 10px"
---

## Overview

Hub is an **Operate**-mode financial tool designed mobile-first (375px+) and scaled cleanly to desktop (1280px). Money numbers and due dates are the hero of every screen, framed by warm zinc neutrals, a near-black ink accent, and a strict five-status color system shared across the web app and transactional emails. **Color is reserved for status** — primary actions and navigation use ink so status pills and due-date indicators carry unmistakable meaning.

## Colors

- **Warm neutrals:** Light mode uses `#f8f8f6` page canvas, `#ffffff` elevated cards, and `#e4e4df` 1px hairline borders. Dark mode uses `#0d0e12` canvas, `#16181d` cards, and `#22252c` borders.
- **Accent (near-black ink; color is reserved for status):** Light mode uses `#18181b` (hover `#27272a`, text `#ffffff`). Dark mode inverts to `#f8f8f6` (hover `#e4e4df`, text `#0d0e12`). Used for primary buttons, the mobile "+" button, active tab/nav items, focus rings, and selected chips. Body text links use ink with an underline rather than color.
- **Five-status system (always text + color, never color alone):**
  - `upcoming`: unpaid, due later — indigo (`#eef2ff` / `#3730a3` light; `indigo-950/55` / `#c7d2fe` dark) — indigo is used exclusively for Upcoming status
  - `due_today`: unpaid, due today — amber (`#fef3c7` / `#92400e` light; `amber-950/60` / `amber-300` dark)
  - `overdue`: unpaid, past due — red (`#fee2e2` / `#b91c1c` light; `red-950/60` / `red-300` dark)
  - `received`: paid — green (`#dcfce7` / `#166534` light; `emerald-950/60` / `emerald-300` dark)
  - `neutral`: paused, ended, cancelled, or void — warm zinc (`#f1f1ee` / `#52555d` light; `zinc-800` / `zinc-300` dark)

## Typography

- **Font family:** `Instrument Sans` loaded via `@fonts` with system sans fallback.
- **Numerals:** All money values and counts use `tabular-nums` (`font-variant-numeric: tabular-nums`) so columns align without monospace font switching.
- **Mobile form safety:** Inputs, selects, and textareas use `16px` (`text-base`) below `sm` to prevent iOS Safari auto-zoom, scaling to `14px` (`sm:text-sm`) on larger screens.

## Layout

- **Mobile (< 1024px):** Top bar with page title (small workspace logo on Home only, back arrow on detail pages) + fixed bottom tab bar (`Home`, `Purchases`, raised center `+` button, `Clients`, `More` sheet) respecting `env(safe-area-inset-bottom)`.
- **Desktop (>= 1024px):** Persistent left sidebar (`w-68`) with workspace logo/name at top and user menu at bottom; 12-column dashboard grid with KPIs in one row.

## Elevation & Depth

- Two subtle shadow levels (`--shadow-card`, `--shadow-sheet`) paired with clean 1px borders. No zero-offset colored glows.

## Shapes

- Cards use `16px` (`rounded-2xl`); inputs and buttons use `12px` (`rounded-xl`); mobile bottom sheets use `20px` top corners (`rounded-t-2xl`); status pills use `9999px` (`rounded-full`).

## Components

- `x-ui.kpi`, `x-ui.card`, `x-ui.list-row`, `x-ui.status-pill`, `x-ui.bottom-sheet`, `x-ui.empty-state`, `x-ui.button`, `x-ui.input`, `x-ui.select`, `x-ui.textarea`, `x-ui.money`, `x-ui.toast`, `x-ui.callout`.

## Do's and Don'ts

- **Do** keep touch targets at least `44px` tall on mobile.
- **Do** pair every status color with explicit text.
- **Don't** use raw HTML tables below `md`; use `x-ui.list-row` cards.
- **Don't** add decorative motion; reserve animation for the single Mark received confirmation moment (`prefers-reduced-motion` respected).
