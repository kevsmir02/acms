<?php

namespace App\Support\SyntheticFixtures;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SyntheticFixtureSeeder
{
    public const string DEFAULT_PASSWORD = 'AcmsSynthetic!2026';

    public const string PRIMARY_MEMBER_EMAIL = 'member.santos@synthetic.acms.test';

    public const string SECOND_MEMBER_EMAIL = 'member.reyes@synthetic.acms.test';

    public const string STAFF_OPERATOR_EMAIL = 'staff.roster@synthetic.acms.test';

    public const string STAFF_CLASSIFICATIONS_EMAIL = 'staff.classifications@synthetic.acms.test';

    public const string STAFF_MEMBERS_EMAIL = 'staff.members@synthetic.acms.test';

    public const string STAFF_ACCOUNTS_HELPER_EMAIL = 'staff.accounts.helper@synthetic.acms.test';

    public const string STAFF_FINANCE_SCHEDULES_EMAIL = 'staff.finance@synthetic.acms.test';

    public const string STAFF_FINANCE_ASSESSMENTS_EMAIL = 'staff.assessments@synthetic.acms.test';

    public const string STAFF_PAYMENT_VERIFIER_EMAIL = 'staff.verifier@synthetic.acms.test';

    public const string STAFF_FINANCE_CORRECTIONS_EMAIL = 'staff.finance.corrections@synthetic.acms.test';

    public const string STAFF_PAYMENT_SUBMITTER_EMAIL = 'staff.onbehalf@synthetic.acms.test';

    public const string STAFF_FINANCE_REPORTS_EMAIL = 'staff.reports@synthetic.acms.test';

    public const string STAFF_RECONCILIATION_VIEWER_EMAIL = 'staff.reconciliation.viewer@synthetic.acms.test';

    public const string STAFF_RECONCILIATION_REVIEWER_EMAIL = 'staff.reconciliation@synthetic.acms.test';

    public const string STAFF_PMA_FILING_RECORDER_EMAIL = 'staff.pma.filings@synthetic.acms.test';

    public const string STAFF_PMA_FILING_REVIEWER_EMAIL = 'staff.pma.reviewer@synthetic.acms.test';

    public const string STAFF_PMA_RETURNED_CONTROLS_EMAIL = 'staff.pma.controls@synthetic.acms.test';

    public const string STAFF_PMA_RETURNED_CONTROLS_VIEWER_EMAIL = 'staff.pma.controls.viewer@synthetic.acms.test';

    public const string STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL = 'staff.cogs.viewer@synthetic.acms.test';

    public const string STAFF_COGS_PRC_VERIFIER_EMAIL = 'staff.cogs.verifier@synthetic.acms.test';

    public const string STAFF_COGS_ISSUER_EMAIL = 'staff.cogs.issuer@synthetic.acms.test';

    public const string STAFF_COGS_RELEASER_EMAIL = 'staff.cogs.releaser@synthetic.acms.test';

    public const string STAFF_COGS_AUTHORITY_EMAIL = 'staff.cogs.authority@synthetic.acms.test';

    public const string STAFF_COGS_BATCH_ISSUER_EMAIL = 'staff.cogs.batch.issuer@synthetic.acms.test';

    public const string STAFF_ELECTION_OPERATOR_EMAIL = 'staff.elections@synthetic.acms.test';

    public const string STAFF_ELECTION_ROLL_OFFICER_EMAIL = 'staff.elections.roll@synthetic.acms.test';

    public const string STAFF_ELECTION_OBSERVER_EMAIL = 'staff.elections.viewer@synthetic.acms.test';

    public const string STAFF_ELECTION_PARTICIPATION_OFFICER_EMAIL = 'staff.elections.participation@synthetic.acms.test';

    public const string STAFF_ELECTION_COUNTS_OFFICER_EMAIL = 'staff.elections.counts@synthetic.acms.test';

    public const string STAFF_ELECTION_INTERIM_COUNTS_OFFICER_EMAIL = 'staff.elections.interim@synthetic.acms.test';

