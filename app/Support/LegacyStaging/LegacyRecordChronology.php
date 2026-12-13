<?php

namespace App\Support\LegacyStaging;

final readonly class LegacyRecordChronology
{
    /**
     * @param  array<string, string>  $staffDateEvidence
     */
    public function __construct(
        public bool $hasSubmissionActivity,
        public bool $isSettledStatus,
        public string $transferStatus,
        public ?string $transferRawValue,
        public ?string $transferField,
        public string $submissionStatus,
        public ?string $submissionRawValue,
        public ?string $submissionField,
        public bool $submissionDateUnknown,
        public bool $hasPaymentOnlySubmissionGap,
        public bool $hasStaffDateOnlySubmissionGap,
        public string $approvalStatus,
        public ?string $approvalRawValue,
        public ?string $approvalField,
        public bool $approvalDateUnknown,
        public string $assignmentStatus,
        public ?string $assignmentRawValue,
        public ?string $assignmentField,
        public bool $assignmentDateUnknown,
        public string $coverageStatus,
        public ?string $coverageRawValue,
        public ?string $coverageField,
        public array $staffDateEvidence,
    ) {}

    public function isMissingTransferDate(): bool
    {
        return $this->hasSubmissionActivity && $this->transferStatus !== 'present';
    }

    public function isMissingSubmissionTimestamp(): bool
    {
        return $this->hasSubmissionActivity && $this->submissionStatus !== 'present';
    }

    public function isMissingApprovalTimestamp(): bool
    {
        return $this->isSettledStatus && $this->approvalStatus !== 'present';
    }

    public function isMissingAssignmentTimestamp(): bool
    {
        return $this->assignmentStatus !== 'present' && $this->assignmentStatus !== 'not_applicable';
    }

    public function isMissingCoverageEvidence(): bool
    {
        return $this->coverageStatus === 'missing';
    }

    public function hasAnyMissingChronology(): bool
    {
        return $this->isMissingTransferDate()
            || $this->isMissingSubmissionTimestamp()
            || $this->isMissingApprovalTimestamp()
            || $this->isMissingAssignmentTimestamp()
            || $this->isMissingCoverageEvidence();
    }

    /**
     * @return array<string, mixed>
     */
    public function toDiscrepancyDetails(?string $recordedStatus): array
    {
        return [
            'recorded_status' => $recordedStatus,
            'raw_submitted_at' => $this->submissionRawValue,
            'raw_paid_at' => $this->transferRawValue,
            'raw_approved_at' => $this->approvalRawValue,
            'raw_assigned_at' => $this->assignmentRawValue,
            'transfer_date_evidence' => [
                'status' => $this->transferStatus,
                'field' => $this->transferField,
                'raw_value' => $this->transferRawValue,
            ],
            'submission_timestamp_evidence' => [
                'status' => $this->submissionStatus,
                'field' => $this->submissionField,
                'raw_value' => $this->submissionRawValue,
                'marked_unknown' => $this->submissionDateUnknown,
                'payment_only_date_present' => $this->hasPaymentOnlySubmissionGap,
                'staff_date_only_present' => $this->hasStaffDateOnlySubmissionGap,
            ],
            'approval_timestamp_evidence' => [
                'status' => $this->approvalStatus,
                'field' => $this->approvalField,
                'raw_value' => $this->approvalRawValue,
                'marked_unknown' => $this->approvalDateUnknown,
            ],
            'assignment_timestamp_evidence' => [
                'status' => $this->assignmentStatus,
                'field' => $this->assignmentField,
                'raw_value' => $this->assignmentRawValue,
                'marked_unknown' => $this->assignmentDateUnknown,
            ],
            'coverage_evidence' => [
                'status' => $this->coverageStatus,
                'field' => $this->coverageField,
                'raw_value' => $this->coverageRawValue,
            ],
            'staff_date_evidence' => $this->staffDateEvidence,
            'inferred_from_payment_date' => false,
            'inferred_from_staff_date' => false,
            'chronology_inferred' => false,
            'fabricated_month' => null,
        ];
    }
}
