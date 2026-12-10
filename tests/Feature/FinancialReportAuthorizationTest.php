<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialReportAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_report_routes_deny_guests_members_outsiders_and_staff_without_reports_permission(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SEC-1001',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageMembers);
        $otherStaff->grantPermission(Permission::ManageFinanceSchedules);
        $otherStaff->grantPermission(Permission::ManageFinanceAssessments);
        $otherStaff->grantPermission(Permission::VerifyPayments);
        $otherStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
            'submitted_at' => CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'),
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_at' => CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'),
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $reportUrls = [
            '/staff/finance/reports',
            '/staff/finance/reports/recorded-activity?month=2026-06',
            '/staff/finance/reports/verified-collections?month=2026-06',
            '/staff/finance/reports/outstanding?month=2026-06',
        ];

        foreach ($reportUrls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach ([$memberUser, $outsider, $otherStaff] as $unauthorized) {
            foreach ($reportUrls as $url) {
                $this->actingAs($unauthorized)
                    ->get($url)
                    ->assertForbidden()
                    ->assertDontSee('PMA-SEC-1001')
                    ->assertDontSee('2900.00');
            }
        }
    }

    public function test_reports_only_operator_lands_on_verified_collections_and_synthetic_seeder_provisions_reports_staff(): void
    {
        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $reportsOperator = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_REPORTS_EMAIL)
            ->firstOrFail();

        $this->assertTrue($reportsOperator->hasPermission(Permission::ViewFinancialReports));
        $this->assertFalse($reportsOperator->hasPermission(Permission::BrowseRoster));
        $this->assertFalse($reportsOperator->hasPermission(Permission::VerifyPayments));
        $this->assertFalse($reportsOperator->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertFalse($reportsOperator->hasPermission(Permission::ManageFinanceSchedules));
        $this->assertSame('staff.finance.reports.verified-collections', $reportsOperator->defaultHomeRouteName());

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_FINANCE_REPORTS_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/finance/reports/verified-collections');

        $this->actingAs($reportsOperator)
            ->get('/')
            ->assertRedirect('/staff/finance/reports/verified-collections');

        $this->actingAs($reportsOperator)
            ->get('/staff/finance/reports')
            ->assertRedirect('/staff/finance/reports/verified-collections');

        $this->actingAs($reportsOperator)
            ->get('/staff/finance/reports/recorded-activity?month=2026-06')
            ->assertOk();

        $this->actingAs($reportsOperator)
            ->get('/staff/finance/reports/verified-collections?month=2026-06')
            ->assertOk();

        $this->actingAs($reportsOperator)
            ->get('/staff/finance/reports/outstanding?month=2026-06')
            ->assertOk();
    }
}
