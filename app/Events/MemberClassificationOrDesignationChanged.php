<?php

namespace App\Events;

use Carbon\CarbonImmutable;

final readonly class MemberClassificationOrDesignationChanged
{
    /**
     * @param  list<string>  $previousDesignations
     * @param  list<string>  $newDesignations
     */
    public function __construct(
        public int $memberId,
        public int $actorUserId,
        public int $previousClassificationId,
        public int $newClassificationId,
        public array $previousDesignations,
        public array $newDesignations,
        public bool $classificationChanged,
        public bool $designationsChanged,
        public CarbonImmutable $occurredAt,
        public ?string $externalApprovalReference = null,
    ) {}

    public function hasChanges(): bool
    {
        return $this->classificationChanged || $this->designationsChanged;
    }
}
