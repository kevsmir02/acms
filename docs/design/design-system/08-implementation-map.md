# 08 · Implementation map

Paths are relative to the repository at the accepted revision `f127266` (PR #76). The local `main` checkout at `d800409` is older; implement on top of the accepted `main`.

Nothing here changes routes, controllers, policies, permissions, enums, migrations, props or tests that assert business behavior. Each slice is a presentation change verified against the evidence images.

## 1. Component → source file

| Design component | Source file | Change type | Spec |
|---|---|---|---|
| Tokens, fonts, print rules | `resources/css/app.css` | Replace `:root`; extend `@theme`; add base and print rules | [`tokens.css`](tokens.css) |
| Serif font files (P-02) | `resources/fonts/source-serif-4-latin-{500,600}-normal.woff2`, `resources/fonts/OFL-LICENSES.txt` | Add | [01 §3](01-foundations.md) |
| Seal assets (P-01, P-03) | `public/images/brand/acms-seal.png`, `pma-seal.png` | Add (copied from legacy paths) | [01 §1.1](01-foundations.md) |
| Theme color meta | `resources/views/app.blade.php` | `<meta name="theme-color" content="#0a301b">` | — |
| Button | `components/ui/button.tsx` | Restyle + `loading` prop | [03 §1.1](03-components.md) |
| Dropdown menu | `components/ui/dropdown-menu.tsx` | **New** (radix-ui) | [03 §1.3](03-components.md) |
| Tooltip | `components/ui/tooltip.tsx` | **New** (radix-ui) | [03 §1.4](03-components.md) |
| Label | `components/ui/label.tsx` | Restyle | [03 §2.1](03-components.md) |
| Input | `components/ui/input.tsx` | Restyle | [03 §2.2](03-components.md) |
| Form field | `components/form-field.tsx` | **New** wrapper | [03 §2.3](03-components.md) |
| Textarea | `components/ui/textarea.tsx` | Restyle | [03 §2.5](03-components.md) |
| Native select | `components/ui/native-select.tsx` | Restyle + chevron | [03 §2.6](03-components.md) |
| Checkbox / radio / choice card | page markup; optional `components/choice-card.tsx` (**new**) | Restyle native inputs | [03 §2.7–2.8](03-components.md) |
| Member combobox | `components/member-combobox.tsx` | Restyle | [03 §2.9](03-components.md) |
| File upload | `components/ui/file-upload-field.tsx` | Restyle + progress/invalid rows | [03 §2.10](03-components.md) |
| Pagination | `components/pagination-bar.tsx` | Restyle | [03 §3.2](03-components.md) |
| Status badge | `components/status-badge.tsx` | Authority role, icons, catalog mappers | [03 §3.3](03-components.md), [05](05-status-catalog.md) |
| Badge | `components/ui/badge.tsx` | Shape + `provenance` variant | [03 §3.4](03-components.md) |
| Section tabs | `components/section-tabs.tsx` (**new**); `finance-setup-nav.tsx`, `financial-reports-nav.tsx`, `migration-reconciliation-nav.tsx` become wrappers | New + refactor | [03 §3.5](03-components.md) |
| Segmented control | `components/segmented-control.tsx` (**new**) | New | [03 §3.6](03-components.md) |
| Card | `components/ui/card.tsx` | Restyle | [03 §4.1](03-components.md) |
| Metric strip | `components/metric-strip.tsx` (**new**) | New | [03 §4.2](03-components.md) |
| Detail field | `components/detail-field.tsx` | Restyle | [03 §4.3](03-components.md) |
| Notice | `components/ui/alert.tsx` | New variants | [03 §4.4](03-components.md) |
| Authority strip (P-04) | `components/authority-strip.tsx` (**new**) | New | [03 §4.5](03-components.md) |
| Table | `components/ui/table.tsx` | Restyle + sticky + scroller | [03 §4.6](03-components.md) |
| Filter toolbar | `components/filter-toolbar.tsx` (**new**) | New | [03 §4.7](03-components.md) |
| Dialog / AlertDialog / Sheet / Popover | `components/ui/dialog.tsx`, `alert-dialog.tsx`, `sheet.tsx`, `popover.tsx` | Restyle; mobile bottom sheet | [03 §4.8](03-components.md) |
| Proof viewer | `components/finance/proof-viewer.tsx` | Restyle + fallback/missing states | [03 §4.9](03-components.md) |
| Skeleton | `components/ui/skeleton.tsx` (**new**) | New | [03 §4.10](03-components.md) |
| Empty state | `components/empty-state.tsx` (**new**) | New | [03 §4.11](03-components.md) |
| Page header | `components/page-header.tsx` (**new**) | New | [02 §4](02-shells.md) |
| Lifecycle tracker | `components/lifecycle-tracker.tsx` (**new**) | New | [03 §5](03-components.md) |
| Obligation ledger | `components/obligation-list.tsx` | Restyle | [03 §5](03-components.md) |
| Undated reconciliation callout | `components/undated-reconciliation-callout.tsx` | Use `Alert variant="warning"` | [04](04-states.md) |
| Payment forms | `components/additional-transfer-form.tsx`, `components/replacement-proof-form.tsx` | Fields, FileUploadField, choice cards | [03 §2](03-components.md) |
| Election dialogs | `components/elections/election-action-dialogs.tsx`, `certification-action-dialogs.tsx`, `voter-roll-action-dialogs.tsx` | Dialog conventions | [03 §4.8](03-components.md) |
| Tally / counts | `components/elections/aggregate-counts-body.tsx` | Metric strip + tally table | [03 §5](03-components.md) |
| Report shells | `components/financial-report-shell.tsx`, `components/elections/election-report-shell.tsx` | Masthead + print footer | [07 §2](07-responsive-print.md) |
| Account access cards | `components/staff/member-account-activation-card.tsx`, `member-account-recovery-card.tsx`, `member-assisted-account-access-card.tsx` | Card conventions | [03 §4.1](03-components.md) |
| Staff shell | `layouts/staff-workspace-layout.tsx` | Restyle | [02 §1](02-shells.md) |
| Member shell | `layouts/member-portal-layout.tsx` | Restyle | [02 §2](02-shells.md) |
| Auth shell | `layouts/auth-layout.tsx` | Restyle | [02 §3](02-shells.md) |
| Unsaved changes (P-06) | `hooks/use-unsaved-changes-guard.ts` | In-app AlertDialog | [04 §2](04-states.md) |
| Error pages | `pages/errors/forbidden.tsx`; **new** `resources/views/errors/{404,419,500}.blade.php` | Restyle / add | [04 §2](04-states.md) |
| Pages | `pages/**` | Compose with the patterns | [06 §3](06-screens.md) |

## 2. Slices (in order)

Each slice is one reviewable change. After each slice, compare the listed evidence at 1440 / 1280 / 768 / 390 px.

| # | Slice | Files | Compare with | Acceptance |
|---|---|---|---|---|
| 1 | Tokens and type | `app.css`, fonts (if P-02), `app.blade.php` | `03-Tokens`, `04-Type` | Every page renders with the new palette; no hard-coded navy remains (`grep -r "oklch(0.32 0.065 248)"` returns nothing); contrast spot-check passes |
| 2 | Primitives | button, label, input, textarea, native-select, badge, status-badge, alert, card, table, pagination-bar, detail-field, dialog, alert-dialog, sheet, popover; new dropdown-menu, tooltip, skeleton | `09-Controls`, `10-Containers`, `12-Interaction`, `14-Statuses` | Every state in [04 §1](04-states.md) checked by hand on three real pages; no `opacity-50` disabled styles remain |
| 3 | Shells | the three layouts; page-header, section-tabs, segmented-control; the three nav wrappers | `05-StaffShell`, `06-MemberShell`, `07-Auth`, `08-Rail` | Permission-filtered items unchanged (existing tests pass); keyboard and skip-link checks; no accent lines |
| 4 | Shared domain parts | metric-strip, filter-toolbar, authority-strip (if P-04), empty-state, lifecycle-tracker, file-upload-field, proof-viewer, obligation-list, report shells, election dialogs, counts body | `11-DomainParts`, `13-Feedback`, `27-PrintReport` | Print preview of FR-01/02/03 matches `27-PrintReport.pdf` structure |
| 5 | Index pages (P1) | all `*/index.tsx` | `15-Roster`, `24-MobileRoster` | Filters still submit the same GET params; no page-level overflow at 390 px |
| 6 | Workbenches and details (P2, P3) | verifications/show, certificates/show, eligibility/show, identities/show, media/show, rehearsals/show, returned controls/batches show, filings show, archives show, members/show | `16-Verification`, `18-Certificate`, `26-MobileVerify` | Allocations never pre-checked; issue and release remain separate actions; every confirm is still an AlertDialog |
| 7 | Forms (P4) | members create/edit, payment-submissions, pma creates, cogs create, elections create | `17-MemberPayment` (form), `25-MobilePayment` | Validation and focus behavior unchanged; FileUploadField used for PMA filing |
| 8 | Elections workspace and ballot | elections show/voter-roll/participation/counts/certification/handoff/filing, member ballot | `19-Ballot`, `20-ElectionDesk` | Sealed-choice copy present; ballot review restates every position |
| 9 | Member portal | profile, obligations, cogs-status, elections index | `06-MemberShell`, `17-MemberPayment` | Replacement proof stays linked to its declined submission |
| 10 | Reconciliation and reports | migration/*, finance/reports/* | `21-Reconciliation`, `22-Reports` | No bulk disposition controls; report month params unchanged |
| 11 | States and errors | skeletons, empty states, error pages, unsaved dialog (if P-06) | `13-Feedback` | 403/404/419/500 render branded; reduced motion respected |

## 3. Verification for every slice

- `vendor/bin/pint` is not affected (no PHP changes) except slice 11’s Blade views.
- Run `pnpm run build`, then the affected Playwright scenarios. Update selectors only where P-06 or P-07 is approved; tests asserting business behavior must not change.
- Keyboard pass: Tab order, visible focus, Esc on overlays, arrow keys in tabs, radio groups, menus and the combobox.
- Contrast: axe or manual check of any new color pairing against [01 §2](01-foundations.md).
- Print: the browser print preview of one report and one election filing.

## 4. Things an implementer must not decide alone

Stop and ask the owner if a screen needs:
- a color, size or spacing value not in these files;
- a status that is missing from [05](05-status-catalog.md);
- any change to a business rule, label, permission or route;
- moving an action between pages;
- hiding information that is visible today.

The approved canvas (Claude artifact `c9698341-84cf-4931-b1fc-c9d70c3a931c`) and the [evidence images](evidence/) settle visual questions this text leaves open. The text wins where they differ.
