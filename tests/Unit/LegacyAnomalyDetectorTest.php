<?php

namespace Tests\Unit;

use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyStagedRecord;
use App\Support\LegacyStaging\DetectedDiscrepancy;
use App\Support\LegacyStaging\LegacyAnomalyDetector;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class LegacyAnomalyDetectorTest extends TestCase
{
    public function test_detects_cross_member_proof_reuse_across_user_balance_with_url_decoding_and_ignores_same_member_reuse(): void
    {
        $detector = new LegacyAnomalyDetector;

        $records = new Collection([
            $this->makeRecord(LegacySourceCollection::UserPayments, '1', 'PAID', [
                'id' => 1,
                'user_id' => 10,
                'proof_file' => 'uploads/2025/Receipt%2001.JPG',
                'proof_binary_present' => true,
                'paid_at' => '2025-07-01',
                'approved_at' => '2025-07-02',
            ]),
            $this->makeRecord(LegacySourceCollection::UserBalance, '2', 'PAID', [
                'id' => 2,
                'user_id' => 20,
                'balance_id' => 700,
                'proof_path' => 'C:\\legacy\\RECEIPT 01.jpg',
                'period_start' => '2024-06-01',
                'period_end' => '2025-05-31',
            ]),
            $this->makeRecord(LegacySourceCollection::UserPayments, '3', 'PAID', [
                'id' => 3,
                'user_id' => 30,
                'proof_file' => 'uploads/same-member-only.png',
                'proof_binary_present' => true,
                'paid_at' => '2025-07-01',
                'approved_at' => '2025-07-02',
            ]),
            $this->makeRecord(LegacySourceCollection::UserBalance, '4', 'PAID', [
                'id' => 4,
                'user_id' => 30,
                'balance_id' => 701,
                'proof_file' => 'archive/same-member-only.png',
                'period_start' => '2024-06-01',
                'period_end' => '2025-05-31',
            ]),
        ]);

        $report = $detector->detect('synthetic-unit', $records);
        $matches = $this->filterByCode($report->discrepancies, LegacyDiscrepancyCode::CrossMemberProofReferenceReuse);

        $this->assertCount(2, $matches);
        $this->assertSame('receipt 01.jpg', $matches[0]->details['normalized_proof_basename']);
        $this->assertSame(2, $matches[0]->details['distinct_member_count']);
        $this->assertFalse($matches[0]->details['ownership_inferred']);
        $this->assertFalse($matches[0]->details['shared_transfer_inferred']);
    }

    public function test_detects_deleted_archive_definitions_for_is_deleted_and_removed_and_ignores_sentinel_zero_or_childless(): void
    {
        $detector = new LegacyAnomalyDetector;

        $records = new Collection([
            $this->makeRecord(LegacySourceCollection::PaymentsArchive2024, '10', 'ARCHIVED', [
                'id' => 10,
                'is_deleted' => true,
            ]),
            $this->makeRecord(LegacySourceCollection::PaymentsArchive2024, '11', 'REMOVED', [
                'id' => 11,
            ]),
            $this->makeRecord(LegacySourceCollection::PaymentsArchive2024, '12', 'ARCHIVED', [
                'id' => 12,
                'deleted_at' => '0000-00-00',
            ]),
            $this->makeRecord(LegacySourceCollection::PaymentsArchive2024, '13', 'SOFT_DELETED', [
                'id' => 13,
            ]),
            $this->makeRecord(LegacySourceCollection::UserPaymentsArchive2024, '201', 'PAID', [
                'id' => 201,
                'user_id' => 1,
                'payment_id' => 10,
                'paid_at' => '2024-07-01',
                'approved_at' => '2024-07-02',
            ]),
            $this->makeRecord(LegacySourceCollection::UserPaymentsArchive2024, '202', 'PAID', [
                'id' => 202,
                'user_id' => 1,
                'payment_id' => 11,
                'paid_at' => '2024-07-01',
                'approved_at' => '2024-07-02',
            ]),
            $this->makeRecord(LegacySourceCollection::UserPaymentsArchive2024, '203', 'PAID', [
                'id' => 203,
                'user_id' => 1,
                'payment_id' => 12,
                'paid_at' => '2024-07-01',
                'approved_at' => '2024-07-02',
            ]),
        ]);

        $report = $detector->detect('synthetic-unit', $records);
        $matches = $this->filterByCode($report->discrepancies, LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments);
        $keys = array_map(
            static fn (DetectedDiscrepancy $item): string => $item->collection->value.':'.($item->recordRef ?? 'NULL'),
            $matches,
        );
        sort($keys);

        $this->assertSame([
            'payments_archive_2024:10',
            'payments_archive_2024:11',
            'user_payments_archive_2024:201',
            'user_payments_archive_2024:202',
        ], $keys);
    }

    public function test_detects_repeated_verified_balance_pairs_only_for_settled_statuses(): void
    {
        $detector = new LegacyAnomalyDetector;

        $records = new Collection([
            $this->makeRecord(LegacySourceCollection::UserBalance, '301', 'CONFIRMED', [
                'id' => 301,
                'user_id' => 50,
                'balance_id' => 900,
                'period_start' => '2024-06-01',
                'period_end' => '2025-05-31',
            ]),
            $this->makeRecord(LegacySourceCollection::UserBalance, '302', 'APPROVED', [
                'id' => 302,
                'user_id' => 50,
                'balance_id' => 900,
                'period_start' => '2024-06-01',
                'period_end' => '2025-05-31',
            ]),
            $this->makeRecord(LegacySourceCollection::UserBalance, '303', 'UNPAID', [
                'id' => 303,
                'user_id' => 51,
                'balance_id' => 901,
                'period_start' => '2024-06-01',
                'period_end' => '2025-05-31',
            ]),
            $this->makeRecord(LegacySourceCollection::UserBalance, '304', 'PENDING', [
                'id' => 304,
                'user_id' => 51,
                'balance_id' => 901,
                'period_start' => '2024-06-01',
                'period_end' => '2025-05-31',
            ]),
        ]);

        $report = $detector->detect('synthetic-unit', $records);
        $matches = $this->filterByCode($report->discrepancies, LegacyDiscrepancyCode::RepeatedVerifiedBalancePair);
        $refs = array_map(static fn (DetectedDiscrepancy $item): ?string => $item->recordRef, $matches);
        sort($refs);

        $this->assertSame(['301', '302'], $refs);
    }

    public function test_detects_cross_definition_annual_overlap_in_archive_ledger_and_supports_explicit_fiscal_year_label(): void
    {
        $detector = new LegacyAnomalyDetector;

        $records = new Collection([
            $this->makeRecord(LegacySourceCollection::PaymentsArchive2024, '401', 'ARCHIVED', [
                'id' => 401,
                'fiscal_year_label' => '2023-24',
                'title' => 'Archive Dues A',
            ]),
            $this->makeRecord(LegacySourceCollection::PaymentsArchive2024, '402', 'ARCHIVED', [
                'id' => 402,
                'fiscal_year' => '2023-2024',
                'title' => 'Archive Dues B',
            ]),
            $this->makeRecord(LegacySourceCollection::UserPaymentsArchive2024, '501', 'PAID', [
                'id' => 501,
                'user_id' => 60,
                'payment_id' => 401,
                'paid_at' => '2023-08-01',
                'approved_at' => '2023-08-02',
            ]),
            $this->makeRecord(LegacySourceCollection::UserPaymentsArchive2024, '502', 'PAID', [
                'id' => 502,
                'user_id' => 60,
                'payment_id' => 402,
                'paid_at' => '2023-09-01',
                'approved_at' => '2023-09-02',
            ]),
        ]);

        $report = $detector->detect('synthetic-unit', $records);
        $matches = $this->filterByCode($report->discrepancies, LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap);

        $this->assertCount(2, $matches);
        $this->assertSame('2023-2024', $matches[0]->details['fiscal_year_label']);
        $this->assertFalse($matches[0]->details['duplicate_intent_inferred']);
    }

    public function test_detects_missing_submission_timestamp_for_proof_bearing_pending_and_respects_uploaded_at_or_date_of_payment(): void
    {
        $detector = new LegacyAnomalyDetector;

        $records = new Collection([
            $this->makeRecord(LegacySourceCollection::UserPayments, '601', 'PENDING', [
                'id' => 601,
                'user_id' => 70,
                'proof_file' => 'uploads/601.png',
                'proof_binary_present' => true,
            ]),
            $this->makeRecord(LegacySourceCollection::UserPayments, '602', 'SUBMITTED', [
                'id' => 602,
                'user_id' => 70,
                'uploaded_at' => '2025-07-10 08:00:00',
                'proof_binary_present' => true,
            ]),
            $this->makeRecord(LegacySourceCollection::UserPayments, '603', 'PAID', [
                'id' => 603,
                'user_id' => 70,
                'date_of_payment' => '2025-07-11',
                'approved_at' => '2025-07-12',
                'proof_binary_present' => true,
            ]),
            $this->makeRecord(LegacySourceCollection::UserPayments, '604', 'PENDING', [
                'id' => 604,
                'user_id' => 70,
                'proof_file' => null,
                'proof_binary_present' => false,
            ]),
        ]);

        $report = $detector->detect('synthetic-unit', $records);
        $matches = $this->filterByCode($report->discrepancies, LegacyDiscrepancyCode::MissingSubmissionTimestamp);

        $this->assertCount(1, $matches);
        $this->assertSame('601', $matches[0]->recordRef);
        $this->assertFalse($matches[0]->details['chronology_inferred']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function makeRecord(
        LegacySourceCollection $collection,
        string $recordRef,
        ?string $status,
        array $payload,
    ): LegacyStagedRecord {
        $record = new LegacyStagedRecord;
        $record->legacy_source_collection = $collection;
        $record->legacy_source_record_ref = $recordRef;
        $record->recorded_status = $status;
        $record->raw_payload = $payload;

        return $record;
    }

    /**
     * @param  list<DetectedDiscrepancy>  $discrepancies
     * @return list<DetectedDiscrepancy>
     */
    private function filterByCode(array $discrepancies, LegacyDiscrepancyCode $code): array
    {
        return array_values(array_filter(
            $discrepancies,
            static fn (DetectedDiscrepancy $item): bool => $item->code === $code,
        ));
    }
}
