# ACMS — UI/UX & Design-System Decisions Record

**Baseline Commit:** `6bcafd0aec42e42e5a209fa64c6e9f2f2b48545f` (`6bcafd0`, branch `main`)  
**Decision Date:** December 11, 2026  
**Status:** Checkpoint 1 visually approved (`3c98a75`, tag `checkpoint-1-approved`, HITL Gate `#31`); Checkpoint 2+ execution active (`DIG-01` remains open for official assets)  
**Governing References:** [GLOSSARY.md](../../GLOSSARY.md) · [Technical Foundation](../engineering/technical-foundation.md) · [UI Guidelines](../engineering/ui-guidelines.md) · [Parity Coverage Matrix](../engineering/parity-coverage-matrix.md) · [ADR 0003](../adr/0003-separate-member-and-sign-in-identities.md) · [ADR 0004](../adr/0004-batch-2-payment-proof-reporting-and-decline-parity.md) · [ADR 0005](../adr/0005-separate-staff-and-member-shells-with-staff-first-dual-role-landing.md) · [ACMS UI/UX Audit](ACMS-UI-UX-AUDIT.md)

> **Scope & Acceptance Boundary:** These decisions govern UI/UX refinement, shared component standards, and paired data-integrity/safeguard improvements on top of the accepted Slice 1 + Batch 2 synthetic-fixture baseline. They do not authorize unapproved business modules, do not alter unresolved client policies or provisional `ADR 0004` UAT workflows, and do not claim production readiness, full legacy parity, or client UAT sign-off.

---

## Unresolved Design Inputs & Preserved Client Holds

### Design Input Gap (Open)

- **`DIG-01` — Missing Visual Design-Reference Materials & Official Chapter Brand Assets (`OPEN`):**
  No official ACMS brand palette, Angeles City Medical Society seal/crest asset, typography guide, or external visual reference mockups currently exist in the repository (`docs/design/` contains only the baseline audit and local screenshot evidence pack).
  - Generic default shadcn/ui styling must **not** be treated as the desired final visual identity.
  - Design principles (clarity, restrained hierarchy, crisp spacing, keyboard-first workflows) may be drawn from Stripe, Linear, Attio, Cal.com, and Apple without copying their visual identities.
  - Under Checkpoint 1 human approval (`3c98a75`, tag `checkpoint-1-approved`, `#31`), ACMS retains the isolated `--brand-*` provisional brand tokens and text-based identity until official ACMS chapter assets are obtained; this explicitly is **not** final approval of official branding.

## Checkpoint 1 Visual Approval Record (HITL Gate `#31`, December 11, 2026)

Human review of the Checkpoint 1 visual evidence pack on `ui-ux/modernization` at commit `3c98a751cc5bff82f624913eb001b588cb38b16f` (`checkpoint-1-approved`) recorded the following approvals, closing HITL Gate `#31` and unblocking Checkpoint 2 (`#32`, `#33`):

- **Primary typeface (`D-07`):** **Inter** approved; typography hierarchy and `tabular-nums` numeric formatting retained.
- **Content-width variants (`D-04`):** **`focused` = `48rem`**, **`standard` = `68rem`**, and **`wide` = `88rem`** approved.
- **Staff interface density (`D-07`):** Current compact baseline retained.
- **Staff Workspace Shell (`D-01`, `D-02`, `D-03`):** Sticky viewport-height desktop sidebar, independently scrollable navigation, pinned bottom `Member Portal` switcher, collapsed desktop sidebar, and mobile navigation drawer approved.
- **Light-mode palette, status mappings & contrast (`D-06`, `D-08`):** Current light-mode tokens, 5-role semantic status mappings, and measured WCAG AA status text contrast results accepted.
- **`DIG-01` Brand & Assets Disposition (`OPEN`):** Isolated provisional `--brand-*` tokens and text-based identity retained until official ACMS chapter assets are obtained. This is **not** final approval of official branding.
- **Parallel Coordination Baseline:** Commit `3c98a751cc5bff82f624913eb001b588cb38b16f` (`checkpoint-1-approved`) serves as the shared visual foundation for concurrent PMA remittance work (`#39`, `#40`, `#41`).
- **Acceptance & Readiness Boundary:** This visual approval does **not** establish production readiness, client UAT acceptance, or approval of unresolved business policies; remaining minor visual refinements do not block Checkpoint 2.

