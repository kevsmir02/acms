# 03 · Component library

Evidence: [`09-Controls.png`](evidence/png/09-Controls.png), [`10-Containers.png`](evidence/png/10-Containers.png), [`11-DomainParts.png`](evidence/png/11-DomainParts.png), [`12-Interaction.png`](evidence/png/12-Interaction.png).

Conventions:
- Every primitive keeps its current file, export names, props and `data-slot` attributes. Only class strings change, plus the new variants and props listed here.
- Class strings below are normative. Copy them; do not re-derive them. `cn()` merging and the `className` override stay.
- New primitives (`dropdown-menu.tsx`, `tooltip.tsx`) are built on the already-installed `radix-ui` package. No dependency changes.
- No component may draw a colored accent line ([01 §1.5](01-foundations.md)).

---

## 1. Actions

### 1.1 Button — `components/ui/button.tsx`

Base (replaces today’s base string):

```
inline-flex shrink-0 items-center justify-center gap-2 rounded-md text-sm font-medium whitespace-nowrap
border border-transparent transition-[color,background-color,border-color,box-shadow] duration-[120ms] ease-out
outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring
disabled:pointer-events-none aria-disabled:pointer-events-none
[&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4
```

| Variant | Rest | Hover | Pressed (`active:`) | Disabled (`disabled:` / `aria-disabled:`) |
|---|---|---|---|---|
| `default` | `bg-primary text-primary-foreground` | `hover:bg-primary-hover` | `active:bg-primary-pressed active:shadow-[var(--shadow-pressed)]` | `bg-muted text-subtle-foreground` |
| `outline` (secondary) | `bg-card text-foreground border-border-strong shadow-e1` | `hover:bg-sunken` | `active:bg-muted` | `bg-sunken text-subtle-foreground shadow-none` |
| `secondary` | `bg-secondary text-secondary-foreground` | `hover:bg-muted` | `active:bg-border` | `text-subtle-foreground` |
| `ghost` | `bg-transparent text-ink-2` | `hover:bg-muted hover:text-foreground` | `active:bg-border` | `text-subtle-foreground` |
| `destructive-outline` | `bg-card text-status-danger-text border-status-danger-border` | `hover:bg-status-danger-bg` | `active:bg-status-danger-border/40` | `border-border text-subtle-foreground` |
| `destructive` | `bg-destructive text-destructive-foreground` | `hover:bg-destructive-hover` | `active:bg-destructive-pressed` | `bg-muted text-subtle-foreground` |
| `link` | `text-primary underline-offset-[3px]` | `hover:underline hover:text-primary-hover` | — | `text-subtle-foreground` |

Sizes are unchanged: `default` `min-h-11 px-4 sm:min-h-9`; `sm` `min-h-11 px-3 sm:min-h-8 text-[13px]`; `lg` `min-h-11 px-5 text-[15px]`; `xs`, `icon`, `icon-xs`, `icon-sm` and `icon-lg` as today. **Remove `disabled:opacity-50`.**

New prop `loading?: boolean`. When true, render `<LoaderCircle className="animate-spin" aria-hidden />` before the unchanged label and set `aria-busy="true"` and `disabled`. Callers pass `loading={form.processing}`.

Usage:
- One `default` button per view, placed last in its action group.
- `destructive` appears only inside AlertDialogs. Page-level triggers for destructive or irreversible actions use `destructive-outline` and end with “…”.
- A disabled button always has a visible reason next to it (`text-xs text-muted-foreground`), or `aria-describedby` pointing to the notice that explains it. Do not render a button for an action the user lacks permission for.
- Labels are verb + object; add “…” when the button opens a further step.

### 1.2 Icon button

Use `Button size="icon"` with `variant="ghost"` and a required `aria-label`. On the rail use `text-sidebar-foreground hover:bg-sidebar-hover`.

### 1.3 Dropdown menu — new `components/ui/dropdown-menu.tsx`

| Part | Classes |
|---|---|
| Content | `z-50 min-w-[15rem] rounded-lg border border-border bg-popover p-1 shadow-e2` + fade/zoom-95 in/out (tw-animate-css) |
| Item | `flex items-center gap-2.5 rounded-sm px-2.5 h-9 text-sm outline-none data-[highlighted]:bg-muted data-[disabled]:text-subtle-foreground` |
| Destructive item | add `text-status-danger-text data-[highlighted]:bg-status-danger-bg` |
| Separator | `my-1 h-px bg-border` |
| Label | `px-2.5 py-1.5 text-xs text-muted-foreground` |

