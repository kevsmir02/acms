<?php

namespace App\Actions\Members;

use App\Models\Member;
use App\Models\MemberProfileEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateOwnMemberProfile
{
    public const array EDITABLE_FIELDS = [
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

    /**
     * @param  array<string, string|null>  $attributes
     */
    public function execute(User $actor, Member $member, array $attributes): ?MemberProfileEvent
    {
        $updates = [];
        $changedFields = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }

            $newValue = $attributes[$field];
            $currentValue = $this->normalizeCurrentValue($member, $field);

            if ($currentValue === $newValue) {
                continue;
            }

            $updates[$field] = $newValue;
            $changedFields[] = $field;
        }

        if ($changedFields === []) {
            return null;
        }

        sort($changedFields);

        try {
            $event = DB::transaction(function () use ($actor, $member, $updates, $changedFields): MemberProfileEvent {
                foreach ($updates as $field => $value) {
                    $member->setAttribute($field, $value);
                }

                $member->save();

                return MemberProfileEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'member_id' => $member->id,
                    'occurred_at' => now()->utc(),
                    'changed_fields' => $changedFields,
                ]);
            });
        } catch (Throwable) {
            Log::error('member.profile.update_failed', [
                'actor_user_id' => $actor->id,
                'member_id' => $member->id,
            ]);

            throw new MemberProfileUpdateFailedException('Unable to save member profile changes.');
        }

        Log::info('member.profile.updated', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'changed_fields' => $changedFields,
        ]);

        return $event;
    }

    private function normalizeCurrentValue(Member $member, string $field): ?string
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
