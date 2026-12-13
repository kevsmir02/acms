# 05 · Business status catalog (authoritative)

Evidence: [`14-Statuses.png`](evidence/png/14-Statuses.png).

- Labels are the enum’s own `label()` at `f127266`. Enums without `label()` use the label the presenter or page already shows (sources noted).
- This catalog assigns only a **role**. It adds no status and renames none.
- If a value is missing from a mapper, render `role="neutral"` with the raw label.

## 1. Roles

| Role | Meaning | Icon (Lucide) | Tokens |
|---|---|---|---|
| `success` | Complete, verified, permitted. Nothing more is needed. | `CircleCheck` | `status-success-*` |
| `information` | In progress, or waiting on a normal next step. | `Info` (pending/queue states may use `Clock`) | `status-info-*` |
| `warning` | Needs someone’s attention or a decision to move on. | `TriangleAlert` | `status-warning-*` |
| `danger` | Failed, declined, rejected or blocking. | `CircleX` | `status-danger-*` |
| `neutral` | Inactive, ended or superseded. Historical, not a problem. | `CircleMinus` | `status-neutral-*` |
| `authority` (new) | Held by a gate, custody rule or outside authority. Cannot be resolved on this screen. | `Lock` | `status-authority-*` |

Two non-status badge styles: **O** = `Badge variant="outline"` (attributes) and **P** = `Badge variant="provenance"` (provenance).

## 2. Mapping

### Membership and accounts

| Enum | Value → role |
|---|---|
| `MemberStanding` | `active` Active → success · `inactive` Inactive → neutral · `resigned` Resigned → neutral · `deceased` Deceased → **neutral** (today danger; changes with P-08) |
| `SocietyDesignation` | Past President, Officer → O |
| `AccountVerificationDecisionStatus` | Approved → success · Denied → danger · Consumed → neutral · Revoked → neutral · Superseded → neutral |
| `AccountChannelFailureReason` | all → O |
| `AccountVerificationPurpose`, `AccountVerificationHandlingMode`, `AccountAssistedVerificationMethod`, `AccountRecoveryRequestReason`, `AccountVerificationPermittedUse`, `AccountContactChannelOwnership` | all → O |
| Synthetic verification (UI) | “Synthetic verification” → authority |

### Financial

| Enum | Value → role |
|---|---|
| `PaymentSubmissionStatus` | `awaiting_review` Awaiting Review → information · `confirmed` Confirmed → success · `declined` Declined → danger |
| `MemberObligationDisplayStatus` (+ UI `voided`, `superseded`) | Unpaid → warning · Awaiting Review → information · Declined → danger · Paid → success · No Payment Due → neutral · Voided → neutral · Superseded → neutral |
| `PaymentReviewDecision` | Pending → information · Approved → success · Declined → danger |
| `ObligationStatus` | Active → neutral · Voided → neutral (the amount is also struck through) |
| Variance (UI) | `exact_match` → neutral · `excess` → information · `shortfall` → danger |
| `ObligationKind`, `FeeScheduleKind`, `FeeScheduleComponentType`, `PaymentDeclineReason`, `PaymentSubmitterRole`, `ObligationEventType`, `MemberAdminEventType` | all → O |
| `ObligationProvenanceSource` | Paper Record, Legacy Current, Legacy Archive → P |
| `PrcLicenceVerificationStatus` | Verified → success · Requires review → warning · Rejected → danger |
| `OutstandingReportStatusFilter` | filter labels only, not badges |
| `PaidAllocationCorrectionDisposition`, `PaidAllocationCorrectionScope` | → O |

### Certificates (COGS)

