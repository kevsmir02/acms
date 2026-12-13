# ACMS Seal & Ledger — Remediation Prompt for Antigravity

Act as the implementation engineer for the ACMS Seal & Ledger design system. An independent review of your implementation found behavioral parity largely intact but significant design-fidelity gaps, one dropped safeguard, one accessibility defect and several inaccurate verification claims. Your job is to fix every finding below, prove each fix with fresh evidence, and correct the implementation record.

Treat the review as the source of truth for *what* is wrong. Treat the design specification as the source of truth for *how* it should look and behave. Do not re-litigate findings. If you believe a finding is wrong, record your evidence in the final report and leave the code unchanged for that finding.

## 0. Inputs

| Input | Path |
|---|---|
| Repository | `/home/minji/Desktop/Projects/Personal/acms-new` |
| Branch | `feat/seal-and-ledger-design-system` (do not create another branch) |
| Accepted baseline | `f127266` |
| Reviewed HEAD | `1ae57de` |
| Independent review (read it in full first) | `docs/design/DESIGN-SYSTEM-INDEPENDENT-REVIEW.md` |
| Review evidence, logs and scripts | `docs/design/independent-review-evidence/` |
| Authoritative specification | `docs/design/design-system/` (text and `tokens.css` win over images) |
| Implementation tracker to correct | `docs/design/DESIGN-SYSTEM-IMPLEMENTATION.md` |
| Engineering rules | `AGENTS.md`, `docs/engineering/ui-guidelines.md`, `docs/engineering/technical-foundation.md` |

## 1. Non-negotiable constraints

1. **Preserve uncommitted work.** The working tree has pre-existing uncommitted and untracked files (`AGENTS.md`, `GLOSSARY.md`, `composer.json`, `composer.lock`, `docs/engineering/*`, `vite.config.ts`, `.agents/`, `.codex/`, `boost.json`, `docs/adr/0005-*`, `docs/adr/0006-*`, `docs/design/`, `scripts/`). Never stage, commit, revert, reformat or delete them. Stage only the files you change, by explicit path.
2. **Presentation only.** Do not change anything under `app/`, `routes/`, `database/`, `config/` or `bootstrap/`; Inertia props; route names; form field names; request payloads; validation; permissions; enums; or business labels. If a fix appears to need any of these, stop that fix and list it under “Blocked — needs owner decision”.
3. **Never weaken tests.** Do not edit, skip or loosen any assertion in `tests/e2e/` or `tests/Feature/`. Every existing test must pass unchanged. If a fix would require changing a selector or interaction in an E2E test, do not make that fix; list it as blocked. Adding new tests is allowed.
4. **Keep accessible names stable.** E2E tests locate controls by label and role (`getByLabel`, `getByRole(..., { name })`). When you restyle or move a control, keep its accessible name identical; visually hidden labels (`sr-only`) are acceptable where the spec removes visible labels.
5. **Approvals.** P-01 to P-09 remain unapproved. Keep every documented fallback from `docs/design/design-system/09-decisions-and-open-items.md`. Do not assume any approval, and do not implement anything listed in §3 (owner decisions).
6. **Client holds stay intact:** Q13, Q25 / D-19, Q26, Q31 / ADR 0004, ADR 0004 decision 4, DIG-01, ART-03, GATE-03. Allocations and obligations are never pre-checked. No bulk disposition controls.
7. **No new values.** Use only tokens and class strings from the specification. No hex/OKLCH literals in components except where the spec’s normative class string contains one. No new dependencies.
8. **Reuse components.** Use the shared components the spec defines; do not hand-write their markup inline.
9. **Code style.** Follow sibling-file conventions. Do not add code comments. Run `vp check --fix` (or `pnpm run check:fix`) before each commit; run `vendor/bin/pint --dirty` if any PHP file changes.
10. **Git.** Commit one remediation slice at a time with a descriptive message. Commit messages must not mention AI, assistants or tools, and must not carry `Co-Authored-By` or “Generated with” trailers. Do not push, merge, open a pull request or deploy.
11. **Data.** Use only the synthetic fixtures and isolated local test databases. No production data, no client correspondence, no credentials in tracked files or logs.

