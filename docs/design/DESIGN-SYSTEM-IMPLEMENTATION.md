# ACMS "Seal & Ledger" Design System Implementation Tracker

## 1. Baseline & Branch State

- **Authoritative specification:** `docs/design/design-system/` (finalized Dec 13, 2026; text and `tokens.css` take precedence over PNG reference boards)
- **Independent review audited HEAD:** `1ae57de` (`docs/design/DESIGN-SYSTEM-INDEPENDENT-REVIEW.md`)
- **Accepted baseline commit:** `f127266` (`origin/main`, PR #76 — Merge ACMS completion specification and bounded parity remediation)
- **Implementation branch:** `feat/seal-and-ledger-design-system` (branched directly from `f127266`, current HEAD `e475e8e`, 18 commits: 13 initial implementation commits `1f59137..1ae57de` + 5 remediation commits `43b115f..e475e8e`)
- **Prior local `main` checkout:** `d800409` (untouched). Pre-existing uncommitted working-tree changes (`AGENTS.md`, `GLOSSARY.md`, `composer.json`, `composer.lock`, `docs/engineering/parity-coverage-matrix.md`, `docs/engineering/technical-foundation.md`, `vite.config.ts`, plus untracked `.agents/`, `.codex/`, `boost.json`, `docs/adr/0005-*`, `docs/adr/0006-*`, `docs/design/`, `scripts/`) remain untouched and unstaged.
- **Fresh remediation evidence directory (outside Git):** `/home/minji/.gemini/antigravity-cli/brain/2e4e9421-6008-47d9-93a5-1a8759edd3b9/scratch/remediation-evidence/` (`screens/*.png`, `pdfs/*.pdf`, `inventory-report.json`)
- **Legacy asset source (read-only):** `/home/minji/Desktop/Projects/Personal/ACMS/img/logo/acms.png` (216×216 PNG → copied to `public/images/brand/acms-seal.png`)

## 2. Approval Gates & Fallbacks (P-01 – P-09)

No pre-recorded approvals for P-01 through P-09 exist in the repository. Documented fallbacks from `09-decisions-and-open-items.md` are kept on this branch for every proposal, with one E2E-constrained exception on P-09 (`staff/pma/remittance-filings/index.tsx` retains inline mobile filters below `md` because `tests/e2e/staff-pma-remittance-filings.spec.ts:755-764` asserts direct visibility and ≥ 44 px height of `Search filings`, `Evidence mode`, and `Apply filters` at `375×812` without opening a sheet). Items requiring explicit owner choices outside the P-01–P-09 fallback table are tracked separately under **§6 Pending Owner Decisions**.

| Proposal | Status | Implementation Behavior on Branch (`e475e8e`) |
|---|---|---|
| **P-01** | Pending approval (**blocks merge/ship**) | Seal-derived green tokens (`tokens.css` → `resources/css/app.css`) and `public/images/brand/acms-seal.png` implemented on this development branch; must not merge or ship without owner approval (closes `DIG-01` once approved; vector original still required for print production). |
| **P-02** | Pending approval — fallback applied | `--font-serif: 'Source Serif 4', Georgia, 'Times New Roman', serif;` declared in `@theme` with Georgia fallback; Source Serif 4 `@font-face` rules and `.woff2` files omitted. |
| **P-03** | Pending approval — fallback applied | ACMS seal only; no PMA seal asset copied and no ACMS + PMA co-brand lockup rendered. |
| **P-04** | Pending approval — fallback applied | Full authority callout wording retained verbatim and restyled as `Alert variant="authority" showIcon`; collapsible `AuthorityStrip` deferred until approved. |
| **P-05** | Pending approval — fallback applied | Existing election page-level navigation and "Back to …" links preserved (restyled to Seal & Ledger tokens/primitives); election workspace sidebar nav deferred until approved. |
| **P-06** | Pending approval — fallback applied | Existing native `window.confirm()` unsaved-changes guard preserved in `resources/js/hooks/use-unsaved-changes-guard.ts`. |
| **P-07** | Pending approval — fallback applied | Existing desktop "Back to …" links/buttons preserved (`Button variant="ghost" size="sm"` + `ChevronLeft`) alongside shell utility-bar breadcrumbs until breadcrumb replacement is approved. |
| **P-08** | Pending approval — fallback applied | `MemberStanding::Deceased` kept as `danger` role in `status-badge.tsx`; new `authority` role added for authority-gated status mappings and synthetic specimens. |
| **P-09** | Pending approval — fallback applied (13 of 14 filtered pages; 1 blocked by E2E) | `FilterToolbar` (`resources/js/components/filter-toolbar.tsx`) renders a right-side `Sheet` (`side="right"`) below `md` triggered by `Button variant="outline" size="lg"` `"Filters (n)"` with `ListFilter`, `h-11` selects, ghost `"Clear"`, and primary **`"Apply filters"`** (not `"Show N results"`) on 13 of 14 filtered index pages. On `staff/pma/remittance-filings/index.tsx`, `mobileInline` is kept because `tests/e2e/staff-pma-remittance-filings.spec.ts:755-764` measures the select and `"Apply filters"` button directly at `375×812`. |

### Preserved Client Holds & Behavioral Invariants

- **Q13:** Multi-year arrears notice scope on Verification Detail unchanged (single-period claims only).
- **Q31 / ADR 0004:** Payment allocations confirmed individually and never pre-checked (verified `0` pre-checked across 1440 / 1280 / 768 / 390 px on a 2-allocation submission).
- **ADR 0004 Decision 4:** Structured decline taxonomy and decline-before-replacement preserved.
- **Q25 / D-19:** Migration discrepancy dispositions remain per-record; no bulk selection.
- **Q26:** Office contact wording on sign-in and unlinked `403` stays placeholder.
- **DIG-01 / ART-03 / GATE-03:** Official brand asset confirmation & specimen watermark separation preserved; no seals/signatures on synthetic specimens.
- **Presentation-only boundary:** Zero files changed under `app/`, `routes/`, `database/`, `config/`, or `bootstrap/` (`git diff --stat 1ae57de..HEAD -- app routes database config bootstrap` is empty; no existing E2E tests in `tests/e2e/` were edited).

## 3. Implementation & Remediation Slice Tracker

| # | Slice | Commit | Status | Key Spec & Evidence | Verification Summary |
|---|---|---|---|---|---|
| 0 | Baseline & Setup | `f127266` | Done | `README.md`, `08-implementation-map.md`, `09-decisions-and-open-items.md` | Branched from accepted `f127266` |
| 1 | Tokens & Typography | `1f59137` | Done | `tokens.css`, `01-foundations.md`, `03-Tokens`, `04-Type` | Zero banned navy/opacity/undefined green tokens (`grep` exit `1`) |
| 2 | Shared UI Primitives | `0ec26f4`, `dc493d9`, `68930c9`, `e475e8e` | Done | `03-components.md`, `05-status-catalog.md` | Shared primitives consolidated (`ChoiceCard` 11 importers, `FormField` 3, `DropdownMenu` 1, unused `skeleton.tsx` removed); Dialog/AlertDialog mobile bottom sheet with primary-last stacked actions |
| 3 | Application Shells & Navigation | `92b3db9`, `e475e8e` | Done (pending G-03) | `02-shells.md`, `05-StaffShell`, `06-MemberShell`, `07-Auth` | Staff mobile bar has 32 px avatar and detail back button + two-line title; PageHeader prints titles on non-report pages and splits mobile actions into `w-full size="lg"` primary + `DropdownMenu` overflow; Sign out remains inline pending G-03 |
| 4 | Shared Domain Components | `4829e2a`, `43b115f`, `dc493d9`, `68930c9` | Done | `03-components.md` §4–5, `07-responsive-print.md` | `FilterToolbar` (14 importers), `MetricStrip` narrowed to `'default' | 'warning' | 'danger'`, `FileUploadField` upload lock & progress bar, multi-page print PDFs verified |
| 5 | Index Pages (P1) | `4d62272`, `dc493d9`, `68930c9` | Done (1 mobile sheet blocked) | `06-screens.md` P1, `15-Roster`, `24-MobileRoster` | `FilterToolbar` adopted across 14 filtered index pages; resting primary underlined row links across 11 index pages; GET params identical; `remittance-filings/index.tsx` mobile sheet blocked by E2E |
| 6 | Workbenches & Record Details (P2, P3) | `3f00907`, `decc204`, `68930c9`, `e475e8e` | Done (pending G-04) | `06-screens.md` P2/P3, `16-Verification`, `18-Certificate`, `26-MobileVerify` | Verification decision panel rebuilt (Submitted/Claimed/Variance strip, `0 of N confirmed` legend, sticky ≥ 1024 px / fixed < 1024 px action bar); COGS bronze dashed −30° hatch specimen mark + `authority` badge; confirm/withdrawal contract preserved pending G-04 |
| 7 | Forms (P4) | `e1851a9`, `dc493d9`, `68930c9` | Done | `06-screens.md` P4, `17-MemberPayment`, `25-MobilePayment` | All inline choice cards consolidated to `ChoiceCard`; member & auth form controls ≥ 44 px on desktop |
| 8 | Election Workspace & Ballot | `3ef34fe`, `43b115f`, `68930c9`, `e475e8e` | Done (pending G-05) | `06-screens.md` §2.4, `19-Ballot`, `20-ElectionDesk` | Ballot `<fieldset><legend>` named in Chromium AX tree with `aria-live="polite"` counter (`information`/`success`), voting window `information`/`neutral`, 22 px candidate controls; checkboxes retained pending G-05 |
| 9 | Member Portal (P6) | `bf68757`, `43b115f`, `decc204`, `68930c9` | Done | `06-screens.md` P6, `06-MemberShell`, `17-MemberPayment` | Upload lock + progress bar wired; unnested `MetricStrip`; side-by-side ledger (`flex-[6_1_420px]`) & form (`flex-[5_1_380px]`) at 1440/1280 and ledger-first stack at 390; all controls ≥ 44 px at 1440 px |
| 10 | Reconciliation & Reports (P5) | `676cb0d`, `dc493d9`, `e475e8e` | Done | `06-screens.md` §2.5–2.6, `21-Reconciliation`, `22-Reports`, `27-PrintReport` | Discrepancy filters on `FilterToolbar`; page-level uppercase labels removed; multi-page FR-01/02/03 & EL-CNT-FILE print PDFs verified with single title per report |
| 11 | Application States & Errors | `d6a491c`, `e475e8e` | Done (signed-in 404 blocked; pending G-06) | `04-states.md`, `13-Feedback` | 419 drops `"Reload page"` (links only to `/login`); 500 `"Try again"` uses `url()->previous()`; PHPUnit token-sync test guards `errors/layout.blade.php` against `app.css`; signed-in 404 inside shell blocked (`bootstrap/app.php` out of bounds); 403 shell pending G-06 |
| R1 | Remediation Slice 1 (B-01, M-02) | `43b115f` | Done | `DESIGN-SYSTEM-INDEPENDENT-REVIEW.md` B-01, M-02 | Member upload lock/progress + Playwright regression spec `member-payment-upload-progress.spec.ts`; ballot `<fieldset><legend>` AX naming + `aria-live="polite"` |
| R2 | Remediation Slice 2 (H-01, M-06) | `dc493d9` | Done (1 mobile sheet blocked) | `DESIGN-SYSTEM-INDEPENDENT-REVIEW.md` H-01, M-06 | `FilterToolbar` on 14 pages; `ChoiceCard` replaces all inline copies; `FormField` & `DropdownMenu` adopted; unused `skeleton.tsx` removed |
| R3 | Remediation Slice 3 (M-03, M-09) | `decc204` | Done | `DESIGN-SYSTEM-INDEPENDENT-REVIEW.md` M-03, M-09 | Payment-verification decision panel with variance strip & sticky/fixed bar; member obligations unnested `MetricStrip` & responsive split |
| R4 | Remediation Slice 4 (M-04, M-05, M-07, M-08) | `68930c9` | Done | `DESIGN-SYSTEM-INDEPENDENT-REVIEW.md` M-04, M-05, M-07, M-08 | Ballot/MetricStrip/COGS status roles fixed; resting primary underlined row links; member/auth controls ≥ 44 px at desktop; COGS specimen mark anatomy |
| R5 | Remediation Slice 5 (B-02, B-03, L-01, L-02) | `e475e8e` | Done (signed-in 404 blocked) | `DESIGN-SYSTEM-INDEPENDENT-REVIEW.md` B-02, B-03, L-01, L-02 | Print page headers restored (hidden only on report/filing shells); 419/500 recovery links fixed; mobile bottom-sheet dialogs, header overflow menus, staff mobile detail bar & 32 px avatar, 17 uppercase labels removed; `ErrorLayoutTokenSyncTest` added |

## 4. Verification Log at Final HEAD (`e475e8e`)

Every check below was run **fresh at commit `e475e8e`** after all remediation slices. Note: the machine's global `pnpm` corepack shim fails with `MODULE_NOT_FOUND` on `/home/minji/.cache/node/corepack/pnpm/12.28.0/bin/pnpm.cjs` (exit `1`), so frontend checks invoke `node_modules/.bin/*` directly.

| Check | Exact Command Executed (at `e475e8e`) | Raw Exit Code | Observed Result |
|---|---|---|---|
| PHP Formatting (Pint) | `vendor/bin/pint --parallel --test` | `0` | `{"tool":"pint","result":"passed"}` |
| PHP Static Analysis (PHPStan) | `vendor/bin/phpstan analyse --memory-limit=512M` | `0` | `755/755 [OK] No errors` |
| PHPUnit Complete Suite | `php artisan config:clear && php artisan test --compact` | `0` | **665 passed (20,781 assertions)** in 211.68s |
| Frontend Format + Lint (`pnpm` shim) | `pnpm run check` | `1` | Corepack shim error (`MODULE_NOT_FOUND: pnpm.cjs`) |
| Frontend Format + Lint (direct) | `node_modules/.bin/vp check` | `0` | All 187 files correctly formatted; 0 warnings/errors in 179 files |
| TypeScript | `node_modules/.bin/tsc --noEmit` | `0` | 0 errors (narrowed `MetricStrip` tone type clean) |
| Production Build | `node_modules/.bin/vp build` | `0` | 2,430 modules transformed; built cleanly in 1.19s |
| Playwright Complete Suite (all 56 specs) | `node_modules/.bin/playwright test` | `0` | **91 passed** across all 56 spec files (including new `member-payment-upload-progress.spec.ts`) in 14.3m |
| Banned Pattern Grep | `grep -rnE "oklch\(0\.32 0\.065 248\)\|disabled:opacity-50\|bg-brand-green-50([^0-9]\|$)" resources/` | `1` | **0 matches** (raw exit `1` = no matches) |
| Inline Choice-Card Shadow Grep | `grep -rn "shadow-\[inset_0_0_0_1px_var(--primary)\]" resources/js` | `0` | 2 matches only: `resources/js/components/choice-card.tsx:61` and `resources/js/components/filter-toolbar.tsx:24` |
| Shared Component Importers | `grep -rl "from '@/components/<name>'" resources/js \| wc -l` | `0` | `filter-toolbar`: **14**, `choice-card`: **11**, `form-field`: **3**, `ui/dropdown-menu`: **1** (`page-header.tsx`), `ui/skeleton`: **removed** (file deleted) |
| Page-Level Overflow at 390 px | Automated DOM check (`scrollWidth <= innerWidth`) in `inventory-report.json` | `0` | **0 overflows** across all 39 single-run inventory captures (`overflows390: []`) |

## 5. Fresh Remediation Evidence & Visual Fidelity Comparison (V-04, V-05, V-06)

- **Location (outside Git):** `/home/minji/.gemini/antigravity-cli/brain/2e4e9421-6008-47d9-93a5-1a8759edd3b9/scratch/remediation-evidence/`
- **Unified Inventory (`inventory-report.json`):** Generated in the exact same run that wrote `screens/*.png` (39 inventory entries across guest, unlinked 403, member, staff, verifier, COGS, elections, financial reports, and reconciliation). Every entry matches its PNG file and returned HTTP `200` (or intended `403`/`404` on error checks), with `0` horizontal overflows at 390 px.
- **Multi-Allocation Workbench (`screens/staff-verification-workbench-{1440,1280,768,390}{,-viewport}.png`):** Captured as `staff.verifier@synthetic.acms.test` on UI-created Submission `#26` with **2 obligations** (`PHP 2,900.00` + `PHP 850.00` = `PHP 3,750.00`). Verified at all four widths: `allocationCheckboxes: 2`, `prechecked: 0`, legend `"Confirm each allocation · 0 of 2 confirmed"`, Submitted/Claimed/Variance strip rendered, sticky action bar visible above the fold at 1440×900 (`bottom: 900`) and 1280×800 (`bottom: 800`), fixed bottom bar at 768×1024 (`bottom: 1024`) and 390×844 (`bottom: 844`).
- **Multi-Page Print PDFs (`pdfs/*.pdf`, `@media print`, A4 landscape):**
  - `pdfs/staff-report-fr01-2026-03.pdf` (**4 pages**, 25 rows): repeated `<thead>`, unsplit rows, running `@page` footer (`Page 1 of 4`..`Page 4 of 4`), single masthead title, summary footer on last page.
  - `pdfs/staff-report-fr02-2026-03.pdf` (**3 pages**, 25 rows): repeated `<thead>`, unsplit rows, running footer (`Page 1 of 3`..`Page 3 of 3`), single grand totals row (`PHP 72,500.00`) on page 3 only.
  - `pdfs/staff-report-fr03-2026-03.pdf` (**4 pages**, 24 rows): repeated `<thead>`, unsplit rows, running footer (`Page 1 of 4`..`Page 4 of 4`), single grand totals row (`PHP 28,800.00`) on page 4 only.
  - `pdfs/staff-election-counts-filing.pdf` (**2 pages**): single masthead title, ADR 0002 separation attestation, running footer (`Page 1 of 2`..`Page 2 of 2`).
  - `pdfs/staff-member-detail-print.pdf` + `screens/b02-staff-member-detail-print.png` (**3 pages**): `Member Details` heading, `Elena Cruz Santos`, and `Active` standing badge print cleanly while header action buttons stay hidden.
- **Live Ballot & Accessibility Tree (`screens/member-ballot-{1440,390}.png`):** Chromium CDP `Accessibility.getFullAXTree` names both position groups (`"Synthetic President 0 / 1 selected (up to 1)"`, `"Synthetic Board Member 0 / 2 selected (up to 2)"`), counter badges carry `aria-live="polite"`, candidate checkboxes measure `22×22 px`, and `Window open` uses `StatusBadge role="information"`.
- **Member Control Heights (`inventory-report.json`):** Every visible control (`input`, `select`, `textarea`, `button`) at 1440 px on `/login`, `/profile`, `/obligations`, `/cogs-status`, and live ballot measures **≥ 44 px** (44 px inputs/selects/buttons; 66 px textarea).
- **Primary-Cell Link Resting Style:** Computed style on `main table tbody td a` at rest is `oklch(0.405 0.098 150)` (7.1:1 contrast on white), `text-decoration-line: underline`, `text-underline-offset: 3px`.

### Reference Board Visual Comparisons (What Matches vs. What Differs)

- **`15-Roster.png` & `24-MobileRoster.png` vs. `staff-roster-{1440,filtered-1440,390,filter-sheet-390}.png`:**
  - *Matches:* Dark forest-green sidebar rail, light utility bar, single-row `FilterToolbar` inside the table card with leading search icon, active primary ring & Clear link when filtered, resting primary green underlined member links, segmented Summary/Comparison control + green `+ Enroll member`, mobile 390 px search + `Filters` button opening right-side `Sheet` with `h-11` selects and `"Apply filters"`, full-width mobile primary + `More actions` overflow menu, 32 px initials avatar in mobile bar.
  - *Still differs:* Inline `"Sign out"` button remains in the top bar (pending owner decision G-03); filter sheet submit reads `"Apply filters"` per P-09 fallback instead of `"Show N results"`.
- **`16-Verification.png` & `26-MobileVerify.png` vs. `staff-verification-workbench-{1440,1280,768,390}-viewport.png`:**
  - *Matches:* Split proof viewer and decision column, compact summary above decision card, Submitted · Claimed · Variance strip, `Confirm each allocation · 0 of 2 confirmed` fieldset with unchecked `ChoiceCard`s, sticky desktop / fixed mobile decision bar with `destructive-outline` `"Decline submission"` and primary `"Confirm payment"`, light mobile detail bar with `<` back button and two-line title.
  - *Still differs:* Inline `"Sign out"` button (G-03); `"Confirm payment"` submits directly without a confirmation AlertDialog and decline fields stay visible inline (pending owner decision G-04); desktop `"Back to Verification Queue"` ghost link retained per P-07 fallback; headless Chromium lacks native PDF inline preview plugin so the proof viewer shows its documented fallback card.
- **`17-MemberPayment.png` & `25-MobilePayment.png` vs. `member-obligations-{1440,1280,390}.png`:**
  - *Matches:* Unnested 4-cell `MetricStrip` under `PageHeader` (no green `Paid` tone), side-by-side ledger (`flex-[6_1_420px]`) and numbered submit form (`flex-[5_1_380px]`) at 1440/1280 px, ledger-first stack at 390 px, 44 px controls throughout, full-width `size="lg"` `"Submit payment proof"` button with help line.
  - *Still differs:* Member portal header keeps inline `"Sign out"` button (G-03); the historical-obligations provenance breakdown card stays visible above the split to preserve existing provenance disclosures without hiding data.
- **`18-Certificate.png` vs. `staff-cogs-certificate-detail-1440.png`:**
  - *Matches:* Bronze dashed `3px` frame with −30° bronze diagonal hatch and `"SYNTHETIC SPECIMEN · NOT AN OFFICIAL CERTIFICATE"` band, `StatusBadge role="authority"` for synthetic specimen mode, lifecycle tracker, separated issuance and release sections.
  - *Still differs:* Full `Alert variant="authority"` wording retained per P-04 fallback instead of collapsed `AuthorityStrip`; correction/withdrawal section stays open rather than inside a closed `<details>` (pending owner decision G-04); desktop `"Back to COGS Certificates"` retained per P-07 fallback.
- **`19-Ballot.png` vs. `member-ballot-{1440,390}.png`:**
  - *Matches:* Authority notice, 3-step indicator, `<fieldset><legend>` position headers with right-aligned `information`/`success` counter badge, 22 px candidate controls inside `ChoiceCard`s, `Window open` in `information` role.
  - *Still differs:* Single-seat positions retain checkboxes to preserve deselection behavior (pending owner decision G-05); full `Alert variant="authority"` wording kept per P-04 fallback.
- **`27-PrintReport.png` vs. `pdfs/staff-report-fr0{1,2,3}-2026-03.pdf`:**
  - *Matches:* ACMS seal + eyebrow + serif report title (once), report code/period/generated metadata, bordered `MetricStrip`, repeated `<thead>` on continuation pages, unsplit rows, running `@page` footer with page numbers, single grand totals row on the last page.
  - *Still differs:* ACMS seal only (P-03 fallback) and Georgia serif fallback (P-02 fallback); ACMS seal is the legacy 216×216 PNG until vector artwork closes `DIG-01`.

## 6. Pending Owner Decisions & Blocked Items

### Pending Owner Decisions (Not Implemented)

1. **G-03 — Account `DropdownMenu` for "Sign out" (`02-shells.md` §1.3, §2):** Move `"Sign out"` into an avatar `DropdownMenu` in `staff-workspace-layout.tsx` and `member-portal-layout.tsx`. Currently kept inline because 42 existing E2E spec files click `getByRole('button', { name: 'Sign out' })` directly without opening a menu (`08-implementation-map.md` §3 permits selector updates only for P-06/P-07).
2. **G-04 — Verification confirm `AlertDialog` & collapsible `<details>` for COGS corrections/withdrawals (`06-screens.md` §P2/§P3):** Decide whether to change the accepted interaction contract by adding a confirmation AlertDialog to `"Confirm payment"` (`staff-payment-verification.spec.ts`, `checkpoint-2-verification-detail.spec.ts`) and collapsing COGS correction/withdrawal forms inside a closed `<details>` (`cogs-correction-and-withdrawal.spec.ts`).
3. **G-05 — Radio inputs for single-seat ballot positions (`03-components.md` §5):** Decide whether single-seat positions in `member/elections/ballot.tsx` should switch from checkboxes to `<input type="radio">`, which removes the ability to deselect a single-seat choice (`member-private-ballot.spec.ts`).
4. **G-06 — Signed-in cross-role `403` inside Staff/Member shell (`04-states.md` §2):** Decide whether signed-in cross-role denials in `errors/forbidden.tsx` should render inside `StaffWorkspaceLayout`/`MemberPortalLayout` instead of `AuthLayout` (`DualRoleLandingAndForbiddenRecoveryTest.php`, `dual-role-and-403-recovery.spec.ts`).
5. **P-01 — Seal-derived green identity (`09-decisions-and-open-items.md`):** Required approval before merging `feat/seal-and-ledger-design-system` to `main` or shipping to users. **Merge remains blocked by P-01.**
6. **Spec versioning (`docs/design/design-system/`):** `docs/design/design-system/` is currently untracked in the working tree; owner decision needed on whether to commit the specification files to the repository.

### Blocked Remediation Sub-Items

1. **H-01 / P-09 mobile filter sheet on `staff/pma/remittance-filings/index.tsx`:** Kept `mobileInline` on `FilterToolbar` because `tests/e2e/staff-pma-remittance-filings.spec.ts:755-764` asserts direct visibility and ≥ 44 px height of `Search filings`, `Evidence mode`, and `Apply filters` at `375×812` without opening a filter sheet.
2. **L-01 mobile header action `"Back to filing"` on `staff/pma/remittance-filings/cogs-requests/show.tsx`:** Kept directly visible at mobile viewports because `tests/e2e/staff-pma-remittance-filings.spec.ts:739-743` measures its bounding box directly at `375×812`.
3. **L-01 signed-in `404` inside the shell (`04-states.md` §2):** Requires custom Inertia exception rendering in `bootstrap/app.php`, which is outside the presentation-only scope (`bootstrap/` untouched).
