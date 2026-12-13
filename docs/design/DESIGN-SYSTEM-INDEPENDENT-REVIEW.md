# ACMS “Seal & Ledger” — Independent Implementation Review

Reviewer: independent read-only audit (Claude Code), Dec 14, 2026.
Scope: everything between the accepted baseline and the reported implementation HEAD, judged against `docs/design/design-system/` (authoritative), `docs/engineering/ui-guidelines.md`, `docs/engineering/technical-foundation.md` and the client holds in `docs/design/UI-UX-DESIGN-DECISIONS.md`.

No implementation file was modified. The only new outputs are this document and the isolated artifacts under `docs/design/independent-review-evidence/`.

---

## 1. Audited baseline and HEAD

| Item | Value | Verified how |
|---|---|---|
| Branch | `feat/seal-and-ledger-design-system` | `git rev-parse --abbrev-ref HEAD` |
| Accepted baseline | `f127266d660b5933397e4a289c669113d3469106` (`origin/main`, PR #76) | `git merge-base --is-ancestor f127266 HEAD` → ancestor |
| Audited HEAD | `1ae57de998bc995e7c92b2673edd049de00b043e` | `git rev-parse HEAD` |
| Commits audited | 13 (`1f59137` … `1ae57de`), all accounted for below | `git rev-list --count f127266..HEAD` → 13 |
| Diff size | 122 files, +9,957 / −8,955 | `git diff --stat f127266..HEAD` |
| Remote state | Branch has no upstream; no remote branch contains HEAD | `git rev-parse @{u}` → “no upstream configured” |
| Working tree | Pre-existing uncommitted changes preserved untouched: `AGENTS.md`, `GLOSSARY.md`, `composer.json` (+`laravel/boost` dev dependency), `composer.lock`, `docs/engineering/parity-coverage-matrix.md`, `docs/engineering/technical-foundation.md`, `vite.config.ts` (formatter ignore patterns only); untracked `.agents/`, `.codex/`, `boost.json`, `docs/adr/0005-*`, `docs/adr/0006-*`, `docs/design/` (includes the authoritative spec and the tracker), `scripts/` | `git status --short` (recorded in `independent-review-evidence/logs/00-context.txt`) |

Commit accounting (`git log --oneline f127266..HEAD`): `1f59137` tokens/type · `0ec26f4` primitives · `92b3db9` shells/auth · `4829e2a` domain components · `4d62272` index pages · `3f00907` workbenches/details · `e1851a9` forms · `3ef34fe` elections/ballot · `bf68757` member portal · `676cb0d` reports/migration · `d6a491c` states/errors · `9019931` review fixes · `1ae57de` FileUploadField/profile fixes.

Files outside `resources/`: `public/images/brand/acms-seal.png` (new), `tests/Feature/ErrorPagesTest.php` (new). No file under `app/`, `routes/`, `database/`, `config/`, `bootstrap/` or `tests/e2e/` changed (`git diff --stat f127266..HEAD -- app routes database config bootstrap tests` lists only `ErrorPagesTest.php`).

Note on the authoritative spec: `docs/design/design-system/` and `docs/design/DESIGN-SYSTEM-IMPLEMENTATION.md` are **untracked** working-tree files. The spec the branch claims to implement is not versioned anywhere in Git.

---

## 2. Executive summary

**Behavior is well preserved; design fidelity is materially incomplete against the specification, and the completion report overstates both coverage and verification.**

- **Behavioral parity — strong.** No backend, route, policy, prop or E2E test file changed. A class-stripped token diff of all 114 changed TS/TSX files shows the same route calls, `useForm` keys, submit handlers, unsaved-change guards, permission checks and pre-check state as the baseline. Duplicate-submit protection moved to the new `Button loading` prop, which disables the button. One safeguard was dropped: the member payment-proof upload field is no longer disabled while the form is processing (**B-01**). Fresh PHPUnit at HEAD: **663 passed, exit 0**. Fresh full Playwright at HEAD: **90/90 passed, exit 0**.
- **Tokens and foundations — faithful.** `resources/css/app.css` matches the normative `tokens.css` value-for-value (differences are numeric formatting only). The P-02 serif fallback is correctly applied (no Source Serif `@font-face`).
- **Design fidelity — significant gaps.** Five spec'd shared components were built but **never used** (`FilterToolbar`, `FormField`, `ChoiceCard`, `DropdownMenu`, `Skeleton`; 0 importers each). As a result the P1 index pattern (single-row filter toolbar, active-filter echo, Clear, mobile “Filters (n)” sheet) is not implemented on any filtered index page (**H-01**), the staff/member account menus and mobile overflow menus do not exist, and choice-card styling is hand-written 20 times across 13 files (**M-06**). The payment-verification decision panel (variance strip, allocation counter, sticky/fixed decision bar) — the centerpiece of reference board 16 — was not built (**M-03**). Several status-role mappings contradict the authoritative catalog (**M-04**).
- **Accessibility.** One new structural defect on the ballot (the baseline had no fieldset here; the new one is unnamed): each position’s `<legend>` is nested inside a `<div>`, so the `<fieldset>` has no accessible name (**M-02**). Table row links have no resting affordance (**M-05**). Member-portal controls are 36 px on desktop where the spec requires 44 px (**M-07**).
- **Governance.** No approval was assumed. P-01 is respected in the sense that the branch is unpushed and unmerged. P-02–P-08 fallbacks are correctly applied; the P-09 “fallback applied” claim is vacuous because no mobile filter sheet exists (**G-02**). All client holds (Q13, Q25, Q26, Q31, ADR 0004 D4, DIG-01) are intact in code.
- **Verification integrity.** The reported banned-pattern exit code (0) is impossible for a zero-match grep (actual: 1); the reported full Playwright run predates HEAD; the visual-evidence inventory records HTTP 404 for two pages the tracker reports as verified at HTTP 200; and the workbench evidence never shows the decision panel (**V-01…V-06**).

**Verdict: FAIL — significant design-fidelity issues** (see §11). Behavior is sound enough that remediation is presentation work, but the implementation does not yet meet the specification it reports as “Done”, and the P-01 identity approval remains an independent merge blocker.

---

## 3. Verification results (fresh, at HEAD `1ae57de`)

All commands ran in the main checkout at HEAD with the pre-existing uncommitted tooling changes present (listed in §1; none touch application code). Raw logs: `docs/design/independent-review-evidence/logs/`.

Environment notes: the `pnpm` corepack shim is broken on this machine (`~/.cache/node/corepack/pnpm/12.28.0` is empty, so every `pnpm run …` fails with `MODULE_NOT_FOUND` before running the script; that first attempt is kept in the logs). The package scripts were therefore run by invoking the identical binaries from `node_modules/.bin` (`vp`, `tsc`, `playwright`), which resolved Node v24.24.0 as required by `devEngines`. The test database is the project's own `postgres-test` container (tmpfs, synthetic data only).

| # | Check | Command | Exit | Result | Log |
|---|---|---|---|---|---|
| 1 | PHP formatting | `vendor/bin/pint --parallel --test` | **0** | `{"result":"passed"}` | `01-pint.log` |
| 2 | PHP static analysis | `vendor/bin/phpstan analyse --memory-limit=512M --no-progress` | **0** | `[OK] No errors` | `02-phpstan.log` |
| 3 | Route/action generation (CI pre-step) | `php artisan wayfinder:generate --with-form` | **0** | Generated (gitignored output) | `03-wayfinder.log` |
| 4 | Frontend format + lint | `vp check` (= `pnpm run check`) | **0** | 186 files formatted; 0 lint warnings/errors in 174 files | `04-vp-check.log` |
| 5 | TypeScript | `tsc --noEmit` (= `pnpm run types:check`) | **0** | No errors | `05-tsc.log` |
| 6 | Production build | `vp build` (= `pnpm run build`) | **0** | Built in 1.17 s | `06-build.log` |
| 7 | PHPUnit, complete suite | `php artisan config:clear && php artisan test --compact` | **0** | **663 passed (20,708 assertions)**, 251.68 s | `07-phpunit.log` |
| 8 | Playwright, complete suite (55 specs) | `playwright test` | **0** | **90 passed** (55 specs, 15.0 min), 0 failed, 0 flaky, 0 skipped; webServer reseeded the synthetic test DB | `08-playwright.log` |
| 9 | Banned-pattern scan (corrected) | see §3.1 | **1** (no matches) for every banned pattern | Clean; detection power proven on baseline (exit 0 with 6 matches) | `09-banned-patterns.log` |
| 10 | Behavioral token diff | `logs/10-behavioral-token-diff.txt` (script in §9) | — | 47 files with token changes; all reviewed (§4) | `10-*.txt` |
| 11 | Class-stripped logic diff | `logs/11-logic-diff-class-stripped.txt` | — | All hunks reviewed for route/form/permission/calculation changes | `11-*.txt` |
| 12 | Responsive capture, 390–1440 px | `independent-review-evidence/capture.mjs` | **0** | Page-level overflow at 390 px: **none** on any captured page | `capture-report.json`, `13-capture.log` |
| 13 | Control-height measurement | `independent-review-evidence/measure.mjs` | **0** | Member desktop controls 36 px (spec 44 px) | `14-control-heights.log` |
| 14 | Print | Chromium `page.pdf` with `emulateMedia('print')`, A4 landscape | **0** | Masthead, `@bottom-left` footer and “Page n of N” present | `pdfs/` |

### 3.1 Banned-pattern scan

The tracker’s command, `grep -rn "oklch(0.32 0.065 248)\|disabled:opacity-50\|bg-brand-green-50" resources/`, is **valid GNU BRE** (`\|` is GNU alternation; inside double quotes the backslash reaches `grep`). It is not POSIX-portable, and its unescaped `.` matches any character (harmless here: it only broadens the match).

| Command | Exit | Meaning |
|---|---|---|
| Tracker command (verbatim) at HEAD | **1** | No matches |
| `grep -rnE "oklch\(0\.32 0\.065 248\)\|disabled:opacity-50\|bg-brand-green-50([^0-9]\|$)" resources/` | **1** | No matches |
| `grep -rnF -e "oklch(0.32 0.065 248)" -e "disabled:opacity-50" resources/` | **1** | No matches |
| Tracker pattern against baseline (`git grep … f127266 -- resources/`) | **0** | 6 matches — the scan has real detection power |
| `grep -rnE "opacity-(50\|60)" resources/js` | 0 | 1 match: `ballot.tsx:636` `opacity-60` on max-reached candidate cards — **spec-mandated** (03 §5 ballot position) |
| Hex / OKLCH literals in TSX | 0 | `table.tsx:24` and `skeleton.tsx:9` — both are the spec’s own normative class strings; two `#` hits are placeholder copy |
| Colored accent bars (`border-[ltbs]-[2-9]`), underline tabs | 1 / 1 | None |
| Undefined color utilities (every `bg-/text-/border-/outline-` token checked against `@theme`) | — | None undefined; no dynamically built class names |

The tracker reports exit **0**; the true exit is **1**. The conclusion (“zero matches”) is right, but the recorded exit code cannot have come from that command (**V-01**).

---

## 4. Behavioral parity findings

Method: (1) confirmed no backend/test file changed; (2) extracted behavioral tokens (route imports, `useForm`, `form.*` calls, `router.*`, `name=`, `checked=`, `disabled=`, `method`, `accept`, `can*` flags, `useUnsavedChangesGuard`, `preserveScroll`) per file at both revisions and diffed them (`logs/10-*`); (3) diffed every changed file with class strings removed (`logs/11-*`); (4) read the high-risk pages in full; (5) re-ran both test suites.

Verified preserved:

| Area | Evidence |
|---|---|
| Permission-filtered staff navigation | Every `account?.can*` condition and item/label in `staff-workspace-layout.tsx:367-558` is identical to the baseline; group order unchanged. Member nav conditions in `member-portal-layout.tsx:210` unchanged. |
| Routes and Inertia props | Same `@/routes`/`@/actions` imports and `.url()`/`.form()` calls (token diff); `returned-control-batches/index.tsx` adds a row link to the existing batch `show` route. |
| Form submission and duplicate prevention | Every removed `disabled={x.processing}` on a submit button is replaced by `loading={x.processing}`; `button.tsx` sets `disabled={asChild ? disabled : Boolean(disabled \|\| loading)}`. Exception: **B-01**. |
| Validation / focus-first-error | `lib/form-errors.ts` and all `focusFirst*` call sites unchanged. |
| Unsaved-change protection (P-06) | `hooks/use-unsaved-changes-guard.ts` unchanged; every `useUnsavedChangesGuard`/`bypassNextNavigation` call site unchanged. |
| Payment verification | `verifications/show.tsx`: `confirmedIds` starts `[]`; allocation state, decline validation, `decline_reason` taxonomy, queue context and post URLs unchanged (only `variant`/`loading`/MetricStrip presentation hunks). |
| Replacement workflow | `replacement-proof-form.tsx` and `obligation-list.tsx` keep the linked-submission props and posts; settlement badges now follow the catalog (Awaiting Review → information, No Payment Due → neutral), which is a spec-mandated presentation change. |
| Financial figures | All report/obligation values and `printFooterTotals` strings unchanged; tally share bar uses the same clamp, now as `scaleX` instead of `width`. |
| Elections / ballot | Selection limits (`positionFull`, `overallLimitReached`), review step, cast submit and receipt flow unchanged; candidate inputs remain checkboxes (see G-05). Certify button: `disabled={certifyForm.processing \|\| !canCertifyInitial}` → `loading={…processing} disabled={!canCertifyInitial}` — equivalent. |
| Migration governance | No bulk controls added; per-record disposition forms unchanged. |
| Pagination | `preserveScroll` moved from page-level prev/next links into `PaginationBar` (5 uses); same hrefs. |
| UI copy that carries meaning | 57 strings flagged by a text-node diff (`logs/12-removed-ui-strings.txt`) were checked by hand: governance and report-semantics strings (e.g. “not recognized collections”, “Separated (ADR 0002)”, “without fabricating…”) moved into `MetricStrip` props and are still rendered. Removed items are card titles/descriptions and pagination labels replaced by the shared components. |

### B-01 · Medium · Member payment-proof upload stays editable during submission

- **Where:** `resources/js/pages/member/obligations.tsx:1289-1304` (HEAD) vs baseline `f127266:resources/js/pages/member/obligations.tsx:1256`.
- **Evidence:** baseline passed `disabled={form.processing}` to `FileUploadField`; HEAD omits it. The sibling forms kept it (`additional-transfer-form.tsx:284`, `replacement-proof-form.tsx:457`, `payment-submissions/index.tsx:954`). HEAD also omits `uploadProgress`, which the two sibling forms pass.
- **Violated requirement:** 08 §“Nothing here changes … forms”; 04 §2 “Upload in progress … Remove (before submit)” and 03 §2.10 Uploading state.
- **Impact:** while a multi-MB proof uploads, the member can click “Replace file…” or “Remove file”, mutating `form.data.proof_file` mid-request; the uploading progress row never appears on the member’s primary payment form.
- **Remediation:** pass `disabled={form.processing}` and `uploadProgress={form.progress?.percentage ?? null}`.
- **Acceptance:** during a throttled upload the Replace/Remove buttons are disabled and “uploading n %” with the progress track is shown; `member-obligations.spec.ts` still passes.

### B-02 · Low · Page titles and status badges no longer print on any page

- **Where:** `resources/js/components/page-header.tsx:26` (`print:hidden` on the whole header).
- **Evidence:** baseline rendered `<h1>` and badges without a print rule (`f127266:…/staff-workspace-layout.tsx:778-800`); now every staff and member page drops its title, description, badges and the `authority` slot in print.
- **Violated requirement:** 07 §2.1 hides only shell chrome, filters, tabs and buttons in print.
- **Impact:** printed record pages (member detail, certificate detail, migration detail) lose their identifying title and status. Report and election-filing pages are unaffected because their masthead carries the title.
- **Remediation:** hide only the actions container in print, or hide the header only inside report shells that render a masthead.
- **Acceptance:** print preview of `staff/members/{id}` shows the member name and standing badge; FR-01/02/03 still show the title once.

### B-03 · Low · Error-page recovery links that cannot work

- **Where:** `resources/views/errors/419.blade.php:12` (“Reload page” → `url()->current()`), `500.blade.php` (“Try again” → `url()->current()`).
- **Evidence:** 419 almost always follows a POST; a GET to the same URL usually returns 405/404. 04 §2 specifies only “Sign in” for 419 and “Return to the intended URL” as recovery.
- **Impact:** a user following “Reload page” after a session expiry hits a second error page.
- **Remediation:** drop “Reload page” on 419 (or link to `url()->previous()`); use the previous URL for 500 “Try again”.
- **Acceptance:** from an expired-session POST, both links on the error page lead to a 200 page.

---

## 5. Design-fidelity findings

What matches the specification (verified in code and in fresh screenshots):

- Tokens, semantic aliases, radii, elevations, motion durations, Inertia progress (250 ms delay, `brand-green-600`), `theme-color` meta, `color-scheme: light`, reduced-motion override, print `@page` with masthead/footer.
- Staff rail anatomy, compact lockup, filled active item with no accent bar, group labels, collapsed tooltips, white rail focus ring, skip link (first Tab focuses “Skip to main content” with a solid outline).
- Member header lockup, filled nav pills, right-side mobile Sheet; auth split layout with seal panel, eyebrow, serif title, Q26 placeholder footer.
- `SectionTabs` filled pills; `SegmentedControl` with `aria-pressed`; `MetricStrip`; `LifecycleTracker`; `EmptyState` (28 importers); `StatusBadge` with role icons and the new `authority` role; `Badge` `provenance` variant; `Alert` role variants; Button variants including `destructive-outline` and `loading`.
- No page-level horizontal overflow at 390 px on any page captured by either evidence set (including the three historical overflow pages).

### H-01 · High · The P1 index pattern (filter toolbar) is not implemented anywhere

- **Where:** `resources/js/components/filter-toolbar.tsx` (0 importers); filter markup in `staff/members/index.tsx:214-320`, `finance/verifications/index.tsx:267`, `pma/remittance-filings/index.tsx:249`, `pma/returned-controls/index.tsx:296`, `elections/index.tsx:195`, `elections/archives/index.tsx:262`, `cogs/eligibility/index.tsx:255`, `migration/identities/index.tsx:345`, `migration/media/index.tsx:324`, `migration/reconciliation/show.tsx:3073` (and the other filtered indexes).
- **Evidence:** `grep -rl "from '@/components/filter-toolbar'" resources/js` → nothing. Screens: `independent-review-evidence/screens/staff-roster-1440.png` vs `design-system/evidence/png/15-Roster.png`; `staff-roster-390.png` vs `24-MobileRoster.png`. At 1440 the filters are a labelled two-row form with “Apply filters” on its own row and no Clear; there is no active-filter border, no echo in the count line. At 390 the four filters render fully expanded above the results (≈360 px) instead of search + “Filters (n)” opening a right Sheet.
- **Violated specification:** 03 §4.7 (FilterToolbar anatomy, active state, Clear, mobile Sheet), 06 §P1, 07 §1 “Filter toolbar” row, 08 slice 4 (“filter-toolbar” is a slice-4 deliverable) and slice 5.
- **Impact:** the single most repeated staff pattern does not match the approved design; filtered lists are not distinguishable from the full list (the spec’s stated purpose of the echo); on phones staff must scroll past the full filter form on every visit.
- **Remediation:** adopt `FilterToolbar` on every filtered index page, keeping each page's existing GET field names and Apply submit.
- **Acceptance:** `FilterToolbar` imported by every filtered P1 page; same GET params submitted (existing E2E pass); active filter shows the primary edge and is echoed; Clear appears only when filtered; at 390 px, search + “Filters (n)” opens a right Sheet with “Apply filters”.

### M-03 · Medium · Payment-verification decision panel not built to spec

- **Where:** `resources/js/pages/staff/finance/verifications/show.tsx:1360-1680` (confirm card) and `:1676` (separate “Structured Decline” card); no `sticky`/`fixed` decision bar (`grep -n "sticky\|fixed" …` → only `lg:sticky lg:top-16` on the evidence column, `:450`).
- **Evidence:** reference `16-Verification.png` / `26-MobileVerify.png` show one decision card with a Submitted · Claimed · Variance strip, a fieldset legend “Confirm each allocation · n of N confirmed”, and a sticky action bar with helper text, “Decline…” and “Confirm payment…”. HEAD keeps the baseline composition (two cards, legend “Claimed obligations to allocate”, no counter, no sticky/fixed bar, no `pb-36` mobile reservation). Runtime (`workbench-report.json`, `screens-workbench/staff-verification-workbench-*.png`): the “Confirm payment” button renders at y = 1,453 px (1440×900), 1,577 px (1280×800), 2,039 px (768×1024) and 2,645 px (390×844), always below the first viewport, in a statically positioned container; “Decline submission” sits a further ~400 px down in a separate card.
- **Violated specification:** 03 §5 “Payment decision panel”; 06 §P2 (decision bar fixed under 1024 px with safe-area inset); 07 §1 “Workbench” row.
- **Impact:** on phones and tablets the decision controls sit far below the proof and history; the reviewer cannot see allocation progress at a glance.
- **Remediation:** restructure the decision UI per 03 §5 while keeping the current form fields, submit handlers, direct-submit confirm (see G-04) and never-pre-checked state.
- **Acceptance:** at 1440 the action bar sticks to the bottom of the decision card; at 768/390 it is fixed to the viewport bottom and nothing is hidden behind it; `staff-payment-verification.spec.ts` and `checkpoint-2-verification-detail.spec.ts` pass unchanged.

### M-09 · Medium · Member payment journey not composed as specified

- **Where:** `resources/js/pages/member/obligations.tsx:536-1329` (sections stacked in one column); no `flex-[6_1_420px]` / `flex-[5_1_380px]` split anywhere in `resources/js`.
- **Evidence:** reference `17-MemberPayment.png` puts the obligations ledger beside the “Submit payment proof” form, with the metric strip directly under the page header and a full-width `lg` primary. Antigravity’s `member-obligations-1440.png` shows the metric strip nested inside a member card, the ledger and form stacked, and an auto-width primary.
- **Violated specification:** 06 §2.1 steps 1–3, 06 §P6.
- **Impact:** on desktop the member scrolls past the whole ledger before reaching the form; the selection-to-ledger relationship the design relies on is lost.
- **Remediation:** compose per 06 §2.1 (metric strip → declined notice → ledger | form split), keeping every label, field name and handler.
- **Acceptance:** at 1440 px ledger and form are side by side; at < 768 px they stack ledger-first; `member-obligations.spec.ts` and `checkpoint-2-member-portal-obligations.spec.ts` pass.

### M-04 · Medium · Status roles contradict the authoritative catalog

| Location | HEAD | Catalog (05) |
|---|---|---|
| `member/elections/ballot.tsx:276-286` | window `open` → `success`; `before_open` → `warning` | “Voting window open” → **information**; unlisted values → **neutral** |
| `member/elections/ballot.tsx:601-612` | position counter `neutral` until full | 03 §5: **information** while not full, success when full |
| `components/metric-strip.tsx:8,47` + 8 call sites (`verified-collections.tsx:173`, `migration/media/index.tsx:175`, `cogs/historical/index.tsx:111`, `verifications/show.tsx:1040`, `elections/archives/index.tsx:161`, `payment-submissions/index.tsx:506`, `cogs/eligibility/index.tsx:155`, `member/obligations.tsx:497`) | `tone: 'success'` paints counts green | 03 §4.2: `data-tone` may be **warning or danger only**, for problem counts; 01 §2 rule 1: green never shows a business status |
| `staff/cogs/certificates/show.tsx:480` | `<Badge variant="provenance">Synthetic Specimen</Badge>` | `CogsSpecimenMode` synthetic → **`StatusBadge` authority** |

- **Impact:** an open voting window reads as “complete”; “Paid 0” renders in success green; a policy hold reads as provenance.
- **Remediation:** apply the catalog roles; remove the `success` tone from `MetricStrip`.
- **Acceptance:** each listed location renders the catalog role and icon; `MetricStrip` type is `'default' | 'warning' | 'danger'`.

### M-08 · Medium · Specimen mark does not follow the specimen anatomy

- **Where:** `resources/js/pages/staff/cogs/certificates/show.tsx:463-481`.
- **Evidence:** HEAD: `border-2 border-dashed border-seal-bronze-border`, a header strip hatched with `color-mix(...)`, band text “Synthetic Specimen Document — Not an Official Certificate (ART-03 / GATE-03)”. Spec: `border-[3px] border-dashed border-seal-bronze-frame`, −30° hatch `oklch(0.53_0.095_68/.06)`, band “SYNTHETIC SPECIMEN · NOT AN OFFICIAL CERTIFICATE” in `font-bold tracking-[0.12em] … border border-seal-bronze-border px-3 py-2`. The label is hard-coded rather than driven by the certificate’s specimen mode (today `CogsSpecimenMode` has only `SyntheticSpecimen`, so it is accurate now but will mislabel the first official mode).
- **Violated specification:** 03 §5 “Specimen mark”, 07 §2.5; color rule (no unlisted color values).
- **Remediation:** implement the specimen mark as specified, rendered from the certificate’s specimen mode.
- **Acceptance:** classes and band text match 03 §5; the mark renders only for `synthetic_specimen` artifacts and cannot be hidden.

### M-05 · Medium · Table row links have no resting link affordance

- **Where:** `resources/js/pages/staff/members/index.tsx:449` (same class string in 4 places).
- **Evidence:** computed style at rest (`capture-report.json`): `color: oklch(0.205 0.018 160)` (body text), `text-decoration-line: none`; underline/green only on hover. Reference `15-Roster.png` shows green underlined names.
- **Violated specification:** 04 §1 Hover “never the only cue that something is interactive”; 01 §2 rule 1 (links are green); 03 §4.6 primary cell holds the row link.
- **Impact:** on touch devices and for keyboard users the member name is indistinguishable from plain text.
- **Remediation:** style primary-cell links as links at rest (`text-primary underline underline-offset-[3px]` per the reference).
- **Acceptance:** at rest the roster name is primary-colored and underlined; contrast ≥ 4.5 : 1.

### M-07 · Medium · Member-portal controls are 36 px on desktop

- **Where:** `resources/js/pages/member/profile.tsx` (inputs), shared `Input`/`Button` defaults; measured in `logs/14-control-heights.log`.
- **Evidence:** at 1440 px all member profile inputs measure 36 px and “Save changes” 38 px; at 390 px they are 44 px.
- **Violated specification:** 01 §1.6 “Controls … Member portal: 44 px everywhere”; 03 §2.2 “`h-11 text-base` on member and auth pages”.
- **Remediation:** apply `h-11 text-base` (and `size="lg"` buttons) on member pages.
- **Acceptance:** every member-portal input, select and button measures ≥ 44 px at 1440 px.

### L-01 · Low · Remaining spec gaps (individually minor)

| Gap | Where | Spec |
|---|---|---|
| Dialogs stay centered on phones (no bottom sheet, actions not stacked primary-last) | `ui/dialog.tsx:60`, `ui/alert-dialog.tsx:61` | 03 §4.8, 07 §1 “Dialogs” |
| Staff mobile bar shows a “Sign out” text button instead of the 32 px avatar; detail pages keep the menu button instead of a back button with two-line title | `staff-workspace-layout.tsx:653-805` | 02 §1.4 |
| Page header on < 768 px: primary not `w-full size="lg"`; no overflow menu | `components/page-header.tsx:54-55` | 02 §4 |
| Signed-in 404 renders the standalone Blade frame, not the shell | `resources/views/errors/404.blade.php` | 04 §2 “Not found” |
| Uppercase labels remain (18 occurrences, e.g. `migration/media/show.tsx:204,249` `<dt>`; `identities/show.tsx:419`) | pages | 01 §3 “Field labels are never uppercase”; 03 §4.3 |
| Ballot candidate controls `size-4` | `member/elections/ballot.tsx:658` | 03 §5 ballot “22 px control” |

---

## 6. Frontend architecture findings

### M-06 · Medium · Five new shared components are dead code; their patterns are duplicated inline

- **Where:** `components/filter-toolbar.tsx`, `components/form-field.tsx`, `components/choice-card.tsx`, `components/ui/dropdown-menu.tsx`, `components/ui/skeleton.tsx` — 552 lines, 0 importers each (`grep -rl "from '@/components/<name>'" resources/js`).
- **Evidence:** the choice-card selected state `border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]` is hand-written 20 times in 13 files (`replacement-proof-form.tsx`, `members/{create,edit,index}.tsx`, `remittance-filings/create.tsx`, `verifications/{index,show}.tsx`, `ballot.tsx`, `member/obligations.tsx`, `returned-controls/create.tsx`, `returned-control-batches/create.tsx`, `payment-submissions/index.tsx`, `elections/create.tsx`) plus once in the unused `choice-card.tsx`. The tracker presents these components as “scaffolded for future adoption” (§6 item 5), but the spec makes them the implementation of slices 2, 4 and 5, not optional extras.
- **Violated requirement:** AGENTS.md / Laravel Boost conventions (“Check for existing components to reuse before writing a new one”); 08 §1 component map; 03 conventions.
- **Impact:** every future change to selection, field or filter styling must be made in 13+ places; unused files drift from the inline copies; the account dropdown, page-header overflow menu and skeleton loading states the spec relies on do not exist in the running app.
- **Remediation:** adopt the components (H-01 for `FilterToolbar`; `ChoiceCard` for the 13 inline copies; `FormField` for field markup; `DropdownMenu` for account and overflow menus once G-03 is decided) or delete the ones the owner decides not to use.
- **Acceptance:** each new component has ≥ 1 importer or is removed; `grep -c "shadow-\[inset_0_0_0_1px_var(--primary)\]"` outside `choice-card.tsx` returns 0.

### L-02 · Low · Error layout hard-codes a second copy of the tokens

- **Where:** `resources/views/errors/layout.blade.php:11-31`.
- **Evidence:** 20 token values re-declared as literals so the page renders without Vite. This is a reasonable resilience choice for 500/419, but nothing keeps it in sync with `app.css`.
- **Remediation:** add a test or a comment-free build step that asserts the shared values match, or generate the block from `tokens.css`.
- **Acceptance:** a token change in `app.css` fails a check until the error layout is updated.

### Informational

- No dependency changes (`package.json`, `pnpm-lock.yaml`, `composer.*` untouched by the branch).
- No dynamically constructed Tailwind class names; no undefined color utilities.
- `useIsDesktopOrPrint` (`hooks/use-is-desktop-or-print.ts`) gates breadcrumb vs mobile title in JS. SSR is not enabled for this app, so there is no hydration mismatch today; if SSR is enabled later, the server default (`true`) will flash desktop chrome on phones.
- `RailLink` sets `aria-label={label}` equal to its visible text — redundant but harmless.

---

## 7. Accessibility and responsive findings

### M-02 · Medium · Ballot position fieldsets have no accessible name

- **Where:** `resources/js/pages/member/elections/ballot.tsx:595-600`.
- **Evidence:** `<fieldset>` → `<CardHeader>` (`div`) → `div` → `<legend>`. A `legend` names its `fieldset` only when it is the fieldset’s first child; nested inside `div`s it is ordinary content. Reproduced in Chromium with the same nesting (`independent-review-evidence/legend-ax-check.mjs`, `logs/15-legend-ax-check.log`): the HEAD structure yields `{"role":"group","name":""}`; the spec structure yields `{"role":"group","name":"Treasurer (spec structure)"}`. A live ballot could not be captured: the synthetic seed has no ballot-eligible election, and building one requires the multi-step setup in `member-private-ballot.spec.ts`. The defect is established from source and the reproduction.
- **Violated specification:** 03 §5 Ballot position (`<fieldset class="Card …">`, `<legend class="float-left w-full …">`); WCAG 2.2 SC 1.3.1 / 4.1.2.
- **Impact:** screen-reader users moving between positions hear unnamed groups of checkboxes and cannot tell which office a candidate belongs to.
- **Remediation:** make `<legend>` the first child of `<fieldset>` (`float-left w-full flex justify-between` as specified), with the counter inside it.
- **Acceptance:** Chromium’s accessibility tree reports each ballot group with the position title as its name; `member-private-ballot.spec.ts` passes.

Also see M-05 (row link affordance) and M-07 (44 px member targets).

Verified:
- Skip link is the first focus stop and shows a solid outline (`capture-report.json`).
- Rail focus ring is white on green; content focus ring uses `outline-ring`.
- Dialogs and sheets use `bg-overlay`; Radix focus management is kept.
- Reduced-motion override retained; progress bars and tally bars use `transform`, no layout animation.
- 390 px: no page-level horizontal overflow on any captured page in either evidence set.

---

## 8. Approval and governance findings

| ID | Register (09) | Implementation | Assessment |
|---|---|---|---|
| **P-01** | Do not ship slice 1 to users; may be built on a branch | Green tokens and `public/images/brand/acms-seal.png` (legacy 216×216 PNG) are on the branch; branch is unpushed and unmerged | **Gate respected so far. Blocks merge.** No approval recorded anywhere. DIG-01 vector original still outstanding. |
| P-02 | Omit `@font-face`; `--font-serif` falls back to Georgia | `app.css:43` declares the family; no Source Serif `@font-face` or font files | Correct fallback. |
| P-03 | ACMS seal only | Only `acms-seal.png` in `public/images/brand/`; no co-brand lockup | Correct fallback. |
| P-04 | Keep callouts as `Alert variant="authority"` with full text | 56 `variant="authority"` uses; no `authority-strip.tsx` | Correct fallback. |
| P-05 | Keep “Back to …” links and page-level nav | No election workspace nav | Correct fallback. |
| P-06 | Keep native `confirm()` | `use-unsaved-changes-guard.ts` unchanged | Correct fallback. |
| P-07 | Keep back buttons as ghost `sm` + `ChevronLeft` in header actions | 61 `ChevronLeft`, 0 `ArrowLeft` in pages; 25 of 28 back links passed through `actions` (heuristic scan) | Correct fallback. |
| P-08 | Keep Deceased as danger; add authority role | `status-badge.tsx:97` Deceased → danger; `authority` role added | Correct fallback. |
| **P-09** | Mobile filter sheet button reads “Apply filters” | No mobile filter sheet exists (H-01); “Apply filters” is the baseline desktop button label on 11 pages | **G-02 · Low: claim is vacuous.** The tracker row should say the filter sheet was not built. |

Client holds — all intact in code:

| Hold | Evidence |
|---|---|
| Q13 arrears notice scope | Only the notice’s `variant`/`showIcon` changed in `verifications/show.tsx`; trigger condition unchanged |
| Q31 / ADR 0004 allocations never pre-checked | `confirmedIds` initial `[]` (`verifications/show.tsx:122`); `checked={…includes(id)}` bindings unchanged; runtime: 0 of 1 allocation checked on the workbench at all four widths and 0 of 1 obligation pre-checked on the member form (`workbench-report.json`) |
| ADR 0004 D4 decline taxonomy, decline-before-replacement | `decline_reason` options, validation and replacement linkage unchanged |
| Q25 / D-19 per-record dispositions | No checkboxes or bulk controls added to `migration/reconciliation/show.tsx` |
| Q26 office contact placeholder | `auth-layout.tsx:40` generic placeholder; no contact details invented |
| DIG-01 / ART-03 / GATE-03 | No seal or signature on specimen surfaces; seal only in shells, auth and report mastheads |

Reported deviations:

| ID | Deviation | Classification |
|---|---|---|
| **G-03** | Inline “Sign out” instead of the account `DropdownMenu` (`staff-workspace-layout.tsx:801`, `member-portal-layout.tsx:335`) | **Spec conflict, needs an owner decision — not an approved fallback.** 42 E2E spec files click `getByRole('button', { name: 'Sign out' })` directly, and 08 §3 allows selector updates only for P-06/P-07. Keeping behavior was the safe interim choice, but 08 §4 required escalation instead of a self-recorded deviation. Moving Sign out into a menu changes a navigation step, not a business assertion, so the owner may legitimately authorize a selector update. Do not weaken any assertion. |
| **G-04** | Verification confirm submits directly; certificate correction/withdrawal forms always open (no `<details>`) | **Required to preserve accepted behavior.** Adding a confirmation step or hiding the withdrawal form behind a disclosure changes the interaction contract; 08 slice 6 acceptance (“every confirm is still an AlertDialog”) only protects existing dialogs. Owner decision needed on whether 06 §P2/§P3 intend a behavior change. |
| **G-05** | Single-seat ballot positions keep checkboxes (spec: radio for 1 seat) | **Required to preserve accepted behavior** (radio would remove deselection). Owner decision. |
| **G-06** | `errors/forbidden.tsx` stays in `AuthLayout` for cross-role denials | **Unapproved minor deviation.** Correct for unlinked accounts; for signed-in staff/member denials 04 §2 says “Shell kept”. Not recorded in the approval register. |
| G-07 | Tracker §2 “Documented fallbacks were applied consistently” | Accurate for P-02–P-08; inaccurate for P-09 (G-02). |

No E2E or feature test was modified or weakened (`git diff --stat f127266..HEAD -- tests/e2e` is empty). The only new test, `tests/Feature/ErrorPagesTest.php`, asserts recovery copy and JSON 404 behavior.

---

## 9. Evidence references

Fresh artifacts (this review), under `docs/design/independent-review-evidence/`:

| Artifact | Contents |
|---|---|
| `logs/00-context.txt` | HEAD and working-tree state at start |
| `logs/01…08-*.log` | Raw output and exit codes of every check in §3 |
| `logs/09-banned-patterns.log` | Corrected scan, exit codes, baseline control |
| `logs/10-behavioral-token-diff.txt` | Per-file behavioral token diff, baseline → HEAD |
| `logs/11-logic-diff-class-stripped.txt` | Per-file logic diff with class strings removed |
| `logs/12-removed-ui-strings.txt` | Text-node diff (hand-verified in §4) |
| `logs/13-capture.log`, `capture-report.json` | Screenshot run: status, viewport, `scrollWidth` vs `innerWidth`, DOM checks |
| `logs/14-control-heights.log`, `measure-report.json` | Rendered control heights |
| `capture.mjs`, `measure.mjs` | Reproducible capture and measurement scripts (synthetic accounts; password read from the seeder at run time) |
| `screens/*.png` | 54 screenshots at 1440/1280/768/390 px on a freshly seeded isolated database (`acms_review`) |
| `screens-e2e-data/*.png`, `capture-report-e2e-data.json`, `logs/16-*` | Same capture against the shared test DB after the Playwright run (the suite’s web server reseeds it, so data is equally sparse) |
| `workbench-capture.mjs`, `screens-workbench/*.png`, `workbench-report.json`, `logs/17-*` | Data set up through the UI (dues assigned → member submits proof → verifier opens workbench); workbench at all four widths |
| `legend-ax-check.mjs`, `logs/15-*` | Chromium accessibility-tree reproduction for M-02 |
| `pdfs/`, `pdfs-e2e-data/` `staff-report-fr0{1,2,3}.pdf` | Print renders, A4 landscape (empty reporting month; see V-05) |

Reference artboards compared: `design-system/evidence/png/15-Roster.png`, `16-Verification.png`, `24-MobileRoster.png`, `06-MemberShell.png`, `07-Auth.png`, `17-MemberPayment.png`, `19-Ballot.png`.

Antigravity evidence (`~/.gemini/antigravity-cli/brain/d80cd5f6-…/scratch/visual-evidence/`): inspected `inventory-report.json`, `screens/` (98 PNG) and `print/` (4 PDF); see V-03…V-05.

---

## 10. Verification-integrity findings

### V-01 · Low · Reported grep exit code is impossible

- **Where:** `docs/design/DESIGN-SYSTEM-IMPLEMENTATION.md:138`.
- **Evidence:** the verbatim command exits **1** at HEAD (no matches); the tracker records **0 (empty)**. The pattern itself is valid GNU BRE and detects the baseline (exit 0, 6 matches).
- **Remediation:** record raw exit codes; describe 1 as “no matches”.
- **Acceptance:** the tracker row reads exit 1 with the command reproduced verbatim.

### V-02 · Low · Complete Playwright suite was not run at the reported HEAD

- **Where:** tracker rows 135–137.
- **Evidence:** the full suite ran at `9019931` (87/90); only 12 tests were re-run at `1ae57de`. This review re-ran the complete suite at `1ae57de`: **90 passed, exit 0** (`logs/08-playwright.log`). The outcome claim holds; the record did not support it at the time.
- **Remediation:** record the complete run at the final HEAD.
- **Acceptance:** tracker cites a complete run at the merge candidate with its raw exit code.

### V-03 · Low · Backend results were carried forward from an earlier commit

- **Evidence:** tracker rows 129–131 note “no PHP edits since `9019931`”. True (`git diff 9019931..1ae57de --stat` touches only TSX), and this review’s fresh run at HEAD confirms the results (Pint 0, PHPStan 0, PHPUnit 663 passed). Not a defect in outcome; the log should still say the runs were not repeated.

### V-04 · Low · Evidence inventory contradicts the tracker’s HTTP 200 claim

- **Where:** Antigravity `inventory-report.json` vs tracker §5 and inventory rows 57/59.
- **Evidence:** `inventory-report.json` records `/staff/migration/identities/1` and `/staff/migration/media/1` with **status 404** (“Page not found”). PNGs with the same slugs were later recaptured (file times 21:42) and show the real detail pages, but the inventory was not regenerated, so the machine-readable record does not support the “verified 390/390 at HTTP 200” claim.
- **Remediation:** regenerate the inventory from the same run that produced the PNGs.
- **Acceptance:** every inventory entry referenced by the tracker has status 200 and matches its PNG.

### V-05 · Medium · The workbench evidence never shows the decision panel; print evidence has no rows

- **Evidence:** `staff-verification-workbench-*.png` were captured as `staff.roster@…` on a submission with “Claimed obligations total PHP 0.00” and a missing proof file, so neither the allocation fieldset nor Confirm/Decline appears. All four print PDFs are a December 2026 window with zero rows, so `thead` repetition, row-break rules and the final ruled `tfoot` are unexercised.
- **Impact:** the two highest-risk surfaces (payment decision, printed totals) are claimed as verified without visual evidence.
- **Partial remediation by this review:** `screens-workbench/` shows the decision UI with data at all four widths (it is what exposed M-03). The print gap remains: this review's PDFs are also empty-month renders.
- **Remediation:** print FR-01/02/03 for a month with multi-page data; keep workbench captures from a verifier account with ≥ 2 allocations.
- **Acceptance:** screenshots show unchecked allocations, both decision actions and the mobile decision bar; PDFs show repeated table heads and a single totals row on the last page.

### V-06 · Informational · Evidence coverage ≠ fidelity

Antigravity’s 98 screenshots cover 26 page states. Coverage does not establish fidelity: H-01, M-03, M-04, M-05, M-07 and M-09 are all visible in that same evidence.

---

## 11. Remaining blockers and recommended remediation

### Conclusion

**FAIL — significant design-fidelity issues.**

The branch is behaviorally safe (no backend change, no test weakened, PHPUnit green at HEAD, Playwright as reported in §3), and the token layer is faithful. It does not yet meet the specification it reports as complete: the P1 filter pattern, the workbench decision panel, the account/overflow menus and several catalog mappings are missing or wrong, five shared components are unused while their markup is duplicated, and the completion record contains verification claims that the evidence does not support.

### Remediation order

1. **B-01**, **M-02** — the regression and the accessibility defect (small, user-facing).
2. **H-01** with **M-06** — adopt `FilterToolbar`, `ChoiceCard`, `FormField`; delete what is not adopted.
3. **M-03** — decision panel and mobile decision bar.
4. **M-09**, **M-04**, **M-05**, **M-07**, **M-08** — member payment composition, catalog roles, link affordance, member control heights, specimen mark.
5. Owner decisions on **G-03**, **G-04**, **G-05**, **G-06**; then implement or record them in `09-decisions-and-open-items.md`.
6. **B-02**, **B-03**, **L-01**, **L-02**.
7. Correct the tracker (**V-01…V-05**, **G-02**) and re-run the full verification set at the final HEAD with raw exit codes.

---

## 12. Merge-readiness assessment

**Not ready to merge.** Independent of the findings above:

| Gate | State | Blocks merge? |
|---|---|---|
| **P-01** seal-derived green identity | Pending; no owner approval recorded in the repository | **Yes.** 09 says slice 1 must not ship to users without approval, and every page depends on slice 1’s tokens, so the branch cannot merge to `main` until P-01 is approved (or slice 1 is reverted to the provisional palette). |
| DIG-01 committee-approved vector seal | Outstanding (216×216 PNG in use) | Blocks print production use of the seal; not by itself a merge blocker if P-01 is approved for screen use. |
| P-02 … P-09 | Pending; fallbacks in place | No (fallbacks are the approved interim state), except that G-02 must be corrected in the record. |
| Client holds (Q13, Q25, Q26, Q31, ADR 0004 D4, GATE/ART) | Intact | No. |
| Design fidelity (H-01, M-03 … M-09) | Open | Yes for owner acceptance of the design system. |
| Verification at the merge candidate | PHPUnit/static/build green at HEAD; full Playwright 90/90 (exit 0) | No — but must be re-run at whatever HEAD is finally proposed for merge. |
| Spec under version control | `docs/design/design-system/` is untracked | Should be committed (or otherwise versioned) before merge so reviewers can trace the branch to the spec it implements. |

## 13. Re-check after remediation (HEAD `e475e8e`)

Re-run on 2026-12-14 against the five remediation commits `43b115f..e475e8e`. Logs: `docs/design/independent-review-evidence/recheck-e475e8e/`.

| Check | Exit | Result |
|---|---|---|
| Pint `--test` | 0 | passed |
| PHPStan | 0 | no errors |
| wayfinder generate | 0 | generated |
| vp check | 0 | 187 files formatted; 0 lint issues |
| tsc | 0 | no errors |
| vp build | 0 | built |
| PHPUnit | 0 | 665 passed (20,781 assertions) |
| Playwright, complete suite | 0 | 91 passed (14.7 min) |
| Banned-pattern grep | 1 | no matches (expected) |

Scope checks:
- Only `resources/js`, `resources/views/errors` and `tests` changed; nothing under `app/`, `routes/`, `database/`, `config/` or `bootstrap/`.
- Test changes: one new E2E spec, one new unit test, and in `ErrorPagesTest` the "Reload page" assertion inverted plus a new test. The inversion is the exemption the remediation prompt allowed for B-03.
- The behavioural diff across all frontend files shows no removed routes, form fields or submit handlers. Filter pages still build their queries from React state, so the split search/filter forms on mobile are safe. `verifications/show.tsx` only gains `disabled` guards.
- No visible label the tests rely on was removed.
- B-01: `disabled={form.processing}` and `uploadProgress` are restored.
- M-02: `<legend>` is a direct child of each ballot `<fieldset>`.
- M-08: the specimen mark copies the spec's class string. It renders for `synthetic_specimen`, the only value the database constraint allows.
- Antigravity's evidence is consistent with the tracker: 39 inventory entries, all with matching files; workbench with 2 allocations and 0 pre-checked at four widths; report PDFs of 2–4 pages.

Verdict on the implementation: **CONDITIONAL PASS.** Every finding is fixed or explicitly blocked by an existing test or by scope.

Merge is still blocked by:
- P-01 approval;
- owner decisions G-03 to G-06;
- the spec-versioning decision (`docs/design/` is untracked, including this review and the tracker).

Three sub-items remain blocked:
- the mobile filter sheet on PMA remittance filings;
- the mobile "Back to filing" button;
- the signed-in 404 inside the app shell.
