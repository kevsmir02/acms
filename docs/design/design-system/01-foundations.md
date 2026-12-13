# 01 · Brand and foundations

Evidence: [`02-Brand.png`](evidence/png/02-Brand.png), [`03-Tokens.png`](evidence/png/03-Tokens.png), [`04-Type.png`](evidence/png/04-Type.png). Normative values: [`tokens.css`](tokens.css).

## 1. Brand identity

### 1.1 Assets

| Asset | Source (legacy repo) | Target path in app | Use | Status |
|---|---|---|---|---|
| ACMS seal, PNG 216 × 216 | `ACMS/img/logo/acms.png` | `public/images/brand/acms-seal.png` | Primary mark | Use after P-01. Request a committee-approved vector original before print production. |
| PMA seal, PNG 216 × 216 | `ACMS/img/logo/pma.png` | `public/images/brand/pma-seal.png` | Co-brand on PMA-facing records only | Only after P-03. |
| Certificate backgrounds | `ACMS/img/cert/backgrounds/*`, `ACMS/manage/img/cert/backgrounds/*` | — | Not used | Controlled artwork. |
| Officer signatures | `ACMS/img/signature/*` | — | Never used | Restricted signing material. |
| Stock avatars, receipt placeholder, MAIA | `img/pic_thumbnail.png`, `manage/img/default_profile.png`, `img/receipt_placeholder.png`, `member/images/MAIA.png` | — | Not used | Replaced by initials avatars and Lucide icons. |

Rules:
- Never generate, redraw, trace, recolor or approximate a seal or signature.
- Always reference the seal with `alt="Angeles City Medical Society seal"`, or with `alt=""` when the society name is set in text right beside it.
- No wordmark or favicon file exists. The name is always set in type.

### 1.2 Lockups

| Lockup | Where | Exact composition |
|---|---|---|
| Primary | Member portal header, sign-in panel, report masthead | Seal (36 px in the header, 132 px on sign-in, 52 px on the screen masthead, 14 mm in print) + “Angeles City Medical Society” in `font-serif font-semibold`. Header: `text-[17px]`, gap `gap-2.5`. Sign-in: `text-[40px]/12`. |
| Compact | Staff rail header | Seal 32 px on a white disc (`rounded-full bg-white p-px`) + “ACMS” `text-sm/[18px] font-semibold text-white` + “Staff Workspace” `text-xs text-sidebar-muted`. Gap `gap-2.5`, header height 64 px, padding x 16. |
| Co-branded (P-03) | PMA-facing records | ACMS seal, 1 px `bg-border-strong` divider 36 px tall, PMA seal; equal heights (44 px); then the name in serif 15/20 600 with “A component society of the Philippine Medical Association” at 12 px 500 `text-muted-foreground`. ACMS always first. |

### 1.3 Seal rules

- Clear space ≥ ¼ of the seal diameter on every side.
- Minimum size is 24 px on screen and 18 mm in print. Until a vector original exists, never print it larger than 30 mm.
- On green grounds the seal sits on a white disc. Never place it on lime, photographs or patterns, and never fade, tint, rotate, stretch or crop it.

### 1.4 Color derivation

| Seal sample | Token | Use |
|---|---|---|
| Seal green `#0a6406` | `--primary` `#15572b`; `--sidebar` `#0a301b` | Primary action, links, staff rail |
| Seal lime `#b4d830` | `--seal-lime` `#b5dc4a` | Small eyebrow text on green grounds only (`text-seal-lime`) |
| PMA bronze `#9c6c28` | `--seal-bronze` `#764a1b`, `--seal-bronze-frame` `#906027` | Provenance badges, specimen frame and band |
| Seal sky `#c0d8f0` | information family; `--ring` `#0076cc` | Info notices, focus ring |

### 1.5 No accent lines (owner decision, Dec 13, 2026)

Never use colored bars as decoration or as a selection marker:
- No left, top or bottom color bars on nav items, cards, steps, table cells, notices, headers or mastheads.
- Selection uses a fill plus a weight change, and a check or dot where it fits.
- Separation uses 1 px neutral borders (`border-border`, or `border-border-strong` for totals).
- Tabs follow the same rule: the current tab is a filled pill (`bg-accent`, bold), with no underline ([03 §3.5](03-components.md)).