| Enum | Value → role |
|---|---|
| `CogsEligibilityFindingState` | `satisfied` Satisfied → success · `review` Requires review → warning · `unsatisfied` Not satisfied → danger |
| `CogsEligibilityOverallStatus` | Staff labels: Eligible (All checks satisfied) → success · Requires staff review → warning · Not eligible → danger. Member labels (same roles): Eligibility requirements met · Pending staff review · Action required |
| Certificate lifecycle (UI, from `CogsCertificateReleaseStatus` + `CogsCertificateDispositionType`) | Issued, not released: “Awaiting release authorization” → authority · `released` Released → success · `replaced` Superseded (Replaced) → neutral · `withdrawn` Withdrawn → neutral · “Current active version” → success |
| `CogsCertificateDispositionReasonCategory` | → O |
| `CogsSpecimenMode` | `synthetic_specimen` Synthetic Specimen (ART-03 / GATE-03 pending) → authority, **plus the specimen mark on the document** |
| `CogsEligibilityCheckCode` | row labels, not badges (fixed order) |
| `HistoricalCogsEvidenceClassification` | Issued Original → success · Missing Document → neutral · Conflicting Control — Held → warning · Communication-Only Evidence → information |
| `HistoricalCogsConflictReason` | → O |
| `HistoricalCogsImportRunStatus` | Running → information · Interrupted → warning · Completed → success · Failed → danger |

### PMA remittance and returned controls

| Enum | Value → role |
|---|---|
| `PmaFilingKind` | Original filing, External adjustment → O |
| `PmaFilingEvidenceMode` | Private file in ACMS custody, External custody reference → P |
| `PmaRemittanceCoverageStatus` | Reconciled → success · Held for PMA/Finance → authority |
| `PmaRemittanceCoverageRole`, `PmaRemittanceCoverageHoldReason`, `PmaNoRemittanceReason` | → O |
| `PmaReturnedControlLinkageMode` | Evidenced PMA filing or COGS request → success · Evidenced no-remittance exception → information · Unlinked (remittance evidence pending) → warning |
| `ReturnedControlStagingStatus` | Staged for review → information · Held for resolution → warning · Retired (erroneous/superseded) → neutral |
| `ReturnedControlBatchStatus` | Staged for inspection → information |
| `ReturnedControlBatchRowEligibility` | Ready for review → information · Held for resolution → warning · Unsupported row → danger |
| `ReturnedControlBatchApplyRunStatus` | Running → information · Interrupted → warning · Completed → success · Failed → danger |
| `ReturnedControlBatchApplyOutcome`, `ReturnedControlBatchRowConflictReason`, `ReturnedControlBatchSourceFormat`, `ReturnedControlHoldReason` | → O (hold reasons show their long description as help text, not inside the badge) |
| “Relationship confirmed” (UI) | → success |

### Elections

| Enum | Value → role |
|---|---|
| `ElectionPreparationStatus` | Draft → neutral · Prepared → success |
| `ElectionVotingStatus` | Live voting disabled → authority |
| Result (UI) | “Uncertified — awaiting authorized certification” → authority · “Current official result” → success |
| Voting window (UI) | “Voting window open” → information · “Voting window closed” → neutral |
| “Synthetic rehearsal only” (UI) | → O |
| `ElectionVoterRollVersionStatus` | Draft → neutral · Frozen → information |
| `ElectionVoterRollEntryStatus` | Admitted → success · Held / Unresolved → warning · Removed → neutral |
| `ElectionVoterRollAdmissionBasis` | Approved Roll List, Newly Admitted, Approved Exempt Voter → O · Disputed Eligibility, Duplicate Identity Hold, Unmatched Identity, Contact Channel Hold → warning · Removed from Roll → neutral |
| `ElectionVoterContactChannelStatus` | Not assessed → neutral · Verified direct member channel → success · Unverified contact → warning · Secretary-managed contact (no delegation) → information |
| `ElectionCandidateStatus` | Active → success · Replaced → neutral · Withdrawn → neutral |
| `ElectionCertificationHoldStatus` | Open (Blocks Certification) → danger · Resolved by Adjudication → success |
| `ElectionCertificationHoldType`, `ElectionSetupEventType`, `ElectionVoterRollEventType` | → O |
| Interim counts (UI) | “Interim counts authorized” → information · “Interim aggregate counts suppressed” → authority |
| `LegacyElectionCustodyStatus` | Restricted Custody (Aggregate Only) → authority · Sealed Evidence Only (Custody Hold) → authority |
| `LegacyElectionRosterDisposition` | Historical Roster Preserved → success · Absent Year Roster (Not Substituted) → neutral |
| `LegacyElectionArchiveRunAction` | Preserved Under Custody → success · Reused Unchanged Archive → information · Rejected by Guard → danger |
| `LegacyElectionCountScope` | → O |

### Migration and reconciliation