### Preserved Client-Dependent Business & UAT Holds (Audit Section 10B — Do Not Resolve by Inference)

1. **Structured decline taxonomy & decline-before-replacement (`ADR 0004` Decision 4, `AUD-003`):** Client UAT feedback is required on the decline reason taxonomy, whether members may replace incorrect proofs while still `Awaiting Review`, and whether declined obligations should remain selectable in the new-submission form or route strictly through linked replacement.
2. **Multi-year arrears top notice scope (`Q13`, `AUD-023`):** Whether the prominent top arrears notice on `Verification Detail` should stay scoped to single-period claims or trigger whenever older unpaid obligations remain unresolved.
3. **Explicit allocation confirmation ergonomics (`ADR 0004`, `Q31`):** Preserve individual manual checkbox confirmation (never pre-check allocations) unless client UAT explicitly approves a manual helper action.
4. **Grouped/bulk `Q25` migration discrepancy dispositions (`AUD-036`):** Explicitly deferred (`D-19`); per-record attributable disposition remains required unless migration governance later approves grouped handling.
5. **Unactivated-account office contact wording (`Q26`, `AUD-005`, `AUD-041`):** Confirm static office contact copy for `/login` and unlinked `403` screens while keeping live account activation and recovery gated on `Q26`.

---

## Accepted Decisions Register (`D-01`–`D-20`)

### Area 1–3 & 11: Application Shells, Navigation Architecture & Dual-Role Experience

#### `D-01` — Separate Staff Workspace & Member Portal Shells (`AUD-001`, `AUD-002`)
- **Classification:** `Presentation`, `Interaction`
- **Decision:** Adopt two intentional application shells sharing one ACMS design system (semantic tokens, typography, and component primitives):
  1. **Staff Workspace Shell** (`/staff/*`): persistent collapsible left sidebar on desktop (`≥1024px`), slide-over mobile/tablet drawer, and compact top utility bar.
  2. **Member Portal Shell** (`/profile`, `/obligations`): focused top-header shell with mobile navigation drawer and comfortable self-service layout.
- **Boundary:** Accommodates future Certificates and Elections modules structurally without introducing unimplemented navigation destinations now. Preserves all existing routes and authorization boundaries.

#### `D-02` — Grouped Staff Sidebar Navigation & Least-Privilege Consistency (`AUD-002`, `AUD-024`)
- **Classification:** `Presentation`, `Interaction`
- **Decision:** Organize staff navigation into three domain groups while keeping `Financial Reports` inside `Finance` and preserving all 11 existing permissions (`Permission.php`), including the `members.manage`-without-`roster.view` permutation (`Enroll Member`):
  - **Membership:** `Members` (`roster.view`, or `Enroll Member` when `members.manage` without `roster.view`) · `Classifications` (`classifications.manage`)
  - **Finance:** `Payment Verification` (`finance.payments.verify`) · `Payment Entry` (`finance.payments.submit_on_behalf`) · `Assessments & Balances` (`finance.assessments.manage`) · `Financial Reports` (`finance.reports.view`, retaining its `FR-02` / `FR-01` / `FR-03` sub-navigation)
  - **Administration:** `Finance Setup` (`finance.schedules.manage`, retaining its `Fee Schedules` / `Fiscal Years` / `Balance Definitions` sub-navigation) · `Migration Reconciliation` (`migration.reconciliation.view`)
  - **Personal Member Access:** Exposed via an explicit account/workspace switcher for eligible dual-role accounts (`hasMemberProfile === true` plus staff permissions).
- **Guardrails:** Hide unauthorized destinations and empty groups automatically while maintaining consistent navigation patterns across all permission combinations.

#### `D-03` — Dual-Role Sign-In Account Landing & Navigation-Only Workspace Switching (`AUD-024`, `ADR 0003`, `ADR 0005`)
- **Classification:** `Interaction`, `Authorized behavior change`
- **Decision:** When an activated `Sign-in account` is both linked to a `Member` (`member_id !== null`) and granted one or more staff permissions, `/` redirects **staff-first** using the existing staff route precedence (`Member Roster` first when `roster.view` is granted). Accounts linked to a `Member` with zero staff permissions continue landing on `/profile`.
- **Boundary:** Switching between the Staff Workspace and Member Portal (`My Profile`, `My Obligations`) is strictly **navigation only** and must never mutate roles, permissions, or `ADR 0003` identity separation.