Destructive items come last, after a separator, and end with “…”.

### 1.4 Tooltip — new `components/ui/tooltip.tsx`

Content: `rounded-md bg-foreground px-2 py-1.5 text-xs/4 text-white max-w-56`. `delayDuration={500}`; the provider’s `skipDelayDuration={0}` lets peers open instantly. A tooltip never holds the only copy of a reason.

---

## 2. Form controls

### 2.1 Label — `components/ui/label.tsx`

`flex items-center gap-1.5 text-[13px]/[18px] font-medium text-foreground select-none peer-disabled:text-subtle-foreground`. Mark an optional field by appending `<span class="font-normal text-muted-foreground">(optional)</span>`. Required fields are unmarked.

### 2.2 Input — `components/ui/input.tsx`

```
h-9 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base sm:text-sm text-foreground
placeholder:text-subtle-foreground transition-[border-color,box-shadow] duration-[120ms]
focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring
aria-invalid:border-status-danger-solid aria-invalid:shadow-[inset_0_0_0_1px_var(--status-danger-solid)]
disabled:cursor-not-allowed disabled:bg-muted disabled:border-border disabled:text-subtle-foreground
file:...(unchanged)
```

- Height: `h-9` on staff pages, `h-11 text-base` on member and auth pages (`className`) and everywhere under `sm` (`max-sm:h-11`).
- With a leading icon, wrap it: `relative` container, icon `absolute left-3 top-1/2 -translate-y-1/2 size-4 text-muted-foreground`, input `pl-9`.
- Placeholders show an example and end with “…”.

### 2.3 Field (pattern, new `components/form-field.tsx`)

```
<div class="flex flex-col gap-1.5 min-w-0">
  <Label for=…>Label <optional/></Label>
  <control aria-describedby="…-help …-error" aria-invalid?/>
  <p id="…-help" class="text-xs/[18px] text-muted-foreground">Help</p>
  <p id="…-error" class="flex items-start gap-1.5 text-xs/[18px] text-status-danger-text"><CircleAlert class="size-3.5 mt-0.5"/>Message</p>
</div>
```

Fields are spaced with `gap-4`. Two-up rows use `grid gap-4 sm:grid-cols-2`. The help line stays visible while an error shows, and the error comes last.

### 2.4 Read-only value (pattern)

A read-only value has no input chrome:

```
<dl><dt class="text-xs text-muted-foreground">PMA number</dt>
<dd class="flex items-center gap-2 min-h-9 text-sm font-medium"><span data-identifier>PMA-SYN-1001</span>
<StatusBadge role="neutral" icon={Lock}>Maintained by chapter staff</StatusBadge></dd></dl>
```

### 2.5 Textarea — `components/ui/textarea.tsx`

Same border, focus, invalid and disabled rules as Input; `min-h-20 px-3 py-2 text-base sm:text-sm`. When a limit exists, show the counter below, right-aligned, as help text: `142 / 1,000`.

### 2.6 NativeSelect — `components/ui/native-select.tsx`

Same rules as Input, plus `appearance-none bg-card pr-9` and a `ChevronDown` 16 px icon at `absolute right-3`. Keep explicit `bg-card text-foreground` (Windows fix).

### 2.7 Checkbox and radio (native inputs, styled)

| Part | Classes |
|---|---|
| Checkbox | `size-[18px] max-sm:size-[22px] appearance-none rounded-sm border border-input bg-card checked:bg-primary checked:border-primary` with a white `Check` (stroke 3) overlay. `focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring`. |
| Radio | `size-[18px] max-sm:size-5 rounded-full border border-input`; checked: `border-primary` with an 8 px (`max-sm:size-2.5`) `bg-primary` dot |
| Disabled | `bg-muted border-border`; label `text-subtle-foreground` |
| Row | `<label class="flex items-center gap-2.5 min-h-9 max-sm:min-h-11 text-sm">`. The whole label is the hit target. |

### 2.8 Choice card (radio/checkbox card)

Used for filing type, ballot candidates, payment allocations and obligation selection.

| State | Classes |
|---|---|
| Rest | `flex items-center gap-3 rounded-lg border border-border-strong bg-card p-3 text-left` |
| Hover | `hover:bg-sunken` |
| Selected | `border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]` |
| Disabled / withdrawn | `border-dashed border-border text-subtle-foreground`; the name is struck through when the record is withdrawn or replaced |
| Focus | `has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring` |