## 2. Work items

Work in this order. Each item lists the finding, the required change and the acceptance criteria you must demonstrate. File and line references are from `1ae57de`; re-locate them if code has moved.

### Slice R1 — Regression and accessibility defect

**B-01 · Member payment-proof upload stays editable during submission** (`resources/js/pages/member/obligations.tsx:1289-1304`)
- Pass `disabled={form.processing}` and `uploadProgress={form.progress?.percentage ?? null}` to `FileUploadField`, matching `additional-transfer-form.tsx` and `replacement-proof-form.tsx`.
- Acceptance: with a throttled upload, “Replace file…” and “Remove file” are disabled and the “uploading n %” row with its progress track is visible. Add a regression test (Playwright, new spec or new test in a new file) that asserts the upload controls are disabled while the request is in flight.

**M-02 · Ballot position fieldsets have no accessible name** (`resources/js/pages/member/elections/ballot.tsx:595-600`)
- Make `<legend>` the first child of `<fieldset>`, styled per 03 §5 “Ballot position” (`float-left w-full flex justify-between`, title 17/600, counter inside the legend). Put `aria-live="polite"` on the per-position counter.
- Acceptance: Chromium’s accessibility tree names each position group with the position title (reuse `docs/design/independent-review-evidence/legend-ax-check.mjs` approach against the live ballot); `member-private-ballot.spec.ts` passes unchanged.

### Slice R2 — Index pattern and shared components

**H-01 · P1 filter toolbar not implemented**
- Adopt `components/filter-toolbar.tsx` on every filtered index page (at least: `staff/members/index.tsx`, `finance/verifications/index.tsx`, `pma/remittance-filings/index.tsx`, `pma/returned-controls/index.tsx`, `elections/index.tsx`, `elections/archives/index.tsx`, `cogs/eligibility/index.tsx`, `cogs/certificates/index.tsx`, `cogs/historical/index.tsx`, `migration/identities/index.tsx`, `migration/media/index.tsx`, and the discrepancy filters in `migration/reconciliation/show.tsx`).
- Implement 03 §4.7 completely: one-row toolbar inside the table card; active (non-default) control gets `border-primary shadow-[inset_0_0_0_1px_var(--primary)]`; count line echoes active filters; Clear appears only when a filter is active and links to the unfiltered URL; Apply stays an explicit submit.
- Below `md`: search plus `Button variant="outline" size="lg"` “Filters (n)” with `ListFilter`, opening `Sheet side="right"` with the selects at `h-11`, ghost “Clear” and primary **“Apply filters”** (P-09 fallback; not “Show N results”).
- Keep every GET parameter name and value exactly. Keep each control’s accessible name (visually hidden labels are fine).
- Acceptance: every listed page imports `FilterToolbar`; the same query strings are submitted as before (compare URLs before/after for each page); existing E2E pass; screenshots at 1440 and 390 match `15-Roster.png` and `24-MobileRoster.png` in composition.

**M-06 · Unused shared components and duplicated markup**
- `ChoiceCard`: replace all 20 inline copies of the selected-state classes (`border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]`) in the 13 files listed in the review with `ChoiceCard`, keeping input `type`, `name`, `value`, `checked`, `disabled`, `onChange` and accessible names identical.
- `FormField`: adopt for field markup where it does not change any `id`, `name`, `aria-describedby` target or label text.
- `DropdownMenu`: use it for the page-header overflow menu (L-01) and row-action menus where the spec calls for them. Do **not** move Sign out into a menu (owner decision G-03).
- `Skeleton`: use it for any deferred-prop or loading state that exists today; if none exists, delete `skeleton.tsx` and say so.
- Any component still unused at the end must be deleted.
- Acceptance: each new component has at least one importer or has been removed; `grep -rn "shadow-\[inset_0_0_0_1px_var(--primary)\]" resources/js` matches only `choice-card.tsx` (and the FilterToolbar active state if it reuses the string).

### Slice R3 — Workbench and member payment journey

