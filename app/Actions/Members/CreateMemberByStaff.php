<?php

namespace App\Actions\Members;

use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\SocietyDesignation;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateMemberByStaff
{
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
     *     membership_classification_id?: int|null,
     *     designations?: list<string>,
     * }  $attributes
     */
    public function execute(User $actor, array $attributes, ?string $externalApprovalReference = null): Member
    {
        $approvalRef = $externalApprovalReference !== null && trim($externalApprovalReference) !== ''
            ? trim($externalApprovalReference)
            : null;

        try {
            /** @var array{member: Member, changed_fields: list<string>} $result */
            $result = DB::transaction(function () use ($actor, $attributes, $approvalRef): array {
                $this->assertNoConflictingOrClosedIdentifiers(
                    $attributes['pma_number'] ?? null,
                    $attributes['prc_number'] ?? null,
                );

                $classificationId = $attributes['membership_classification_id'] ?? null;

                $classification = $classificationId !== null
                    ? MembershipClassification::query()
                        ->whereKey($classificationId)
                        ->where('is_active', true)
                        ->firstOrFail()
                    : MembershipClassification::activeDefault();

                $designations = SocietyDesignation::canonicalize($attributes['designations'] ?? []);

                $payload = [
                    'first_name' => $attributes['first_name'],
                    'middle_name' => $attributes['middle_name'] ?? null,
                    'last_name' => $attributes['last_name'],
                    'pma_number' => $attributes['pma_number'] ?? null,
                    'prc_number' => $attributes['prc_number'] ?? null,
                    'contact_email' => $attributes['contact_email'] ?? null,
                    'phone' => $attributes['phone'] ?? null,
                    'mailing_address' => $attributes['mailing_address'] ?? null,
                    'birth_date' => $attributes['birth_date'] ?? null,
                    'field_of_practice' => $attributes['field_of_practice'] ?? null,
                    'licence_expiry_date' => $attributes['licence_expiry_date'] ?? null,
                    'membership_classification_id' => $classification->id,
                    'membership_classification' => $classification->name,
                    'designations' => $designations,
                    'standing' => MemberStanding::Active->value,
                ];

                $member = Member::query()->create($payload);

                $changedFields = $this->recordedFieldNames($payload);

                MemberAdminEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'member_id' => $member->id,
                    'event_type' => MemberAdminEventType::Created,
                    'occurred_at' => now()->utc(),
                    'changed_fields' => $changedFields,
                    'external_approval_reference' => $approvalRef,
                ]);

                return [
                    'member' => $member,
                    'changed_fields' => $changedFields,
                ];
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            Log::error('member.admin.create_failed', [
                'actor_user_id' => $actor->id,
            ]);

            throw new MemberAdministrationFailedException('Unable to enroll member record.');
        }

        Log::info('member.admin.created', [
            'actor_user_id' => $actor->id,
            'member_id' => $result['member']->id,
            'changed_fields' => $result['changed_fields'],
            'has_external_approval_reference' => $approvalRef !== null,
        ]);

        return $result['member'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function recordedFieldNames(array $payload): array
    {
        $fields = [];

        foreach ($payload as $field => $value) {
            if ($field === 'membership_classification') {
                continue;
            }

            if ($field === 'designations') {
                if (is_array($value) && $value !== []) {
                    $fields[] = 'designations';
                }

                continue;
            }

            if ($value !== null && $value !== '') {
                $fields[] = $field;
            }
        }

        sort($fields);

        return $fields;
    }

    private function assertNoConflictingOrClosedIdentifiers(?string $pmaNumber, ?string $prcNumber): void
    {
        $errors = [];

        $trimmedPma = $pmaNumber !== null ? trim($pmaNumber) : '';

        if ($trimmedPma !== '') {
            $existingPmaMember = Member::query()
                ->select(['id', 'standing'])
                ->whereNotNull('pma_number')
                ->whereRaw('LOWER(BTRIM(pma_number)) = LOWER(BTRIM(?))', [$trimmedPma])
                ->first();

            if ($existingPmaMember !== null) {
                $errors['pma_number'] = $existingPmaMember->standing->isClosed()
                    ? 'This PMA number belongs to a closed (deceased) membership record and cannot be used for re-entry under GATE-05 holds.'
                    : 'This PMA number is already recorded on another member record. Resolve identity conflicts before enrolling.';
            }
        }

        $trimmedPrc = $prcNumber !== null ? trim($prcNumber) : '';

        if ($trimmedPrc !== '') {
            $existingPrcMember = Member::query()
                ->select(['id', 'standing'])
                ->whereNotNull('prc_number')
                ->whereRaw('LOWER(BTRIM(prc_number)) = LOWER(BTRIM(?))', [$trimmedPrc])
                ->first();

            if ($existingPrcMember !== null) {
                $errors['prc_number'] = $existingPrcMember->standing->isClosed()
                    ? 'This PRC number belongs to a closed (deceased) membership record and cannot be used for re-entry under GATE-05 holds.'
                    : 'This PRC number is already recorded on another member record. Resolve identity conflicts before enrolling.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