### 1.6 Character

| | Staff workspace | Member portal |
|---|---|---|
| Ground | `bg-background` canvas, `bg-sidebar` rail | `bg-background`, white header |
| Body | 14/22 | 16/24 |
| Controls | `h-9` (36 px) on pointer devices, `min-h-11` (44 px) under `sm` | 44 px everywhere |
| Rows | 44 px (compact 36 px) | List rows 56–64 px |
| Content width | `max-w-[88rem]` (wide) for tables, `max-w-[68rem]` for details | `max-w-[68rem]` |

## 2. Color tokens

All values are in [`tokens.css`](tokens.css). Use Tailwind classes generated from the `@theme` aliases. Never put hex or OKLCH literals in components.

| Purpose | Class | Contrast |
|---|---|---|
| Page canvas | `bg-background` | — |
| Card, popover, table body | `bg-card` | — |
| Table head, toolbars, wells, action bars | `bg-sunken` | — |
| Hover fill, secondary surface | `bg-muted` | — |
| Body text | `text-foreground` | 17.8 : 1 |
| Secondary emphasis text | `text-ink-2` | 10.8 : 1 |
| Descriptions, labels, captions | `text-muted-foreground` | 6.7 : 1 |
| Placeholder (≥ 13 px only) | `placeholder:text-subtle-foreground` | 4.6 : 1 |
| Dividers, card edges | `border-border` | decorative |
| Secondary button edge, totals rule | `border-border-strong` | decorative |
| Form control edge | `border-input` | 3.9 : 1 |
| Primary fill | `bg-primary` / `hover:bg-primary-hover` / `active:bg-primary-pressed` | white text 8.6 : 1 |
| Selected fill | `bg-accent text-accent-foreground` | 10.6 : 1 |
| Focus | `outline-ring` | 4.5 : 1 on canvas |
| Destructive fill | `bg-destructive` / `hover:bg-destructive-hover` / `active:bg-destructive-pressed` | white 6.1 : 1 |
| Rail | `bg-sidebar text-sidebar-foreground`; labels `text-sidebar-muted` | 12.5 : 1 / 8.0 : 1 |
| Status role *r* (success, info, warning, danger, neutral, authority) | `bg-status-{r}-bg border-status-{r}-border text-status-{r}-text`; marks `bg-status-{r}-solid` or `text-status-{r}-solid` | text ≥ 6.8 : 1 on its own bg |
| Provenance | `bg-seal-bronze-surface border-seal-bronze-border text-seal-bronze` | 7.1 : 1 |

**Canvas variable names → spec tokens.** The canvas source uses palette-step names. Map them like this, and do not import palette steps into the app:

| Canvas | Token |
|---|---|
| `--green-100` | `--brand-green-100` |
| `--green-300` | `--brand-green-300` / `--sidebar-muted` |
| `--green-600` | `--brand-green-600` |
| `--green-700` | `--primary` |
| `--green-800` | `--primary-hover` / `--accent-foreground` |
| `--green-900` | `--sidebar` / `--primary-pressed` |
| `--lime-400` | `--seal-lime` |
| `--bronze-50` | `--seal-bronze-surface` |
| `--bronze-300` | `--seal-bronze-border` |
| `--bronze-600` | `--seal-bronze-frame` |
| `--bronze-700` | `--seal-bronze` |
| `--s-{role}-{bg,border,text,solid}` | `--status-{role}-…` (`s-info` → `status-info`) |
| `--shadow-1/2/3` | `--shadow-e1/e2/e3` |

Rules:
1. Green means the society or “go”: the primary action, links and the current location. It never shows a business status. Success uses its own teal-green with a check icon.
2. Lime is only small text on green grounds.
3. Bronze is only for provenance and specimens.
4. Solid status colors only fill small marks: dots, step circles, progress, share bars and icons. `status-warning-solid` never sits under white text.
5. No two roles may be told apart by hue alone. Each has its own icon and label (see [05-status-catalog.md](05-status-catalog.md)).

## 3. Typography