| Enum | Value → role |
|---|---|
| `LegacyConversionState` (labels from `reconciliation/show.tsx`) | Unconverted → neutral · Blocked by discrepancy → warning · Converted → success |
| `LegacyConversionUnitStatus` | Pending → neutral · Converted → success · Reused → information · Held → warning · Excluded → neutral · Failed → danger |
| `LegacyConversionRunStatus` | Running → information · Interrupted → warning · Completed → success · Failed → danger |
| `LegacyDiscrepancyDispositionStatus` (labels from `LegacyReconciliationPresenter`) | Open → warning · Accepted source gap → neutral · Requires external adjudication → authority · Resolved → success |
| `LegacyDiscrepancyClassification` | Unclassified → neutral · Source gap → information · Conversion defect → danger |
| `LegacyDiscrepancyCode` | Not a badge: human label (500) + stored code in mono beneath |
| `LegacyImportBatchStatus` | Staging → information · Staged → success · Failed → danger |
| `ProductionMigrationReadiness` (label from `LegacyReconciliationReportBuilder`) | Not Ready → danger · Ready → success |
| `MemberIdentityClassification`, `MemberIdentityDecisionOutcome` | → O |
| `MemberIdentityResolutionStatus` | Held for review → warning · Confirmed placeholder → neutral · Confirmed dual role → success · Kept separate → neutral · Mapping authorized (pending apply) → information · Mapping applied → success · Merge held (GATE-05) → authority · Changed decision pending review → warning |
| `MemberIdentityDecisionReviewStatus` | Approved → success · Pending review → warning · Rejected → danger |
| `LegacyMediaDisposition` | Recovered Original → success · Archived Unbound (Restricted) → authority · Absent Original → neutral · Wrong Owner (Restricted) → authority · Conflicting Owner (Restricted) → authority · Corrupt Payload (Rejected) → danger |
| `LegacyMediaCategory`, `LegacyMediaRunAction`, `LegacySourceCollection` | → O (source collection is shown in mono) |
| `MigrationRehearsalStatus` | Running → information · Interrupted (Resumable) → warning · Completed & Reconciled → success · Rolled Back Pre-Write → neutral · Failed → danger |
| `MigrationRehearsalMode`, `MigrationRepairPolicyMode` | → O |
| `RecoveryRehearsalStatus` | Bundle Captured → information · Restoring → information · Restored & Verified → success · Failed → danger |
| `MigrationReverseTransferStatus` | Blocked (Requires Rehearsed Reconciliation & Release Authority) → authority · Held (Reconciled; Requires Explicit Release Authority) → authority |
| “Synthetic rehearsal dataset” / “Production readiness: Not Ready” (UI) | → O / danger |

## 3. Implementation shape — `components/status-badge.tsx`

Keep the existing pattern: one config record per family, resolved by `resolveStatusConfig`, with a neutral fallback. Add the `authority` role and the icons:

```ts
export type StatusRole = 'success' | 'information' | 'warning' | 'danger' | 'neutral' | 'authority';

const ROLE_ICON: Record<StatusRole, LucideIcon> = {
  success: CircleCheck, information: Info, warning: TriangleAlert,
  danger: CircleX, neutral: CircleMinus, authority: Lock,
};
```

Add one exported badge per family above, following the existing `MemberStandingBadge` and `PaymentSubmissionStatusBadge` style. For example: `CogsEligibilityFindingBadge`, `CertificateLifecycleBadge`, `ReturnedControlStagingBadge`, `ElectionVoterRollEntryBadge`, `DiscrepancyDispositionBadge`, `IdentityResolutionBadge`, `MediaDispositionBadge` and `RehearsalStatusBadge`. Each config is keyed by the enum’s backing value and carries `{ role, label }`. Labels come from the server props wherever the page already receives them (`label ?? config.label`).

Pages that print status as plain colored text or in callout cards today switch to these badges. In `migration/*`, `elections/*` and `pma/*` the local label helpers stay, but the visuals come from the badge.

## 4. Placement rules

- **Row status:** one `StatusBadge` per row in the status column. Attribute badges go in their own column or under the name.
- **Page status:** in the page header badge row. Role badges come first, then attribute badges.
- **Blocking condition:** a notice (`warning`/`danger`/`authority`) next to the blocked action, plus the badge.
- **Print:** black outline + label (handled by the print rule in [`tokens.css`](tokens.css)).
