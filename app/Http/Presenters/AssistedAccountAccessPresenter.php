<?php

namespace App\Http\Presenters;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPurpose;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Support\Accounts\AccountActivationGateGuard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class AssistedAccountAccessPresenter
{
    /**
     * @return array{
     *     canIssue: bool,
     *     isMemberClosed: bool,
     *     isSyntheticMode: bool,
     *     liveDeliveryAuthorized: bool,
     *     hasActivatedSignInAccount: bool,
     *     hasUnactivatedSignInAccount: bool,
     *     hasPrivilegedStaffPermissions: bool,
     *     linkedAccountEmail: string|null,
     *     recommendedPurpose: string,
     *     maxEvidenceAgeHours: int,
     *     tokenTtlMinutes: int,
     *     defaultEvidenceVerifiedAt: string,
     *     purposeOptions: list<array{value: string, label: string}>,
     *     channelFailureReasonOptions: list<array{value: string, label: string}>,
     *     verificationMethodOptions: list<array{value: string, label: string}>,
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
     *         purpose: string,
     *         purposeLabel: string,
     *         handoffUrl: string,
     *         targetEmail: string,
     *         channelFailureReasonLabel: string,
     *         verificationMethodLabel: string,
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
            ->where('handling_mode', AccountVerificationHandlingMode::Assisted->value)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $activeDecision = $recentDecisions->first(
            static fn (AccountVerificationDecision $decision): bool => $decision->status === AccountVerificationDecisionStatus::Approved
                && ! $decision->isExpired(),
        );

        $rawHandoff = $request->session()->get('assisted_account_access_handoff');
        $issuedHandoff = null;

        if (
            is_array($rawHandoff)
            && is_string($rawHandoff['decisionId'] ?? null)
            && is_string($rawHandoff['purpose'] ?? null)
            && is_string($rawHandoff['purposeLabel'] ?? null)
            && is_string($rawHandoff['handoffUrl'] ?? null)
            && is_string($rawHandoff['targetEmail'] ?? null)
            && is_string($rawHandoff['channelFailureReasonLabel'] ?? null)
            && is_string($rawHandoff['verificationMethodLabel'] ?? null)
            && is_string($rawHandoff['expiresAt'] ?? null)
            && is_bool($rawHandoff['isSynthetic'] ?? null)
            && ($rawHandoff['memberId'] ?? null) === (string) $member->id
        ) {
            $issuedHandoff = [
                'decisionId' => $rawHandoff['decisionId'],
                'purpose' => $rawHandoff['purpose'],
                'purposeLabel' => $rawHandoff['purposeLabel'],
                'handoffUrl' => $rawHandoff['handoffUrl'],
                'targetEmail' => $rawHandoff['targetEmail'],
                'channelFailureReasonLabel' => $rawHandoff['channelFailureReasonLabel'],
                'verificationMethodLabel' => $rawHandoff['verificationMethodLabel'],
                'expiresAt' => $rawHandoff['expiresAt'],
                'isSynthetic' => $rawHandoff['isSynthetic'],
            ];
        }

        $isClosed = $member->standing->isClosed();
        $hasActivatedSignInAccount = $signInAccount !== null && $signInAccount->isActivated();
        $hasUnactivatedSignInAccount = $signInAccount !== null && ! $signInAccount->isActivated();
        $hasPrivilegedStaffPermissions = $signInAccount !== null && $signInAccount->hasAnyStaffPermission();

        $recommendedPurpose = $hasActivatedSignInAccount
            ? AccountVerificationPurpose::AccountRecovery
            : AccountVerificationPurpose::AccountActivation;

        $purposeOptions = array_map(
            static fn (AccountVerificationPurpose $purpose): array => [
                'value' => $purpose->value,
                'label' => $purpose->label(),
            ],
            AccountVerificationPurpose::cases(),
        );

        return [
            'canIssue' => $gateGuard->canIssue() && ! $isClosed && ! $hasPrivilegedStaffPermissions,
            'isMemberClosed' => $isClosed,
            'isSyntheticMode' => $gateGuard->isSyntheticModeAllowed() && ! $gateGuard->isLiveDeliveryAuthorized(),
            'liveDeliveryAuthorized' => $gateGuard->isLiveDeliveryAuthorized(),
            'hasActivatedSignInAccount' => $hasActivatedSignInAccount,
            'hasUnactivatedSignInAccount' => $hasUnactivatedSignInAccount,
            'hasPrivilegedStaffPermissions' => $hasPrivilegedStaffPermissions,
            'linkedAccountEmail' => $signInAccount?->email,
            'recommendedPurpose' => $recommendedPurpose->value,
            'maxEvidenceAgeHours' => max(1, (int) config('acms.account_assistance.max_evidence_age_hours', 24)),
            'tokenTtlMinutes' => max(5, (int) config('acms.account_assistance.token_ttl_minutes', 30)),
            'defaultEvidenceVerifiedAt' => CarbonImmutable::now('Asia/Manila')->format('Y-m-d\TH:i'),
            'purposeOptions' => $purposeOptions,
            'channelFailureReasonOptions' => AccountChannelFailureReason::options(),
            'verificationMethodOptions' => AccountAssistedVerificationMethod::options(),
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
