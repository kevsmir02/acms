<?php

namespace App\Actions\Members;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Contracts\Members\MemberClassificationChangeHook;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\ObligationEventType;
use App\Enums\ObligationStatus;
use App\Enums\PrcLicenceVerificationStatus;
use App\Enums\SocietyDesignation;
use App\Events\MemberClassificationOrDesignationChanged;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateMemberByStaff
{
    public const array PROTECTED_FIELDS = [
        'first_name',
        'middle_name',
        'last_name',
        'pma_number',
        'prc_number',
        'birth_date',
        'membership_classification_id',
        'designations',
        'standing',
    ];

    private const array SCALAR_FIELDS = [
        'first_name',
        'middle_name',
        'last_name',
        'pma_number',
        'prc_number',
        'contact_email',
        'phone',
        'mailing_address',
        'birth_date',
        'field_of_practice',
        'licence_expiry_date',
    ];

    private const array DATE_FIELDS = [
        'birth_date',
        'licence_expiry_date',
    ];

    public function __construct(
        private readonly MemberClassificationChangeHook $classificationChangeHook,
        private readonly ObligationSettlementGuard $settlementGuard,
    ) {}

    /**
     * @param  array{
     *     first_name: string,
     *     middle_name?: string|null,
     *     last_name: string,
     *     pma_number?: string|null,
     *     prc_number?: string|null,
     *     contact_email?: string|null,
     *     phone?: string|null,
     *     mailing_address?: string|null,
     *     birth_date?: string|null,
     *     field_of_practice?: string|null,
     *     licence_expiry_date?: string|null,
     *     membership_classification_id: int,
     *     designations: list<string>,
     *     standing: string,
     * }  $attributes
     */
    public function execute(
        User $actor,
        Member $member,
        array $attributes,
        ?string $externalApprovalReference = null,
        ?string $changeReason = null,
        bool $isDisputed = false,
    ): ?MemberAdminEvent {
        $approvalRef = $externalApprovalReference !== null && trim($externalApprovalReference) !== ''
            ? trim($externalApprovalReference)
            : null;

        $reason = $changeReason !== null && trim($changeReason) !== ''
            ? trim($changeReason)
            : null;

        try {
            /** @var array{event: ?MemberAdminEvent, changed_fields: list<string>, is_protected: bool, member: Member} $result */
            $result = DB::transaction(function () use ($actor, $member, $attributes, $approvalRef, $reason, $isDisputed): array {
                $lockedMember = Member::query()
                    ->with('classification:id,name')
                    ->whereKey($member->getKey())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($isDisputed) {
                    throw ValidationException::withMessages([
                        'member' => 'Disputed changes cannot be applied directly. Leave this change unresolved until external resolution and authorization are recorded.',
                    ]);
                }

                $changedFields = [];
                $priorValues = [];
                $newValues = [];

                foreach (self::SCALAR_FIELDS as $field) {
                    if (! array_key_exists($field, $attributes)) {
                        continue;
                    }

                    $newValue = $attributes[$field];
                    $currentValue = $this->normalizeCurrentScalar($lockedMember, $field);

                    if ($currentValue === $newValue) {
                        continue;
                    }

                    $priorValues[$field] = $currentValue;
                    $newValues[$field] = $newValue;
                    $lockedMember->setAttribute($field, $newValue);
                    $changedFields[] = $field;
                }

                $previousClassificationId = (int) $lockedMember->membership_classification_id;
                $previousClassificationName = $lockedMember->membershipClassificationLabel();
                $targetClassificationId = $attributes['membership_classification_id'];
                $classificationChanged = $previousClassificationId !== $targetClassificationId;

                if ($classificationChanged) {
                    $targetClassification = MembershipClassification::query()
                        ->whereKey($targetClassificationId)
                        ->where('is_active', true)
                        ->firstOrFail();

                    $priorValues['membership_classification_id'] = $previousClassificationId;
                    $priorValues['membership_classification'] = $previousClassificationName;
                    $newValues['membership_classification_id'] = $targetClassification->id;
                    $newValues['membership_classification'] = $targetClassification->name;

                    $lockedMember->membership_classification_id = $targetClassification->id;
                    $lockedMember->membership_classification = $targetClassification->name;
                    $changedFields[] = 'membership_classification_id';
                }

                $previousDesignations = SocietyDesignation::canonicalize($lockedMember->designations ?? []);
                $newDesignations = SocietyDesignation::canonicalize($attributes['designations']);
                $designationsChanged = $previousDesignations !== $newDesignations;

                if ($designationsChanged) {
                    $priorValues['designations'] = $previousDesignations;
                    $newValues['designations'] = $newDesignations;
                    $lockedMember->designations = $newDesignations;
                    $changedFields[] = 'designations';
                }

                $previousStandingEnum = $lockedMember->standing;
                $currentStanding = $previousStandingEnum->value;
                $newStandingEnum = MemberStanding::from($attributes['standing']);
                $newStanding = $newStandingEnum->value;

                if ($previousStandingEnum->isClosed() && ! $newStandingEnum->isClosed()) {
                    throw ValidationException::withMessages([
                        'standing' => 'Closed (deceased) membership records cannot be reactivated or re-entered without an authorized GATE-05 reopening policy.',
                    ]);
                }

                $isDocumentedClosure = ! $previousStandingEnum->isClosed() && $newStandingEnum->isClosed();

                if ($currentStanding !== $newStanding) {
                    $priorValues['standing'] = $currentStanding;
                    $newValues['standing'] = $newStanding;
                    $lockedMember->standing = $newStandingEnum;
                    $changedFields[] = 'standing';
                }

                if ($changedFields === []) {
                    return [
                        'event' => null,
                        'changed_fields' => [],
                        'is_protected' => false,
                        'member' => $lockedMember,
                    ];
                }

                $isProtectedChange = array_intersect($changedFields, self::PROTECTED_FIELDS) !== [];

                if ($isProtectedChange) {
                    $errors = [];

                    if ($approvalRef === null) {
                        $errors['external_approval_reference'] = 'An external approval reference is required for protected member changes (identity, identifiers, birth date, classification, designations, or standing).';
                    }

                    if ($reason === null) {
                        $errors['change_reason'] = 'A change reason is required for protected member changes and membership closure.';
                    }

                    if ($errors !== []) {
                        throw ValidationException::withMessages($errors);
                    }
                }

                $this->assertNoDisputedIdentifierConflicts($lockedMember, $changedFields);

                sort($changedFields);
                ksort($priorValues);
                ksort($newValues);

                $occurredAt = CarbonImmutable::now('UTC');

                if ($isDocumentedClosure) {
                    $lockedMember->closed_at = $occurredAt;
                    $lockedMember->closed_by_user_id = $actor->id;
                    $lockedMember->closure_reason = $reason;
                    $lockedMember->closure_approval_reference = $approvalRef;
                }

                $lockedMember->save();

                $auditEvent = MemberAdminEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'member_id' => $lockedMember->id,
                    'event_type' => $isDocumentedClosure
                        ? MemberAdminEventType::MembershipClosed
                        : MemberAdminEventType::Updated,
                    'occurred_at' => $occurredAt,
                    'changed_fields' => $changedFields,
                    'prior_values' => $priorValues,
                    'new_values' => $newValues,
                    'external_approval_reference' => $approvalRef,
                    'change_reason' => $reason,
                    'is_protected_change' => $isProtectedChange,
                ]);

                if ($isDocumentedClosure) {
                    $this->applyDocumentedClosureEffects($lockedMember, $actor, $occurredAt, $approvalRef);
                }

                if ($classificationChanged || $designationsChanged) {
                    $changeEvent = new MemberClassificationOrDesignationChanged(
                        memberId: $lockedMember->id,
                        actorUserId: $actor->id,
                        previousClassificationId: $previousClassificationId,
                        newClassificationId: (int) $lockedMember->membership_classification_id,
                        previousDesignations: $previousDesignations,
                        newDesignations: $newDesignations,
                        classificationChanged: $classificationChanged,
                        designationsChanged: $designationsChanged,
                        occurredAt: $occurredAt,
                        externalApprovalReference: $approvalRef,
                    );

                    $this->classificationChangeHook->handle($changeEvent);
                    Event::dispatch($changeEvent);
                }

                return [
                    'event' => $auditEvent,
                    'changed_fields' => $changedFields,
                    'is_protected' => $isProtectedChange,
                    'member' => $lockedMember,
                ];
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            Log::error('member.admin.update_failed', [
                'actor_user_id' => $actor->id,
                'member_id' => $member->id,
            ]);

            throw new MemberAdministrationFailedException('Unable to save member changes.');
        }

        $member->setRawAttributes($result['member']->getAttributes(), true);

        if ($result['event'] === null) {
            return null;
        }

        Log::info('member.admin.updated', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'changed_fields' => $result['changed_fields'],
            'is_protected_change' => $result['is_protected'],
            'has_external_approval_reference' => $approvalRef !== null,
            'has_change_reason' => $reason !== null,
        ]);

        return $result['event'];
    }

    private function normalizeCurrentScalar(Member $member, string $field): ?string
    {
        $value = $member->getAttribute($field);

        if ($value === null) {
            return null;
        }

        if (in_array($field, self::DATE_FIELDS, true) && $value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) ? $value : null;
    }

    /**
     * @param  list<string>  $changedFields
     */
    private function assertNoDisputedIdentifierConflicts(Member $lockedMember, array $changedFields): void
    {
        $errors = [];

        $prcChanged = in_array('prc_number', $changedFields, true);
        $pmaChanged = in_array('pma_number', $changedFields, true);

        if ($prcChanged) {
            $newPrc = is_string($lockedMember->prc_number) ? trim($lockedMember->prc_number) : null;

            if ($newPrc !== null && $newPrc !== '') {
                $prcConflict = Member::query()
                    ->whereKeyNot($lockedMember->id)
                    ->whereNotNull('prc_number')
                    ->whereRaw('LOWER(BTRIM(prc_number)) = LOWER(BTRIM(?))', [$newPrc])
                    ->exists();

                if ($prcConflict) {
                    $errors['prc_number'] = 'This PRC number is already recorded on another member record. Disputed PRC changes must remain unresolved until external identity adjudication is completed.';
                }
            }

            if (! isset($errors['prc_number'])) {
                $latestVerification = PrcLicenceVerification::query()
                    ->where('member_id', $lockedMember->id)
                    ->orderByDesc('verified_at')
                    ->orderByDesc('id')
                    ->first();

                if ($latestVerification !== null) {
                    $isVerificationDisputed = in_array($latestVerification->verification_status, [
                        PrcLicenceVerificationStatus::RequiresReview,
                        PrcLicenceVerificationStatus::Rejected,
                    ], true);

                    $verifiedPrc = is_string($latestVerification->verified_prc_number)
                        ? trim($latestVerification->verified_prc_number)
                        : null;

                    $conflictsWithVerifiedPrc = $latestVerification->verification_status === PrcLicenceVerificationStatus::Verified
                        && $verifiedPrc !== null
                        && $verifiedPrc !== ''
                        && ($newPrc === null || strcasecmp($verifiedPrc, $newPrc) !== 0);

                    if ($isVerificationDisputed || $conflictsWithVerifiedPrc) {
                        $errors['prc_number'] = 'This PRC change conflicts with the latest PRC licence verification record on file. Leave the disputed PRC change unresolved until verified PRC evidence is updated.';
                    }
                }
            }
        }

        if ($pmaChanged) {
            $newPma = is_string($lockedMember->pma_number) ? trim($lockedMember->pma_number) : null;

            if ($newPma !== null && $newPma !== '') {
                $pmaConflict = Member::query()
                    ->whereKeyNot($lockedMember->id)
                    ->whereNotNull('pma_number')
                    ->whereRaw('LOWER(BTRIM(pma_number)) = LOWER(BTRIM(?))', [$newPma])
                    ->exists();

                if ($pmaConflict) {
                    $errors['pma_number'] = 'This PMA number is already recorded on another member record. Disputed identifier changes must remain unresolved until external identity adjudication is completed.';
                }
            }
        }

        if (($prcChanged || $pmaChanged) && $this->hasOpenLegacyIdentityDiscrepancy($lockedMember)) {
            if ($prcChanged && ! isset($errors['prc_number'])) {
                $errors['prc_number'] = 'This member has an open legacy identity discrepancy. Leave PRC identifier changes unresolved until reconciliation is completed.';
            }

            if ($pmaChanged && ! isset($errors['pma_number'])) {
                $errors['pma_number'] = 'This member has an open legacy identity discrepancy. Leave PMA identifier changes unresolved until reconciliation is completed.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function applyDocumentedClosureEffects(
        Member $lockedMember,
        User $actor,
        CarbonImmutable $occurredAt,
        ?string $approvalRef,
    ): void {
        $linkedAccount = User::query()
            ->where('member_id', $lockedMember->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($linkedAccount !== null) {
            $linkedAccount->forceFill([
                'remember_token' => Str::random(60),
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->where('user_id', $linkedAccount->id)
                    ->delete();
            }
        }

        $activeDecisions = AccountVerificationDecision::query()
            ->where('member_id', $lockedMember->id)
            ->where('status', AccountVerificationDecisionStatus::Approved->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($activeDecisions->isNotEmpty()) {
            $decisionIds = $activeDecisions->pluck('id')->all();

            AccountHandoffToken::query()
                ->whereIn('verification_decision_id', $decisionIds)
                ->whereNull('redeemed_at')
                ->whereNull('revoked_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->update(['revoked_at' => $occurredAt]);

            foreach ($activeDecisions as $decision) {
                $decision->update([
                    'status' => AccountVerificationDecisionStatus::Revoked,
                    'revoked_at' => $occurredAt,
                    'revoked_by_user_id' => $actor->id,
                    'revocation_reason' => 'Membership closed (deceased).',
                ]);
            }
        }

        $closureReviewReason = 'Membership closed (deceased); review unsettled obligation under GATE-05 policy.';

        $activeObligations = Obligation::query()
            ->where('member_id', $lockedMember->id)
            ->where('status', ObligationStatus::Active->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($activeObligations as $obligation) {
            if ($this->settlementGuard->inspect($obligation)->hasConfirmedSettlement()) {
                continue;
            }

            $obligation->needs_review = true;
            $obligation->review_flagged_at = $occurredAt;
            $obligation->review_flag_reason = $closureReviewReason;
            $obligation->save();

            ObligationEvent::query()->create([
                'obligation_id' => $obligation->id,
                'actor_user_id' => $actor->id,
                'event_type' => ObligationEventType::ReviewFlagged,
                'occurred_at' => $occurredAt,
                'before_amount_owed' => $obligation->amount_owed,
                'after_amount_owed' => $obligation->amount_owed,
                'before_component_breakdown' => $obligation->component_breakdown,
                'after_component_breakdown' => $obligation->component_breakdown,
                'before_exemption_basis' => $obligation->exemption_basis,
                'after_exemption_basis' => $obligation->exemption_basis,
                'before_status' => $obligation->status,
                'after_status' => $obligation->status,
                'reason' => $closureReviewReason,
                'external_approval_reference' => $approvalRef,
            ]);
        }
    }

    private function hasOpenLegacyIdentityDiscrepancy(Member $member): bool
    {
        if (
            $member->legacy_source_dataset === null
            || $member->legacy_source_collection === null
            || $member->legacy_source_record_ref === null
        ) {
            return false;
        }

        return LegacyReconciliationDiscrepancy::query()
            ->where('legacy_source_collection', $member->legacy_source_collection)
            ->where('legacy_source_record_ref', $member->legacy_source_record_ref)
            ->whereIn('discrepancy_code', [
                LegacyDiscrepancyCode::DuplicatePmaNumber->value,
                LegacyDiscrepancyCode::AmbiguousIdentityCandidate->value,
            ])
            ->whereIn('disposition_status', [
                LegacyDiscrepancyDispositionStatus::Open->value,
                LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication->value,
            ])
            ->whereHas('batch', static function ($query) use ($member): void {
                $query->where('dataset_id', $member->legacy_source_dataset);
            })
            ->exists();
    }
}