#### `D-04` — Multi-Tier Content-Width Variants (`AUD-001`, `AUD-009`, `AUD-016`)
- **Classification:** `Presentation`
- **Decision:** Define three intentional content-width variants across the shells (`focused`, `standard`, `wide`) rather than a single `max-w-4xl` constraint. Checkpoint 1 visual approval (`3c98a75`, `#31`) confirmed `focused` = `48rem`, `standard` = `68rem`, and `wide` = `88rem`.
- **Guardrail:** Widening containers alone must not be assumed to eliminate table clipping; layouts must account for sidebar width, long real-world content wrapping, responsive behavior, and landscape print layouts.

#### `D-05` — Branded, Recoverable HTTP `403` Authorization Boundary (`AUD-005`)
- **Classification:** `Presentation`, `Interaction`
- **Decision:** Replace bare unstyled Laravel `403` error pages on web/Inertia requests with a branded ACMS `403` error view that strictly preserves HTTP `403` status codes, JSON/API response behavior, and all server-side authorization boundaries.
- **Recovery Behavior:** Provide contextual recovery navigation (`"Go to your home page"` when an authorized home route exists) and an explicit **`Sign out`** action on every `403` screen (including activated accounts with no `Member` link and zero permissions) without introducing deferred `Q26` account activation or recovery behavior.

---

### Area 4–5: Visual Identity, Design Tokens, Typography & Shared Component Standards

#### `D-06` — Visual Direction, Semantic Token Layer & WCAG AA Accessibility Baseline (`DIG-01`, `AUD-029`)
- **Classification:** `Presentation`
- **Decision:** Establish an original, light-mode-first ACMS design system with semantic CSS custom properties and an isolated brand-identity token layer so chapter brand colors and visual assets can drop in cleanly once supplied (`DIG-01`). Defer Dark Mode for this phase.
- **Validation Standard:** Meet **WCAG AA** contrast across text, controls, borders, and status indicators as the accessibility acceptance baseline. Checkpoint 1 visual approval (`3c98a75`, `#31`) accepted the current light-mode palette and measured WCAG AA contrast results while retaining isolated `--brand-*` tokens as provisional pending `DIG-01` official assets. Use Stripe, Linear, Attio, Cal.com, and Apple strictly as principle references without copying their visual identities.

#### `D-07` — Typography, Density Scales & Temporal Discipline (`AUD-011`, `AUD-039`)
- **Classification:** `Presentation`, `Data integrity` guardrail
- **Decision:**
  - **Self-hosted typefaces:** Bundle open-licensed fonts locally with zero external CDN dependency. Candidate fonts (**Inter**, **IBM Plex Sans**, **Plus Jakarta Sans**) were evaluated at Checkpoint 1; **Inter** was approved at HITL Gate `#31` (`3c98a75`) alongside the current typography hierarchy.
  - **Numeric & identifier typography:** Use sans-serif with `font-variant-numeric: tabular-nums` (`tabular-nums`) for all financial amounts, KPIs, counts, and ordinary identifiers (`PMA`/`PRC` numbers, submission references). Reserve monospace primarily for technical diagnostics, hashes (`SHA-256`), and similar technical payloads.
  - **Formatting hygiene:** Use non-breaking spaces (`\u00A0`) in currency (`PHP\u00A01,500.00`) and file-size units (`10\u00A0MB`) and apply `translate="no"` to brand names (`ACMS`) and identifiers.
  - **Density:** Apply compact operational density in the **Staff Workspace** and comfortable density in the **Member Portal**.
  - **Temporal rules:** Display actual operational timestamps in **`Asia/Manila`** while preserving exact UTC values for audit history and technical diagnostics. Strictly distinguish **date-only business fields** (e.g., birth date, licence expiry date, bank transfer date, fiscal year start/end) from timestamps—never timezone-convert date-only fields and never fabricate unknown historical dates. Preserve all existing exact financial arithmetic (`Money`, `numeric(12,2)`) and stored database values.