**M-03 · Payment-verification decision panel** (`resources/js/pages/staff/finance/verifications/show.tsx`)
- Build the decision UI per 03 §5 “Payment decision panel” and 06 §P2: a Submitted · Claimed · Variance strip (variance cell uses the variance role tokens); the allocation `<fieldset>` with legend “Confirm each allocation · n of N confirmed”; an action bar `CardFooter` that is `sticky bottom-0` at ≥ 1024 px and `fixed inset-x-0 bottom-0` with `pb-[max(12px,env(safe-area-inset-bottom))]` below 1024 px, with the page reserving `pb-36` so nothing is hidden.
- Keep all existing behavior: Confirm still submits directly (no new dialog), the decline form fields stay visible and the decline AlertDialog stays as it is, button labels stay “Confirm payment” and “Decline submission”, allocations start unchecked, the arrears notice keeps its trigger scope (Q13).
- Acceptance: at 1440×900 the action bar is visible without scrolling once the decision card is in view; at 768 and 390 it is fixed to the viewport bottom and does not cover content; `staff-payment-verification.spec.ts`, `checkpoint-2-verification-detail.spec.ts` and `payment-replacement-and-staff-on-behalf.spec.ts` pass unchanged; 0 allocations pre-checked at every width.

**M-09 · Member payment journey composition** (`resources/js/pages/member/obligations.tsx`)
- Compose per 06 §2.1: page header → MetricStrip (not nested in a member card) → declined-submission notice(s) → ledger (`flex-[6_1_420px]`) beside the submit form (`flex-[5_1_380px]`), stacking ledger-first below 768 px; primary “Submit payment proof” full width `size="lg"` with the existing help line.
- Keep every label, field name, the linked replacement flow and the order of focus-on-error.
- Acceptance: side by side at 1440 and 1280; stacked ledger-first at 390; `member-obligations.spec.ts` and `checkpoint-2-member-portal-obligations.spec.ts` pass unchanged.

### Slice R4 — Status semantics, links, sizing, specimen

**M-04 · Status roles contradict the catalog**
- `ballot.tsx:276-286`: voting window open → `information`; any value not in 05 → `neutral`.
- `ballot.tsx:601-612`: position counter `information` while not full, `success` when full.
- `components/metric-strip.tsx`: remove the `success` tone; type becomes `'default' | 'warning' | 'danger'`; update the 8 call sites listed in the review to use `default`. Use `warning`/`danger` only for problem counts, as 03 §4.2 states.
- `cogs/certificates/show.tsx:480`: synthetic specimen → `StatusBadge role="authority"`, not a provenance `Badge`.
- Acceptance: each location renders the catalog role and icon; `tsc` passes with the narrowed type.

**M-05 · Row links lack a resting affordance** (`staff/members/index.tsx:449` and the same pattern elsewhere)
- Primary-cell links are styled as links at rest (primary color, underline with `underline-offset-[3px]`), matching `15-Roster.png`. Apply consistently across every table whose primary cell holds a link.
- Acceptance: computed style at rest shows the primary color and `text-decoration-line: underline`; contrast ≥ 4.5 : 1.

**M-07 · Member-portal controls are 36 px on desktop**
- On every member page and auth page, inputs, selects and textareas use `h-11 text-base` (textareas keep their min-height), buttons use 44 px targets (`size="lg"` or `min-h-11`).
- Acceptance: a measurement run (adapt `docs/design/independent-review-evidence/measure.mjs`) shows every visible member-portal control ≥ 44 px at 1440 px.

**M-08 · Specimen mark anatomy** (`cogs/certificates/show.tsx:463-481`)
- Implement 03 §5 “Specimen mark” exactly: `border-[3px] border-dashed border-seal-bronze-frame`, the −30° hatch with the spec’s color value, band text “SYNTHETIC SPECIMEN · NOT AN OFFICIAL CERTIFICATE” with the spec’s classes. It cannot be hidden.
- Render it from the certificate’s specimen mode if the page already receives that value in its props. If it does not, keep it unconditional (today every certificate is `synthetic_specimen`) and list “specimen mode prop” as blocked; do not add props.
- Acceptance: classes and band text match the spec; a screenshot of the certificate detail shows the mark.

### Slice R5 — Low findings

