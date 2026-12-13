<?php

namespace App\Enums;

enum Permission: string
{
    case BrowseRoster = 'roster.view';
    case ManageClassifications = 'classifications.manage';
    case ManageMembers = 'members.manage';
    case ProvisionAccounts = 'accounts.provision';
    case AssistAccountAccess = 'accounts.assist';
    case ManageFinanceSchedules = 'finance.schedules.manage';
    case ManageFinanceAssessments = 'finance.assessments.manage';
    case VerifyPayments = 'finance.payments.verify';
    case CorrectPaidAllocations = 'finance.payments.correct_allocations';
    case SubmitPaymentsOnBehalf = 'finance.payments.submit_on_behalf';
    case ViewFinancialReports = 'finance.reports.view';
    case ViewMigrationReconciliation = 'migration.reconciliation.view';
    case RecordMigrationDispositions = 'migration.dispositions.record';
    case ViewPmaRemittanceFilings = 'pma.remittance_filings.view';
    case RecordPmaRemittanceFilings = 'pma.remittance_filings.record';
    case LinkCogsControlNumberRequests = 'pma.remittance_filings.link_requests';
    case ViewReturnedControlNumbers = 'pma.returned_controls.view';
    case RecordReturnedControlNumbers = 'pma.returned_controls.record';
    case ViewCogsEligibility = 'cogs.eligibility.view';
    case VerifyPrcLicenceEvidence = 'cogs.prc_evidence.verify';
    case ViewCogsCertificates = 'cogs.certificates.view';
    case IssueCogsCertificates = 'cogs.certificates.issue';
    case ReleaseCogsCertificates = 'cogs.certificates.release';
    case RecordCogsCertificateDispositions = 'cogs.certificates.record_dispositions';
    case ViewElections = 'elections.view';
    case ManageElectionSetup = 'elections.setup.manage';
    case ManageElectionVoterRoll = 'elections.voter_roll.manage';
    case ViewElectionParticipation = 'elections.participation.view';
    case ViewElectionCounts = 'elections.counts.view';
    case ViewElectionInterimCounts = 'elections.counts.view_interim';
    case CertifyElectionResults = 'elections.results.certify';
    case ViewElectionArchives = 'elections.archives.view';
    case PreserveElectionArchives = 'elections.archives.preserve';
}