Families:
- `font-sans` is Inter, bundled today at 400/500/600/700.
- `font-serif` is Source Serif 4 at 500/600 (P-02), falling back to Georgia.
- `font-mono` is the system monospace stack.

| Role | Size / line | Weight | Classes | Used for |
|---|---|---|---|---|
| Record title | 28/36 | 600 serif | `font-serif text-[28px]/9 font-semibold` | Report title on screen, member-facing record titles |
| Sign-in title | 40/48 | 600 serif | `font-serif text-[40px]/12 font-semibold` | Auth brand panel |
| Page title (staff) | 24/32 | 600 | `text-2xl/8 font-semibold tracking-[-0.011em]` | Staff `<h1>` |
| Page title (member) | 28/36 | 600 | `text-[28px]/9 font-semibold tracking-[-0.011em]` | Member `<h1>` |
| Section title | 18/26 | 600 | `text-lg/[26px] font-semibold` | `<h2>` inside a page |
| Card title | 15/22 | 600 | `text-[15px]/[22px] font-semibold` | Card and panel titles |
| Body (staff) | 14/22 | 400 | `text-sm/[22px]` | Default staff text |
| Body (member) | 16/24 | 400 | `text-base/6` | Default member text |
| Description | 13/20 | 400 | `text-[13px]/5 text-muted-foreground` | Under titles |
| Label | 13/18 | 500 | `text-[13px]/[18px] font-medium` | Field labels, legends |
| Help / caption | 12/18 | 400 | `text-xs/[18px] text-muted-foreground` | Field help, captions, dt |
| Eyebrow | 11/16 | 600 | `text-[11px]/4 font-semibold uppercase tracking-[0.06em]` | Rail group labels, masthead eyebrow only |
| Metric value | 20/28 | 600 | `text-xl font-semibold tabular-nums` | Metric strips |
| Table text | 14/20 (compact 13/18) | 400 | `text-sm` / `text-[13px]/[18px]` | Table cells |
| Table head | 12/16 | 600 | `text-xs font-semibold text-muted-foreground` | `<th>` |
| Badge | 12/16 | 500 | `text-xs font-medium` | Status and attribute badges |
| Identifier | 0.92 em | 400 | `font-mono text-[0.92em]` + `translate="no"` | PMA numbers, control numbers, codes, hashes |

Rules:
- Sentence case everywhere except proper nouns, enum labels and report codes. Field labels are never uppercase.
- Every amount, count, date in a table, and percentage uses `tabular-nums`. Amounts are formatted `PHP 2,500.00`.
- Identifiers do not wrap (`whitespace-nowrap`), except SHA-256 hashes, which use `break-all`.

## 4. Spacing (4 px base)

| Step | px | Fixed role |
|---|---|---|
| `1` | 4 | Icon to label inside badges |
| `1.5` | 6 | Badge gap, field label to control |
| `2` | 8 | Button gap, chip gap, action groups |
| `2.5` | 10 | Toolbar control gap |
| `3` | 12 | Table cell x-padding, notice padding y |
| `4` | 16 | Field to field, mobile gutter, staff page block gap, toolbar padding x |
| `5` | 20 | Staff card padding |
| `6` | 24 | Desktop gutter, member card padding, section gap |
| `7` | 28 | Staff page top padding |
| `8` | 32 | Member header to content |
| `10` | 40 | Member page top padding |

The staff page is `px-6 pt-7 pb-10` with blocks separated by `gap-4`/`gap-5`. The member page is `px-6 pt-10 pb-14` with `gap-6`. Under `sm` both use `px-4`.

## 5. Radius, borders, elevation

| Token | Value | Classes | Used on |
|---|---|---|---|
| sm | 4 px | `rounded-sm` | Badges, checkboxes, listbox options |
| md | 6 px | `rounded-md` | Buttons, inputs, nav items, member nav pills |
| lg | 8 px | `rounded-lg` | Cards, notices, radio/checkbox cards, tables, menus |
| xl | 12 px | `rounded-xl` | Dialogs, sheets, auth card |
| full | — | `rounded-full` | Avatars, step markers, seal disc |

