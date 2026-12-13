<?php

namespace App\Enums;

enum MigrationRehearsalMode: string
{
    case Clean = 'clean';
    case Interrupted = 'interrupted';
    case Resumed = 'resumed';
    case UnchangedReplay = 'unchanged_replay';
    case ChangedInputFinalDelta = 'changed_input_final_delta';

    public function label(): string
    {
        return match ($this) {
            self::Clean => 'Clean Rehearsal Run',
            self::Interrupted => 'Interrupted Rehearsal Run',
            self::Resumed => 'Resumed Rehearsal Run',
            self::UnchangedReplay => 'Unchanged Replay Run',
            self::ChangedInputFinalDelta => 'Changed-Input Final Delta Run',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $mode): string => $mode->value,
            self::cases(),
        );
    }
}