#### `D-08` — Semantic Status System & Alert ARIA Semantics (`AUD-017`, `AUD-018`, `AUD-029` *Re-evaluated*)
- **Classification:** `Presentation`, `Accessibility`
- **Decision:** Revise `AUD-029` to establish an explicit, domain-preserving semantic status architecture (5-role palette and measured WCAG AA contrast accepted at Checkpoint 1, `3c98a75`, `#31`):
  - **Separation of concerns:** Strictly distinguish **semantic status badges** from **passive metadata tags** (classifications, designations, obligation category types, attempt sequence labels).
  - **Five visual roles:** `success`, `information`, `attention/warning`, `danger/blocked`, and `neutral` — mapped explicitly per domain (`Membership Standing`, `Obligation Lifecycle`, `Payment Review`, `Migration Readiness`) without altering any backend enum values or business meanings:
    - Do **not** group `Unpaid` (active collectible obligation) with closed states such as `Voided` or `Superseded`.
    - Do **not** automatically treat `Resigned` or `Inactive` membership standing as warnings unless a specific operational context requires attention; preserve readable standing distinction without false alarm fatigue.
    - Pair color with readable text meeting WCAG AA contrast (and crisp monochrome print borders). Icons are optional when they measurably improve comprehension—do not add icons universally to every badge.
    - In Migration Reconciliation Stage 1 (`AUD-008` visual split), never show red monetary totals without explicit text explaining the anomaly (`contains negative source amount`).
  - **Action hierarchy:** De-escalate routine destructive row triggers (`Void unpaid`, `Deactivate`) using subtle/outline destructive styling while reserving solid high-emphasis destructive styling for final confirmation actions.
  - **Alert semantics:** Configure `<Alert>` ARIA roles explicitly—use non-interruptive semantics (`role="region"` / `role="note"`) for static notices, remove `line-clamp-1` from `AlertTitle`, style destructive alerts with tinted border/surface cues, and reserve `role="alert"` / `aria-live="polite"` for dynamic validation/status feedback without duplicate alert storms.

#### `D-09` — Incremental Primitive Remediation on shadcn/ui + Radix (`AUD-012`, `AUD-018`, `AUD-020`, `AUD-021`, `AUD-035`, `AUD-038`)
- **Classification:** `Presentation`, `Interaction`, `Accessibility`
- **Decision:** Remediate existing shared primitives under `resources/js/components/ui/` centrally (`CardTitle` heading semantics, `CardHeader` layout alignment, `CardContent` padding, `Alert` ARIA/styling, `Button` explicit CSS transitions replacing `transition-all` + mobile ≥44px touch targets, `Input type="file"` affordance, `Table` wrapping & `print:overflow-visible`, `DetailField` muted fallbacks + `ReactNode` value support).
- **Incremental Scope Guardrail:** Continue using shadcn/ui and the approved `radix-ui` foundation (`Sheet`, `Dialog`, `AlertDialog`, `Popover`/`Combobox`, `Tabs` as needed). Introduce new primitives and domain composites **only alongside representative screens that demonstrate their actual need**—no speculative component-library buildout or heavy third-party table framework ahead of validated consumers.

#### `D-10` — Plain Operational Terminology Aligned with `GLOSSARY.md` (`AUD-028`)
- **Classification:** `Presentation`
- **Decision:** Replace internal specification/questionnaire IDs (`Q13`, `Q17`, `Q25`, `Q27`, `D-03 to D-07`), raw schema column names (`submitted_at`, `assigned_at`, `assigned_date_unknown = true`), raw snake_case enum labels, engineering phrasing (`"outside this workflow"`), and permission slugs (`migration.dispositions.record`) with plain operational copy aligned with [GLOSSARY.md](../../GLOSSARY.md).
- **Boundary:** Retain `FR-01`–`FR-03` report identifiers where helpful, preserve meaningful payment/submission references used for member support and staff traceability, and retain exact technical source identifiers and anomaly codes inside Migration Reconciliation diagnostics. Coordinate UI-copy test updates without weakening behavioral or authorization assertions.

---

### Area 6–7: Tables, Pagination, Responsive Policy, Forms & Re-Evaluated Safeguards

