<?php

namespace App\Support\Accounts;

use App\Support\SyntheticFixtures\SyntheticAccountProvisioningGuard;

class AccountActivationGateGuard
{
    public function __construct(
        private readonly SyntheticAccountProvisioningGuard $syntheticGuard,
    ) {}

    public function isLiveDeliveryAuthorized(): bool
    {
        return (bool) config('acms.account_activation.live_delivery_authorized', false);
    }

    public function isSyntheticModeAllowed(?string $connection = null): bool
    {
        return $this->syntheticGuard->isAllowed($connection);
    }

    public function canIssue(?string $connection = null): bool
    {
        return $this->isLiveDeliveryAuthorized() || $this->isSyntheticModeAllowed($connection);
    }

    public function assertCanIssue(?string $connection = null): bool
    {
        if ($this->isLiveDeliveryAuthorized()) {
            return false;
        }

        if ($this->isSyntheticModeAllowed($connection)) {
            return true;
        }

        throw new AccountActivationGateException(
            'Account activation verification and delivery require GATE-05 live authorization or an approved synthetic environment.',
        );
    }

    public function assertSyntheticDecisionRedeemable(?string $connection = null): void
    {
        if (! $this->isSyntheticModeAllowed($connection)) {
            throw new AccountActivationGateException(
                'Synthetic verification decisions confer no real authority outside an approved synthetic environment.',
            );
        }
    }
}
