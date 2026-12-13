<?php

use App\Http\Controllers\AccountActivationController;
use App\Http\Controllers\AccountRecoveryController;
use App\Http\Controllers\CogsCertificateDownloadController;
use App\Http\Controllers\ElectionCandidatePhotoController;
use App\Http\Controllers\HistoricalCogsDownloadController;
use App\Http\Controllers\LegacyMediaDownloadController;
use App\Http\Controllers\MemberCogsStatusController;
use App\Http\Controllers\MemberElectionBallotController;
use App\Http\Controllers\MemberObligationController;
use App\Http\Controllers\MemberPaymentSubmissionController;
use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\PaymentProofController;
use App\Http\Controllers\StaffBalanceDefinitionController;
use App\Http\Controllers\StaffCogsCertificateController;
use App\Http\Controllers\StaffCogsControlNumberRequestLinkController;
use App\Http\Controllers\StaffCogsEligibilityController;
use App\Http\Controllers\StaffElectionArchiveController;
use App\Http\Controllers\StaffElectionCandidateController;
use App\Http\Controllers\StaffElectionCertificationController;
use App\Http\Controllers\StaffElectionController;
use App\Http\Controllers\StaffElectionPositionController;
use App\Http\Controllers\StaffElectionReportController;
use App\Http\Controllers\StaffElectionVoterRollController;
use App\Http\Controllers\StaffElectionVoterRollEntryController;
use App\Http\Controllers\StaffFeeScheduleController;
use App\Http\Controllers\StaffFinancialReportController;
use App\Http\Controllers\StaffFiscalYearController;
use App\Http\Controllers\StaffHistoricalCogsController;
use App\Http\Controllers\StaffLegacyMediaController;
use App\Http\Controllers\StaffLegacyReconciliationController;
use App\Http\Controllers\StaffMemberAccountActivationController;
use App\Http\Controllers\StaffMemberAccountRecoveryController;
use App\Http\Controllers\StaffMemberAssistedAccountAccessController;
use App\Http\Controllers\StaffMemberIdentityResolutionController;
use App\Http\Controllers\StaffMemberManagementController;
use App\Http\Controllers\StaffMemberRosterController;
use App\Http\Controllers\StaffMembershipClassificationController;
use App\Http\Controllers\StaffMemberSignInAccountController;
use App\Http\Controllers\StaffMigrationRehearsalController;
use App\Http\Controllers\StaffObligationController;
use App\Http\Controllers\StaffPaymentSubmissionController;
use App\Http\Controllers\StaffPaymentVerificationController;
use App\Http\Controllers\StaffPmaRemittanceFilingController;
use App\Http\Controllers\StaffPmaRemittanceFilingCoverageController;
use App\Http\Controllers\StaffReturnedControlBatchController;
use App\Http\Controllers\StaffReturnedControlNumberController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request): RedirectResponse {
    $user = $request->user();

    if ($user !== null) {
        return redirect()->route($user->defaultHomeRouteName());
    }

    return redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/activate-account/{token}', [AccountActivationController::class, 'show'])
        ->name('account.activation.show');

    Route::post('/activate-account', [AccountActivationController::class, 'store'])
        ->middleware('throttle:account-activation')
        ->name('account.activation.store');

    Route::get('/account-recovery', [AccountRecoveryController::class, 'create'])
        ->name('account.recovery.request');

    Route::post('/account-recovery', [AccountRecoveryController::class, 'request'])
        ->middleware('throttle:account-recovery-request')
        ->name('account.recovery.request.store');

    Route::get('/account-recovery/{token}', [AccountRecoveryController::class, 'show'])
        ->name('account.recovery.show');

    Route::post('/account-recovery/reset', [AccountRecoveryController::class, 'store'])
        ->middleware('throttle:account-recovery')
        ->name('account.recovery.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/profile', [MemberProfileController::class, 'show'])
        ->name('member.profile.show');

    Route::patch('/profile', [MemberProfileController::class, 'update'])
        ->name('member.profile.update');

    Route::get('/obligations', [MemberObligationController::class, 'index'])
        ->name('member.obligations.index');

    Route::get('/cogs-status', [MemberCogsStatusController::class, 'show'])
        ->name('member.cogs-status.show');

    Route::get('/elections', [MemberElectionBallotController::class, 'index'])
        ->name('member.elections.index');

    Route::get('/elections/{election}/ballot', [MemberElectionBallotController::class, 'show'])
        ->whereNumber('election')
        ->name('member.elections.ballot.show');

    Route::post('/elections/{election}/ballot/confirm', [MemberElectionBallotController::class, 'confirm'])
        ->whereNumber('election')
        ->name('member.elections.ballot.confirm');

    Route::get('/elections/{election}/candidates/{candidate}/photo', [ElectionCandidatePhotoController::class, 'show'])
        ->whereNumber('election')
        ->whereNumber('candidate')
        ->name('elections.candidates.photo.show');

    Route::post('/obligations/submissions', [MemberPaymentSubmissionController::class, 'store'])
        ->name('member.payment-submissions.store');

    Route::post('/obligations/submissions/{submission}/replace', [MemberPaymentSubmissionController::class, 'replace'])
        ->whereNumber('submission')
        ->name('member.payment-submissions.replace');

    Route::get('/payment-proofs/{attempt}', [PaymentProofController::class, 'show'])
        ->whereNumber('attempt')
        ->name('payment-proofs.show');

    Route::get('/cogs-certificates/{certificate}/download', [CogsCertificateDownloadController::class, 'show'])
        ->whereNumber('certificate')
        ->name('cogs-certificates.download');

    Route::get('/historical-cogs/{historicalRecord}/download', [HistoricalCogsDownloadController::class, 'show'])
        ->whereNumber('historicalRecord')
        ->name('historical-cogs.download');

    Route::get('/legacy-media/{artifact}', [LegacyMediaDownloadController::class, 'show'])
        ->whereNumber('artifact')
        ->name('legacy-media.show');

    Route::get('/staff/members', [StaffMemberRosterController::class, 'index'])
        ->name('staff.members.index');

    Route::get('/staff/members/create', [StaffMemberManagementController::class, 'create'])
        ->name('staff.members.create');

    Route::post('/staff/members', [StaffMemberManagementController::class, 'store'])
        ->name('staff.members.store');

    Route::get('/staff/members/{member}', [StaffMemberRosterController::class, 'show'])
        ->name('staff.members.show');

    Route::get('/staff/members/{member}/edit', [StaffMemberManagementController::class, 'edit'])
        ->name('staff.members.edit');

    Route::patch('/staff/members/{member}', [StaffMemberManagementController::class, 'update'])
        ->name('staff.members.update');

    Route::post('/staff/members/{member}/sign-in-account', [StaffMemberSignInAccountController::class, 'store'])
        ->name('staff.members.sign-in-account.store');

    Route::post('/staff/members/{member}/account-activation', [StaffMemberAccountActivationController::class, 'store'])
        ->name('staff.members.account-activation.store');

    Route::post('/staff/members/{member}/account-activation/{decision}/revoke', [StaffMemberAccountActivationController::class, 'revoke'])
        ->whereNumber('decision')
        ->name('staff.members.account-activation.revoke');

    Route::post('/staff/members/{member}/account-recovery', [StaffMemberAccountRecoveryController::class, 'store'])
        ->name('staff.members.account-recovery.store');

    Route::post('/staff/members/{member}/account-recovery/{decision}/revoke', [StaffMemberAccountRecoveryController::class, 'revoke'])
        ->whereNumber('decision')
        ->name('staff.members.account-recovery.revoke');

    Route::post('/staff/members/{member}/assisted-account-access', [StaffMemberAssistedAccountAccessController::class, 'store'])
        ->name('staff.members.assisted-account-access.store');

    Route::post('/staff/members/{member}/assisted-account-access/{decision}/revoke', [StaffMemberAssistedAccountAccessController::class, 'revoke'])
        ->whereNumber('decision')
        ->name('staff.members.assisted-account-access.revoke');

    Route::get('/staff/classifications', [StaffMembershipClassificationController::class, 'index'])
        ->name('staff.classifications.index');

    Route::post('/staff/classifications', [StaffMembershipClassificationController::class, 'store'])
        ->name('staff.classifications.store');

    Route::patch('/staff/classifications/{classification}', [StaffMembershipClassificationController::class, 'update'])
        ->name('staff.classifications.update');

    Route::post('/staff/classifications/{classification}/deactivate', [StaffMembershipClassificationController::class, 'deactivate'])
        ->name('staff.classifications.deactivate');

    Route::get('/staff/finance/fiscal-years', [StaffFiscalYearController::class, 'index'])
        ->name('staff.finance.fiscal-years.index');

    Route::post('/staff/finance/fiscal-years', [StaffFiscalYearController::class, 'store'])
        ->name('staff.finance.fiscal-years.store');

    Route::get('/staff/finance/fee-schedules', [StaffFeeScheduleController::class, 'index'])
        ->name('staff.finance.fee-schedules.index');

    Route::post('/staff/finance/fee-schedules', [StaffFeeScheduleController::class, 'store'])
        ->name('staff.finance.fee-schedules.store');

    Route::patch('/staff/finance/fee-schedules/{feeSchedule}', [StaffFeeScheduleController::class, 'update'])
        ->name('staff.finance.fee-schedules.update');

    Route::post('/staff/finance/fee-schedules/{feeSchedule}/deactivate', [StaffFeeScheduleController::class, 'deactivate'])
        ->name('staff.finance.fee-schedules.deactivate');

    Route::get('/staff/finance/balance-definitions', [StaffBalanceDefinitionController::class, 'index'])
        ->name('staff.finance.balance-definitions.index');

    Route::post('/staff/finance/balance-definitions', [StaffBalanceDefinitionController::class, 'store'])
        ->name('staff.finance.balance-definitions.store');

    Route::patch('/staff/finance/balance-definitions/{balanceDefinition}', [StaffBalanceDefinitionController::class, 'update'])
        ->name('staff.finance.balance-definitions.update');

    Route::post('/staff/finance/balance-definitions/{balanceDefinition}/deactivate', [StaffBalanceDefinitionController::class, 'deactivate'])
        ->name('staff.finance.balance-definitions.deactivate');

    Route::get('/staff/finance/assessments', [StaffObligationController::class, 'index'])
        ->name('staff.finance.assessments.index');

    Route::post('/staff/finance/assessments/preview', [StaffObligationController::class, 'previewAssessment'])
        ->name('staff.finance.assessments.preview');

    Route::post('/staff/finance/assessments', [StaffObligationController::class, 'assignDues'])
        ->name('staff.finance.assessments.store');

    Route::post('/staff/finance/balances', [StaffObligationController::class, 'encodeBalance'])
        ->name('staff.finance.balances.store');

    Route::post('/staff/finance/obligations/{obligation}/dismiss-review', [StaffObligationController::class, 'dismissReview'])
        ->name('staff.finance.obligations.dismiss-review');

    Route::patch('/staff/finance/obligations/{obligation}', [StaffObligationController::class, 'revise'])
        ->name('staff.finance.obligations.revise');

    Route::post('/staff/finance/obligations/{obligation}/void', [StaffObligationController::class, 'void'])
        ->name('staff.finance.obligations.void');

    Route::get('/staff/finance/payment-submissions', [StaffPaymentSubmissionController::class, 'index'])
        ->name('staff.finance.payment-submissions.index');

    Route::post('/staff/finance/members/{member}/payment-submissions', [StaffPaymentSubmissionController::class, 'store'])
        ->whereNumber('member')
        ->name('staff.finance.members.payment-submissions.store');

    Route::post('/staff/finance/payment-submissions/{submission}/replace', [StaffPaymentSubmissionController::class, 'replace'])
        ->whereNumber('submission')
        ->name('staff.finance.payment-submissions.replace');

    Route::get('/staff/finance/verifications', [StaffPaymentVerificationController::class, 'index'])
        ->name('staff.finance.verifications.index');

    Route::get('/staff/finance/verifications/{submission}', [StaffPaymentVerificationController::class, 'show'])
        ->name('staff.finance.verifications.show');

    Route::post('/staff/finance/verifications/{submission}/confirm', [StaffPaymentVerificationController::class, 'confirm'])
        ->name('staff.finance.verifications.confirm');

    Route::post('/staff/finance/verifications/{submission}/decline', [StaffPaymentVerificationController::class, 'decline'])
        ->name('staff.finance.verifications.decline');

    Route::post('/staff/finance/verifications/{submission}/correct-allocation', [StaffPaymentVerificationController::class, 'correctAllocation'])
        ->name('staff.finance.verifications.correct-allocation');

    Route::get('/staff/finance/reports', [StaffFinancialReportController::class, 'index'])
        ->name('staff.finance.reports.index');

    Route::get('/staff/finance/reports/recorded-activity', [StaffFinancialReportController::class, 'recordedActivity'])
        ->name('staff.finance.reports.recorded-activity');

    Route::get('/staff/finance/reports/verified-collections', [StaffFinancialReportController::class, 'verifiedCollections'])
        ->name('staff.finance.reports.verified-collections');

    Route::get('/staff/finance/reports/outstanding', [StaffFinancialReportController::class, 'outstanding'])
        ->name('staff.finance.reports.outstanding');

    Route::get('/staff/migration/reconciliation', [StaffLegacyReconciliationController::class, 'index'])
        ->name('staff.migration.reconciliation.index');

    Route::get('/staff/migration/reconciliation/identities', [StaffMemberIdentityResolutionController::class, 'index'])
        ->name('staff.migration.reconciliation.identities.index');

    Route::post('/staff/migration/reconciliation/identities/merge-existing-accounts', [StaffMemberIdentityResolutionController::class, 'attemptExistingAccountMerge'])
        ->name('staff.migration.reconciliation.identities.merge-existing-accounts');

    Route::get('/staff/migration/reconciliation/identities/{candidate}', [StaffMemberIdentityResolutionController::class, 'show'])
        ->whereNumber('candidate')
        ->name('staff.migration.reconciliation.identities.show');

    Route::post('/staff/migration/reconciliation/identities/{candidate}/decisions', [StaffMemberIdentityResolutionController::class, 'recordDecision'])
        ->whereNumber('candidate')
        ->name('staff.migration.reconciliation.identities.decisions.store');

    Route::post('/staff/migration/reconciliation/identities/{candidate}/decisions/{decision}/review', [StaffMemberIdentityResolutionController::class, 'reviewDecision'])
        ->whereNumber('candidate')
        ->whereNumber('decision')
        ->name('staff.migration.reconciliation.identities.decisions.review');

    Route::post('/staff/migration/reconciliation/identities/{candidate}/apply', [StaffMemberIdentityResolutionController::class, 'applyMapping'])
        ->whereNumber('candidate')
        ->name('staff.migration.reconciliation.identities.apply');

    Route::get('/staff/migration/reconciliation/media', [StaffLegacyMediaController::class, 'index'])
        ->name('staff.migration.reconciliation.media.index');

    Route::get('/staff/migration/reconciliation/media/{artifact}', [StaffLegacyMediaController::class, 'show'])
        ->whereNumber('artifact')
        ->name('staff.migration.reconciliation.media.show');

    Route::get('/staff/migration/reconciliation/rehearsals', [StaffMigrationRehearsalController::class, 'index'])
        ->name('staff.migration.reconciliation.rehearsals.index');

    Route::get('/staff/migration/reconciliation/rehearsals/{rehearsal}', [StaffMigrationRehearsalController::class, 'show'])
        ->whereNumber('rehearsal')
        ->name('staff.migration.reconciliation.rehearsals.show');

    Route::get('/staff/migration/reconciliation/{batch}', [StaffLegacyReconciliationController::class, 'show'])
        ->whereNumber('batch')
        ->name('staff.migration.reconciliation.show');

    Route::post('/staff/migration/reconciliation/{batch}/discrepancies/{discrepancy}/dispositions', [StaffLegacyReconciliationController::class, 'recordDisposition'])
        ->whereNumber('batch')
        ->whereNumber('discrepancy')
        ->name('staff.migration.reconciliation.dispositions.store');

    Route::get('/staff/pma/remittance-filings', [StaffPmaRemittanceFilingController::class, 'index'])
        ->name('staff.pma.remittance-filings.index');

    Route::get('/staff/pma/remittance-filings/create', [StaffPmaRemittanceFilingController::class, 'create'])
        ->name('staff.pma.remittance-filings.create');

    Route::post('/staff/pma/remittance-filings', [StaffPmaRemittanceFilingController::class, 'store'])
        ->name('staff.pma.remittance-filings.store');

    Route::get('/staff/pma/remittance-filings/{filing}', [StaffPmaRemittanceFilingController::class, 'show'])
        ->name('staff.pma.remittance-filings.show');

    Route::get('/staff/pma/remittance-filings/{filing}/artifact', [StaffPmaRemittanceFilingController::class, 'artifact'])
        ->name('staff.pma.remittance-filings.artifact');

    Route::post('/staff/pma/remittance-filings/{filing}/coverages', [StaffPmaRemittanceFilingCoverageController::class, 'store'])
        ->name('staff.pma.remittance-filings.coverages.store');

    Route::post('/staff/pma/remittance-filings/{filing}/cogs-requests', [StaffCogsControlNumberRequestLinkController::class, 'store'])
        ->name('staff.pma.remittance-filings.cogs-requests.store');

    Route::get('/staff/pma/remittance-filings/{filing}/cogs-requests/{requestLink}', [StaffCogsControlNumberRequestLinkController::class, 'show'])
        ->name('staff.pma.remittance-filings.cogs-requests.show');

    Route::get('/staff/pma/returned-controls', [StaffReturnedControlNumberController::class, 'index'])
        ->name('staff.pma.returned-controls.index');

    Route::get('/staff/pma/returned-controls/create', [StaffReturnedControlNumberController::class, 'create'])
        ->name('staff.pma.returned-controls.create');

    Route::post('/staff/pma/returned-controls', [StaffReturnedControlNumberController::class, 'store'])
        ->name('staff.pma.returned-controls.store');

    Route::get('/staff/pma/returned-controls/{returnedControl}', [StaffReturnedControlNumberController::class, 'show'])
        ->name('staff.pma.returned-controls.show');

    Route::post('/staff/pma/returned-controls/{returnedControl}/retire', [StaffReturnedControlNumberController::class, 'retire'])
        ->name('staff.pma.returned-controls.retire');

    Route::get('/staff/pma/returned-control-batches', [StaffReturnedControlBatchController::class, 'index'])
        ->name('staff.pma.returned-control-batches.index');

    Route::get('/staff/pma/returned-control-batches/create', [StaffReturnedControlBatchController::class, 'create'])
        ->name('staff.pma.returned-control-batches.create');

    Route::post('/staff/pma/returned-control-batches', [StaffReturnedControlBatchController::class, 'store'])
        ->name('staff.pma.returned-control-batches.store');

    Route::get('/staff/pma/returned-control-batches/{batch}', [StaffReturnedControlBatchController::class, 'show'])
        ->name('staff.pma.returned-control-batches.show');

    Route::post('/staff/pma/returned-control-batches/{batch}/apply', [StaffReturnedControlBatchController::class, 'apply'])
        ->whereNumber('batch')
        ->name('staff.pma.returned-control-batches.apply');

    Route::get('/staff/cogs/eligibility', [StaffCogsEligibilityController::class, 'index'])
        ->name('staff.cogs.eligibility.index');

    Route::get('/staff/cogs/eligibility/members/{member}', [StaffCogsEligibilityController::class, 'show'])
        ->whereNumber('member')
        ->name('staff.cogs.eligibility.show');

    Route::post('/staff/cogs/members/{member}/prc-verifications', [StaffCogsEligibilityController::class, 'storePrcVerification'])
        ->whereNumber('member')
        ->name('staff.cogs.members.prc-verifications.store');

    Route::get('/staff/cogs/certificates', [StaffCogsCertificateController::class, 'index'])
        ->name('staff.cogs.certificates.index');

    Route::get('/staff/cogs/certificates/create', [StaffCogsCertificateController::class, 'create'])
        ->name('staff.cogs.certificates.create');

    Route::post('/staff/cogs/certificates', [StaffCogsCertificateController::class, 'store'])
        ->name('staff.cogs.certificates.store');

    Route::get('/staff/cogs/certificates/{certificate}', [StaffCogsCertificateController::class, 'show'])
        ->whereNumber('certificate')
        ->name('staff.cogs.certificates.show');

    Route::post('/staff/cogs/certificates/{certificate}/release', [StaffCogsCertificateController::class, 'release'])
        ->whereNumber('certificate')
        ->name('staff.cogs.certificates.release');

    Route::post('/staff/cogs/certificates/{certificate}/replace', [StaffCogsCertificateController::class, 'replace'])
        ->whereNumber('certificate')
        ->name('staff.cogs.certificates.replace');

    Route::post('/staff/cogs/certificates/{certificate}/withdraw', [StaffCogsCertificateController::class, 'withdraw'])
        ->whereNumber('certificate')
        ->name('staff.cogs.certificates.withdraw');

    Route::get('/staff/cogs/historical', [StaffHistoricalCogsController::class, 'index'])
        ->name('staff.cogs.historical.index');

    Route::get('/staff/cogs/historical/{historicalRecord}', [StaffHistoricalCogsController::class, 'show'])
        ->whereNumber('historicalRecord')
        ->name('staff.cogs.historical.show');

    Route::get('/staff/elections', [StaffElectionController::class, 'index'])
        ->name('staff.elections.index');

    Route::get('/staff/elections/archives', [StaffElectionArchiveController::class, 'index'])
        ->name('staff.elections.archives.index');

    Route::get('/staff/elections/archives/{archive}', [StaffElectionArchiveController::class, 'show'])
        ->whereNumber('archive')
        ->name('staff.elections.archives.show');

    Route::get('/staff/elections/archives/{archive}/custody-dossier', [StaffElectionArchiveController::class, 'custodyDossier'])
        ->whereNumber('archive')
        ->name('staff.elections.archives.custody-dossier');

    Route::get('/staff/elections/create', [StaffElectionController::class, 'create'])
        ->name('staff.elections.create');

    Route::post('/staff/elections', [StaffElectionController::class, 'store'])
        ->name('staff.elections.store');

    Route::get('/staff/elections/{election}', [StaffElectionController::class, 'show'])
        ->whereNumber('election')
        ->name('staff.elections.show');

    Route::patch('/staff/elections/{election}', [StaffElectionController::class, 'update'])
        ->whereNumber('election')
        ->name('staff.elections.update');

    Route::post('/staff/elections/{election}/prepare', [StaffElectionController::class, 'prepare'])
        ->whereNumber('election')
        ->name('staff.elections.prepare');

    Route::post('/staff/elections/{election}/return-to-draft', [StaffElectionController::class, 'returnToDraft'])
        ->whereNumber('election')
        ->name('staff.elections.return-to-draft');

    Route::post('/staff/elections/{election}/interim-counts-authorization', [StaffElectionController::class, 'updateInterimCountsAuthorization'])
        ->whereNumber('election')
        ->name('staff.elections.interim-counts-authorization.update');

    Route::post('/staff/elections/{election}/positions', [StaffElectionPositionController::class, 'store'])
        ->whereNumber('election')
        ->name('staff.elections.positions.store');

    Route::patch('/staff/elections/{election}/positions/{position}', [StaffElectionPositionController::class, 'update'])
        ->whereNumber('election')
        ->whereNumber('position')
        ->name('staff.elections.positions.update');

    Route::post('/staff/elections/{election}/positions/{position}/deactivate', [StaffElectionPositionController::class, 'deactivate'])
        ->whereNumber('election')
        ->whereNumber('position')
        ->name('staff.elections.positions.deactivate');

    Route::post('/staff/elections/{election}/candidates', [StaffElectionCandidateController::class, 'store'])
        ->whereNumber('election')
        ->name('staff.elections.candidates.store');

    Route::post('/staff/elections/{election}/candidates/{candidate}/replace', [StaffElectionCandidateController::class, 'replace'])
        ->whereNumber('election')
        ->whereNumber('candidate')
        ->name('staff.elections.candidates.replace');

    Route::post('/staff/elections/{election}/candidates/{candidate}/withdraw', [StaffElectionCandidateController::class, 'withdraw'])
        ->whereNumber('election')
        ->whereNumber('candidate')
        ->name('staff.elections.candidates.withdraw');

    Route::get('/staff/elections/{election}/voter-roll', [StaffElectionVoterRollController::class, 'show'])
        ->whereNumber('election')
        ->name('staff.elections.voter-roll.show');

    Route::post('/staff/elections/{election}/voter-roll/versions', [StaffElectionVoterRollController::class, 'storeVersion'])
        ->whereNumber('election')
        ->name('staff.elections.voter-roll.versions.store');

    Route::post('/staff/elections/{election}/voter-roll/versions/{version}/freeze', [StaffElectionVoterRollController::class, 'freezeVersion'])
        ->whereNumber('election')
        ->whereNumber('version')
        ->name('staff.elections.voter-roll.versions.freeze');

    Route::post('/staff/elections/{election}/voter-roll/versions/{version}/entries', [StaffElectionVoterRollEntryController::class, 'store'])
        ->whereNumber('election')
        ->whereNumber('version')
        ->name('staff.elections.voter-roll.entries.store');

    Route::post('/staff/elections/{election}/voter-roll/versions/{version}/entries/{entry}/remove', [StaffElectionVoterRollEntryController::class, 'remove'])
        ->whereNumber('election')
        ->whereNumber('version')
        ->whereNumber('entry')
        ->name('staff.elections.voter-roll.entries.remove');

    Route::delete('/staff/elections/{election}/voter-roll/versions/{version}/entries/{entry}', [StaffElectionVoterRollEntryController::class, 'destroy'])
        ->whereNumber('election')
        ->whereNumber('version')
        ->whereNumber('entry')
        ->name('staff.elections.voter-roll.entries.destroy');

    Route::get('/staff/elections/{election}/participation', [StaffElectionReportController::class, 'participation'])
        ->whereNumber('election')
        ->name('staff.elections.participation.show');

    Route::get('/staff/elections/{election}/counts', [StaffElectionReportController::class, 'counts'])
        ->whereNumber('election')
        ->name('staff.elections.counts.show');

    Route::get('/staff/elections/{election}/counts/filing', [StaffElectionReportController::class, 'filing'])
        ->whereNumber('election')
        ->name('staff.elections.counts.filing');

    Route::get('/staff/elections/{election}/certification', [StaffElectionCertificationController::class, 'show'])
        ->whereNumber('election')
        ->name('staff.elections.certification.show');

    Route::post('/staff/elections/{election}/certification', [StaffElectionCertificationController::class, 'certify'])
        ->whereNumber('election')
        ->name('staff.elections.certification.store');

    Route::post('/staff/elections/{election}/certification/holds', [StaffElectionCertificationController::class, 'openHold'])
        ->whereNumber('election')
        ->name('staff.elections.certification.holds.store');

    Route::post('/staff/elections/{election}/certification/holds/{hold}/resolve', [StaffElectionCertificationController::class, 'resolveHold'])
        ->whereNumber('election')
        ->whereNumber('hold')
        ->name('staff.elections.certification.holds.resolve');

    Route::post('/staff/elections/{election}/certification/{certifiedResult}/supersede', [StaffElectionCertificationController::class, 'supersede'])
        ->whereNumber('election')
        ->whereNumber('certifiedResult')
        ->name('staff.elections.certification.supersede');

    Route::get('/staff/elections/{election}/certification/{certifiedResult}/handoff', [StaffElectionCertificationController::class, 'handoff'])
        ->whereNumber('election')
        ->whereNumber('certifiedResult')
        ->name('staff.elections.certification.handoff');
});
