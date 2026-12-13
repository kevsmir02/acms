<?php

namespace App\Http\Presenters;

use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPurpose;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Support\Accounts\AccountActivationGateGuard;
use Illuminate\Http\Request;

class AccountRecoveryPresenter
{
    /**
     * @return array{
     *     canIssue: bool,
     *     isMemberClosed: bool,
     *     isSyntheticMode: bool,
     *     liveDeliveryAuthorized: bool,
     *     hasActivatedSignInAccount: bool,
     *     hasPrivilegedStaffPermissions: bool,
     *     linkedAccountEmail: string|null,
     *     channelOwnershipOptions: list<array{value: string, label: string}>,
     *     activeDecision: array{
     *         id: string,
     *         purpose: string,
     *         purposeLabel: string,
     *         permittedUse: string,
     *         permittedUseLabel: string,
     *         handlingMode: string,
     *         handlingModeLabel: string,
     *         targetEmail: string,
     *         channelOwnership: string,
     *         channelOwnershipLabel: string,
     *         channelFailureReason: string|null,
     *         channelFailureReasonLabel: string|null,
     *         verificationMethod: string|null,
     *         verificationMethodLabel: string|null,
     *         status: string,
     *         statusLabel: string,
     *         evidenceReference: string,
     *         evidenceVerifiedAt: string|null,
     *         isSynthetic: bool,
     *         actorEmail: string|null,
     *         decidedAt: string,
     *         expiresAt: string,
     *         consumedAt: string|null,
     *         revokedAt: string|null,
     *         revocationReason: string|null,
     *         isExpired: bool,
     *     }|null,
     *     recentDecisions: list<array{
     *         id: string,
     *         purpose: string,
     *         purposeLabel: string,
     *         permittedUse: string,
     *         permittedUseLabel: string,
     *         handlingMode: string,
     *         handlingModeLabel: string,
     *         targetEmail: string,
     *         channelOwnership: string,
     *         channelOwnershipLabel: string,
     *         channelFailureReason: string|null,
     *         channelFailureReasonLabel: string|null,
     *         verificationMethod: string|null,
     *         verificationMethodLabel: string|null,
     *         status: string,
     *         statusLabel: string,
     *         evidenceReference: string,
     *         evidenceVerifiedAt: string|null,
     *         isSynthetic: bool,
     *         actorEmail: string|null,
     *         decidedAt: string,
     *         expiresAt: string,
     *         consumedAt: string|null,
     *         revokedAt: string|null,
     *         revocationReason: string|null,
     *         isExpired: bool,
     *     }>,
     *     issuedHandoff: array{
     *         decisionId: string,
     *         recoveryUrl: string,
     *         targetEmail: string,
     *         expiresAt: string,
     *         isSynthetic: bool,
     *     }|null,
     * }
     */
    public static function staffMemberState(
        Member $member,
        AccountActivationGateGuard $gateGuard,
        Request $request,
    ): array {
        $signInAccount = $member->signInAccount()->first();

        $recentDecisions = $member->accountVerificationDecisions()
            ->with('actor:id,email')
            ->where('purpose', AccountVerificationPurpose::AccountRecovery->value)
            ->where('handling_mode', AccountVerificationHandlingMode::SelfService->value)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $activeDecision = $recentDecisions->first(
            static fn (AccountVerificationDecision $decision): bool => $decision->status === AccountVerificationDecisionStatus::Approved
                && ! $decision->isExpired(),
        );

        $rawHandoff = $request->session()->get('account_recovery_handoff');
        $issuedHandoff = null;

        if (
            is_array($rawHandoff)
            && is_string($rawHandoff['decisionId'] ?? null)
            && is_string($rawHandoff['recoveryUrl'] ?? null)
            && is_string($rawHandoff['targetEmail'] ?? null)
            && is_string($rawHandoff['expiresAt'] ?? null)
            && is_bool($rawHandoff['isSynthetic'] ?? null)
            && ($rawHandoff['memberId'] ?? null) === (string) $member->id
        ) {
            $issuedHandoff = [
                'decisionId' => $rawHandoff['decisionId'],
                'recoveryUrl' => $rawHandoff['recoveryUrl'],
                'targetEmail' => $rawHandoff['targetEmail'],
                'expiresAt' => $rawHandoff['expiresAt'],
                'isSynthetic' => $rawHandoff['isSynthetic'],
            ];
        }

        $isClosed = $member->standing->isClosed();
        $hasActivatedSignInAccount = $signInAccount !== null && $signInAccount->isActivated();
        $hasPrivilegedStaffPermissions = $signInAccount !== null && $signInAccount->hasAnyStaffPermission();

        return [
            'canIssue' => $gateGuard->canIssue() && ! $isClosed && $hasActivatedSignInAccount && ! $hasPrivilegedStaffPermissions,
            'isMemberClosed' => $isClosed,
            'isSyntheticMode' => $gateGuard->isSyntheticModeAllowed() && ! $gateGuard->isLiveDeliveryAuthorized(),
            'liveDeliveryAuthorized' => $gateGuard->isLiveDeliveryAuthorized(),
            'hasActivatedSignInAccount' => $hasActivatedSignInAccount,
            'hasPrivilegedStaffPermissions' => $hasPrivilegedStaffPermissions,
            'linkedAccountEmail' => $signInAccount?->email,
            'channelOwnershipOptions' => AccountContactChannelOwnership::options(),
            'activeDecision' => $activeDecision instanceof AccountVerificationDecision
                ? AccountActivationPresenter::decision($activeDecision)
                : null,
            'recentDecisions' => array_values(
                $recentDecisions
                    ->map(static fn (AccountVerificationDecision $decision): array => AccountActivationPresenter::decision($decision))
                    ->all(),
            ),
            'issuedHandoff' => $issuedHandoff,
        ];
    }
}
