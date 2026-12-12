<?php

namespace App\Http\Presenters;

use App\Enums\PmaFilingEvidenceMode;
use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;

class PmaRemittanceFilingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summaryRow(PmaRemittanceFiling $filing): array
    {
        return [
            'id' => (string) $filing->id,
            'reportReference' => $filing->report_reference,
            'evidenceMode' => $filing->evidence_mode->value,
            'evidenceModeLabel' => $filing->evidence_mode->label(),
            'remittanceDate' => $filing->remittance_date?->toDateString(),
            'remittanceDateUnknown' => $filing->remittance_date_unknown,
            'filingDate' => $filing->filing_date?->toDateString(),
            'filingDateUnknown' => $filing->filing_date_unknown,
            'recordedAt' => $filing->recorded_at->utc()->toIso8601String(),
            'recordedByEmail' => $filing->recordedBy?->email,
            'artifactOriginalFilename' => $filing->artifact_original_filename,
            'externalCustodyLocation' => $filing->external_custody_location,
            'externalReferenceAttribution' => $filing->external_reference_attribution,
            'cogsRequestLinksCount' => (int) ($filing->getAttribute('cogs_request_links_count') ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(PmaRemittanceFiling $filing): array
    {
        $isPrivateArtifact = $filing->evidence_mode === PmaFilingEvidenceMode::PrivateArtifact;

        return [
            'id' => (string) $filing->id,
            'reportReference' => $filing->report_reference,
            'evidenceMode' => $filing->evidence_mode->value,
            'evidenceModeLabel' => $filing->evidence_mode->label(),
            'remittanceDate' => $filing->remittance_date?->toDateString(),
            'remittanceDateUnknown' => $filing->remittance_date_unknown,
            'filingDate' => $filing->filing_date?->toDateString(),
            'filingDateUnknown' => $filing->filing_date_unknown,
            'recordedAt' => $filing->recorded_at->utc()->toIso8601String(),
            'recordedByEmail' => $filing->recordedBy?->email,
            'provenanceNotes' => $filing->provenance_notes,
            'artifact' => $isPrivateArtifact ? [
                'originalFilename' => $filing->artifact_original_filename,
                'mimeType' => $filing->artifact_mime_type,
                'sizeBytes' => $filing->artifact_size_bytes,
                'sha256' => $filing->artifact_sha256,
                'downloadUrl' => route('staff.pma.remittance-filings.artifact', ['filing' => $filing->id], false),
            ] : null,
            'externalReference' => ! $isPrivateArtifact ? [
                'custodyLocation' => $filing->external_custody_location,
                'evidenceReference' => $filing->external_evidence_reference,
                'attribution' => $filing->external_reference_attribution,
            ] : null,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function evidenceModeOptions(): array
    {
        return array_map(
            static fn (PmaFilingEvidenceMode $mode): array => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ],
            PmaFilingEvidenceMode::cases(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function cogsRequestLink(CogsControlNumberRequestLink $requestLink): array
    {
        $request = $requestLink->request;

        return [
            'id' => (string) $requestLink->id,
            'filingId' => (string) $requestLink->pma_remittance_filing_id,
            'requestId' => (string) $requestLink->cogs_control_number_request_id,
            'requestReference' => $request->request_reference,
            'relationshipEvidenceSource' => $requestLink->relationship_evidence_source,
            'relationshipEvidenceBasis' => $requestLink->relationship_evidence_basis,
            'externalCustodyReference' => $request->external_custody_reference,
            'relationshipConfirmed' => $requestLink->relationship_confirmed,
            'linkedAt' => $requestLink->linked_at->utc()->toIso8601String(),
            'linkedByEmail' => $requestLink->linkedBy?->email,
            'detailUrl' => route('staff.pma.remittance-filings.cogs-requests.show', [
                'filing' => $requestLink->pma_remittance_filing_id,
                'requestLink' => $requestLink->id,
            ], false),
        ];
    }
}
