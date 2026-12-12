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

class AccountActivationPresenter
{
    /**
     * @return array{
     *     id: string,
     *     purpose: string,
     *     purposeLabel: string,
     *     permittedUse: string,
     *     permittedUseLabel: string,
     *     handlingMode: string,
     *     handlingModeLabel: string,
     *     targetEmail: string,
     *     channelOwnership: string,
     *     channelOwnershipLabel: string,
     *     channelFailureReason: string|null,
     *     channelFailureReasonLabel: string|null,
     *     verificationMethod: string|null,
     *     verificationMethodLabel: string|null,
     *     status: string,
     *     statusLabel: string,
     *     evidenceReference: string,
     *     evidenceVerifiedAt: string|null,
     *     isSynthetic: bool,
     *     actorEmail: string|null,
     *     decidedAt: string,
     *     expiresAt: string,
     *     consumedAt: string|null,
     *     revokedAt: string|null,
     *     revocationReason: string|null,
     *     isExpired: bool,
     * }
     */
    public static function decision(AccountVerificationDecision $decision): array
    {
        return [
            'id' => (string) $decision->id,
            'purpose' => $decision->purpose->value,
            'purposeLabel' => $decision->purpose->label(),
            'permittedUse' => $decision->permitted_use->value,
            'permittedUseLabel' => $decision->permitted_use->label(),
            'handlingMode' => $decision->handling_mode->value,
            'handlingModeLabel' => $decision->handling_mode->label(),
            'targetEmail' => $decision->target_email,
            'channelOwnership' => $decision->channel_ownership->value,
            'channelOwnershipLabel' => $decision->channel_ownership->label(),
            'channelFailureReason' => $decision->channel_failure_reason?->value,
            'channelFailureReasonLabel' => $decision->channel_failure_reason?->label(),
            'verificationMethod' => $decision->verification_method?->value,
            'verificationMethodLabel' => $decision->verification_method?->label(),
            'status' => $decision->status->value,
            'statusLabel' => $decision->status->label(),
            'evidenceReference' => $decision->evidence_reference,
            'evidenceVerifiedAt' => $decision->evidence_verified_at?->toIso8601String(),
            'isSynthetic' => $decision->is_synthetic,
            'actorEmail' => $decision->actor?->email,
            'decidedAt' => $decision->decided_at->toIso8601String(),
            'expiresAt' => $decision->expires_at->toIso8601String(),
            'consumedAt' => $decision->consumed_at?->toIso8601String(),
            'revokedAt' => $decision->revoked_at?->toIso8601String(),
            'revocationReason' => $decision->revocation_reason,
            'isExpired' => $decision->isExpired(),
        ];
    }

    /**
     * @return array{
     *     canIssue: bool,
     *     isMemberClosed: bool,
     *     isSyntheticMode: bool,
     *     liveDeliveryAuthorized: bool,
     *     hasActivatedSignInAccount: bool,
     *     hasUnactivatedSignInAccount: bool,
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
     *         activationUrl: string,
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
            ->where('purpose', AccountVerificationPurpose::AccountActivation->value)
            ->where('handling_mode', AccountVerificationHandlingMode::SelfService->value)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $activeDecision = $recentDecisions->first(
            static fn (AccountVerificationDecision $decision): bool => $decision->status === AccountVerificationDecisionStatus::Approved
                && ! $decision->isExpired(),
        );

        $rawHandoff = $request->session()->get('account_activation_handoff');
        $issuedHandoff = null;

        if (
            is_array($rawHandoff)
            && is_string($rawHandoff['decisionId'] ?? null)
            && is_string($rawHandoff['activationUrl'] ?? null)
            && is_string($rawHandoff['targetEmail'] ?? null)
            && is_string($rawHandoff['expiresAt'] ?? null)
            && is_bool($rawHandoff['isSynthetic'] ?? null)
            && ($rawHandoff['memberId'] ?? null) === (string) $member->id
        ) {
            $issuedHandoff = [
                'decisionId' => $rawHandoff['decisionId'],
                'activationUrl' => $rawHandoff['activationUrl'],
                'targetEmail' => $rawHandoff['targetEmail'],
                'expiresAt' => $rawHandoff['expiresAt'],
                'isSynthetic' => $rawHandoff['isSynthetic'],
            ];
        }

        $isClosed = $member->standing->isClosed();

        return [
            'canIssue' => $gateGuard->canIssue() && ! $isClosed,
            'isMemberClosed' => $isClosed,
            'isSyntheticMode' => $gateGuard->isSyntheticModeAllowed() && ! $gateGuard->isLiveDeliveryAuthorized(),
            'liveDeliveryAuthorized' => $gateGuard->isLiveDeliveryAuthorized(),
            'hasActivatedSignInAccount' => $signInAccount !== null && $signInAccount->isActivated(),
            'hasUnactivatedSignInAccount' => $signInAccount !== null && ! $signInAccount->isActivated(),
            'linkedAccountEmail' => $signInAccount?->email,
            'channelOwnershipOptions' => AccountContactChannelOwnership::options(),
            'activeDecision' => $activeDecision instanceof AccountVerificationDecision
                ? self::decision($activeDecision)
                : null,
            'recentDecisions' => array_values(
                $recentDecisions
                    ->map(static fn (AccountVerificationDecision $decision): array => self::decision($decision))
                    ->all(),
            ),
            'issuedHandoff' => $issuedHandoff,
        ];
    }
}