Anatomy: control · optional avatar (44 px initials or approved photo) · title (600) and meta (`text-xs/[18px] text-muted-foreground`) · optional right-aligned amount (`tabular-nums`).

**Payment allocations are never pre-checked (ADR 0004 · Q31).**

### 2.9 MemberCombobox — `components/member-combobox.tsx`

| Part | Classes |
|---|---|
| Input | Input with a leading `Search` icon |
| Listbox | `mt-1 rounded-lg border border-border bg-popover p-1 shadow-e2 max-h-80 overflow-auto` |
| Option | `flex items-center justify-between gap-3 rounded-sm px-2.5 py-2 text-sm`; active `bg-accent`; matched substring `<strong>`; identifier right `font-mono text-[0.92em] text-muted-foreground` (or “Not assigned”) |
| Footer | `mt-1 border-t border-border px-2.5 pt-1.5 pb-1 text-xs text-muted-foreground`: “{n} matches · ↑↓ to move · Enter to select” |
| Empty | “No members match “{query}”.” in the footer style |

Keep the existing listbox semantics and keyboard behavior.

### 2.10 FileUploadField — `components/ui/file-upload-field.tsx`

This is the only file input in the app. Adopt it in `pages/staff/pma/remittance-filings/create.tsx` in place of the native input.

| State | Anatomy and classes |
|---|---|
| Empty | `flex flex-col items-center gap-2 rounded-lg border-[1.5px] border-dashed border-border-strong bg-sunken p-5 text-center`. `Upload` 22 px muted; `Button variant="outline" size="sm"` “Choose file”; help “JPG, PNG or PDF · up to 10 MB” (actual accepted types and size come from the field’s props) |
| Selected | `flex items-center gap-3 rounded-lg border border-border bg-card px-3 py-2.5`. `FileText` 20 px muted; name `truncate font-medium`; meta `text-xs tabular-nums text-muted-foreground` (“412 KB”); `Button variant="ghost" size="sm"` “Remove” |
| Uploading | Selected row + a progress track `mt-1.5 h-1 rounded-full bg-muted` with a fill `bg-brand-green-600` at `form.progress.percentage`; meta “uploading 64 %” |
| Invalid | Row with `border-status-danger-border bg-status-danger-bg`; `CircleX` in `text-status-danger-text`; error line; `Button variant="outline" size="sm"` “Replace” |
| Disabled | Muted ground, subtle text, no hover |

Drag-and-drop is not part of this design.

---

## 3. Navigation and display

### 3.1 Breadcrumb

See [02 §1.3](02-shells.md).

### 3.2 Pagination — `components/pagination-bar.tsx`

`<nav aria-label="Pagination" class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 border-t border-border">`

- Left: “Page n of N” `text-[13px] text-muted-foreground`.
- Right: `flex gap-0.5` with links `inline-flex min-w-8 h-8 items-center justify-center rounded-md text-[13px] text-ink-2 hover:bg-muted`. Current page: `bg-primary text-primary-foreground font-semibold aria-current="page"`. Prev/next use `ChevronLeft`/`ChevronRight` with labels “Previous page” and “Next page”. Unavailable ends get `text-subtle-foreground` and are not links. Gaps show as “…”.
- Below `sm`: “‹ Previous” and “Next ›” as `Button variant="outline" size="lg"` with “Page n of N” between them.

### 3.3 StatusBadge — `components/status-badge.tsx`

```
inline-flex w-fit shrink-0 items-center gap-[5px] h-[22px] px-2 rounded-sm border text-xs/4 font-medium whitespace-nowrap
[&>svg]:size-3 print:border-black print:bg-white print:text-black
```

Role classes: `border-status-{r}-border bg-status-{r}-bg text-status-{r}-text` for `success | information | warning | danger | neutral | authority`. Each role renders its icon from [05 §1](05-status-catalog.md) before the label (`aria-hidden`). New prop `wrap?: boolean` → `h-auto min-h-[22px] py-0.5 whitespace-normal max-w-60` for long labels in dense tables.

### 3.4 Badge — `components/ui/badge.tsx`

Change the base from `rounded-full` to `rounded-sm h-[22px] px-2 text-xs/4 font-medium`. Variants:

| Variant | Classes | Meaning |
|---|---|---|
| `outline` | `border-border-strong bg-card text-ink-2` | Attributes: classification, designation, filing kind, submitter role, version, attempt |
| `provenance` (new) | `border-seal-bronze-border bg-seal-bronze-surface text-seal-bronze` | Provenance: Legacy Current, Paper Record, Recovered, private-custody evidence |
| `secondary` | `bg-secondary text-secondary-foreground` | Counts in tabs |
| `default`, `destructive`, `ghost`, `link` | keep | Not used for status |

