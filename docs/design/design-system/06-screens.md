# 06 · Screen patterns and journeys

Evidence: [`15-Roster.png`](evidence/png/15-Roster.png) to [`22-Reports.png`](evidence/png/22-Reports.png), and [`06-MemberShell.png`](evidence/png/06-MemberShell.png) for member COGS status.

Every page is built from one of six patterns. The table at the end assigns each page in `resources/js/pages` to its pattern. Business logic, props, routes, forms and permission checks inside the pages do not change; only the composition and the components do.

## 1. Patterns

### P1 · Index (register, queue, roster)

```
PageHeader(title, description, [secondary…, Primary])
AuthorityStrip?            (only if the page has one today)
MetricStrip?               (replaces stat-card rows)
Card (no padding)
  SectionTabs?             (status tabs with counts, e.g. verification queue)
  FilterToolbar            (search, selects, Apply, Clear, count line)
  Table                    (sticky head, row link in primary cell, actions last)
  PaginationBar
```

- Block gap `gap-5`.
- The only primary action is the create or entry action (Enroll member, Record PMA filing, Set up election, Stage control batch, Issue COGS, Add fee schedule…). Toggle views use the segmented control.
- Empty and no-results states render inside the card in place of the table.

Reference: roster [`15-Roster.png`](evidence/png/15-Roster.png); queue [`05-StaffShell.png`](evidence/png/05-StaffShell.png).

### P2 · Workbench (review with evidence)

```
PageHeader(title + status badges, [Next ›])
Notice? (info/warning context, e.g. multi-year arrears)
Split: Evidence (flex 7 1 520px)  |  Decision (flex 5 1 380px)
       ProofViewer                 |  Summary card (DetailField grid, 2 cols)
       Contributing transfers      |  Decision panel (strip, fieldset, sticky CardFooter)
                                   |  History table (compact)
```

- Under 1024 px the columns stack: summary → evidence → decision. The decision bar is then `fixed inset-x-0 bottom-0` with `pb-[max(12px,env(safe-area-inset-bottom))]`, and the page adds `pb-36`.
- Both decisions open AlertDialogs.
- The arrears notice keeps its current trigger scope (Q13); only its weight changes.

Reference: [`16-Verification.png`](evidence/png/16-Verification.png), [`26-MobileVerify.png`](evidence/png/26-MobileVerify.png).

### P3 · Record detail

```
PageHeader(title = record identifier or name, badges, [secondary…, Primary])
AuthorityStrip?
LifecycleTracker?          (staged records: certificates, voter roll, elections)
Split (7/5) or single column:
  Card per object with section headings inside
  Primary decision card (right column)
  <details> “Corrections and withdrawals” / rare actions (closed by default)
```

Rare or destructive actions never share the primary decision card.

Reference: [`18-Certificate.png`](evidence/png/18-Certificate.png).

### P4 · Form (create / edit)

```
PageHeader(title, description)
Card(s) in a 48 rem column: numbered sections
  <h2> “1  Identity and identifiers”  (number in a 24 px bg-primary text-white circle)
  fields (grid sm:grid-cols-2 for related pairs)
Sticky action bar (once dirty): CardFooter-style bar fixed to the viewport bottom on long forms:
  [Cancel (ghost)] [Save / Record / Submit (primary, loading)]
```

- Optional fields are marked “(optional)”.
- The unsaved-changes guard stays (P-06 changes only its dialog).
- Validation follows [04 §2](04-states.md).

Reference: payment proof form in [`17-MemberPayment.png`](evidence/png/17-MemberPayment.png), [`25-MobilePayment.png`](evidence/png/25-MobilePayment.png).

### P5 · Document / report

```
PageHeader(title, [month field, ‹ prev, next ›, Print (primary)])
SectionTabs (report codes)
<article data-acms-report-print> Card p-6/p-7:
  Masthead: seal 52px · eyebrow “Angeles City Medical Society · Operational financial report” ·
            serif title · ID block (report code, filter, generated time + TZ) · border-b border-border
  MetricStrip (4 cells)
  Notices (e.g. undated records reconciliation)
  Section h3 + Table (tfoot totals)
  Scope footnote (help text, border-t)
```

The on-screen masthead is the print masthead ([07 §2](07-responsive-print.md)).

