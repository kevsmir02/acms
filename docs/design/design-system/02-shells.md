# 02 · Application shells and navigation

Evidence: [`05-StaffShell.png`](evidence/png/05-StaffShell.png), [`06-MemberShell.png`](evidence/png/06-MemberShell.png), [`07-Auth.png`](evidence/png/07-Auth.png), [`08-Rail.png`](evidence/png/08-Rail.png).

Shell structure, routes, permission filtering, skip links, `data-acms-shell-chrome`, the dual-role portal switch and the mobile Sheet behavior all stay exactly as implemented (D-01, D-02, D-03, ADR 0005). This file changes only how they look.

## 1. Staff workspace — `resources/js/layouts/staff-workspace-layout.tsx`

### 1.1 Anatomy (≥ 1024 px)

```
┌ rail 256 ─────────┬ utility bar 64 ───────────────────────────────────────┐
│ lockup        [⊟] │ breadcrumb ……………………………………………  [avatar email ⌄] │
│ GROUP             ├──────────────────────────────────────────────────────┤
│  ▣ Item (active)  │ page header                                          │
│  ▢ Item           │ authority strip / flash                              │
│ GROUP             │ work surface                                         │
│  ▢ Item           │                                                      │
│ ……                │                                                      │
│ [⇄ Switch to      │                                                      │
│   Member Portal]  │                                                      │
└───────────────────┴──────────────────────────────────────────────────────┘
```

### 1.2 Rail

| Part | Classes / values |
|---|---|
| Container | `sticky top-0 h-dvh w-64 shrink-0 flex flex-col bg-sidebar text-sidebar-foreground` (collapsed: `w-16`) |
| Header | `h-16 flex items-center gap-2.5 px-4 border-b border-sidebar-border`. Compact lockup ([01 §1.2](01-foundations.md)). Collapse button: ghost icon button, `text-sidebar-foreground hover:bg-sidebar-hover`, icon `PanelLeft`, `aria-label="Collapse navigation"` / `"Expand navigation"`. |
| Nav | `<nav aria-label="Staff navigation">`, `flex-1 overflow-y-auto px-2.5 pt-1.5 pb-4 flex flex-col gap-0.5` |
| Group label | `<p>` `px-[13px] pt-3.5 pb-1 text-[11px]/4 font-semibold uppercase tracking-[0.06em] text-sidebar-muted` |
| Item | `<Link>` `flex items-center gap-2.5 h-9 px-2.5 rounded-md text-sm text-sidebar-foreground hover:bg-sidebar-hover hover:text-white`, icon 16 px |
| Item (active) | add `bg-sidebar-active text-white font-semibold`, `aria-current="page"`. **No border, bar or marker.** |
| Focus | `focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white` (white ring on green; 12.5 : 1) |
| Foot | `p-2.5 border-t border-sidebar-border`. “Switch to Member Portal” link: `flex items-center gap-2.5 h-10 px-2.5 rounded-md border border-sidebar-outline text-[13px] text-sidebar-foreground hover:bg-sidebar-hover`, icon `ArrowLeftRight`. Rendered only when it is today. |
| Collapsed (64 px) | Icons centered, labels visually hidden, each item wrapped in a tooltip with its label. Group labels become a 1 px `bg-sidebar-border` separator with `my-2`. |

Group order and item order are unchanged: Membership · Finance · Certificates · Elections · Administration (see [01 §6](01-foundations.md) for icons).

### 1.3 Utility bar

| Part | Classes / values |
|---|---|
| Container | `h-16 flex items-center gap-3 px-6 bg-card border-b border-border` |
| Breadcrumb | `<nav aria-label="Breadcrumb">`, `flex-1 min-w-0 flex items-center gap-1.5 text-[13px] text-muted-foreground`. Separator: `ChevronRight` 14 px `aria-hidden`. Ancestors are `<Link>` with `hover:text-foreground hover:underline`. Current page: `<span aria-current="page" class="text-foreground font-medium truncate">`. Identifiers in crumbs use `font-mono`. |
| User menu trigger | Ghost button `gap-2.5 px-2`: avatar (`size-7 rounded-full bg-brand-green-100 text-accent-foreground text-xs font-semibold`, two initials), email `text-[13px]` truncated at `max-w-56`, `ChevronDown`. |
| User menu | Dropdown (e2): email (muted, full), separator, “Sign out” (it posts the same logout form as today). |

The “STAFF WORKSPACE” label in today’s bar is removed. Desktop “Back to …” buttons are removed in favor of the breadcrumb once P-07 is approved; until then keep them as `variant="ghost" size="sm"` with `ChevronLeft`, placed in the page header actions.

### 1.4 Below 1024 px

- Bar: `h-14 bg-sidebar text-white px-2 flex items-center gap-2`. It holds a menu button (44 px, `Menu`, `aria-label="Open navigation"`), a 28 px seal on a white disc, the current section name (`text-[15px] font-semibold flex-1 truncate`) and a 32 px avatar.
- Detail pages replace the menu button with a back button (`ChevronLeft`, `aria-label="Back to {parent}"`) and show a two-line title: parent at `text-[11px]/[14px] text-muted-foreground`, current at `text-[15px]/5 font-semibold`, with the bar on `bg-card` and a bottom border.
- Navigation opens the same rail content in `Sheet side="left"` (`w-4/5 max-w-xs bg-sidebar`).