Never use `Badge` for a business status. Use `StatusBadge`.

### 3.5 SectionTabs — new `components/section-tabs.tsx`

This replaces the markup in `finance-setup-nav.tsx`, `financial-reports-nav.tsx` and `migration-reconciliation-nav.tsx`, plus the stage tabs and queue tabs. Those three files keep their names and become thin wrappers that pass items.

| Part | Classes |
|---|---|
| Nav | `<nav aria-label={label}>` `flex gap-1 overflow-x-auto pb-2 border-b border-border` (inside a card: `px-3 py-2`) |
| Item | `<Link>` `inline-flex items-center gap-1.5 h-8 px-3 rounded-md whitespace-nowrap text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground` (under `sm`: `h-11`) |
| Current | `bg-accent text-accent-foreground font-semibold`, `aria-current="page"`. **No underline or border.** |
| Count | `Badge variant="secondary"` (`h-[18px] px-1.5 rounded-full text-[11px]`); on the current tab `bg-primary text-primary-foreground`. Warning counts (open discrepancies) use `StatusBadge role="warning"` at the same size. |

Tabs are filled (owner decision, Dec 13, 2026). There is no underline variant. The 1 px neutral `border-b` under the tab row only separates the tabs from the content below.

### 3.6 Segmented control (view switch)

`<div role="group" aria-label=…>` `inline-flex gap-0.5 rounded-lg bg-muted p-[3px]`. Each option is a `<button aria-pressed>` `rounded-md px-3 py-[5px] text-[13px] text-ink-2`; pressed: `bg-card shadow-e1 font-medium text-foreground`. Use it only to switch views of the same data (roster Summary / Comparison columns). It replaces today’s “Summary view” primary button.

### 3.7 Avatar (initials)

`inline-flex items-center justify-center rounded-full bg-brand-green-100 text-accent-foreground font-semibold`. Sizes: 28 px / `text-xs` (utility bar), 32 px / `text-[13px]` (member header, mobile), 44 px / `text-sm` (candidate). A candidate photo replaces it only when an approved photo is on file.

---

## 4. Containers

### 4.1 Card — `components/ui/card.tsx`

| Part | Classes |
|---|---|
| `Card` | `flex flex-col rounded-lg border border-border bg-card text-card-foreground shadow-e1` (drop `gap-5 py-5 rounded-xl shadow-sm`) |
| `CardHeader` | `flex items-start justify-between gap-3 px-5 pt-4 pb-3` (member: `px-6 pt-5`) |
| `CardTitle` | `text-[15px]/[22px] font-semibold` (default `as="h2"` stays) |
| `CardDescription` | `text-[13px]/5 text-muted-foreground` |
| `CardContent` | `px-5 pb-5` (member `px-6 pb-6`) |
| `CardFooter` | `flex items-center justify-end gap-2 px-5 py-3 border-t border-border bg-sunken rounded-b-lg` (action bar) |

Rules:
- One card per object.
- Separate sections inside a card with a section heading and `border-t border-border pt-4`. Never nest cards.
- A card containing a table puts the table flush (no `CardContent` padding).

### 4.2 Metric strip (new `components/metric-strip.tsx`)

This replaces rows of stat cards.

```
<dl class="grid grid-cols-[repeat(auto-fit,minmax(min(160px,100%),1fr))] rounded-lg border border-border bg-card shadow-e1 overflow-hidden">
  <div class="px-4 py-3 border-r border-border last:border-r-0">
    <dt class="text-xs text-muted-foreground">Needs review</dt>
    <dd class="text-xl/7 font-semibold tabular-nums [&[data-tone=warning]]:text-status-warning-text">1</dd>
    <dd class="text-xs text-muted-foreground">optional sub-line</dd>
  </div>
</dl>
```

- Below `sm`: `grid-cols-2` with `border-b` between rows.
- Values never truncate.
- `data-tone` may be `warning` or `danger` only when the metric itself is a problem count. It is never color alone; the label states it.

### 4.3 Detail panel — `components/detail-field.tsx`

`<dl class="grid gap-x-6 gap-y-3.5 grid-cols-1 sm:grid-cols-2 xl:grid-cols-3">`. Each `DetailField` is `<div><dt class="mb-0.5 text-xs/4 text-muted-foreground">Label</dt><dd class="text-sm font-medium">Value</dd></div>`.

