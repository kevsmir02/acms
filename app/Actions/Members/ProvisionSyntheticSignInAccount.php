<?php

namespace App\Actions\Members;

use App\Enums\MemberAdminEventType;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticAccountProvisioningGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProvisionSyntheticSignInAccount
{
    public function __construct(
        private readonly SyntheticAccountProvisioningGuard $guard,
    ) {}

    public function execute(User $actor, Member $member, string $email, string $password): User
    {
        $this->guard->assertAllowed($member->getConnectionName());

        $normalizedEmail = Str::lower(trim($email));

        /** @var User $account */
        $account = DB::transaction(static function () use ($actor, $member, $normalizedEmail, $password): User {
            $lockedMember = Member::query()
                ->whereKey($member->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->standing->isClosed()) {
                throw ValidationException::withMessages([
                    'sign_in_account' => 'Sign-in accounts cannot be linked to a closed (deceased) membership record.',
                ]);
            }

            if ($lockedMember->signInAccount()->exists()) {
                throw ValidationException::withMessages([
                    'sign_in_account' => 'This member already has a linked Sign-in account.',
                ]);
            }

            if (User::query()->where('email', $normalizedEmail)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'This sign-in email address is already in use.',
                ]);
            }

            $occurredAt = CarbonImmutable::now('UTC');

            $createdAccount = User::query()->create([
                'email' => $normalizedEmail,
                'password' => $password,
                'email_verified_at' => $occurredAt,
                'activated_at' => $occurredAt,
                'member_id' => $lockedMember->id,
            ]);

            MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $lockedMember->id,
                'event_type' => MemberAdminEventType::SignInAccountLinked,
                'occurred_at' => $occurredAt,
                'changed_fields' => ['sign_in_account'],
                'external_approval_reference' => null,
            ]);

            return $createdAccount;
        });

        Log::info('member.admin.synthetic_sign_in_account_linked', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
        ]);

        return $account;
    }
}