#### `D-11` — Server-Side Pagination, Split Responsive Tables & On-Demand Reconciliation Forms (`AUD-001`, `AUD-015` *Re-evaluated*)
- **Classification:** `Presentation`, `Interaction`, `Backend correctness / query contract`
- **Decision:**
  - Adopt standard Laravel PostgreSQL **server-side pagination** for high-growth operational lists (`Member Roster`, `Assessments Register`, `Verification Queue`, `Migration Reconciliation` discrepancies). Reject client-side virtualization unless a screen demonstrates actual performance need.
  - Enforce deterministic ordering with a unique primary-key tie-breaker (`orderBy(..., ...)->orderBy('id')`).
  - Reflect search, filters, and page state cleanly in the URL, resetting pagination (`page=1`) whenever filters change.
  - Preserve full filtered semantics for result counts, aggregate totals, and KPI summaries (never restrict totals to the current page slice), and preserve server-side permission scoping across all queries, counts, and paginators.
  - Apply a **split mobile responsive policy**: compact entity-oriented layouts on narrow screens where appropriate (`Member Roster`, `Classifications`, `Fee Schedules`, `Verification Queue`), while keeping **financial and comparison tables** (`FR-01`–`FR-03`, `Multi-Year Review Aid`, `Migration Stage 1–2` collection/provenance tables) as genuine scrollable `<table>` structures preserving column alignment. Ensure print/report outputs are **never** silently truncated by pagination.
  - On `Migration Reconciliation`, mount disposition `<form>` controls on demand for the inspected discrepancy rather than mounting dozens of simultaneous live forms, while strictly preserving single-record `Q25` attribution.

#### `D-12` — List-First Composition & Contextual Overlays (`AUD-007`, `AUD-033`)
- **Classification:** `Presentation`, `Interaction`, `Accessibility`
- **Decision:** Adopt list-first composition across operational catalogues and registers (`Classifications`, `Fee Schedules`, `Balance Definitions`, `Assessments & Balances`), placing primary creation actions in the page header so filtered links and catalogues appear above the fold.
- **Contextual Overlay Selection:** Use `Dialog` for short focused tasks (`Classifications`, `Balance Definitions`, `Fiscal Years`), wider `Dialog` or appropriate workspace layout for moderately complex forms (`Assign Dues`, `Encode Historical Balance`, `Revise Unpaid`) rather than cramming multi-component Fee Schedule or revision forms into narrow drawers, `AlertDialog` for consequential confirmations (`Deactivate`, `Void unpaid`, `Dismiss review`, `Decline submission`) without duplicate confirmation steps, and full-page routes for complex multi-section workflows (`Enroll Member`, `Edit Member`). Preserve all routes, capabilities, validation rules, dirty-state protection, and focus trap/return behavior.

#### `D-13` — Form Validation, Shared Unsaved-Change Protection & Deliberate Submission (`AUD-004`, `AUD-006`, `AUD-019` *Re-evaluated*)
- **Classification:** `Presentation`, `Interaction`, `Accessibility`
- **Decision:**
  - Standardize inline per-field validation messages, `aria-invalid`, combined hint+error `aria-describedby`, `aria-live="polite"`, human-readable field labels (fixing missing `{errors.designations}` on `Edit Member`, missing `password_confirmation` error on `Member Detail`, and nested `components.*` errors on `Fee Schedules`/`ObligationList`), and **focus-first-error** on failed submission.
  - Implement shared unsaved-change protection (`useUnsavedChangesGuard`) covering Inertia client navigation, browser `beforeunload` where supported, explicit cancel, overlay dismissal, and member switching—ensuring clean resets never warn after successful submissions, failed submissions preserve user input, and submit buttons prevent duplicate requests while processing.
  - **Reclassification (`AUD-019`):** Reject universal `Ctrl/Cmd+Enter` textarea submission shortcuts; preserve standard keyboard accessibility and require **deliberate submit-button activation** across consequential forms.

#### `D-14A` — Historical Assignment Timestamp Integrity (`AUD-008` *Split & Reclassified*)
- **Classification:** `Data integrity`, `Backend correctness`, `Authorized behavior change` *(Independent Engineering Workstream — NOT a visual styling task)*
- **Decision:**
  - Default `Encode Historical Balance`'s `assigned_at` input to **blank** rather than `new Date().toISOString()` (`now()`).
  - Require either an explicitly supplied original assignment date/timestamp or explicit confirmation that the original assignment date is unknown (`assigned_date_unknown`), consistent with accepted historical-data semantics (`Q7`, `Q16`, `F2`, `F8`).
  - Enforce applicable integrity rules **server-side** (in addition to frontend defaults), preserve the distinction between historical assignment timestamps and system record-creation timestamps, store UTC while displaying `Asia/Manila`, and **never** retroactively alter existing historical database records without reconciliation evidence and authorized approval.