- Labels are sentence case. Remove the uppercase tracking.
- Empty values read “Not recorded”, “Not assigned” or “Date unknown” in `font-normal text-muted-foreground`.
- Identifiers use `data-identifier`. Hashes use `font-mono font-normal break-all`.

### 4.4 Notice — `components/ui/alert.tsx`

| Variant (new) | Classes | Icon | Role |
|---|---|---|---|
| `info` | `border-status-info-border bg-status-info-bg` | `Info` | `status` |
| `success` | `border-status-success-border bg-status-success-bg` | `CircleCheck` | `status` |
| `warning` | `border-status-warning-border bg-status-warning-bg` | `TriangleAlert` | `status` |
| `danger` (replaces `destructive`) | `border-status-danger-border bg-status-danger-bg` | `CircleX` | `alert` |
| `authority` | `border-status-authority-border bg-status-authority-bg` | `Lock` | `note` |
| `default` / `neutral` | `border-border bg-card` | `Info` | `note` |

- Base: `grid grid-cols-[20px_1fr_auto] gap-x-3 items-start rounded-lg border px-3.5 py-3 text-sm`.
- Icon: `size-5 text-status-{r}-text`.
- `AlertTitle`: `font-semibold text-status-{r}-text`. `AlertDescription`: `text-foreground text-[13px]/5` (member `text-[15px]`).
- An optional third column holds one action (`Button variant="outline" size="sm"`, `self-center`).
- Notices that describe a business condition are never dismissible. Flash success may be dismissed with a ghost icon button (`X`, `aria-label="Dismiss"`).
- Keep `destructive` as a deprecated alias of `danger` until every caller moves.

### 4.5 AuthorityStrip — new `components/authority-strip.tsx` (P-04)

This replaces paragraph-length GATE/ADR callouts at the top of pages.

```
<section aria-label="Authority limit" class="rounded-lg border border-status-authority-border overflow-hidden">
  <div class="flex flex-wrap items-center gap-2.5 bg-status-authority-bg px-3 py-2 text-[13px] text-status-authority-text">
    <Lock class="size-4" aria-hidden/>
    <strong class="font-semibold">{title} · {codes}</strong>
    <span class="flex-1 min-w-0 text-foreground">{summary}</span>
    <button aria-expanded aria-controls class="font-medium underline-offset-[3px] hover:underline">Details | Hide details</button>
  </div>
  <div id=… hidden? class="bg-card px-3.5 py-3 text-[13px]/5 flex flex-col gap-1.5">{verbatim approved wording, unchanged}</div>
</section>
```

- Props: `title` (plain language, e.g. “Restricted custody”), `codes` (e.g. “GATE-01 · ADR 0002”), `summary` (one sentence), `children` (the existing wording, verbatim).
- It always renders, sits directly under the page header, and is never dismissible.
- In print it renders expanded.
- Below `sm` the summary hides; title and Details stay.

### 4.6 Data table — `components/ui/table.tsx`

| Part | Classes |
|---|---|
| Container (`table-container`) | `relative w-full overflow-x-auto print:overflow-visible`; when it scrolls: `tabIndex=0`, `role="region"`, `aria-label="{table name}"`, and the edge shadow `[background:linear-gradient(to_right,var(--card)_30%,transparent),linear-gradient(to_left,var(--card)_30%,transparent)_100%_0,radial-gradient(farthest-side_at_0_50%,oklch(0_0_0/.12),transparent),radial-gradient(farthest-side_at_100%_50%,oklch(0_0_0/.12),transparent)_100%_0] [background-repeat:no-repeat] [background-size:40px_100%,40px_100%,12px_100%,12px_100%] [background-attachment:local,local,scroll,scroll]` |
| `Table` | `w-full border-separate border-spacing-0 text-sm` |
| `TableHeader` `th` | `sticky top-0 z-10 h-auto bg-sunken px-3 py-2.5 text-left align-middle text-xs/4 font-semibold text-muted-foreground border-b border-border whitespace-nowrap` |
| `TableRow` | `group` (no row border, no default hover) |
| `TableCell` | `px-3 py-[11px] align-middle border-b border-border group-last:border-b-0` |
| Row with a link | `hover:[&>td]:bg-sunken` |
| Selected or current row | `[&>td]:bg-accent` + `aria-selected` / `aria-current` |
| `TableFooter` `td` | `bg-sunken font-semibold border-t border-border-strong border-b-0 px-3 py-2.5` |
| Compact density | `text-[13px]/[18px]`, cells `py-2` |
| Numeric cells/heads | `text-right tabular-nums whitespace-nowrap` (also `data-numeric`). Amounts never wrap; “PHP” and the figure stay on one line. |
| Action cells | `text-right whitespace-nowrap`; give the column enough width for its longest label (e.g. 16 % for “Record disposition…”) |
| Sticky first column (scrollers) | `sticky left-0 z-[5] bg-card shadow-[1px_0_0_var(--border)]`; on `th` `bg-sunken` |