Reference: [`22-Reports.png`](evidence/png/22-Reports.png), [`27-PrintReport.png`](evidence/png/27-PrintReport.png).

### P6 · Member page

```
Member shell
PageHeader(member variant; optional control at right, e.g. fiscal period select)
Standing summary MetricStrip (member · standing · period status) or the obligations metrics
Action-required notice (if any) with its own action
Main content card(s), 16 px body
Authority notice about what staff must do next (when relevant)
```

References: [`06-MemberShell.png`](evidence/png/06-MemberShell.png), [`17-MemberPayment.png`](evidence/png/17-MemberPayment.png), [`19-Ballot.png`](evidence/png/19-Ballot.png).

## 2. Journeys

### 2.1 Member payment submission

1. **My Obligations** (P6): metrics Unpaid total · Unpaid / declined · Awaiting review · Paid.
2. **Declined submission notice** (`Alert variant="danger"`): it holds the decline reason label, the verifier feedback in a white inset box, and “Upload replacement proof…”, which opens the **existing linked replacement form for that submission**.
3. **Obligations list** (ledger cards / list rows) beside the **Submit payment proof** form (`flex-[6_1_420px]` / `flex-[5_1_380px]`). The form steps are:
   - 1 Obligations covered by this transfer (checkbox choice cards; the selected total plus a ghost “Use selected total”).
   - 2 Transfer details (“Submitted amount (PHP)”, “Bank transfer date (optional)”).
   - 3 Bank transfer or deposit slip file (FileUploadField).
   - Primary “Submit for review” (`lg`, full width in the card) and the help line “ACMS staff verify every proof before your obligations are marked paid.”
4. **Success:** a success flash; the obligation shows Awaiting Review.

Selectable obligations stay exactly as today (unpaid or declined). ADR 0004 holds are unchanged.

### 2.2 Staff payment verification

Queue (P1 with status tabs Awaiting review · Confirmed · Declined · All submissions, plus counts) → submission (P2) → check each allocation → Confirm payment… or Decline… (AlertDialog; decline reasons are the enum list) → success flash with “Next in queue” where the existing next-submission link exists.

### 2.3 Certificate processing

- **COGS Eligibility** (P1 with the eligibility column) → **eligibility detail** (P3: member summary + staff eligibility checklist).
- **Issue COGS** (P4) → **certificate detail** (P3): lifecycle tracker; issuance and control-number details; preserved PDF with the specimen thumbnail; **Independent release authorization** card. That card is the primary decision. Its border is `border-status-authority-border`, and it holds an affirmative checkbox, a reason textarea, an optional reference and a primary “Authorize Member Portal release…”, disabled until complete. **Corrections and withdrawals** sit in a closed `<details>`.
- The member sees **COGS Status** (P6) with the member checklist and the release notice.

### 2.4 Election setup and voting

- **Staff:** Elections index (P1) → Set up election (P4) → election workspace. Each sub-page (setup/show, voter roll, participation, counts, certification, handoff, filing) shares the workspace local nav (P-05), a header with status badges and an authority strip. Certification shows the readiness rail, the canvass metric strip, the tally table and the certification form (blocked with its reason while a hold or tie is open).
- **Member:** Elections index → Ballot. Steps: Select (position fieldsets, live counters, sticky review bar) → Review & confirm (restates every position, sealed-choice warning) → Recorded (success). Choices are never shown again.

### 2.5 Historical reconciliation

Migration Reconciliation `SectionTabs` (Reconciliation batches · Competing member identities · Legacy media provenance · Rehearsal & recovery) → batch detail: header with readiness badges, metric strip, stage `SectionTabs` with counts, filter toolbar, discrepancy table, and per-row “Record disposition…”. That opens the existing disposition form, one record at a time (Q25).

### 2.6 Operational reporting

Financial Reports (P5) with tabs FR-02 Verified collections · FR-01 Recorded fee activity · FR-03 Outstanding & awaiting review. The month field and previous/next keep today’s query parameters. Print uses the browser print path with the print rules.

### 2.7 Authentication and account assistance

Sign in → (Forgot or never set?) → Account recovery → email link → Reset / Activate (synthetic verification badge) → success → Sign in. An expired link shows the warning card with “Return to sign in”. Office contact copy stays a placeholder until Q26.

## 3. Page → pattern map

