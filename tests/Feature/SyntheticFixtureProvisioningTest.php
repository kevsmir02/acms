<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\SyntheticFixtures\SyntheticFixtureGuardException;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SyntheticFixtureProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_invocation_refuses_in_production_environment_before_any_write(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
        config()->set('app.env', 'production');
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['acms_test']);

        $this->expectException(SyntheticFixtureGuardException::class);

        try {
            app(SyntheticFixtureSeeder::class)->seed();
        } finally {
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
            $this->assertSame(0, LegacyIdentityCandidate::query()->count());
        }
    }

    public function test_direct_invocation_refuses_when_resolved_database_target_is_unapproved(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['some_other_approved_db']);

        $this->expectException(SyntheticFixtureGuardException::class);

        try {
            app(SyntheticFixtureSeeder::class)->seed();
        } finally {
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
            $this->assertSame(0, LegacyIdentityCandidate::query()->count());
        }
    }

    public function test_direct_invocation_refuses_when_synthetic_fixtures_flag_is_disabled(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', false);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['acms_test']);

        $this->expectException(SyntheticFixtureGuardException::class);

        try {
            app(SyntheticFixtureSeeder::class)->seed();
        } finally {
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_direct_invocation_refuses_when_db_url_override_or_unapproved_host_is_configured(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['acms_test']);
        $originalConnection = config('database.connections.pgsql');

        try {
            config()->set('database.connections.pgsql.url', 'postgres://acms_test:acms_test_secret@127.0.0.1:5433/acms_test');

            try {
                app(SyntheticFixtureSeeder::class)->seed();
                $this->fail('Expected SyntheticFixtureGuardException for DB_URL override.');
            } catch (SyntheticFixtureGuardException $exception) {
                $this->assertStringContainsString('DB_URL', $exception->getMessage());
            }

            config()->set('database.connections.pgsql', array_merge((array) $originalConnection, [
                'url' => null,
                'host' => 'remote.db.internal',
            ]));

            try {
                app(SyntheticFixtureSeeder::class)->seed();
                $this->fail('Expected SyntheticFixtureGuardException for unapproved host.');
            } catch (SyntheticFixtureGuardException $exception) {
                $this->assertStringContainsString('host', strtolower($exception->getMessage()));
            }
        } finally {
            config()->set('database.connections.pgsql', $originalConnection);
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_artisan_command_fails_closed_for_unapproved_database_target(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['not_the_resolved_db']);

        $this->artisan('acms:seed-synthetic-fixtures')
            ->assertFailed();

        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, User::query()->count());
    }

    public function test_artisan_command_seeds_deterministic_synthetic_fixtures_idempotently(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);

        $this->artisan('acms:seed-synthetic-fixtures')
            ->assertSuccessful();

        $this->artisan('acms:seed-synthetic-fixtures')
            ->assertSuccessful();

        $primaryMemberAccount = User::query()
            ->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)
            ->firstOrFail();
        $primaryMember = $primaryMemberAccount->member;

        $this->assertNotNull($primaryMember);
        $this->assertTrue($primaryMemberAccount->isActivated());
        $this->assertSame('Life Member - Past President', $primaryMember->historical_classification);
        $this->assertSame('synthetic-legacy-2026-12', $primaryMember->legacy_source_dataset);
        $this->assertSame('legacy_members', $primaryMember->legacy_source_collection);
        $this->assertSame('syn-member-1001', $primaryMember->legacy_source_record_ref);
        $this->assertNotSame($primaryMemberAccount->email, $primaryMember->contact_email);

        $secondMemberAccount = User::query()
            ->where('email', SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL)
            ->firstOrFail();
        $secondMember = $secondMemberAccount->member;

        $this->assertNotNull($secondMember);
        $this->assertContains('Past President', $secondMember->designations);
        $this->assertContains('Officer', $secondMember->designations);
        $this->assertFalse($secondMemberAccount->hasPermission(Permission::BrowseRoster));

        $staffOperator = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)
            ->firstOrFail();

        $this->assertTrue($staffOperator->isActivated());
        $this->assertTrue($staffOperator->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($staffOperator->hasPermission(Permission::ManageClassifications));
        $this->assertNull($staffOperator->member_id);

        $classificationsManager = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_CLASSIFICATIONS_EMAIL)
            ->firstOrFail();

        $this->assertTrue($classificationsManager->isActivated());
        $this->assertTrue($classificationsManager->hasPermission(Permission::BrowseRoster));
        $this->assertTrue($classificationsManager->hasPermission(Permission::ManageClassifications));
        $this->assertFalse($classificationsManager->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertNull($classificationsManager->member_id);

        $membersManager = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_MEMBERS_EMAIL)
            ->firstOrFail();

        $this->assertTrue($membersManager->isActivated());
        $this->assertTrue($membersManager->hasPermission(Permission::BrowseRoster));
        $this->assertTrue($membersManager->hasPermission(Permission::ManageMembers));
        $this->assertTrue($membersManager->hasPermission(Permission::ProvisionAccounts));
        $this->assertFalse($membersManager->hasPermission(Permission::AssistAccountAccess));
        $this->assertFalse($membersManager->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertNull($membersManager->member_id);

        $accountsHelper = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ACCOUNTS_HELPER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($accountsHelper->isActivated());
        $this->assertTrue($accountsHelper->hasPermission(Permission::BrowseRoster));
        $this->assertTrue($accountsHelper->hasPermission(Permission::AssistAccountAccess));
        $this->assertFalse($accountsHelper->hasPermission(Permission::ProvisionAccounts));
        $this->assertFalse($accountsHelper->hasPermission(Permission::ManageMembers));
        $this->assertFalse($accountsHelper->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertNull($accountsHelper->member_id);

        $financeManager = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_SCHEDULES_EMAIL)
            ->firstOrFail();

        $this->assertTrue($financeManager->isActivated());
        $this->assertTrue($financeManager->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertFalse($financeManager->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($financeManager->hasPermission(Permission::ManageClassifications));
        $this->assertFalse($financeManager->hasPermission(Permission::ManageMembers));
        $this->assertFalse($financeManager->hasPermission(Permission::ProvisionAccounts));
        $this->assertFalse($financeManager->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertNull($financeManager->member_id);

        $assessmentsManager = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_ASSESSMENTS_EMAIL)
            ->firstOrFail();

        $this->assertTrue($assessmentsManager->isActivated());
        $this->assertTrue($assessmentsManager->hasPermission(Permission::BrowseRoster));
        $this->assertTrue($assessmentsManager->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertFalse($assessmentsManager->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertFalse($assessmentsManager->hasPermission(Permission::ManageMembers));
        $this->assertNull($assessmentsManager->member_id);

        $paymentVerifier = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($paymentVerifier->isActivated());
        $this->assertTrue($paymentVerifier->hasPermission(Permission::VerifyPayments));
        $this->assertFalse($paymentVerifier->hasPermission(Permission::CorrectPaidAllocations));
        $this->assertFalse($paymentVerifier->hasPermission(Permission::SubmitPaymentsOnBehalf));
        $this->assertFalse($paymentVerifier->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertFalse($paymentVerifier->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertNull($paymentVerifier->member_id);

        $financeCorrectionsOfficer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_CORRECTIONS_EMAIL)
            ->firstOrFail();

        $this->assertTrue($financeCorrectionsOfficer->isActivated());
        $this->assertTrue($financeCorrectionsOfficer->hasPermission(Permission::CorrectPaidAllocations));
        $this->assertFalse($financeCorrectionsOfficer->hasPermission(Permission::VerifyPayments));
        $this->assertFalse($financeCorrectionsOfficer->hasPermission(Permission::SubmitPaymentsOnBehalf));
        $this->assertFalse($financeCorrectionsOfficer->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertFalse($financeCorrectionsOfficer->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertNull($financeCorrectionsOfficer->member_id);

        $paymentSubmitter = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_SUBMITTER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($paymentSubmitter->isActivated());
        $this->assertTrue($paymentSubmitter->hasPermission(Permission::SubmitPaymentsOnBehalf));
        $this->assertFalse($paymentSubmitter->hasPermission(Permission::VerifyPayments));
        $this->assertFalse($paymentSubmitter->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($paymentSubmitter->hasPermission(Permission::ManageMembers));
        $this->assertFalse($paymentSubmitter->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertFalse($paymentSubmitter->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertNull($paymentSubmitter->member_id);

        $financeReportsOperator = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_REPORTS_EMAIL)
            ->firstOrFail();

        $this->assertTrue($financeReportsOperator->isActivated());
        $this->assertTrue($financeReportsOperator->hasPermission(Permission::ViewFinancialReports));
        $this->assertFalse($financeReportsOperator->hasPermission(Permission::VerifyPayments));
        $this->assertFalse($financeReportsOperator->hasPermission(Permission::SubmitPaymentsOnBehalf));
        $this->assertFalse($financeReportsOperator->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($financeReportsOperator->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertFalse($financeReportsOperator->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertFalse($financeReportsOperator->hasPermission(Permission::ViewMigrationReconciliation));
        $this->assertNull($financeReportsOperator->member_id);

        $reconciliationViewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_VIEWER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($reconciliationViewer->isActivated());
        $this->assertTrue($reconciliationViewer->hasPermission(Permission::ViewMigrationReconciliation));
        $this->assertFalse($reconciliationViewer->hasPermission(Permission::RecordMigrationDispositions));
        $this->assertFalse($reconciliationViewer->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($reconciliationViewer->hasPermission(Permission::ViewFinancialReports));
        $this->assertNull($reconciliationViewer->member_id);

        $reconciliationReviewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($reconciliationReviewer->isActivated());
        $this->assertTrue($reconciliationReviewer->hasPermission(Permission::ViewMigrationReconciliation));
        $this->assertTrue($reconciliationReviewer->hasPermission(Permission::RecordMigrationDispositions));
        $this->assertFalse($reconciliationReviewer->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($reconciliationReviewer->hasPermission(Permission::ManageMembers));
        $this->assertFalse($reconciliationReviewer->hasPermission(Permission::ViewFinancialReports));
        $this->assertNull($reconciliationReviewer->member_id);

        $pmaFilingRecorder = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PMA_FILING_RECORDER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($pmaFilingRecorder->isActivated());
        $this->assertTrue($pmaFilingRecorder->hasPermission(Permission::ViewPmaRemittanceFilings));
        $this->assertTrue($pmaFilingRecorder->hasPermission(Permission::RecordPmaRemittanceFilings));
        $this->assertTrue($pmaFilingRecorder->hasPermission(Permission::LinkCogsControlNumberRequests));
        $this->assertFalse($pmaFilingRecorder->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($pmaFilingRecorder->hasPermission(Permission::ViewFinancialReports));
        $this->assertNull($pmaFilingRecorder->member_id);

        $pmaFilingReviewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PMA_FILING_REVIEWER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($pmaFilingReviewer->isActivated());
        $this->assertTrue($pmaFilingReviewer->hasPermission(Permission::ViewPmaRemittanceFilings));
        $this->assertFalse($pmaFilingReviewer->hasPermission(Permission::RecordPmaRemittanceFilings));
        $this->assertFalse($pmaFilingReviewer->hasPermission(Permission::LinkCogsControlNumberRequests));
        $this->assertFalse($pmaFilingReviewer->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($pmaFilingReviewer->hasPermission(Permission::ViewFinancialReports));
        $this->assertNull($pmaFilingReviewer->member_id);

        $cogsEligibilityViewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($cogsEligibilityViewer->isActivated());
        $this->assertTrue($cogsEligibilityViewer->hasPermission(Permission::ViewCogsEligibility));
        $this->assertFalse($cogsEligibilityViewer->hasPermission(Permission::VerifyPrcLicenceEvidence));
        $this->assertFalse($cogsEligibilityViewer->hasPermission(Permission::BrowseRoster));
        $this->assertNull($cogsEligibilityViewer->member_id);

        $cogsPrcVerifier = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_PRC_VERIFIER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($cogsPrcVerifier->isActivated());
        $this->assertTrue($cogsPrcVerifier->hasPermission(Permission::ViewCogsEligibility));
        $this->assertTrue($cogsPrcVerifier->hasPermission(Permission::VerifyPrcLicenceEvidence));
        $this->assertFalse($cogsPrcVerifier->hasPermission(Permission::BrowseRoster));
        $this->assertNull($cogsPrcVerifier->member_id);

        $cogsIssuer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_ISSUER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($cogsIssuer->isActivated());
        $this->assertTrue($cogsIssuer->hasPermission(Permission::ViewCogsCertificates));
        $this->assertTrue($cogsIssuer->hasPermission(Permission::IssueCogsCertificates));
        $this->assertFalse($cogsIssuer->hasPermission(Permission::ReleaseCogsCertificates));
        $this->assertFalse($cogsIssuer->hasPermission(Permission::RecordCogsCertificateDispositions));
        $this->assertNull($cogsIssuer->member_id);

        $cogsReleaser = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_RELEASER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($cogsReleaser->isActivated());
        $this->assertTrue($cogsReleaser->hasPermission(Permission::ViewCogsCertificates));
        $this->assertTrue($cogsReleaser->hasPermission(Permission::ReleaseCogsCertificates));
        $this->assertFalse($cogsReleaser->hasPermission(Permission::IssueCogsCertificates));
        $this->assertFalse($cogsReleaser->hasPermission(Permission::RecordCogsCertificateDispositions));
        $this->assertNull($cogsReleaser->member_id);

        $cogsAuthority = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_AUTHORITY_EMAIL)
            ->firstOrFail();

        $this->assertTrue($cogsAuthority->isActivated());
        $this->assertTrue($cogsAuthority->hasPermission(Permission::ViewCogsCertificates));
        $this->assertTrue($cogsAuthority->hasPermission(Permission::IssueCogsCertificates));
        $this->assertTrue($cogsAuthority->hasPermission(Permission::ReleaseCogsCertificates));
        $this->assertTrue($cogsAuthority->hasPermission(Permission::RecordCogsCertificateDispositions));
        $this->assertNull($cogsAuthority->member_id);

        $cogsBatchIssuer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_BATCH_ISSUER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($cogsBatchIssuer->isActivated());
        $this->assertTrue($cogsBatchIssuer->hasPermission(Permission::ViewReturnedControlNumbers));
        $this->assertTrue($cogsBatchIssuer->hasPermission(Permission::RecordReturnedControlNumbers));
        $this->assertTrue($cogsBatchIssuer->hasPermission(Permission::ViewCogsCertificates));
        $this->assertTrue($cogsBatchIssuer->hasPermission(Permission::IssueCogsCertificates));
        $this->assertTrue($cogsBatchIssuer->hasPermission(Permission::ViewCogsEligibility));
        $this->assertFalse($cogsBatchIssuer->hasPermission(Permission::ReleaseCogsCertificates));
        $this->assertNull($cogsBatchIssuer->member_id);

        $electionOperator = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_OPERATOR_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionOperator->isActivated());
        $this->assertTrue($electionOperator->hasPermission(Permission::ViewElections));
        $this->assertTrue($electionOperator->hasPermission(Permission::ManageElectionSetup));
        $this->assertFalse($electionOperator->hasPermission(Permission::ManageElectionVoterRoll));
        $this->assertFalse($electionOperator->hasPermission(Permission::BrowseRoster));
        $this->assertNull($electionOperator->member_id);

        $electionRollOfficer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_ROLL_OFFICER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionRollOfficer->isActivated());
        $this->assertTrue($electionRollOfficer->hasPermission(Permission::ViewElections));
        $this->assertTrue($electionRollOfficer->hasPermission(Permission::ManageElectionVoterRoll));
        $this->assertFalse($electionRollOfficer->hasPermission(Permission::ManageElectionSetup));
        $this->assertFalse($electionRollOfficer->hasPermission(Permission::BrowseRoster));
        $this->assertNull($electionRollOfficer->member_id);

        $electionObserver = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_OBSERVER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionObserver->isActivated());
        $this->assertTrue($electionObserver->hasPermission(Permission::ViewElections));
        $this->assertFalse($electionObserver->hasPermission(Permission::ManageElectionSetup));
        $this->assertFalse($electionObserver->hasPermission(Permission::ManageElectionVoterRoll));
        $this->assertFalse($electionObserver->hasPermission(Permission::ViewElectionParticipation));
        $this->assertFalse($electionObserver->hasPermission(Permission::ViewElectionCounts));
        $this->assertFalse($electionObserver->hasPermission(Permission::ViewElectionInterimCounts));
        $this->assertFalse($electionObserver->hasPermission(Permission::CertifyElectionResults));
        $this->assertFalse($electionObserver->hasPermission(Permission::BrowseRoster));
        $this->assertNull($electionObserver->member_id);

        $electionParticipationOfficer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_PARTICIPATION_OFFICER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionParticipationOfficer->isActivated());
        $this->assertTrue($electionParticipationOfficer->hasPermission(Permission::ViewElectionParticipation));
        $this->assertFalse($electionParticipationOfficer->hasPermission(Permission::ViewElectionCounts));
        $this->assertFalse($electionParticipationOfficer->hasPermission(Permission::ViewElectionInterimCounts));
        $this->assertFalse($electionParticipationOfficer->hasPermission(Permission::CertifyElectionResults));
        $this->assertFalse($electionParticipationOfficer->hasPermission(Permission::ManageElectionSetup));
        $this->assertFalse($electionParticipationOfficer->hasPermission(Permission::ManageElectionVoterRoll));
        $this->assertNull($electionParticipationOfficer->member_id);

        $electionCountsOfficer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_COUNTS_OFFICER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionCountsOfficer->isActivated());
        $this->assertTrue($electionCountsOfficer->hasPermission(Permission::ViewElectionCounts));
        $this->assertFalse($electionCountsOfficer->hasPermission(Permission::ViewElectionParticipation));
        $this->assertFalse($electionCountsOfficer->hasPermission(Permission::ViewElectionInterimCounts));
        $this->assertFalse($electionCountsOfficer->hasPermission(Permission::CertifyElectionResults));
        $this->assertNull($electionCountsOfficer->member_id);

        $electionInterimCountsOfficer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_INTERIM_COUNTS_OFFICER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionInterimCountsOfficer->isActivated());
        $this->assertTrue($electionInterimCountsOfficer->hasPermission(Permission::ViewElectionCounts));
        $this->assertTrue($electionInterimCountsOfficer->hasPermission(Permission::ViewElectionInterimCounts));
        $this->assertFalse($electionInterimCountsOfficer->hasPermission(Permission::ViewElectionParticipation));
        $this->assertFalse($electionInterimCountsOfficer->hasPermission(Permission::CertifyElectionResults));
        $this->assertNull($electionInterimCountsOfficer->member_id);

        $electionCertifier = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_CERTIFIER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionCertifier->isActivated());
        $this->assertTrue($electionCertifier->hasPermission(Permission::CertifyElectionResults));
        $this->assertFalse($electionCertifier->hasPermission(Permission::ViewElectionParticipation));
        $this->assertFalse($electionCertifier->hasPermission(Permission::ViewElectionCounts));
        $this->assertFalse($electionCertifier->hasPermission(Permission::ViewElectionInterimCounts));
        $this->assertFalse($electionCertifier->hasPermission(Permission::ViewElectionArchives));
        $this->assertFalse($electionCertifier->hasPermission(Permission::PreserveElectionArchives));
        $this->assertNull($electionCertifier->member_id);

        $electionArchiveCustodian = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL)
            ->firstOrFail();

        $this->assertTrue($electionArchiveCustodian->isActivated());
        $this->assertTrue($electionArchiveCustodian->hasPermission(Permission::ViewElectionArchives));
        $this->assertTrue($electionArchiveCustodian->hasPermission(Permission::PreserveElectionArchives));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::ViewElections));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::ManageElectionSetup));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::ManageElectionVoterRoll));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::ViewElectionCounts));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::CertifyElectionResults));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::ViewMigrationReconciliation));
        $this->assertFalse($electionArchiveCustodian->hasPermission(Permission::BrowseRoster));
        $this->assertNull($electionArchiveCustodian->member_id);

        $outsider = User::query()
            ->where('email', SyntheticFixtureSeeder::OUTSIDER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($outsider->isActivated());
        $this->assertNull($outsider->member_id);
        $this->assertFalse($outsider->hasPermission(Permission::BrowseRoster));

        $candidate = LegacyIdentityCandidate::query()
            ->where('legacy_source_record_ref', 'syn-ambiguous-9001')
            ->firstOrFail();

        $this->assertNull($candidate->resolved_member_id);

        $this->assertSame(2, Member::query()->count());
        $this->assertSame(33, User::query()->count());
        $this->assertSame(1, LegacyIdentityCandidate::query()->count());
        $this->assertSame(1, FiscalYear::query()->count());
        $this->assertSame(1, FeeSchedule::query()->count());
        $this->assertSame(1, BalanceDefinition::query()->count());
    }

    public function test_seeder_writes_exclusively_to_guarded_explicit_connection_and_never_touches_default_connection(): void
    {
        $approvedDatabase = (string) config('database.connections.pgsql.database');
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [$approvedDatabase]);
        config()->set('database.connections.unapproved_default', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $originalDefault = DB::getDefaultConnection();
        $executedConnections = [];

        DB::listen(static function (QueryExecuted $query) use (&$executedConnections): void {
            $executedConnections[] = $query->connectionName;
        });

        try {
            DB::setDefaultConnection('unapproved_default');

            $seeder = app(SyntheticFixtureSeeder::class);
            $seeder->seed('pgsql');
            $seeder->seed('pgsql');

            $this->assertNotEmpty($executedConnections);
            $this->assertSame(['pgsql'], array_values(array_unique($executedConnections)));
            $this->assertSame(2, Member::on('pgsql')->count());
            $this->assertSame(33, User::on('pgsql')->count());
            $this->assertSame(1, LegacyIdentityCandidate::on('pgsql')->count());
            $this->assertSame(1, FiscalYear::on('pgsql')->count());
            $this->assertSame(1, FeeSchedule::on('pgsql')->count());
            $this->assertSame(1, BalanceDefinition::on('pgsql')->count());

            $staffOperator = User::on('pgsql')
                ->where('email', SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)
                ->firstOrFail();

            $this->assertSame(1, UserPermission::on('pgsql')
                ->where('user_id', $staffOperator->id)
                ->where('permission', Permission::BrowseRoster->value)
                ->count());
        } finally {
            DB::setDefaultConnection($originalDefault);
            DB::purge('unapproved_default');
        }
    }

    public function test_no_public_http_route_exposes_synthetic_fixture_provisioning(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = strtolower($route->uri());
            $name = strtolower((string) $route->getName());

            $this->assertStringNotContainsString('fixture', $uri);
            $this->assertStringNotContainsString('seed', $uri);
            $this->assertStringNotContainsString('fixture', $name);
            $this->assertStringNotContainsString('seed', $name);
        }
    }
}