Cell rules:
- Names wrap and never truncate.
- Identifiers use `data-identifier`.
- Empty values are muted words (“None”, “Not assigned”), not badges or dashes.
- The primary cell holds the row link (`font-medium`). The row itself is not clickable.
- Row actions sit in the last column: one `outline sm` button or a ghost `Ellipsis` menu with `aria-label="More actions for {name}"`.
- Totals print once at the end (keep today’s print rule that `tfoot` is a row group).

### 4.7 Filter toolbar (new `components/filter-toolbar.tsx`)

Placed directly above the table, inside the same card.

```
<form method="get" class="flex flex-wrap items-center gap-2.5 px-4 py-3 bg-sunken border-b border-border">
  <search input flex-[1_1_260px] max-w-[380px]> <NativeSelect w-[170–230px]>… 
  <Button variant="outline">Apply</Button> <Button variant="ghost" asChild><Link>Clear</Link></Button>
  <span class="ml-auto text-[13px] text-muted-foreground">Showing 1–10 of 32 · Standing: Active</span>
</form>
```

- A control whose value differs from its default gets `border-primary shadow-[inset_0_0_0_1px_var(--primary)]`, and its value is echoed in the count line.
- Clear appears only when a filter is active. It links to the unfiltered URL.
- Apply stays an explicit submit, as today. Auto-apply is out of scope.
- Below `md`: search + “Filters (n)” `Button variant="outline" size="lg"` with `ListFilter`. That button opens `Sheet side="right"` holding the selects at `h-11`, a ghost “Clear” and a primary “Apply filters” (“Show N results” only with P-09).

### 4.8 Overlays

| Component | Classes / rules |
|---|---|
| `DialogOverlay` / `AlertDialogOverlay` | `bg-overlay` (replace `bg-black/50`) |
| `DialogContent` / `AlertDialogContent` | `rounded-xl border border-border bg-card p-[22px] shadow-e3 max-w-[32rem] gap-3.5`. Below `sm`: bottom sheet `inset-x-0 bottom-0 top-auto translate-x-0 translate-y-0 rounded-b-none max-w-none pb-[max(22px,env(safe-area-inset-bottom))]` with stacked actions. |
| Title | `text-[17px]/6 font-semibold`. It names the action, the object and the amount: “Confirm payment of PHP 2,500.00?” |
| Description | `text-sm text-muted-foreground`. It states the consequence and whether it can be undone. |
| Footer | `flex flex-col-reverse gap-2 sm:flex-row sm:justify-end`. Cancel is `outline`; confirm is `default` (or `destructive`). |
| Focus | `onOpenAutoFocus` targets Cancel for destructive or irreversible confirmations. Focus returns to the trigger. |
| `SheetContent` | `bg-card shadow-e3`; right `w-[min(24rem,85vw)]`, left `w-4/5 max-w-xs`; overlay `bg-overlay`; `overscroll-contain`; duration 200 ms in / 150 ms out (replace 500/300) |
| `PopoverContent` | `rounded-lg border-border shadow-e2` |

### 4.9 Document viewer — `components/finance/proof-viewer.tsx`

| Part | Spec |
|---|---|
| Header | `px-4 py-3 border-b`: title “Payment proof” (card title), meta “{file} · private storage · {size}” (help), `Badge variant="outline"` “Version n”; provenance `Badge variant="provenance"` when recovered |
| Toolbar | `flex flex-wrap items-center gap-1 px-2.5 py-1.5 bg-sunken border-b`. Ghost `sm` buttons: Zoom out (−), value `tabular-nums min-w-11 text-center text-[13px]`, Zoom in (+), Rotate 90°, Fit, Actual size, Reset; spacer; Expand (ghost), Download (`outline sm`) |
| Canvas | `bg-[repeating-linear-gradient(45deg,var(--sunken)_0_10px,var(--muted)_10px_20px)]`; the document centered on `bg-card shadow-e2`; height 430 px in the workbench, 220 px on mobile |
| Fallback | Text “Inline preview isn’t available in this browser.” + `outline` “Open in new tab” + `outline` “Download” |
| Missing file | `rounded-lg border-2 border-dashed border-seal-bronze-border bg-seal-bronze-surface p-5`, `FileX` icon, “No proof file was preserved for this attempt.”, provenance badge. Never placeholder art. |

