import type { PaginationMeta } from '@/types/member';

export type PmaFilingEvidenceModeValue =
    | 'private_artifact'
    | 'external_reference';

export interface PmaEvidenceModeOption {
    value: PmaFilingEvidenceModeValue;
    label: string;
}

export interface PmaRemittanceFilingSummary {
    id: string;
    reportReference: string;
    evidenceMode: PmaFilingEvidenceModeValue;
    evidenceModeLabel: string;
    remittanceDate: string | null;
    remittanceDateUnknown: boolean;
    filingDate: string | null;
    filingDateUnknown: boolean;
    recordedAt: string;
    recordedByEmail: string | null;
    artifactOriginalFilename: string | null;
    externalCustodyLocation: string | null;
    externalReferenceAttribution: string | null;
    cogsRequestLinksCount?: number;
}

export interface CogsControlNumberRequestLinkDetail {
    id: string;
    filingId: string;
    requestId: string;
    requestReference: string;
    relationshipEvidenceSource: string;
    relationshipEvidenceBasis: string;
    externalCustodyReference: string | null;
    relationshipConfirmed: boolean;
    linkedAt: string;
    linkedByEmail: string | null;
    detailUrl: string;
}

export interface PmaRemittanceFilingDetail {
    id: string;
    reportReference: string;
    evidenceMode: PmaFilingEvidenceModeValue;
    evidenceModeLabel: string;
    remittanceDate: string | null;
    remittanceDateUnknown: boolean;
    filingDate: string | null;
    filingDateUnknown: boolean;
    recordedAt: string;
    recordedByEmail: string | null;
    provenanceNotes: string | null;
    artifact: {
        originalFilename: string | null;
        mimeType: string | null;
        sizeBytes: number | null;
        sha256: string | null;
        downloadUrl: string;
    } | null;
    externalReference: {
        custodyLocation: string | null;
        evidenceReference: string | null;
        attribution: string | null;
    } | null;
}

export interface PmaRemittanceFilingIndexProps {
    filings: PmaRemittanceFilingSummary[];
    pagination: PaginationMeta;
    filters: {
        search: string;
        evidenceMode: string;
    };
    evidenceModeOptions: PmaEvidenceModeOption[];
}
