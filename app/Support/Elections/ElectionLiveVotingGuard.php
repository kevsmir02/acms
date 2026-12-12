<?php

namespace App\Support\Elections;

class ElectionLiveVotingGuard
{
    public const string HOLD_REFERENCE = 'GATE-01';

    public function isLiveVotingEnabled(): bool
    {
        return false;
    }

    /**
     * @return array{enabled: bool, statusLabel: string, holdReference: string, summary: string}
     */
    public function statusSummary(): array
    {
        return [
            'enabled' => false,
            'statusLabel' => 'Live voting disabled',
            'holdReference' => self::HOLD_REFERENCE,
            'summary' => 'Election preparation is separate from opening. All live voting remains disabled until GATE-01 authority clearance and independent release approval are recorded (ADR 0002).',
        ];
    }
}
