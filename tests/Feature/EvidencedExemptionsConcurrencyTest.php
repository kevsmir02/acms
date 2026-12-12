<?php

namespace Tests\Feature;

use App\Actions\Finance\AssignDuesAssessments;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Enums\SocietyDesignation;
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

class EvidencedExemptionsConcurrencyTest extends TestCase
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

    public function test_concurrent_designation_change_during_previewed_cohort_commit_waits_on_row_lock_and_refuses_stale_assignment_with_zero_writes(): void
    {
        $regular = MembershipClassification::activeDefault();
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $memberA = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Noel',
            'last_name' => 'PastPresA',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $memberB = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Olivia',
            'last_name' => 'PastPresB',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);

        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Past President FY 2025-2026',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $regular->id,
            'target_designation' => SocietyDesignation::PastPresident->value,
            'nominal_total' => '1700.00',
            'exemption_metadata' => [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'ACMS dues exempt.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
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
            'amount' => '0.00',
            'is_exempt' => true,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '200.00',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageFinanceAssessments);

        $preview = app(AssignDuesAssessments::class)->preview([
            'fee_schedule_id' => $schedule->id,
            'target_mode' => 'cohort',
            'member_id' => null,
            'member_ids' => [],
            'membership_classification_id' => $regular->id,
        ]);

        $this->assertTrue($preview['canExecute']);
        $this->assertSame(2, $preview['eligibleMemberCount']);

        $commitScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Finance\AssignDuesAssessments::class);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            try {
                $action->execute($actor, [
                    'fee_schedule_id' => (int) $argv[2],
                    'target_mode' => 'cohort',
                    'member_id' => null,
                    'member_ids' => [],
                    'membership_classification_id' => (int) $argv[3],
                    'preview_fingerprint' => (string) $argv[4],
                    'confirmed_preview' => true,
                ]);
                echo 'ASSIGNED';
            } catch (Illuminate\Validation\ValidationException $exception) {
                echo array_key_exists('preview_fingerprint', $exception->errors()) ? 'STALE_REFUSED' : 'OTHER_ERROR';
            }
        PHP;

        DB::beginTransaction();

        try {
            $lockedMember = Member::query()
                ->whereKey($memberB->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedMember->designations = [
                SocietyDesignation::PastPresident->value,
                SocietyDesignation::Officer->value,
            ];
            $lockedMember->save();

            $process = new Process(
                [
                    'php',
                    '-r',
                    $commitScript,
                    (string) $staff->id,
                    (string) $schedule->id,
                    (string) $regular->id,
                    $preview['previewFingerprint'],
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $process->setTimeout(20);
            $process->start();

            usleep(300_000);
            $this->assertTrue($process->isRunning(), 'Cohort commit must wait on member FOR UPDATE row lock.');

            DB::commit();

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
            $this->assertSame('STALE_REFUSED', trim($process->getOutput()));
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(0, Obligation::query()->whereIn('member_id', [$memberA->id, $memberB->id])->count());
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