## 2. Member portal — `resources/js/layouts/member-portal-layout.tsx`

| Part | Classes / values |
|---|---|
| Header | `bg-card border-b border-border`; inner `max-w-[71rem] mx-auto px-6 h-16 flex items-center gap-6` (68 rem content + gutters) |
| Lockup | Seal 36 px + “Angeles City Medical Society” `font-serif text-[17px] font-semibold`, linked to the member landing route |
| Nav | `<nav aria-label="Member portal">`, `flex flex-1 gap-1`. Items: My Profile · My Obligations · COGS Status · Elections (same conditions as today) |
| Nav item | `inline-flex items-center h-[38px] px-3 rounded-md text-[15px] font-medium text-ink-2 hover:bg-muted` |
| Nav item (active) | `bg-accent text-accent-foreground font-semibold`, `aria-current="page"`. **No underline or rule.** |
| Account | Avatar button (32 px) → menu with email, “Switch to Staff Workspace” (dual-role only, as today), “Sign out” |
| Content | `max-w-[68rem] mx-auto px-6 pt-10 pb-14 flex flex-col gap-6`; body `text-base/6` |
| < 768 px | Header `h-[60px] px-4`: 32 px seal, page name `text-[15px] font-semibold flex-1`, menu button (44 px). Nav opens `Sheet side="right"` with full-width 48 px items. Content `px-4 pt-5`. |

## 3. Authentication — `resources/js/layouts/auth-layout.tsx`

Applies to sign-in, account recovery, activate account, reset password and invalid-link screens (`resources/js/pages/auth/*`).

| Part | Classes / values |
|---|---|
| Frame | `min-h-dvh flex flex-wrap bg-background` |
| Brand panel (≥ 1024 px) | `flex-[1_1_520px] bg-sidebar text-sidebar-foreground p-14 flex flex-col justify-between`. Seal 132 px on a white disc (`p-[5px]`); eyebrow “Est. 1972 · Pampanga” `text-seal-lime` (eyebrow style); title “Angeles City Medical Society” `font-serif text-[40px]/12 font-semibold text-white`; purpose sentence `text-[17px]/[27px]`; foot line `text-[13px] text-brand-green-300` with the office contact (placeholder until Q26 is settled). **No edge line.** |
| Form side | `flex-[1_1_520px] flex items-center justify-center px-6 py-12` |
| Card | `w-full max-w-[420px] bg-card border border-border rounded-xl shadow-e2 p-7 flex flex-col gap-[18px]` |
| Card heading | Title `text-2xl/8 font-semibold` (task cards `text-xl/7`); description `text-[15px] text-muted-foreground` |
| Fields | `Input` at `h-11 text-base`; password field with a trailing ghost icon button `Eye`/`EyeOff` (`aria-label="Show password"` / `"Hide password"`) |
| Error | `Alert variant="danger"` above the fields + `aria-invalid` on the field |
| Primary | `Button size="lg" className="w-full"` |
| Secondary help | `rounded-lg bg-sunken px-3.5 py-3 text-[13px] text-ink-2` |
| Synthetic verification | `StatusBadge role="authority"` beside the card title |
| < 1024 px | Brand panel hidden. The card is preceded by a centered 64 px seal and the serif name at 20 px. |

## 4. Page header (shared, new component `components/page-header.tsx`)

```
[breadcrumb lives in the utility bar]
<h1>Title</h1>                                     [secondary…] [Primary]
Description (one line)
[status badges: roles first, then attribute badges]
[AuthorityStrip]   (only if the page has a gate/custody limit)
[Flash]            (only when present)
```

| Part | Classes |
|---|---|
| Wrapper | `flex flex-col gap-4` |
| Title row | `flex flex-wrap items-end justify-between gap-4` |
| Title | Staff `text-2xl/8 font-semibold tracking-[-0.011em]`; member `text-[28px]/9` |
| Description | Staff `text-[13px]/5 text-muted-foreground`; member `text-[15px]` |
| Badge row | `flex flex-wrap gap-1.5` |
| Actions | `flex flex-wrap gap-2`. The primary button is last (rightmost) and is the only `variant="default"` on the page. |
| < 768 px | Actions move under the title. The primary becomes `w-full` (`size="lg"`); every other action goes into an overflow `DropdownMenu` (`Ellipsis`, `aria-label="More actions"`). |

Props: `title`, `description?`, `badges?: ReactNode`, `actions?: ReactNode`, `authority?: ReactNode`, `variant?: 'staff' | 'member'`.

## 5. Local navigation inside a module

- **Sub-pages** (Finance Setup, Financial Reports, Migration Reconciliation, stage tabs): use the `SectionTabs` component ([03 §3.5](03-components.md)) directly under the page header.
- **Election workspace** (P-05): `<nav aria-label="Election workspace">` in a `Card` of `w-[220px] p-2`, laid out as a column of 36 px links. Each link carries its step icon (`CircleCheck` success-solid when done, `TriangleAlert` warning-solid when blocked, `Circle` subtle when not reached). The current link has `bg-accent text-accent-foreground font-semibold`. Below 1024 px it becomes a horizontal `SectionTabs`.