#### `D-14B` — Multi-Member Assessment Authoritative Preview & Safeguards (`AUD-027` *Split & Scoped*)
- **Classification:** `Interaction`, `Backend correctness`, `Authorized behavior change` *(Independent Engineering Workstream)*
- **Decision:**
  - Improve fiscal-year and target-classification visibility in schedule selectors (`optgroup`/prefix) and `Schedule Snapshot Preview`.
  - Provide an **authoritative preview** of affected member count and total new assessment amount before executing multi-member **Batch** or **Cohort** dues assignments, followed by explicit operator confirmation.
  - Derive preview eligibility and amounts using the **exact same authoritative business logic** as execution, clearly distinguishing total matching members from members **actually eligible** for new assessment where existing rules exclude members (e.g., duplicate-assessment prevention or standing exclusions).
  - Detect and handle state changes occurring between preview and execution without silently executing materially different assessments from those confirmed. Preserve all existing eligibility, duplicate prevention, exact monetary arithmetic, immutable snapshots, and transactional locking rules without inventing new business policy.

#### `D-15` — Preserved Editability Rules & Searchable Member Selection (`AUD-015`, `AUD-017`, `AUD-041` *Re-evaluated*)
- **Classification:** `Presentation`, `Interaction`, `Authorized behavior change` *(bare `Payment Entry` default only)*
- **Decision:**
  - **Explicit rejection of unsupported restrictions (`AUD-017`, `AUD-041`):** Preserve **all** currently accepted editable fields—including component labels during `Revise unpaid` (`ReviseObligationRequest`) and editing inactive `Fee Schedules` / `Balance Definitions` (`FeeSchedulePolicy`, `BalanceDefinitionPolicy`).
  - Replace unsearchable `<NativeSelect>` member pickers on `Assessments & Balances` and `Staff Payment Entry` with accessible **searchable member selectors** using authorized member identifiers (name, PMA number, PRC number where permitted).
  - On `Staff Payment Entry` (`/staff/finance/payment-submissions`), require explicit member selection when opened without a `?member=` parameter instead of auto-selecting the first alphabetical member, while preserving valid `?member=` deep-links, keeping selected member identity clearly visible throughout entry, and guarding unsaved changes when switching members.

---

### Area 8–10: Verification Workbench, Financial Reports & Member Portal

#### `D-16` — Payment Verification Workbench, Proof Viewer & Sequential Review (`AUD-009`, `AUD-010`, `AUD-023`, `AUD-035`)
- **Classification:** `Presentation`, `Interaction`, `Backend minor header fix`
- **Decision:**
  - On wide desktop viewports, adopt a responsive **split-pane verification workbench**: sticky **Proof Viewer** (inline PDF preview with fallback link; non-destructive image zoom, 90° rotation, fit, and expanded modal viewing that never alter original stored artifacts) alongside **Submission Summary, Multi-Year Review Aid, Explicit Allocation Controls, Structured Decline, and Attempt History**.
  - Include submission identity in `PaymentProofStorage::streamResponse()` download filenames (`payment-proof-sub-{submission_id}-attempt-{attempt_number}.{ext}`) while preserving private proof authorization, `nosniff`, and `Cache-Control: private, no-store` headers.
  - Preserve post-decision redirect to the decided submission, add explicit manual **`"Next awaiting review"`** navigation and remaining count derived from current authorized queue state, and preserve active queue filter context when returning via `Back to Verification Queue`.
  - Provide clear inline variance guidance inside the Confirmation card when `varianceState !== 'exact_match'` without treating exact amount equality as independent proof that a bank transaction occurred (`Q31`). Keep manual per-obligation allocation checkboxes and all `ADR 0004` UAT holds untouched.

#### `D-17` — Financial Report Hierarchy (`FR-01`–`FR-03`) & Verified Multi-Page Print Output (`AUD-013`, `AUD-031`, `AUD-032`)
- **Classification:** `Presentation`, `Interaction`
- **Decision:**
  - Keep `FR-02` (Verified Collections) as the default landing report and preserve every required report scope disclaimer, `FR-01`–`FR-03` report population, `Asia/Manila` date basis, exact monetary calculation, and `UndatedReconciliationCallout` rule (`ADR 0004`).
  - Consolidate repeated boilerplate disclaimers cleanly into the report header, double-check filter bar alignment and committed status usage on `Previous`/`Next month` links (`FR-03`), fix `FR-01`'s broken alert link and add `Dues assessment` / `Historical balance` row badges, align `FR-02` multi-allocation sub-rows horizontally, standardize `UndatedReconciliationCallout` currency formatting, and show validation feedback if an empty month is submitted.
  - Preserve **complete, unpaginated print output** (`print:overflow-visible` inside `table.tsx`, `print:hidden` web-only links, high-contrast black print typography/borders) and verify **actual multi-page PDF print output** (in addition to emulated print screenshots) covering monetary columns, totals, report metadata, and page overflow.
  - Keep `Q28` accounting breakdown independent until client clarification; do not introduce bank reconciliation, accounting spreadsheet replacement, or PMA National remittance reporting via UI refinement.

