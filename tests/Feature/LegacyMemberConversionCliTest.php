<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyMemberConversionCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_converts_approved_members_into_usable_roster_holds_unresolved_identities_and_imports_no_credentials_or_contact_verification(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h2@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $rosterStaff = User::factory()->create(['email' => 'roster.h2@synthetic.acms.test']);
        $rosterStaff->grantPermission(Permission::BrowseRoster);
        $rosterStaff->grantPermission(Permission::ProvisionAccounts);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();

        $usersCountBefore = User::query()->count();
        $verificationDecisionsBefore = AccountVerificationDecision::query()->count();
        $handoffTokensBefore = AccountHandoffToken::query()->count();

        $capturedLogs = [];
        Log::listen(static function (object $messageLogged) use (&$capturedLogs): void {
            $capturedLogs[] = json_encode($messageLogged, JSON_THROW_ON_ERROR);
        });

        $exitCode = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-AUTH-2026-01',
            '--mapping-version' => 'members-v1',
            '--expected-sha256' => $batch->source_sha256,
        ]);
        $cliOutput = Artisan::output();

        $this->assertSame(0, $exitCode, $cliOutput);

        $run = LegacyConversionRun::query()->sole();
        $this->assertSame($batch->id, $run->batch_id);
        $this->assertSame(LegacyConversionScope::Members, $run->conversion_scope);
        $this->assertSame('members-v1', $run->mapping_version);
        $this->assertTrue($run->is_synthetic);
        $this->assertSame($batch->dataset_id, $run->source_dataset_id);
        $this->assertSame($batch->source_sha256, $run->source_sha256);
        $this->assertSame('SYN-H2-AUTH-2026-01', $run->authorization_reference);
        $this->assertSame($operator->id, $run->initiated_by_user_id);
        $this->assertSame(LegacyConversionRunStatus::Completed, $run->status);
        $this->assertSame(9, $run->total_units_count);
        $this->assertSame(3, $run->converted_units_count);
        $this->assertSame(0, $run->reused_units_count);
        $this->assertSame(6, $run->held_units_count);
        $this->assertSame(0, $run->excluded_units_count);
        $this->assertSame(0, $run->failed_units_count);
        $this->assertNotNull($run->completed_at);

        $this->assertSame(3, Member::query()->count());
        $this->assertSame($usersCountBefore, User::query()->count());
        $this->assertSame($verificationDecisionsBefore, AccountVerificationDecision::query()->count());
        $this->assertSame($handoffTokensBefore, AccountHandoffToken::query()->count());

        $alpha = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $this->assertSame('Sample', $alpha->first_name);
        $this->assertSame('A', $alpha->middle_name);
        $this->assertSame('Alpha', $alpha->last_name);
        $this->assertSame('SYN-PMA-0101', $alpha->pma_number);
        $this->assertSame('SYN-PRC-0101', $alpha->prc_number);
        $this->assertSame('1980-04-15', $alpha->birth_date?->toDateString());
        $this->assertSame('Regular Member', $alpha->membership_classification);
        $this->assertSame('Regular Member', $alpha->historical_classification);
        $this->assertSame([], $alpha->designations);
        $this->assertSame(MemberStanding::Active, $alpha->standing);

        $zeta = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', '106')
            ->sole();
        $this->assertNull($zeta->pma_number);
        $this->assertSame('SYN-PRC-0106', $zeta->prc_number);
        $this->assertSame('Regular Member', $zeta->membership_classification);
        $this->assertSame('Regular Member', $zeta->historical_classification);
        $this->assertSame(MemberStanding::Active, $zeta->standing);

        $eta = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', '107')
            ->sole();
        $this->assertNull($eta->pma_number);
        $this->assertSame('SYN-PRC-0107', $eta->prc_number);
        $this->assertSame('Life Member', $eta->membership_classification);
        $this->assertSame('Life Member', $eta->historical_classification);
        $this->assertSame(MemberStanding::Active, $eta->standing);

        $lifeClassification = MembershipClassification::findByCanonicalName('Life Member');
        $this->assertNotNull($lifeClassification);
        $this->assertSame($lifeClassification->id, $eta->membership_classification_id);

        $stagedAlpha = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $this->assertSame(LegacyConversionState::Converted, $stagedAlpha->conversion_state);
        $this->assertSame('member', $stagedAlpha->converted_target_type);
        $this->assertSame($alpha->id, $stagedAlpha->converted_target_id);

        $heldRefs = LegacyConversionUnit::query()
            ->where('conversion_run_id', $run->id)
            ->where('status', LegacyConversionUnitStatus::Held)
            ->orderBy('legacy_source_record_ref')
            ->pluck('legacy_source_record_ref')
            ->all();
        $this->assertSame(['102', '103', '104', '105', '108', '109'], $heldRefs);

        $this->assertSame(
            6,
            LegacyIdentityCandidate::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->whereNull('resolved_member_id')
                ->count(),
        );

        $this->assertSame(3, $batch->fresh()?->converted_record_count);

        $this->actingAs($rosterStaff)
            ->get('/staff/members')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/index')
                ->where('pagination.total', 3)
            );

        $this->actingAs($rosterStaff)
            ->get('/staff/members/'.$eta->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('member.fullName', 'Sample Eta')
                ->where('member.membershipClassification', 'Life Member')
                ->where('member.historicalClassification', 'Life Member')
                ->where('member.standing', 'active')
                ->where('accountProvisioning.hasSignInAccount', false)
                ->where('accountActivation.hasActivatedSignInAccount', false)
                ->where('accountActivation.activeDecision', null)
            );

        $serializedMetadata = json_encode(
            LegacyConversionUnit::query()->where('conversion_run_id', $run->id)->pluck('mapping_metadata')->all(),
            JSON_THROW_ON_ERROR,
        );
        $serializedLogs = implode("\n", $capturedLogs);

        foreach ([
            'SYNTHETIC_LEGACY_SECRET_ALPHA_DO_NOT_LEAK',
            'SYNTHETIC_TOKEN_ALPHA_DO_NOT_LEAK',
            'SYNTHETIC_LEGACY_SECRET_BETA_DO_NOT_LEAK',
            'SYNTHETIC_HASH_GAMMA_DO_NOT_LEAK',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $cliOutput);
            $this->assertStringNotContainsString($secret, $serializedMetadata);
            $this->assertStringNotContainsString($secret, $serializedLogs);
        }
    }

    public function test_preserves_composite_historical_labels_designations_standing_sentinel_null_dates_and_explicit_exclusions(): void
    {
        $operator = User::factory()->create(['email' => 'operator.composite@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $tempRoot = sys_get_temp_dir().'/acms-h2-composite-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/synthetic-h2-composite.json';

        file_put_contents($manifestPath, json_encode([
            'dataset_id' => 'synthetic-h2-composite-v1',
            'source_label' => 'Synthetic H2 Composite Labels & Standing Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                    ['id' => 2, 'name' => 'Life Member', 'status' => 'ACTIVE'],
                    ['id' => 3, 'name' => 'Life Member - Past President', 'status' => 'ACTIVE'],
                    ['id' => 4, 'name' => 'Regular Member / Officer', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 201,
                        'username' => 'syn_comp_201',
                        'first_name' => 'Sample',
                        'middle_name' => 'P',
                        'last_name' => 'PastPres',
                        'pma_number' => 'SYN-PMA-0201',
                        'prc_number' => 'SYN-PRC-0201',
                        'member_category_id' => 3,
                        'category_name' => 'Life Member - Past President',
                        'date_of_birth' => '0000-00-00',
                        'contact_email' => 'pastpres.contact@synthetic.acms.test',
                        'status' => 'INACTIVE',
                        'password' => 'SYNTHETIC_SECRET_201',
                    ],
                    [
                        'id' => 202,
                        'username' => 'syn_comp_202',
                        'first_name' => 'Sample',
                        'middle_name' => null,
                        'last_name' => 'OfficerMember',
                        'pma_number' => 'SYN-PMA-0202',
                        'prc_number' => 'SYN-PRC-0202',
                        'member_category_id' => 4,
                        'category_name' => 'Regular Member / Officer',
                        'date_of_birth' => '1979-08-14',
                        'status' => 'RESIGNED',
                    ],
                    [
                        'id' => 203,
                        'username' => 'syn_comp_203',
                        'first_name' => 'Sample',
                        'middle_name' => null,
                        'last_name' => 'ExcludedZero',
                        'pma_number' => 'SYN-PMA-0203',
                        'prc_number' => 'SYN-PRC-0203',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '0000-00-00',
                        'status' => 'INACTIVE',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h2-composite-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()
                ->where('dataset_id', 'synthetic-h2-composite-v1')
                ->sole();

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->whereIn('legacy_source_record_ref', ['201', '202'])
                ->where('legacy_source_collection', LegacySourceCollection::Users)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                ]);

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_collection', LegacySourceCollection::Users)
                ->where('legacy_source_record_ref', '203')
                ->where('discrepancy_code', LegacyDiscrepancyCode::SentinelZeroDate)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded,
                ]);

            $exitCode = Artisan::call('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-COMP-01',
            ]);

            $this->assertSame(0, $exitCode, Artisan::output());

            $run = LegacyConversionRun::query()->where('batch_id', $batch->id)->sole();
            $this->assertSame(LegacyConversionRunStatus::Completed, $run->status);
            $this->assertSame(2, $run->converted_units_count);
            $this->assertSame(1, $run->excluded_units_count);
            $this->assertSame(0, $run->held_units_count);

            $pastPres = Member::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '201')
                ->sole();
            $this->assertSame('Life Member', $pastPres->membership_classification);
            $this->assertSame('Life Member - Past President', $pastPres->historical_classification);
            $this->assertSame(['Past President'], $pastPres->designations);
            $this->assertSame(MemberStanding::Inactive, $pastPres->standing);
            $this->assertNull($pastPres->birth_date);
            $this->assertSame('pastpres.contact@synthetic.acms.test', $pastPres->contact_email);
            $this->assertNull($pastPres->signInAccount);
            $this->assertSame(0, AccountVerificationDecision::query()->where('member_id', $pastPres->id)->count());

            $officer = Member::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '202')
                ->sole();
            $this->assertSame('Regular Member', $officer->membership_classification);
            $this->assertSame('Regular Member / Officer', $officer->historical_classification);
            $this->assertSame(['Officer'], $officer->designations);
            $this->assertSame(MemberStanding::Resigned, $officer->standing);
            $this->assertSame('1979-08-14', $officer->birth_date?->toDateString());

            $this->assertFalse(
                Member::query()
                    ->where('legacy_source_dataset', $batch->dataset_id)
                    ->where('legacy_source_record_ref', '203')
                    ->exists(),
            );
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempRoot);
        }
    }
}