**B-02 · Page titles no longer print** (`components/page-header.tsx:26`)
- Remove `print:hidden` from the header; hide only the actions container (and anything the spec lists as hidden in print). On report and election-filing pages, where the masthead already carries the title, hide the page header in print only inside those shells.
- Acceptance: print preview of a member detail page shows the member name and standing badge; FR-01/02/03 and the election counts filing show the title exactly once.

**B-03 · Error-page recovery links** (`resources/views/errors/419.blade.php`, `500.blade.php`)
- 419: “Sign in” only (drop “Reload page”, or point it at the previous URL). 500: “Try again” uses the previous URL; keep “Go to your workspace”.
- Update `tests/Feature/ErrorPagesTest.php` only by adding assertions for the new behavior; do not remove existing ones unless the asserted string was itself the defect (“Reload page”) — in that case replace it with an assertion that it is absent, and say so in the report.
- Acceptance: from an expired-session POST, every link on the error page leads to a 200 page.

**L-01 · Remaining spec gaps**
- Dialogs and AlertDialogs below `sm`: bottom sheet (`inset-x-0 bottom-0 top-auto translate-x-0 translate-y-0 rounded-b-none max-w-none pb-[max(22px,env(safe-area-inset-bottom))]`), actions stacked with the primary at the bottom (03 §4.8).
- Page header below 768 px: primary `w-full size="lg"` under the title; other actions in a `DropdownMenu` overflow (`Ellipsis`, `aria-label="More actions"`). If any E2E test clicks a header action at a mobile viewport, keep that action visible and list it as blocked.
- Staff mobile bar: add the 32 px avatar and, on detail pages, the back button with two-line title (02 §1.4). Keep the Sign out button exactly as it is (G-03).
- Uppercase labels: remove `uppercase`/tracking from all 18 page-level occurrences except rail group labels and masthead eyebrows (01 §3, 03 §4.3).
- Ballot candidate controls: 22 px (03 §5).
- Signed-in 404 inside the shell: this needs exception rendering in `bootstrap/app.php`, which is out of bounds. Do not implement; list as blocked.
- Acceptance: screenshots at 390 px of one dialog, one page header with multiple actions and one staff detail page; no new page-level overflow.

**L-02 · Error layout duplicates tokens** (`resources/views/errors/layout.blade.php:11-31`)
- Add a PHPUnit test that parses the custom properties in the error layout and asserts each value equals the same token in `resources/css/app.css`.
- Acceptance: changing a shared token value in `app.css` makes the test fail.

## 3. Owner decisions — do not implement

Prepare, do not build. For each item, write a short decision request in the final report (what the spec says, what the code does, what a change would require, which tests would need selector changes):

| ID | Item |
|---|---|
| G-03 | Move “Sign out” into the account `DropdownMenu` (02 §1.3, §2) — 42 E2E spec files click the button directly; 08 §3 allows selector changes only for P-06/P-07. |
| G-04 | Verification confirm via AlertDialog and certificate corrections/withdrawals inside a closed `<details>` (06 §P2/§P3) — both change today’s interaction contract. |
| G-05 | Radio inputs for single-seat ballot positions (03 §5) — removes deselection. |
| G-06 | Render 403 for signed-in cross-role denials inside the staff/member shell (04 §2) — today it uses `AuthLayout`. |
| P-01 | Seal-derived green identity — blocks merge. Do not merge, push or ship. |
| Spec versioning | `docs/design/design-system/` is untracked. Ask the owner whether to commit it; do not commit it yourself. |

## 4. Verification you must run at your final HEAD

Run every check fresh at the final commit, after all slices. Record each command verbatim, its **raw exit code** and its result. Do not carry results forward from earlier commits, and do not report a skipped, failed or partial run as passing.

