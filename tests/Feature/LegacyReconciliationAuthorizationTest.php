<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\Permission;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyReconciliationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_redirect_to_login_with_zero_writes(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
        ]);

        $this->get('/staff/migration/reconciliation')->assertRedirect('/login');
        $this->get('/staff/migration/reconciliation/'.$batch->id)->assertRedirect('/login');
        $this->post('/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions', [
            'classification' => LegacyDiscrepancyClassification::SourceGap->value,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
            'rationale' => 'Should never persist.',
        ])->assertRedirect('/login');

        $this->assertSame(0, LegacyDiscrepancyDisposition::query()->count());
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $discrepancy->fresh()?->classification);
    }

    public function test_ordinary_member_and_non_migration_staff_receive_403_with_zero_writes(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
        ]);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $otherStaff = User::factory()->create();
        foreach ([
            Permission::BrowseRoster,
            Permission::ManageClassifications,
            Permission::ManageMembers,
            Permission::ProvisionAccounts,
            Permission::ManageFinanceSchedules,
            Permission::ManageFinanceAssessments,
            Permission::VerifyPayments,
            Permission::SubmitPaymentsOnBehalf,
            Permission::ViewFinancialReports,
        ] as $permission) {
            $otherStaff->grantPermission($permission);
        }

        foreach ([$memberUser, $otherStaff] as $actor) {
            $this->actingAs($actor)->get('/staff/migration/reconciliation')->assertForbidden();
            $this->actingAs($actor)->get('/staff/migration/reconciliation/'.$batch->id)->assertForbidden();
            $this->actingAs($actor)->post(
                '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Unauthorized write attempt.',
                ],
            )->assertForbidden();
        }

        $this->assertSame(0, LegacyDiscrepancyDisposition::query()->count());
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $discrepancy->fresh()?->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $discrepancy->fresh()?->disposition_status);
    }

    public function test_view_only_staff_can_browse_but_cannot_record_dispositions_and_record_only_staff_cannot_browse(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/')
            ->assertRedirect('/staff/migration/reconciliation');

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/reconciliation/index')
                ->where('auth.account.canViewMigrationReconciliation', true)
                ->where('auth.account.canRecordMigrationDispositions', false)
            );

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/reconciliation/show')
                ->where('canRecordDispositions', false)
            );

        $this->actingAs($viewer)
            ->post(
                '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Viewer must not record dispositions.',
                ],
            )
            ->assertForbidden();

        $this->assertSame(0, LegacyDiscrepancyDisposition::query()->count());

        $recorderOnly = User::factory()->create();
        $recorderOnly->grantPermission(Permission::RecordMigrationDispositions);

        $this->actingAs($recorderOnly)->get('/staff/migration/reconciliation')->assertForbidden();
        $this->actingAs($recorderOnly)->get('/staff/migration/reconciliation/'.$batch->id)->assertForbidden();

        $this->actingAs($recorderOnly)
            ->post(
                '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Authorized disposition recorder.',
                ],
            )
            ->assertRedirect('/staff/migration/reconciliation/'.$batch->id);

        $this->assertSame(1, LegacyDiscrepancyDisposition::query()->count());
    }

    public function test_rendered_reconciliation_props_strip_credentials_even_if_present_in_staged_rows_or_details(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'source_record_count' => 1,
            'staged_record_count' => 1,
            'converted_record_count' => 0,
        ]);

        $stagedRecord = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '901',
            'raw_payload' => [
                'id' => 901,
                'username' => 'syn_check_901',
                'date_of_birth' => '0000-00-00',
                'password' => 'RAW_PASSWORD_MUST_NOT_LEAK',
                'remember_token' => 'RAW_TOKEN_MUST_NOT_LEAK',
                'nested' => [
                    'api_key' => 'RAW_API_KEY_MUST_NOT_LEAK',
                    'safe_note' => 'preserved-safe-field',
                ],
            ],
        ]);

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => $stagedRecord->id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '901',
            'discrepancy_code' => LegacyDiscrepancyCode::SentinelZeroDate,
            'details' => [
                'field' => 'date_of_birth',
                'raw_value' => '0000-00-00',
                'password_hash' => 'RAW_HASH_MUST_NOT_LEAK',
                'secret_salt' => 'RAW_SALT_MUST_NOT_LEAK',
            ],
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $response = $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id);

        $response->assertOk();

        $body = $response->getContent();
        $this->assertIsString($body);
        $this->assertStringNotContainsString('RAW_PASSWORD_MUST_NOT_LEAK', $body);
        $this->assertStringNotContainsString('RAW_TOKEN_MUST_NOT_LEAK', $body);
        $this->assertStringNotContainsString('RAW_API_KEY_MUST_NOT_LEAK', $body);
        $this->assertStringNotContainsString('RAW_HASH_MUST_NOT_LEAK', $body);
        $this->assertStringNotContainsString('RAW_SALT_MUST_NOT_LEAK', $body);
        $this->assertStringContainsString('preserved-safe-field', $body);
    }
}
