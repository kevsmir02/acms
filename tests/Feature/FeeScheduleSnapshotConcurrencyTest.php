<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FeeScheduleSnapshotConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_assessment_assignment_waits_for_fee_schedule_update_and_captures_consistent_post_update_snapshot(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Clara',
            'last_name' => 'Mendoza',
            'standing' => MemberStanding::Active,
        ]);

        $schedule = $this->createRegularAnnualSchedule($regular);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageFinanceAssessments);

        $assignScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Finance\AssignDuesAssessments::class);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $action->execute($actor, [
                'fee_schedule_id' => (int) $argv[2],
                'target_mode' => 'individual',
                'member_id' => (int) $argv[3],
                'member_ids' => [],
                'membership_classification_id' => null,
            ]);
            echo 'ASSIGNED';
        PHP;

        DB::beginTransaction();

        try {
            $lockedSchedule = FeeSchedule::query()
                ->whereKey($schedule->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSchedule->fill([
                'name' => 'Revised Regular Annual Dues FY 2025-2026',
                'nominal_total' => '2000.00',
                'exemption_metadata' => [
                    'ruleLabel' => 'Approved ACMS Waiver',
                    'notes' => 'Applied during concurrent update.',
                    'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
                ],
            ]);
            $lockedSchedule->save();
            $lockedSchedule->components()->delete();

            $process = new Process(
                ['php', '-r', $assignScript, (string) $staff->id, (string) $schedule->id, (string) $member->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $process->setTimeout(20);
            $process->start();

            usleep(300_000);
            $this->assertTrue($process->isRunning(), 'Assessment assignment must wait on the fee schedule FOR SHARE lock.');

            $lockedSchedule->components()->create([
                'component_type' => FeeScheduleComponentType::PmaDues,
                'label' => 'PMA Dues',
                'amount' => '1500.00',
                'is_exempt' => false,
                'sort_order' => 0,
            ]);
            $lockedSchedule->components()->create([
                'component_type' => FeeScheduleComponentType::AcmsDues,
                'label' => 'ACMS Dues',
                'amount' => '0.00',
                'is_exempt' => true,
                'sort_order' => 1,
            ]);
            $lockedSchedule->components()->create([
                'component_type' => FeeScheduleComponentType::MutualAidDues,
                'label' => 'Mutual Aid Dues',
                'amount' => '500.00',
                'is_exempt' => false,
                'sort_order' => 2,
            ]);

            DB::commit();

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
            $this->assertSame('ASSIGNED', trim($process->getOutput()));
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $obligation = Obligation::query()->where('member_id', $member->id)->firstOrFail();

        $expectedBreakdown = [
            [
                'componentType' => FeeScheduleComponentType::PmaDues->value,
                'label' => 'PMA Dues',
                'amount' => '1500.00',
                'isExempt' => false,
                'sortOrder' => 0,
            ],
            [
                'componentType' => FeeScheduleComponentType::AcmsDues->value,
                'label' => 'ACMS Dues',
                'amount' => '0.00',
                'isExempt' => true,
                'sortOrder' => 1,
            ],
            [
                'componentType' => FeeScheduleComponentType::MutualAidDues->value,
                'label' => 'Mutual Aid Dues',
                'amount' => '500.00',
                'isExempt' => false,
                'sortOrder' => 2,
            ],
        ];

        $expectedExemptionBasis = [
            'ruleLabel' => 'Approved ACMS Waiver',
            'notes' => 'Applied during concurrent update.',
            'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
        ];

        $this->assertSame('2000.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame('2000.00', $obligation->original_amount_owed->toDecimalString());
        $this->assertSame('2000.00', $obligation->original_schedule_snapshot['nominalTotal'] ?? null);
        $this->assertSame('Revised Regular Annual Dues FY 2025-2026', $obligation->original_schedule_snapshot['name'] ?? null);
        $this->assertEquals($expectedBreakdown, $obligation->component_breakdown);
        $this->assertEquals($expectedBreakdown, $obligation->original_component_breakdown);
        $this->assertEquals($expectedExemptionBasis, $obligation->exemption_basis);
        $this->assertEquals($expectedExemptionBasis, $obligation->original_exemption_basis);
    }

    public function test_concurrent_assessment_assignment_waits_for_fee_schedule_deactivation_and_refuses_assignment(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Rafael',
            'last_name' => 'Diaz',
            'standing' => MemberStanding::Active,
        ]);

        $schedule = $this->createRegularAnnualSchedule($regular);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageFinanceAssessments);

        $assignScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Finance\AssignDuesAssessments::class);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            try {
                $action->execute($actor, [
                    'fee_schedule_id' => (int) $argv[2],
                    'target_mode' => 'individual',
                    'member_id' => (int) $argv[3],
                    'member_ids' => [],
                    'membership_classification_id' => null,
                ]);
                echo 'ASSIGNED';
            } catch (Illuminate\Validation\ValidationException) {
                echo 'REJECTED';
            }
        PHP;

        DB::beginTransaction();

        try {
            $lockedSchedule = FeeSchedule::query()
                ->whereKey($schedule->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSchedule->is_active = false;
            $lockedSchedule->deactivated_at = now()->utc();
            $lockedSchedule->save();

            $process = new Process(
                ['php', '-r', $assignScript, (string) $staff->id, (string) $schedule->id, (string) $member->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $process->setTimeout(20);
            $process->start();

            usleep(300_000);
            $this->assertTrue($process->isRunning(), 'Assessment assignment must wait on the fee schedule FOR SHARE lock during deactivation.');

            DB::commit();

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
            $this->assertSame('REJECTED', trim($process->getOutput()));
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(0, Obligation::query()->where('member_id', $member->id)->count());
    }

    private function createRegularAnnualSchedule(MembershipClassification $regular): FeeSchedule
    {
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '2900.00',
            'exemption_metadata' => null,
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);

        return $schedule;
    }

    /** @return array<string, string> */
    private function approvedChildEnv(): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'SESSION_DRIVER' => 'database',
            'ACMS_ALLOW_DESTRUCTIVE_TEST_DB' => 'true',
            'ACMS_TEST_DB_ALLOWED_HOSTS' => implode(',', (array) config('acms.test_database.allowed_hosts')),
            'ACMS_TEST_DB_ALLOWED_PORTS' => implode(',', array_map('strval', (array) config('acms.test_database.allowed_ports'))),
            'ACMS_TEST_DB_ALLOWED_DATABASES' => implode(',', (array) config('acms.test_database.allowed_databases')),
            'ACMS_TEST_DB_ALLOWED_USERNAMES' => implode(',', (array) config('acms.test_database.allowed_usernames')),
            'ACMS_ALLOW_SYNTHETIC_FIXTURES' => 'true',
            'ACMS_SYNTHETIC_FIXTURE_HOSTS' => implode(',', (array) config('acms.synthetic_fixtures.allowed_hosts')),
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
        ];
    }
}