#### `D-18` — Ledger-First Member Portal & Per-Submission Declined Guidance (`AUD-003`, `AUD-007`, `AUD-030`, `AUD-040`)
- **Classification:** `Presentation`, `Interaction`
- **Decision:**
  - Adopt **ledger-first** composition on `/obligations` (`Active Dues & Balances` presented before `Submit Payment Proof`).
  - Surface declined-submission notices and linked replacement actions prominently at the top of `/obligations` (and equivalently on `Staff Payment Entry`), **correctly supporting multiple concurrent declined submissions** by clearly associating each decline reason, verifier notes, covered obligations, covered fiscal periods, and replacement action with its specific submission.
  - Preserve all existing submission eligibility and decline-before-replacement rules unchanged until client UAT decisions (`ADR 0004`) are resolved.
  - Append fiscal years/covered periods to `Covers:`, clarify `"Period total (assessed)"`, clarify private proof storage consistently in both forms, replace hardcoded `"2900.00"` placeholders, and improve `/profile` hierarchy (showing read-only `Sign-in account` email context while preserving `ADR 0003` identity separation and existing field editability).

#### `D-19` — Migration Governance Deferral (`AUD-036`), Member Detail/Roster & Login Ergonomics (`AUD-014`, `AUD-025`, `AUD-036`, `AUD-041`)
- **Classification:** `Presentation`, `Interaction`, `Deferred (AUD-036)`
- **Decision:**
  - **Defer `AUD-036`:** Explicitly defer bulk/grouped `Q25` migration discrepancy dispositions pending governance approval; preserve single-record attributable disposition and strict Stage 1–3 readiness separation.
  - **Member Detail & Roster:** Move `Dues Assessments & Historical Balances` above non-production `Synthetic Sign-in Account Linking` on `Member Detail`; surface `Standing` and `Designations` columns in `Member Roster` after verifying authorized `roster.view` visibility; preserve permission checks for all contextual links/actions (including `Assessments & Balances` navigation) and preserve roster filter context when returning from detail.
  - **Login Ergonomics (`AUD-041`):** Remove unconditional mobile `autoFocus`, add an accessible password visibility toggle and `noValidate`, and present Fortify authentication errors neutrally at form level without changing Fortify's backend validation contract (`errors.email`) or introducing deferred `Q26` activation/recovery flows.
  - Track migration, membership, and login refinements as independently verifiable work items.

---

### Area 12: Exact Page Inventory & Validation Sequencing

#### `D-20` — Workstream Separation & Representative Validation Gate (`DIG-01`, `D-04`, `D-06`–`D-09`, `D-14A`, `D-14B`)
- **Engineering Workstream Separation (Tracked Independently of Visual Styling):**
  1. **Data Integrity & Authoritative Safeguards Workstream:** `D-14A` (historical `assigned_at` blank default & server-side provenance enforcement) and `D-14B` (authoritative multi-member Batch/Cohort preview, eligibility distinction, concurrency mismatch guard & confirmation).
  2. **Backend Query & Header Fixes (Supporting Operational UX):** Server-side pagination + deterministic ordering (`D-11`), `PaymentProofStorage` submission-scoped download filename + queue next-item metadata (`D-16`), and dual-role staff-first landing precedence (`D-03`, `ADR 0005`).
  3. **UI Design-System Foundation & Rollout Workstream:** Shells, tokens, typography, status roles, shared primitives, and per-page UX improvements (`D-01`, `D-02`, `D-04`–`D-13`, `D-15`–`D-19`).

- **Exact Application Surface Inventory Reconciliation (`20 Inertia Pages + 2 Non-Inertia Surfaces`):**

