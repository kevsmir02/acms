<?php

namespace Tests\Feature;

use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlHoldReason;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReturnedControlNumberSchemaAndConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_returned_control_number_persists_valid_staged_and_held_records_and_enforces_postgresql_constraints(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
        ]);
        $request = CogsControlNumberRequest::factory()->create([
            'created_by_user_id' => $actor->id,
        ]);
        $requestLink = CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filing->id,
            'cogs_control_number_request_id' => $request->id,
            'linked_by_user_id' => $actor->id,
        ]);

        $staged = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-00412',
            'control_number_normalized' => 'pma-cn-2026-00412',
            'is_compound_reference' => false,
            'member_id' => $member->id,
            'reported_member_name' => $member->fullName(),
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'cogs_control_number_request_id' => $request->id,
            'cogs_control_number_request_link_id' => $requestLink->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
        ]);

        $this->assertTrue($staged->member->is($member));
        $this->assertTrue($staged->fiscalYear->is($fiscalYear));
        $this->assertTrue($staged->filing->is($filing));
        $this->assertTrue($staged->cogsRequest->is($request));
        $this->assertTrue($staged->cogsRequestLink->is($requestLink));
        $this->assertTrue($staged->encodedBy->is($actor));

        $noRemittance = ReturnedControlNumber::factory()->evidencedNoRemittance()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $this->assertSame(PmaReturnedControlLinkageMode::EvidencedNoRemittance, $noRemittance->remittance_linkage_mode);
        $this->assertNull($noRemittance->pma_remittance_filing_id);
        $this->assertNull($noRemittance->cogs_control_number_request_link_id);
        $this->assertSame(PmaNoRemittanceReason::ExemptMembershipClassification, $noRemittance->no_remittance_reason);
        $this->assertTrue($noRemittance->no_remittance_confirmed);

        $this->assertConstraintViolation(function () use ($actor, $member, $fiscalYear, $filing): void {
            DB::table('returned_control_numbers')->insert([
                'control_number_literal' => 'PMA-CN-BAD-DATE-1',
                'control_number_normalized' => 'pma-cn-bad-date-1',
                'is_compound_reference' => false,
                'return_source' => 'PMA National Return Email',
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => true,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'no_remittance_confirmed' => false,
                'staging_status' => ReturnedControlStagingStatus::StagedForReview->value,
                'hold_reasons' => '[]',
                'match_diagnostics' => '{}',
                'encoded_by_user_id' => $actor->id,
                'encoded_at' => now(),
                'submission_fingerprint' => hash('sha256', 'bad-date-1'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($actor, $member, $fiscalYear, $filing): void {
            DB::table('returned_control_numbers')->insert([
                'control_number_literal' => 'PMA-CN-FAKE-FILING-1',
                'control_number_normalized' => 'pma-cn-fake-filing-1',
                'is_compound_reference' => false,
                'return_source' => 'PMA National Return Email',
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                'no_remittance_evidence_source' => 'Secretariat Life Member Register',
                'no_remittance_evidence_basis' => 'Life Member exempt from PMA dues remittance.',
                'no_remittance_confirmed' => true,
                'staging_status' => ReturnedControlStagingStatus::StagedForReview->value,
                'hold_reasons' => '[]',
                'match_diagnostics' => '{}',
                'encoded_by_user_id' => $actor->id,
                'encoded_at' => now(),
                'submission_fingerprint' => hash('sha256', 'fake-filing-1'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($actor, $member, $filing): void {
            DB::table('returned_control_numbers')->insert([
                'control_number_literal' => 'PMA-CN-STAGED-NO-YEAR-1',
                'control_number_normalized' => 'pma-cn-staged-no-year-1',
                'is_compound_reference' => false,
                'return_source' => 'PMA National Return Email',
                'member_id' => $member->id,
                'fiscal_year_id' => null,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'no_remittance_confirmed' => false,
                'staging_status' => ReturnedControlStagingStatus::StagedForReview->value,
                'hold_reasons' => '[]',
                'match_diagnostics' => '{}',
                'encoded_by_user_id' => $actor->id,
                'encoded_at' => now(),
                'submission_fingerprint' => hash('sha256', 'staged-no-year-1'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($actor, $member, $fiscalYear, $filing): void {
            DB::table('returned_control_numbers')->insert([
                'control_number_literal' => 'PMA-CN-HELD-EMPTY-REASONS',
                'control_number_normalized' => 'pma-cn-held-empty-reasons',
                'is_compound_reference' => false,
                'return_source' => 'PMA National Return Email',
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'no_remittance_confirmed' => false,
                'staging_status' => ReturnedControlStagingStatus::Held->value,
                'hold_reasons' => '[]',
                'match_diagnostics' => '{}',
                'encoded_by_user_id' => $actor->id,
                'encoded_at' => now(),
                'submission_fingerprint' => hash('sha256', 'held-empty-reasons'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($actor, $member, $fiscalYear, $filing): void {
            DB::table('returned_control_numbers')->insert([
                'control_number_literal' => 'PMA-CN-COMPOUND-NOT-HELD',
                'control_number_normalized' => 'pma-cn-compound-not-held',
                'is_compound_reference' => true,
                'return_source' => 'PMA National Return Email',
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'no_remittance_confirmed' => false,
                'staging_status' => ReturnedControlStagingStatus::StagedForReview->value,
                'hold_reasons' => '[]',
                'match_diagnostics' => '{}',
                'encoded_by_user_id' => $actor->id,
                'encoded_at' => now(),
                'submission_fingerprint' => hash('sha256', 'compound-not-held'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $held = ReturnedControlNumber::factory()->held([
            ReturnedControlHoldReason::MissingFiscalPeriod->value,
        ])->create([
            'member_id' => $member->id,
            'fiscal_year_id' => null,
            'encoded_by_user_id' => $actor->id,
        ]);

        $this->assertSame(ReturnedControlStagingStatus::Held, $held->staging_status);
        $this->assertSame([ReturnedControlHoldReason::MissingFiscalPeriod->value], $held->hold_reasons);
    }

    private function assertConstraintViolation(callable $operation): void
    {
        try {
            DB::transaction(static function () use ($operation): void {
                $operation();
            });
            $this->fail('Expected PostgreSQL constraint violation did not occur.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
