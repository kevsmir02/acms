<?php

namespace App\Actions\Members;

use App\Contracts\Members\MemberClassificationChangeHook;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\SocietyDesignation;
use App\Events\MemberClassificationOrDesignationChanged;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateMemberByStaff
{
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
    ): ?MemberAdminEvent {
        $approvalRef = $externalApprovalReference !== null && trim($externalApprovalReference) !== ''
            ? trim($externalApprovalReference)
            : null;

        try {
            /** @var array{event: ?MemberAdminEvent, changed_fields: list<string>, member: Member} $result */
            $result = DB::transaction(function () use ($actor, $member, $attributes, $approvalRef): array {
                $lockedMember = Member::query()
                    ->whereKey($member->getKey())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->firstOrFail();

                $changedFields = [];

                foreach (self::SCALAR_FIELDS as $field) {
                    if (! array_key_exists($field, $attributes)) {
                        continue;
                    }

                    $newValue = $attributes[$field];
                    $currentValue = $this->normalizeCurrentScalar($lockedMember, $field);

                    if ($currentValue === $newValue) {
                        continue;
                    }

                    $lockedMember->setAttribute($field, $newValue);
                    $changedFields[] = $field;
                }

                $previousClassificationId = (int) $lockedMember->membership_classification_id;
                $targetClassificationId = $attributes['membership_classification_id'];
                $classificationChanged = $previousClassificationId !== $targetClassificationId;

                if ($classificationChanged) {
                    $targetClassification = MembershipClassification::query()
                        ->whereKey($targetClassificationId)
                        ->where('is_active', true)
                        ->firstOrFail();

                    $lockedMember->membership_classification_id = $targetClassification->id;
                    $lockedMember->membership_classification = $targetClassification->name;
                    $changedFields[] = 'membership_classification_id';
                }

                $previousDesignations = SocietyDesignation::canonicalize($lockedMember->designations ?? []);
                $newDesignations = SocietyDesignation::canonicalize($attributes['designations']);
                $designationsChanged = $previousDesignations !== $newDesignations;

                if ($designationsChanged) {
                    $lockedMember->designations = $newDesignations;
                    $changedFields[] = 'designations';
                }

                $currentStanding = $lockedMember->standing->value;
                $newStanding = MemberStanding::from($attributes['standing'])->value;

                if ($currentStanding !== $newStanding) {
                    $lockedMember->standing = MemberStanding::from($newStanding);
                    $changedFields[] = 'standing';
                }

                if ($changedFields === []) {
                    return [
                        'event' => null,
                        'changed_fields' => [],
                        'member' => $lockedMember,
                    ];
                }

                sort($changedFields);
                $occurredAt = CarbonImmutable::now('UTC');

                $lockedMember->save();

                $auditEvent = MemberAdminEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'member_id' => $lockedMember->id,
                    'event_type' => MemberAdminEventType::Updated,
                    'occurred_at' => $occurredAt,
                    'changed_fields' => $changedFields,
                    'external_approval_reference' => $approvalRef,
                ]);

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
                    'member' => $lockedMember,
                ];
            });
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
            'has_external_approval_reference' => $approvalRef !== null,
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
}