Keep all existing zoom, rotate, expand and download behavior.

### 4.10 Skeleton (new `components/ui/skeleton.tsx`)

`rounded-sm bg-[linear-gradient(90deg,var(--muted),oklch(0.975_0.004_135),var(--muted))] bg-[length:200%_100%] animate-[pulse_1.6s_ease-in-out_infinite] motion-reduce:animate-none h-3`. A table skeleton mirrors the real columns and row height. It is shown only after 300 ms and wrapped in `aria-busy="true"`.

### 4.11 Empty state (new `components/empty-state.tsx`)

`flex flex-col items-center gap-2 px-4 py-7 text-center`:
- Icon 28 px muted.
- Title `font-semibold`.
- Body `text-[13px] text-muted-foreground max-w-[360px]`.
- Actions `flex gap-2`.

Variant `dashed` adds `rounded-lg border border-dashed border-border-strong` (use it when nothing exists yet). The no-results variant has no border.

---

## 5. Domain components

| Component | File | Anatomy and classes |
|---|---|---|
| **Obligation ledger card** | `components/obligation-list.tsx` (member and staff views) | Card. Header: title (card title), period + schedule (help), `StatusBadge` right. Component table (compact): Component \| Amount (right). `tfoot` “Total due”. Footer row `px-[18px] py-2.5 border-t text-xs text-muted-foreground` with a provenance badge + note. Voided rows: amounts `line-through text-muted-foreground`. |
| **Payment decision panel** | `pages/staff/finance/verifications/show.tsx` | Card, no padding. (1) A 3-cell strip `grid grid-cols-3 border-b`: Submitted, Claimed, Variance. The variance cell takes `bg-status-{role}-bg` with label and value in `text-status-{role}-text` (role from the variance mapping). (2) `<fieldset>` `px-4 py-3.5 flex flex-col gap-2` with `<legend class="float-left w-full mb-1 text-[13px] font-medium">Confirm each allocation · <span class="font-normal text-muted-foreground">n of N confirmed</span></legend>` and choice cards (checkbox), never pre-checked. (3) Action bar `CardFooter sticky bottom-0`: helper text `flex-1 text-xs` (“Check every allocation to enable Confirm.” / “Both actions ask for confirmation.”), `destructive-outline` “Decline…”, `default` “Confirm payment…”. |
| **Eligibility checklist (staff)** | `pages/staff/cogs/eligibility/*` | `grid grid-cols-[repeat(auto-fit,minmax(min(200px,100%),1fr))]` in a Card. Each cell: `p-3 border-r border-border last:border-r-0 flex flex-col gap-1.5 text-[13px]`. Line 1: role icon + finding label in `font-semibold text-status-{r}-text`. Line 2: check label. **No colored bars.** Cells follow `CogsEligibilityCheckCode` order. |
| **Eligibility checklist (member)** | `pages/member/cogs-status.tsx` | Card `p-6`. Header: “What still needs to happen” (section title) + coverage line (help). Rows `grid grid-cols-[28px_1fr_auto] gap-x-3 gap-y-1 py-4 border-t`: 22 px role icon in `text-status-{r}-solid`; check label (600) + explanation (`text-[15px] text-muted-foreground`); `StatusBadge`. A next-step well: `mt-2 rounded-md bg-sunken px-3 py-2.5 text-sm` with “**Next step:** …”. |
| **Lifecycle tracker** | new `components/lifecycle-tracker.tsx` | `<ol class="grid grid-cols-[repeat(auto-fit,minmax(min(170px,100%),1fr))] gap-2">`. Item: `flex gap-2.5`, marker `size-6 rounded-full inline-flex items-center justify-center`. Done: `bg-status-success-solid` + white `Check` (stroke 3). Held: `border-2 border-status-authority-solid` + `Lock` 12 px. Pending: `border-2 border-dashed border-border-strong`. Text: label (600, 13 px) + sub-line (muted). Current: `aria-current="step"`. Off-path end states (Superseded, Withdrawn) render as a `Notice` above the tracker, not as a step. |
| **Readiness rail** | `pages/staff/elections/certification.tsx` | Card `p-4`. Header: card title + summary `StatusBadge` (“n gate(s) open”). Rows `flex items-center gap-2.5 py-2 border-b last:border-b-0 text-sm`: role icon, gate name (`flex-1`, 600 when open), value (`text-[13px] text-muted-foreground` or `StatusBadge`). The resolving action sits in a warning `Notice` under the rows with its button in the action column. |
| **Ballot position** | `pages/member/elections/ballot.tsx` | `<fieldset class="Card p-5 flex flex-col gap-2.5">`, `<legend class="float-left w-full flex justify-between">` title 17/600 + counter `StatusBadge` (information while not full, success when full) “n of N selected” with `aria-live="polite"`. Rule line (`text-sm text-muted-foreground`). Candidates are choice cards (radio for 1 seat, checkbox for many) with a 22 px control, a 44 px avatar, name 600 and meta with a “Read biography” link. When the maximum is reached, unselected cards get `opacity-60` and are inert. Withdrawn or replaced candidates follow §2.8. |
| **Ballot step indicator** | same page | `<ol class="grid grid-cols-3 gap-2">`. Items `rounded-md border px-3 py-2 text-sm`. Current: `border-primary bg-accent text-accent-foreground font-semibold aria-current="step"`. Done: `border-border bg-card text-ink-2` with a `Check` prefix. Upcoming: `border-border text-muted-foreground`. Labels: “1 · Select”, “2 · Review & confirm”, “3 · Recorded”. |
| **Ballot review and confirmation** | same page | Review: Card `p-[22px]`, `<dl>` rows `flex justify-between py-3 border-t`: position (600) → choices, or “No selection”. Copy: “After you confirm, your ballot is recorded once and your choices are sealed. You will not be able to view or change them.” Actions: `outline lg` “Change choices”, `default lg` “Confirm and cast ballot”. Recorded: centered `role="status"` card with a 56 px success circle + `Check`, title “Your ballot has been recorded”, sealed-choice sentence, `outline` “Back to elections”. |
| **Tally table** | `components/elections/aggregate-counts-body.tsx` | Compact table: Candidate \| Code (mono) \| Votes (right) \| Share. Share cell: `flex items-center gap-2`, track `flex-1 h-2 rounded-sm bg-muted`, fill `bg-brand-green-600`, value `tabular-nums`. A tie at the seat boundary shows `StatusBadge role="warning"` “Tie at seat boundary” beside the name. |
| **Reconciliation count table** | `pages/staff/migration/reconciliation/show.tsx` | Compact table: Source collection (mono) \| Source \| Staged \| Held (right) \| Status badge; `tfoot` totals. A mismatch shows “3 of 4” in `text-status-danger-text` inside the cell. Never a cell fill. |
| **Discrepancy table** | same | Columns and widths: Discrepancy 26 % (human label 500 + stored code `font-mono text-xs text-muted-foreground [overflow-wrap:anywhere]` beneath) \| Source record 19 % (collection `font-mono whitespace-nowrap`, then “Record {id}” as help text with the id in mono) \| Amount 12 % (right, `whitespace-nowrap`; negative in `text-status-danger-text` with “−”) \| Classification 12 % (badge) \| Disposition 15 % (`StatusBadge wrap` for long labels) \| action 16 % (`outline sm` “Record disposition…”, or ghost “View” when not actionable; `whitespace-nowrap`). Table `min-w-[960px]`; it fits the wide content area at 1440 px without scrolling. No row checkboxes or bulk actions (Q25). |
| **Specimen mark** | certificate views + print | Container `relative border-[3px] border-dashed border-seal-bronze-frame bg-[repeating-linear-gradient(-30deg,oklch(0.53_0.095_68/.06)_0_22px,transparent_22px_44px)]`. Band text “SYNTHETIC SPECIMEN · NOT AN OFFICIAL CERTIFICATE” `font-bold tracking-[0.12em] text-seal-bronze bg-seal-bronze-surface border border-seal-bronze-border px-3 py-2` (thumbnail: rotated −12°; print: full-width band rotated −14° beneath the text). Mandatory for every `CogsSpecimenMode::SyntheticSpecimen` artifact; it cannot be hidden. |
| **Variance readout** | `VarianceStatusBadge` | Keep the existing mapping (exact match neutral, excess info, shortfall danger). Label: “Exact match”, “Excess PHP n”, “Shortfall PHP n”. |
