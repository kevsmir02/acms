<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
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

class ObligationQ17ConcurrencyTest extends TestCase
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

    public function test_concurrent_classification_change_waits_for_assessment_member_lock_and_flags_newly_assigned_assessment(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'designations' => [],
        ]);

        $schedule = $this->createRegularAnnualSchedule($regular);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageMembers);
        $staff->grantPermission(Permission::ManageFinanceAssessments);

        $updateScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Members\UpdateMemberByStaff::class);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $member = App\Models\Member::query()->findOrFail((int) $argv[2]);
            $action->execute(
                $actor,
                $member,
                [
                    'first_name' => $member->first_name,
                    'last_name' => $member->last_name,
                    'membership_classification_id' => (int) $argv[3],
                    'designations' => [],
                    'standing' => 'active',
                ],
                'SYN-CONC-Q17-01',
                'Concurrent approved classification update.',
            );
        PHP;

        DB::beginTransaction();

        try {
            $lockedMember = Member::query()
                ->whereKey($member->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            $obligation = Obligation::factory()->create([
                'member_id' => $lockedMember->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $schedule->fiscal_year_id,
                'fee_schedule_id' => $schedule->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
            ]);

            $process = new Process(
                ['php', '-r', $updateScript, (string) $staff->id, (string) $member->id, (string) $life->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $process->setTimeout(20);
            $process->start();

            usleep(300_000);
            $this->assertTrue($process->isRunning(), 'Classification update must wait on the member FOR UPDATE lock.');

            DB::commit();

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $member->refresh();
        $obligation->refresh();

        $this->assertSame($life->id, $member->membership_classification_id);
        $this->assertTrue($obligation->needs_review);
        $this->assertNotNull($obligation->review_flagged_at);
        $this->assertSame('2900.00', $obligation->amount_owed->toDecimalString());
    }

    public function test_concurrent_assessment_assignment_waits_for_classification_change_lock_and_reads_updated_classification(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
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
            } catch (Illuminate\Validation\ValidationException $exception) {
                echo 'REJECTED';
            }
        PHP;

        DB::beginTransaction();

        try {
            $lockedMember = Member::query()
                ->whereKey($member->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            $lockedMember->membership_classification_id = $life->id;
            $lockedMember->membership_classification = $life->name;
            $lockedMember->save();

            $process = new Process(
                ['php', '-r', $assignScript, (string) $staff->id, (string) $schedule->id, (string) $member->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $process->setTimeout(20);
            $process->start();

            usleep(300_000);
            $this->assertTrue($process->isRunning(), 'Assessment assignment must wait on the member FOR UPDATE lock.');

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