    public const string STAFF_ELECTION_CERTIFIER_EMAIL = 'staff.elections.certifier@synthetic.acms.test';

    public const string STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL = 'staff.elections.archive.custodian@synthetic.acms.test';

    public const string OUTSIDER_EMAIL = 'outsider.unlinked@synthetic.acms.test';

    public const string LEGACY_DATASET = 'synthetic-legacy-2026-12';

    public const string LEGACY_COLLECTION = 'legacy_members';

    public function __construct(
        private readonly SyntheticFixtureGuard $guard,
    ) {}

    public function seed(?string $connection = null): void
    {
        $connectionName = $this->guard->assertSafeToSeed($connection);

        DB::connection($connectionName)->transaction(function () use ($connectionName): void {
            $regularClassification = MembershipClassification::activeDefault($connectionName);

            $lifePastPresidentClassification = $this->ensureClassification(
                $connectionName,
                'Life Member - Past President',
                'Historical synthetic classification preserved for past president members.',
            );

            $this->ensureClassification(
                $connectionName,
                'Life Member',
                'Society members conferred lifetime membership status.',
            );

            $this->ensureClassification(
                $connectionName,
                'Associate Member',
                'Non-default synthetic classification for active associate physicians.',
            );

            $primaryMember = Member::on($connectionName)->updateOrCreate(
                [
                    'legacy_source_dataset' => self::LEGACY_DATASET,
                    'legacy_source_collection' => self::LEGACY_COLLECTION,
                    'legacy_source_record_ref' => 'syn-member-1001',
                ],
                [
                    'first_name' => 'Elena',
                    'middle_name' => 'Cruz',
                    'last_name' => 'Santos',
                    'pma_number' => 'PMA-SYN-1001',
                    'prc_number' => '0091001',
                    'contact_email' => 'elena.santos.contact@synthetic.acms.test',
                    'phone' => '+63 917 555 0101',
                    'mailing_address' => '101 Synthetic Medical Plaza, Angeles City, Pampanga',
                    'birth_date' => '1978-04-12',
                    'field_of_practice' => 'Internal Medicine',
                    'licence_expiry_date' => '2028-04-12',
                    'membership_classification_id' => $lifePastPresidentClassification->id,
                    'membership_classification' => $lifePastPresidentClassification->name,
                    'historical_classification' => 'Life Member - Past President',
                    'designations' => ['Past President'],
                ],
            );

            User::on($connectionName)->updateOrCreate(
                ['email' => self::PRIMARY_MEMBER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => $primaryMember->id,
                ],
            );

            $secondMember = Member::on($connectionName)->updateOrCreate(
                [
                    'legacy_source_dataset' => self::LEGACY_DATASET,
                    'legacy_source_collection' => self::LEGACY_COLLECTION,
                    'legacy_source_record_ref' => 'syn-member-1002',
                ],
                [
                    'first_name' => 'Marco',
                    'middle_name' => 'Dizon',
                    'last_name' => 'Reyes',
                    'pma_number' => 'PMA-SYN-1002',
                    'prc_number' => '0091002',
                    'contact_email' => 'marco.reyes.contact@synthetic.acms.test',
                    'phone' => '+63 918 555 0102',
                    'mailing_address' => '202 Synthetic Clinic Avenue, Angeles City, Pampanga',
                    'birth_date' => '1983-09-25',
                    'field_of_practice' => 'Pediatrics',
                    'licence_expiry_date' => '2027-09-25',
                    'membership_classification_id' => $regularClassification->id,
                    'membership_classification' => $regularClassification->name,
                    'historical_classification' => 'Regular Member',
                    'designations' => ['Past President', 'Officer'],
                ],
            );

            User::on($connectionName)->updateOrCreate(
                ['email' => self::SECOND_MEMBER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => $secondMember->id,
                ],
            );

            $staffOperator = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_OPERATOR_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $staffOperator->setConnection($connectionName);
            $staffOperator->grantPermission(Permission::BrowseRoster);

            $classificationsManager = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_CLASSIFICATIONS_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $classificationsManager->setConnection($connectionName);
            $classificationsManager->grantPermission(Permission::BrowseRoster);
            $classificationsManager->grantPermission(Permission::ManageClassifications);

            $membersManager = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_MEMBERS_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $membersManager->setConnection($connectionName);
            $membersManager->grantPermission(Permission::BrowseRoster);
            $membersManager->grantPermission(Permission::ManageMembers);
            $membersManager->grantPermission(Permission::ProvisionAccounts);

            $accountsHelper = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ACCOUNTS_HELPER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $accountsHelper->setConnection($connectionName);
            $accountsHelper->grantPermission(Permission::BrowseRoster);
            $accountsHelper->grantPermission(Permission::AssistAccountAccess);

            $financeSchedulesManager = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_FINANCE_SCHEDULES_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $financeSchedulesManager->setConnection($connectionName);
            $financeSchedulesManager->grantPermission(Permission::ManageFinanceSchedules);

            $financeAssessmentsManager = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_FINANCE_ASSESSMENTS_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $financeAssessmentsManager->setConnection($connectionName);
            $financeAssessmentsManager->grantPermission(Permission::BrowseRoster);
            $financeAssessmentsManager->grantPermission(Permission::ManageFinanceAssessments);

            $paymentVerifier = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_PAYMENT_VERIFIER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $paymentVerifier->setConnection($connectionName);
            $paymentVerifier->grantPermission(Permission::VerifyPayments);

            $financeCorrectionsOfficer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_FINANCE_CORRECTIONS_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $financeCorrectionsOfficer->setConnection($connectionName);
            $financeCorrectionsOfficer->grantPermission(Permission::CorrectPaidAllocations);

            $paymentSubmitter = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_PAYMENT_SUBMITTER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $paymentSubmitter->setConnection($connectionName);
            $paymentSubmitter->grantPermission(Permission::SubmitPaymentsOnBehalf);

            $financeReportsOperator = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_FINANCE_REPORTS_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $financeReportsOperator->setConnection($connectionName);
            $financeReportsOperator->grantPermission(Permission::ViewFinancialReports);

            $reconciliationViewer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_RECONCILIATION_VIEWER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $reconciliationViewer->setConnection($connectionName);
            $reconciliationViewer->grantPermission(Permission::ViewMigrationReconciliation);

            $reconciliationReviewer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_RECONCILIATION_REVIEWER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $reconciliationReviewer->setConnection($connectionName);
            $reconciliationReviewer->grantPermission(Permission::ViewMigrationReconciliation);
            $reconciliationReviewer->grantPermission(Permission::RecordMigrationDispositions);

            $pmaFilingRecorder = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_PMA_FILING_RECORDER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $pmaFilingRecorder->setConnection($connectionName);
            $pmaFilingRecorder->grantPermission(Permission::ViewPmaRemittanceFilings);
            $pmaFilingRecorder->grantPermission(Permission::RecordPmaRemittanceFilings);
            $pmaFilingRecorder->grantPermission(Permission::LinkCogsControlNumberRequests);

            $pmaFilingReviewer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_PMA_FILING_REVIEWER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $pmaFilingReviewer->setConnection($connectionName);
            $pmaFilingReviewer->grantPermission(Permission::ViewPmaRemittanceFilings);

            $pmaReturnedControlsRecorder = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_PMA_RETURNED_CONTROLS_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $pmaReturnedControlsRecorder->setConnection($connectionName);
            $pmaReturnedControlsRecorder->grantPermission(Permission::ViewReturnedControlNumbers);
            $pmaReturnedControlsRecorder->grantPermission(Permission::RecordReturnedControlNumbers);

            $pmaReturnedControlsViewer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_PMA_RETURNED_CONTROLS_VIEWER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $pmaReturnedControlsViewer->setConnection($connectionName);
            $pmaReturnedControlsViewer->grantPermission(Permission::ViewReturnedControlNumbers);

            $cogsEligibilityViewer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $cogsEligibilityViewer->setConnection($connectionName);
            $cogsEligibilityViewer->grantPermission(Permission::ViewCogsEligibility);

            $cogsPrcVerifier = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_COGS_PRC_VERIFIER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $cogsPrcVerifier->setConnection($connectionName);
            $cogsPrcVerifier->grantPermission(Permission::ViewCogsEligibility);
            $cogsPrcVerifier->grantPermission(Permission::VerifyPrcLicenceEvidence);

            $cogsIssuer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_COGS_ISSUER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $cogsIssuer->setConnection($connectionName);
            $cogsIssuer->grantPermission(Permission::ViewCogsCertificates);
            $cogsIssuer->grantPermission(Permission::IssueCogsCertificates);
            $cogsIssuer->grantPermission(Permission::ViewCogsEligibility);
            $cogsIssuer->grantPermission(Permission::ViewReturnedControlNumbers);

            $cogsReleaser = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_COGS_RELEASER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $cogsReleaser->setConnection($connectionName);
            $cogsReleaser->grantPermission(Permission::ViewCogsCertificates);
            $cogsReleaser->grantPermission(Permission::ReleaseCogsCertificates);
            $cogsReleaser->grantPermission(Permission::ViewCogsEligibility);

            $cogsAuthority = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_COGS_AUTHORITY_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $cogsAuthority->setConnection($connectionName);
            $cogsAuthority->grantPermission(Permission::ViewCogsCertificates);
            $cogsAuthority->grantPermission(Permission::IssueCogsCertificates);
            $cogsAuthority->grantPermission(Permission::ReleaseCogsCertificates);
            $cogsAuthority->grantPermission(Permission::RecordCogsCertificateDispositions);
            $cogsAuthority->grantPermission(Permission::ViewCogsEligibility);
            $cogsAuthority->grantPermission(Permission::ViewReturnedControlNumbers);

            $cogsBatchIssuer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_COGS_BATCH_ISSUER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $cogsBatchIssuer->setConnection($connectionName);
            $cogsBatchIssuer->grantPermission(Permission::ViewReturnedControlNumbers);
            $cogsBatchIssuer->grantPermission(Permission::RecordReturnedControlNumbers);
            $cogsBatchIssuer->grantPermission(Permission::ViewCogsCertificates);
            $cogsBatchIssuer->grantPermission(Permission::IssueCogsCertificates);
            $cogsBatchIssuer->grantPermission(Permission::ViewCogsEligibility);

            $electionOperator = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_OPERATOR_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionOperator->setConnection($connectionName);
            $electionOperator->grantPermission(Permission::ViewElections);
            $electionOperator->grantPermission(Permission::ManageElectionSetup);

            $electionRollOfficer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_ROLL_OFFICER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionRollOfficer->setConnection($connectionName);
            $electionRollOfficer->grantPermission(Permission::ViewElections);
            $electionRollOfficer->grantPermission(Permission::ManageElectionVoterRoll);

            $electionObserver = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_OBSERVER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionObserver->setConnection($connectionName);
            $electionObserver->grantPermission(Permission::ViewElections);

            $electionParticipationOfficer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_PARTICIPATION_OFFICER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionParticipationOfficer->setConnection($connectionName);
            $electionParticipationOfficer->grantPermission(Permission::ViewElectionParticipation);

            $electionCountsOfficer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_COUNTS_OFFICER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionCountsOfficer->setConnection($connectionName);
            $electionCountsOfficer->grantPermission(Permission::ViewElectionCounts);

            $electionInterimCountsOfficer = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_INTERIM_COUNTS_OFFICER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionInterimCountsOfficer->setConnection($connectionName);
            $electionInterimCountsOfficer->grantPermission(Permission::ViewElectionCounts);
            $electionInterimCountsOfficer->grantPermission(Permission::ViewElectionInterimCounts);

            $electionCertifier = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_CERTIFIER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionCertifier->setConnection($connectionName);
            $electionCertifier->grantPermission(Permission::CertifyElectionResults);

            $electionArchiveCustodian = User::on($connectionName)->updateOrCreate(
                ['email' => self::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );
            $electionArchiveCustodian->setConnection($connectionName);
            $electionArchiveCustodian->grantPermission(Permission::ViewElectionArchives);
            $electionArchiveCustodian->grantPermission(Permission::PreserveElectionArchives);

            $fiscalYear = FiscalYear::on($connectionName)->firstOrCreate(
                ['starts_on' => '2025-06-01'],
                [
                    'label' => 'FY 2025-2026',
                    'ends_on' => '2026-05-31',
                ],
            );

            $feeSchedule = FeeSchedule::on($connectionName)->updateOrCreate(
                [
                    'name' => 'Synthetic Regular Annual Dues',
                    'fiscal_year_id' => $fiscalYear->id,
                ],
                [
                    'description' => 'Synthetic annual dues schedule for Regular Member fixtures.',
                    'kind' => FeeScheduleKind::AnnualDues,
                    'membership_classification_id' => $regularClassification->id,
                    'nominal_total' => '2900.00',
                    'exemption_metadata' => null,
                    'is_active' => true,
                    'deactivated_at' => null,
                ],
            );

            $seedComponents = [
                ['type' => FeeScheduleComponentType::PmaDues, 'label' => 'PMA Dues', 'amount' => '1500.00', 'sort_order' => 0],
                ['type' => FeeScheduleComponentType::AcmsDues, 'label' => 'ACMS Dues', 'amount' => '900.00', 'sort_order' => 1],
                ['type' => FeeScheduleComponentType::MutualAidDues, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'sort_order' => 2],
            ];

            foreach ($seedComponents as $component) {
                FeeScheduleComponent::on($connectionName)->updateOrCreate(
                    [
                        'fee_schedule_id' => $feeSchedule->id,
                        'component_type' => $component['type']->value,
                    ],
                    [
                        'label' => $component['label'],
                        'amount' => $component['amount'],
                        'is_exempt' => false,
                        'sort_order' => $component['sort_order'],
                    ],
                );
            }

            $existingBalance = BalanceDefinition::findByCanonicalTitle('Synthetic Historical Dues Arrears', $connectionName);

            if ($existingBalance === null) {
                BalanceDefinition::on($connectionName)->create([
                    'title' => 'Synthetic Historical Dues Arrears',
                    'description' => 'Synthetic category for pre-cutover unpaid dues balances.',
                    'is_active' => true,
                    'deactivated_at' => null,
                ]);
            }

            User::on($connectionName)->updateOrCreate(
                ['email' => self::OUTSIDER_EMAIL],
                [
                    'password' => self::DEFAULT_PASSWORD,
                    'email_verified_at' => now(),
                    'activated_at' => now(),
                    'member_id' => null,
                ],
            );

            LegacyIdentityCandidate::on($connectionName)->updateOrCreate(
                [
                    'legacy_source_dataset' => self::LEGACY_DATASET,
                    'legacy_source_collection' => self::LEGACY_COLLECTION,
                    'legacy_source_record_ref' => 'syn-ambiguous-9001',
                ],
                [
                    'first_name' => 'Elena',
                    'middle_name' => 'C.',
                    'last_name' => 'Santos',
                    'pma_number' => 'PMA-SYN-1001',
                    'prc_number' => '0091001',
                    'recorded_classification' => 'Regular Member',
                    'resolved_member_id' => null,
                ],
            );
        });
    }

    private function ensureClassification(
        string $connectionName,
        string $name,
        string $description,
    ): MembershipClassification {
        $existing = MembershipClassification::findByCanonicalName($name, $connectionName);

        if ($existing !== null) {
            return $existing;
        }

        return MembershipClassification::on($connectionName)->create([
            'name' => $name,
            'description' => $description,
            'is_active' => true,
            'is_default' => false,
        ]);
    }
}