| Elevation | Value | Classes | Used on |
|---|---|---|---|
| e0 | none | — | Rows, wells, toolbars |
| e1 | `--shadow-e1` + 1 px border | `border shadow-e1` | Cards, secondary buttons |
| e2 | `--shadow-e2` | `shadow-e2` | Popovers, menus, combobox, sticky decision bars, auth card |
| e3 | `--shadow-e3` | `shadow-e3` | Dialogs, sheets |

Overlays use `bg-overlay`. No other shadows are allowed.

## 6. Iconography

- Use Lucide (already installed) with stroke width 2.
- Sizes: 16 px (`size-4`) in controls, badges (12 px, `size-3`) and table rows; 18 px in the rail; 20 px (`size-5`) in notices; 28 px (`size-7`) in empty states.
- An icon is always paired with text, or carries `aria-label` when it stands alone. Decorative icons take `aria-hidden="true"`.

| Meaning | Lucide icon |
|---|---|
| success | `CircleCheck` |
| information | `Info` |
| warning | `TriangleAlert` |
| danger | `CircleX` |
| neutral | `CircleMinus` |
| authority | `Lock` |
| field error | `CircleAlert` |
| provenance | `Archive` |
| specimen | `FlaskConical` |
| search | `Search` |
| filters | `ListFilter` |
| menu | `Menu` |
| row actions | `Ellipsis` |
| back | `ChevronLeft` |
| breadcrumb separator | `ChevronRight` (14 px) |
| download | `Download` |
| print | `Printer` |
| upload | `Upload` |
| file | `FileText` |
| portal switch | `ArrowLeftRight` |
| loading | `LoaderCircle` with `animate-spin` |

Staff rail icons: Members `Users`, Classifications `Tag`, Payment Verification `CircleCheck`, Payment Entry `CreditCard`, Assessments & Balances `ChartNoAxesColumn`, Financial Reports `ChartColumn`, COGS Certificates `Award`, Historical COGS `Archive`, COGS Eligibility `SquareCheck`, PMA Filings `FileText`, Returned Controls `Undo2`, Elections `Vote`, Election Archives `Box`, Finance Setup `SlidersVertical`, Migration Reconciliation `GitMerge`. Permission-only fallback items (Enroll Member, Issue COGS, Record PMA Filing, Record Returned Control, Stage Control Batch) use `Plus`.

## 7. Layout, widths, breakpoints

- Breakpoints are the Tailwind defaults: `sm` 640, `md` 768, `lg` 1024, `xl` 1280.
- The staff rail is 256 px (`w-64`) at ≥ `lg`, collapsible to 64 px (`w-16`). Below `lg` it becomes a left Sheet.
- Content widths are unchanged: focused 48 rem (forms, auth, ballot = `max-w-[50rem]`), standard 68 rem (details, member portal), wide 88 rem (tables, workbenches).
- Grid: 12 columns with `gap-6` inside the content width; 4 columns with `gap-4` below `md`.
- The workbench split is `flex flex-wrap gap-4` with children `flex-[7_1_520px]` and `flex-[5_1_380px]`, `min-w-0`.

## 8. Motion

| Interaction | Spec |
|---|---|
| Hover / press | Color and background only, `transition-[color,background-color,border-color,box-shadow] duration-[120ms] ease-out` |
| Popover, menu, combobox | in: opacity 0→1 + scale .98→1, 160 ms `ease-standard`; out: 120 ms |
| Dialog, sheet | in: opacity + 8 px translate, 200 ms `ease-standard`; out: 150 ms |
| Inertia progress | `color: var(--brand-green-600)`, 3 px, delay 250 ms |
| Skeleton | Pulse 1.6 s; static under reduced motion |
| Data change | No animation |

The existing `prefers-reduced-motion` override in `app.css` stays.

## 9. Accessibility baseline

- WCAG 2.2 AA. Contrast figures above are measured.
- One focus style: `outline-2 outline-offset-2 outline-ring`. Inside table cells and listboxes use `-outline-offset-2`. Never remove it.
- Target sizes are ≥ 24 px everywhere and ≥ 44 px under `sm` (keep today’s `min-h-11 sm:min-h-9` pattern).
- Status always shows icon + label + color. Selection always shows fill + weight + mark.