| Phase / Checkpoint | Included Surfaces | Count | Gate / Deliverable |
| --- | --- | --- | --- |
| **Checkpoint 1 — Initial Visual Direction** | Staff Workspace Shell + Provisional Tokens + `staff/members/index.tsx` (`Member Roster`) | **1 Inertia page** | **Explicit human visual approval required** (evaluates typography, spacing, provisional tokens, `DIG-01` brand/reference fit, WCAG AA contrast, table clipping fix) before expanding design direction. |
| **Checkpoint 2 — Complex Staff & Member Archetypes** | `staff/finance/verifications/show.tsx` (`Verification Detail`) + Member Portal Shell & `member/obligations.tsx` (`Member Obligations`) | **2 Inertia pages** | Validates split-pane proof workbench + member portal density + multiple declined submission clarity. |
| **Checkpoint 3 — Remaining Representative Groups** | `staff/finance/verifications/index.tsx` (`Verification Queue`), `staff/finance/assessments/index.tsx` (`Assessments & Balances`), `staff/finance/reports/outstanding.tsx` (Financial Reports representative + multi-page PDF verification), `staff/migration/reconciliation/show.tsx` (`Migration Reconciliation Detail`), plus **Non-Inertia HTTP `403` error surface** | **4 Inertia pages + 1 error surface** | Validates pagination, overlays, searchable member selectors, `FR-03` multi-page PDF print, Stage 1–3 migration triage, and branded `403` recovery. |
| **Rollout — Remaining Implemented Pages** | `auth/login.tsx`, `member/profile.tsx`, `staff/members/show.tsx`, `staff/members/create.tsx`, `staff/members/edit.tsx`, `staff/classifications/index.tsx`, `staff/finance/fee-schedules/index.tsx`, `staff/finance/fiscal-years/index.tsx`, `staff/finance/balance-definitions/index.tsx`, `staff/finance/payment-submissions/index.tsx`, `staff/finance/reports/verified-collections.tsx`, `staff/finance/reports/recorded-activity.tsx`, `staff/migration/reconciliation/index.tsx` | **13 Inertia pages** | Executes only after Checkpoints 1–3 are validated cleanly. |
| **Tracked Non-Inertia Endpoint** | Binary private proof stream `GET /payment-proofs/{attempt}` (`PaymentProofStorage.php`) | **1 binary stream** | Verified alongside Verification Detail (`D-16` filename scoping & security headers). |
| **Final Verification Gate** | Automated visual capture (`scripts/capture-ui-audit.mjs`), multi-page PDF verification (`D-17`), PHPUnit, Larastan, Pint, `vp check`, `tsc --noEmit`, Playwright E2E | **All 20 Inertia pages + 2 non-Inertia surfaces** | Required across applicable personas, viewports, and print/PDF outputs before accepting any UI/UX slice. |

---

## Specification Readiness Matrix (For Future `/to-spec` Decomposition)

| Category | Decision / Item IDs | Notes for Future `/to-spec` |
| --- | --- | --- |
| **Independent Data Integrity & Safeguards** | `D-14A`, `D-14B` | Specify & test independently from UI visual polish. Enforce `assigned_at` and authoritative multi-member preview/drift handling server-side. |
| **Authorized Behavior Changes** | `D-03` (`ADR 0005`), `D-15` (bare `Payment Entry` default) | Explicit spec criteria required for dual-role `/` redirect precedence and unselected bare `/staff/finance/payment-submissions`. |
| **Backend Correctness / Query Extensions** | `D-11` (pagination & counts), `D-16` (download filename & queue next link), `D-19` (`Roster` standing/designations) | Additive presenter/controller updates preserving strict permissions and full aggregate totals. |
| **Interaction & Navigation Improvements** | `D-01`, `D-02`, `D-05`, `D-09`, `D-12`, `D-13`, `D-16`, `D-17`, `D-18`, `D-19`, `D-20` | Shelled architecture, domain grouping, `403` recovery, overlays, dirty guards, focus-first-error, workbench, ledger-first portal, phased checkpoints. |
| **Presentation & Accessibility Work** | `D-04`, `D-06`, `D-07`, `D-08`, `D-09`, `D-10`, `D-11` (print/table styling) | Light-mode tokens (`DIG-01`-swappable), WCAG AA, typography/density, `Asia/Manila` vs. date-only formatting, 5-role status mapping, `GLOSSARY.md` copy, `FR-01`–`FR-03` multi-page PDF fidelity. |
| **Rejected / Explicitly Deferred** | `AUD-017` (read-only labels), `AUD-041` (read-only inactive catalogues), `AUD-019` (`Ctrl/Cmd+Enter`), `AUD-036` (bulk `Q25` dispositions), `D-11` (client virtualization) | Do **not** implement in UI/UX modernization slices. |
