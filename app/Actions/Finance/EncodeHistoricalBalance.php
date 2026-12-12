<?php

namespace App\Actions\Finance;

use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\SocietyDesignation;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EncodeHistoricalBalance
{
    /**
     * @param  array{
     *     member_id: int,
     *     balance_definition_id: int,
     *     amount_owed: Money,
     *     covered_period_label: string,
     *     provenance_source: ObligationProvenanceSource,
     *     provenance_notes: string|null,
     *     assigned_at: CarbonImmutable|null,
     *     assigned_date_unknown: bool,
     *     legacy_source_dataset: string|null,
     *     legacy_source_collection: string|null,
     *     legacy_source_record_ref: string|null,
     * }  $payload
     */
    public function execute(User $actor, array $payload): Obligation
    {
        if ($payload['assigned_date_unknown'] && $payload['assigned_at'] !== null) {
            throw ValidationException::withMessages([
                'assigned_at' => 'Leave assigned timestamp empty when marking the original assignment date as unknown.',
            ]);
        }

        if (! $payload['assigned_date_unknown'] && $payload['assigned_at'] === null) {
            throw ValidationException::withMessages([
                'assigned_at' => 'Provide an explicit assigned timestamp or mark the assignment date as unknown.',
            ]);
        }

        try {
            /** @var Obligation $created */
            $created = DB::transaction(static function () use ($actor, $payload): Obligation {
                $balanceDefinition = BalanceDefinition::query()
                    ->whereKey($payload['balance_definition_id'])
                    ->where('is_active', true)
                    ->first();

                if ($balanceDefinition === null) {
                    throw ValidationException::withMessages([
                        'balance_definition_id' => 'Select an active balance definition.',
                    ]);
                }

                $lockedMember = Member::query()
                    ->with('classification:id,name')
                    ->whereKey($payload['member_id'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($lockedMember === null) {
                    throw ValidationException::withMessages([
                        'member_id' => 'The selected member could not be found.',
                    ]);
                }

                $memberSnapshot = [
                    'membershipClassificationId' => (string) $lockedMember->membership_classification_id,
                    'membershipClassificationName' => $lockedMember->membershipClassificationLabel(),
                    'designations' => SocietyDesignation::canonicalize($lockedMember->designations ?? []),
                    'standing' => $lockedMember->standing->value,
                ];

                return Obligation::query()->create([
                    'member_id' => $lockedMember->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance,
                    'fiscal_year_id' => null,
                    'fee_schedule_id' => null,
                    'balance_definition_id' => $balanceDefinition->id,
                    'assigned_by_user_id' => $actor->id,
                    'original_amount_owed' => $payload['amount_owed'],
                    'original_component_breakdown' => null,
                    'original_exemption_basis' => null,
                    'original_schedule_snapshot' => null,
                    'original_member_classification_snapshot' => $memberSnapshot,
                    'amount_owed' => $payload['amount_owed'],
                    'component_breakdown' => null,
                    'exemption_basis' => null,
                    'status' => ObligationStatus::Active,
                    'voided_at' => null,
                    'needs_review' => false,
                    'review_flagged_at' => null,
                    'review_flag_reason' => null,
                    'assigned_at' => $payload['assigned_date_unknown'] ? null : $payload['assigned_at']?->utc(),
                    'assigned_date_unknown' => $payload['assigned_date_unknown'],
                    'covered_period_label' => $payload['covered_period_label'],
                    'provenance_source' => $payload['provenance_source'],
                    'provenance_notes' => $payload['provenance_notes'],
                    'legacy_source_dataset' => $payload['legacy_source_dataset'],
                    'legacy_source_collection' => $payload['legacy_source_collection'],
                    'legacy_source_record_ref' => $payload['legacy_source_record_ref'],
                ]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'legacy_source_record_ref' => 'A historical obligation with this legacy source reference already exists.',
                ]);
            }

            throw $exception;
        }

        return $created;
    }
}
