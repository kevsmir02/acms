import '@inertiajs/core';

export interface AuthAccount {
    id: string;
    email: string;
    hasMemberProfile: boolean;
    canBrowseRoster: boolean;
    canManageClassifications: boolean;
    canManageMembers: boolean;
    canProvisionAccounts: boolean;
    canAssistAccountAccess: boolean;
    canManageFinanceSchedules: boolean;
    canManageFinanceAssessments: boolean;
    canVerifyPayments: boolean;
    canCorrectPaidAllocations: boolean;
    canSubmitPaymentsOnBehalf: boolean;
    canViewFinancialReports: boolean;
    canViewMigrationReconciliation: boolean;
    canRecordMigrationDispositions: boolean;
    canViewPmaRemittanceFilings: boolean;
    canRecordPmaRemittanceFilings: boolean;
    canLinkCogsControlNumberRequests: boolean;
    canViewReturnedControlNumbers: boolean;
    canRecordReturnedControlNumbers: boolean;
    canViewCogsEligibility: boolean;
    canVerifyPrcLicenceEvidence: boolean;
    canViewCogsCertificates: boolean;
    canIssueCogsCertificates: boolean;
    canReleaseCogsCertificates: boolean;
    canRecordCogsCertificateDispositions: boolean;
    canViewElections: boolean;
    canManageElectionSetup: boolean;
    canManageElectionVoterRoll: boolean;
    canViewElectionParticipation: boolean;
    canViewElectionCounts: boolean;
    canViewElectionInterimCounts: boolean;
    canCertifyElectionResults: boolean;
    canViewElectionArchives: boolean;
    canPreserveElectionArchives: boolean;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: {
                account: AuthAccount | null;
            };
            flash: {
                status: string | null;
            };
        };
    }
}