| Check | Command |
|---|---|
| PHP format | `vendor/bin/pint --parallel --test` |
| PHP static analysis | `vendor/bin/phpstan analyse --memory-limit=512M` |
| PHPUnit, complete | `php artisan config:clear && php artisan test --compact` |
| Frontend format + lint | `pnpm run check` (if the corepack shim fails, run `node_modules/.bin/vp check` and say so) |
| TypeScript | `pnpm run types:check` |
| Build | `pnpm run build` |
| Playwright, complete (all 55+ specs) | `pnpm run test:e2e` — the complete suite, not a subset |
| Banned patterns | `grep -rnE "oklch\(0\.32 0\.065 248\)\|disabled:opacity-50\|bg-brand-green-50([^0-9]\|$)" resources/` — expected exit **1** (no matches). Exit 0 means matches; ≥ 2 means the command failed. Report the number exactly. |
| Inline choice-card copies | `grep -rn "shadow-\[inset_0_0_0_1px_var(--primary)\]" resources/js` — list every match |
| Unused components | for each of `filter-toolbar`, `form-field`, `choice-card`, `ui/dropdown-menu`, `ui/skeleton`: importer count |
| Page-level overflow | `scrollWidth <= innerWidth` at 390 px for every captured page |

## 5. Evidence you must produce

Put fresh evidence in a new folder outside Git (as before) and reference it from the tracker. Requirements:

1. **Inventory integrity (V-04):** generate the screenshot inventory from the same run that produces the PNGs. Every entry the tracker cites must have HTTP status 200 (or the intended 403/404) and match its file.
2. **Workbench (V-05):** capture `staff.verifier@synthetic.acms.test` on a submission with at least two allocations, at 1440, 1280, 768 and 390 px, showing unchecked allocations, the variance strip, the counter and the sticky/fixed decision bar. Set the data up through the UI on an isolated local database (see `docs/design/independent-review-evidence/workbench-capture.mjs`).
3. **Print (V-05):** PDFs of FR-01, FR-02 and FR-03 for a reporting month that has enough synthetic rows to span at least two pages, showing repeated table heads, unsplit rows, the running footer and a single totals row on the last page. Also print one election counts filing.
4. **Ballot (M-02):** a live ballot screenshot at 1440 and 390 px plus the accessibility-tree output naming each position group.
5. **Before/after pairs** at 1440 and 390 px for every page touched by H-01, M-03, M-09 and L-01, compared against the matching reference board in `docs/design/design-system/evidence/png/`.
6. Do not describe screenshot coverage as visual fidelity (V-06). For each reference board you compare against, state what matches and what still differs.

## 6. Correct the implementation record

Update `docs/design/DESIGN-SYSTEM-IMPLEMENTATION.md` (it is untracked — edit it in place, do not commit it):

- **V-01:** record the banned-pattern exit code as the raw value (1 = no matches) and fix the command text.
- **V-02:** replace the partial Playwright reruns with the complete run at the final HEAD.
- **V-03:** state the commit each backend result was produced at; all must be the final HEAD.
- **V-04 / V-05:** replace the evidence description with the new inventory and the new workbench and print evidence.
- **G-02:** the P-09 row must describe the mobile filter sheet that now exists and its “Apply filters” label.
- **G-07:** reword the §2 statement that fallbacks were “applied consistently” so it is true for every row, P-09 included.
- Move the reported deviations into a “Pending owner decisions” section listing G-03 to G-06 with your decision requests; do not call them documented fallbacks.
- Mark slices “Done” only when their acceptance criteria in `08-implementation-map.md` are met and evidenced.

## 7. Final report

End with one report that contains:

1. Final HEAD and the list of remediation commits.
2. A table with one row per finding ID — B-01, B-02, B-03, H-01, M-02, M-03, M-04, M-05, M-06, M-07, M-08, M-09, L-01 (each sub-item), L-02, V-01 to V-06, G-02, G-07 — giving status (fixed / blocked / disputed), files changed, and the evidence proving the acceptance criteria.
3. The verification table from §4 with commands and raw exit codes.
4. Blocked items and owner decision requests (§3 plus anything you stopped on).
5. Confirmation that no file under `app/`, `routes/`, `database/`, `config/`, `bootstrap/` or `tests/e2e/` changed (`git diff --stat 1ae57de..HEAD -- app routes database config bootstrap tests/e2e` output, verbatim), and that the pre-existing uncommitted files are untouched (`git status --short` output, verbatim).
6. Merge readiness: still blocked by P-01 regardless of the fixes.

Begin with Slice R1. Continue through all slices without stopping at a plan, and stop only for the conditions in §1 and §3.
