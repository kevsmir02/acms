<?php

namespace App\Enums;

enum LegacyElectionCountScope: string
{
    case CandidateTally = 'candidate_tally';
    case RepeatedGroup = 'repeated_group';
    case RecordedResult = 'recorded_result';

    public function label(): string
    {
        return match ($this) {
            self::CandidateTally => 'Aggregate Candidate Tally',
            self::RepeatedGroup => 'Preserved Repeated Choice / Group',
            self::RecordedResult => 'Recorded Historical Result',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $scope): string => $scope->value,
            self::cases(),
        );
    }
}
