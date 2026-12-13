<?php

namespace Tests\Feature;

use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PrcLicenceVerificationStatus;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffCogsEligibilityWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorization_enforces_explicit_cogs_permissions_and_denies_other_actors(): void
    {
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $member = Member::factory()->create(['prc_number' => '0094101']);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewCogsEligibility);

        $verifier = User::factory()->create();
        $verifier->grantPermission(Permission::ViewCogsEligibility);
        $verifier->grantPermission(Permission::VerifyPrcLicenceEvidence);

        $pmaOnlyStaff = User::factory()->create();
        $pmaOnlyStaff->grantPermission(Permission::ViewPmaRemittanceFilings);

        $rosterOnlyStaff = User::factory()->create();
        $rosterOnlyStaff->grantPermission(Permission::BrowseRoster);

        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create();

        $this->assertSame('staff.cogs.eligibility.index', $viewer->permittedHomeRouteName());
        $this->assertSame('COGS Eligibility', $viewer->permittedHomeLabel());

        $this->actingAs($viewer)
            ->get(route('staff.cogs.eligibility.index', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/cogs/eligibility/index')
                ->where('auth.account.canViewCogsEligibility', true)
                ->where('auth.account.canVerifyPrcLicenceEvidence', false)
            );

        $this->actingAs($viewer)
            ->get(route('staff.cogs.eligibility.show', ['member' => $member->id, 'fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/cogs/eligibility/show')
                ->where('evaluation.member.id', (string) $member->id)
            );

        $this->actingAs($viewer)
            ->post(route('staff.cogs.members.prc-verifications.store', ['member' => $member->id]), [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '2028-06-30',
                'evidence_source' => 'PRC LERIS Online Verification',
                'external_evidence_reference' => 'UNAUTHORIZED-ATTEMPT',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('prc_licence_verifications', 0);

        foreach ([$pmaOnlyStaff, $rosterOnlyStaff, $memberUser, $outsider] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->get(route('staff.cogs.eligibility.index'))
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->get(route('staff.cogs.eligibility.show', ['member' => $member->id]))
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->post(route('staff.cogs.members.prc-verifications.store', ['member' => $member->id]), [
                    'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                    'verified_expiry_date' => '2028-06-30',
                    'evidence_source' => 'PRC LERIS Online Verification',
                    'external_evidence_reference' => 'DENIED-ATTEMPT',
                ])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('prc_licence_verifications', 0);

        $this->actingAs($verifier)
            ->get(route('staff.cogs.eligibility.show', ['member' => $member->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.account.canViewCogsEligibility', true)
                ->where('auth.account.canVerifyPrcLicenceEvidence', true)
            );
    }

    public function test_authorized_staff_can_record_prc_verification_and_observe_live_clearance_without_mutating_profile_date(): void
    {
        $verifier = User::factory()->create(['email' => 'cogs.verifier@synthetic.acms.test']);
        $verifier->grantPermission(Permission::ViewCogsEligibility);
        $verifier->grantPermission(Permission::VerifyPrcLicenceEvidence);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0094102',
            'licence_expiry_date' => '2027-01-15',
        ]);

        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Regular Annual Dues FY 2025-2026',
            'nominal_total' => '2900.00',
        ]);
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $schedule->id,
            'assigned_by_user_id' => $verifier->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);
        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $verifier->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);
        PaymentSubmissionObligation::create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $verifier->id,
            'decided_by_user_id' => $verifier->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $this->actingAs($verifier)
            ->get(route('staff.cogs.eligibility.show', ['member' => $member->id, 'fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('evaluation.overallStatus', 'not_eligible')
                ->where('evaluation.findings.4.code', 'verified_prc_licence')
                ->where('evaluation.findings.4.state', 'unsatisfied')
                ->where('evaluation.findings.4.reasonCode', 'prc_unverified')
            );

        $this->actingAs($verifier)
            ->post(route('staff.cogs.members.prc-verifications.store', ['member' => $member->id]), [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '2029-05-31',
                'verified_prc_number' => '0094102',
                'evidence_source' => 'PRC LERIS Online Verification',
                'external_evidence_reference' => 'LERIS-SYN-2026-4102',
                'verification_notes' => 'Staff-only internal check note: LERIS lookup matched ID card.',
                'idempotency_key' => 'prc-http-key-4102',
                'fiscal_year_id' => $fiscalYear->id,
            ])
            ->assertRedirect(route('staff.cogs.eligibility.show', [
                'member' => $member->id,
                'fiscal_year' => $fiscalYear->id,
            ]))
            ->assertSessionHas('status', 'Verified PRC licence evidence recorded.');

        $member->refresh();
        $this->assertSame('2027-01-15', $member->licence_expiry_date?->toDateString());

        $this->actingAs($verifier)
            ->post(route('staff.cogs.members.prc-verifications.store', ['member' => $member->id]), [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '2029-05-31',
                'verified_prc_number' => '0094102',
                'evidence_source' => 'PRC LERIS Online Verification',
                'external_evidence_reference' => 'LERIS-SYN-2026-4102',
                'verification_notes' => 'Staff-only internal check note: LERIS lookup matched ID card.',
                'idempotency_key' => 'prc-http-key-4102',
                'fiscal_year_id' => $fiscalYear->id,
            ])
            ->assertRedirect(route('staff.cogs.eligibility.show', [
                'member' => $member->id,
                'fiscal_year' => $fiscalYear->id,
            ]))
            ->assertSessionHas('status', 'Matching PRC licence verification was already recorded.');

        $this->assertSame(1, PrcLicenceVerification::query()->where('member_id', $member->id)->count());

        $this->actingAs($verifier)
            ->get(route('staff.cogs.eligibility.show', ['member' => $member->id, 'fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('evaluation.overallStatus', 'cleared')
                ->where('evaluation.isEligible', true)
                ->where('evaluation.findings.4.state', 'satisfied')
                ->where('evaluation.latestPrcVerification.verifiedByEmail', 'cogs.verifier@synthetic.acms.test')
                ->where('evaluation.latestPrcVerification.externalEvidenceReference', 'LERIS-SYN-2026-4102')
                ->where('evaluation.latestPrcVerification.verificationNotes', 'Staff-only internal check note: LERIS lookup matched ID card.')
            );
    }

    public function test_prc_verification_validation_failures_leave_database_unchanged(): void
    {
        $verifier = User::factory()->create();
        $verifier->grantPermission(Permission::ViewCogsEligibility);
        $verifier->grantPermission(Permission::VerifyPrcLicenceEvidence);

        $member = Member::factory()->create();

        $this->actingAs($verifier)
            ->post(route('staff.cogs.members.prc-verifications.store', ['member' => $member->id]), [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '',
                'evidence_source' => '   ',
                'external_evidence_reference' => '',
            ])
            ->assertSessionHasErrors([
                'verified_expiry_date',
                'evidence_source',
                'external_evidence_reference',
            ]);

        $this->assertDatabaseCount('prc_licence_verifications', 0);
    }

    public function test_synthetic_fixture_seeder_provisions_scoped_cogs_staff_accounts(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $viewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($viewer->hasPermission(Permission::ViewCogsEligibility));
        $this->assertFalse($viewer->hasPermission(Permission::VerifyPrcLicenceEvidence));
        $this->assertFalse($viewer->hasPermission(Permission::BrowseRoster));

        $verifier = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_PRC_VERIFIER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($verifier->hasPermission(Permission::ViewCogsEligibility));
        $this->assertTrue($verifier->hasPermission(Permission::VerifyPrcLicenceEvidence));
        $this->assertFalse($verifier->hasPermission(Permission::BrowseRoster));
    }
}