| Page (`resources/js/pages/…`) | Pattern | Notes |
|---|---|---|
| `auth/login.tsx`, `auth/account-recovery.tsx`, `auth/recover-account.tsx`, `auth/activate-account.tsx` | Auth | [02 §3](02-shells.md) |
| `errors/forbidden.tsx` | State | Access denied ([04](04-states.md)) |
| `member/profile.tsx` | P6 + P4 | Read-only identity block (staff maintained) above the editable contact section; sticky Save |
| `member/obligations.tsx` | P6 | Journey 2.1 |
| `member/cogs-status.tsx` | P6 | Member eligibility checklist |
| `member/elections/index.tsx` | P6 | List of elections as cards with status badges; authority notice when live voting is disabled |
| `member/elections/ballot.tsx` | P6 | Journey 2.4 |
| `staff/members/index.tsx` | P1 | Segmented Summary / Comparison columns; Enroll member primary |
| `staff/members/create.tsx`, `staff/members/edit.tsx` | P4 | Sections: Identity and identifiers · Classification, designations and standing · Contact and practice details |
| `staff/members/show.tsx` | P3 | Metric strip (active obligations, unsettled amount, review flags); one record card; account access cards below |
| `staff/classifications/index.tsx` | P1 | — |
| `staff/finance/assessments/index.tsx` | P1 | Metric strip; obligations register with ledger rows; actions per row |
| `staff/finance/balance-definitions/index.tsx`, `fee-schedules/index.tsx`, `fiscal-years/index.tsx` | P1 | `SectionTabs` = Finance Setup nav |
| `staff/finance/payment-submissions/index.tsx` | P4 | Member combobox first; empty state until a member is chosen |
| `staff/finance/verifications/index.tsx` | P1 | Status tabs with counts |
| `staff/finance/verifications/show.tsx` | P2 | Journey 2.2 |
| `staff/finance/reports/*.tsx` | P5 | Journey 2.6 |
| `staff/cogs/certificates/index.tsx` | P1 | Metric strip (preserved, awaiting release, released, superseded/withdrawn) |
| `staff/cogs/certificates/create.tsx` | P4 | Authority strip (specimen) |
| `staff/cogs/certificates/show.tsx` | P3 | Journey 2.3 |
| `staff/cogs/eligibility/index.tsx` | P1 | Findings matrix: one compact badge per check column |
| `staff/cogs/eligibility/show.tsx` | P3 | Staff checklist |
| `staff/cogs/historical/index.tsx`, `show.tsx` | P1 / P3 | Evidence classification badge; missing-document state |
| `staff/pma/remittance-filings/index.tsx`, `show.tsx`, `create.tsx`, `cogs-requests/show.tsx` | P1 / P3 / P4 / P3 | FileUploadField adopted in create |
| `staff/pma/returned-controls/index.tsx`, `create.tsx`, `show.tsx` | P1 / P4 / P3 | Hold reason description as help text |
| `staff/pma/returned-control-batches/index.tsx`, `create.tsx`, `show.tsx` | P1 / P4 / P3 | Batch preview breakdown tables (compact) |
| `staff/elections/index.tsx`, `create.tsx` | P1 / P4 | — |
| `staff/elections/show.tsx`, `voter-roll.tsx`, `participation.tsx`, `counts.tsx`, `certification.tsx` | P3 (election workspace) | Local nav (P-05) |
| `staff/elections/certification-handoff.tsx`, `counts-filing.tsx` | P5 | Filing masthead; ElectionReportShell |
| `staff/elections/archives/index.tsx`, `show.tsx` | P1 / P3 | Custody authority strip; restricted-action buttons stay visible but disabled with the custody reason (as today) |
| `staff/migration/reconciliation/index.tsx`, `show.tsx` | P1 / P3 | Journey 2.5 |
| `staff/migration/identities/index.tsx`, `show.tsx` | P1 / P2 | Candidate evidence left, decision form right |
| `staff/migration/media/index.tsx`, `show.tsx` | P1 / P3 | ProofViewer for recovered originals; restricted dispositions as authority badges |
| `staff/migration/rehearsals/index.tsx`, `show.tsx` | P1 / P3 | Reverse-transfer status shown in an AuthorityStrip; the “No cutover authorized” callout becomes `Alert variant="authority"` with the same wording |
