<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyConversionUnitStatus;

final readonly class LegacyConversionUnitOutcome
{
    /**
     * @param  array<string, mixed>  $mappingMetadata
     */
    public function __construct(
        public LegacyConversionUnitStatus $status,
        public ?string $convertedTargetType = null,
        public ?int $convertedTargetId = null,
        public ?string $holdOrFailureCode = null,
        public ?string $holdOrFailureReason = null,
        public array $mappingMetadata = [],
    ) {}

    /**
     * @param  array<string, mixed>  $mappingMetadata
     */
    public static function converted(
        string $targetType,
        int $targetId,
        array $mappingMetadata = [],
    ): self {
        return new self(
            status: LegacyConversionUnitStatus::Converted,
            convertedTargetType: $targetType,
            convertedTargetId: $targetId,
            mappingMetadata: LegacyPayloadSanitizer::stripCredentials($mappingMetadata),
        );
    }

    /**
     * @param  array<string, mixed>  $mappingMetadata
     */
    public static function reused(
        string $targetType,
        int $targetId,
        array $mappingMetadata = [],
    ): self {
        return new self(
            status: LegacyConversionUnitStatus::Reused,
            convertedTargetType: $targetType,
            convertedTargetId: $targetId,
            mappingMetadata: LegacyPayloadSanitizer::stripCredentials($mappingMetadata),
        );
    }

    /**
     * @param  array<string, mixed>  $mappingMetadata
     */
    public static function held(
        string $code,
        string $reason,
        array $mappingMetadata = [],
    ): self {
        return new self(
            status: LegacyConversionUnitStatus::Held,
            holdOrFailureCode: $code,
            holdOrFailureReason: $reason,
            mappingMetadata: LegacyPayloadSanitizer::stripCredentials($mappingMetadata),
        );
    }

    /**
     * @param  array<string, mixed>  $mappingMetadata
     */
    public static function excluded(
        string $code,
        string $reason,
        array $mappingMetadata = [],
    ): self {
        return new self(
            status: LegacyConversionUnitStatus::Excluded,
            holdOrFailureCode: $code,
            holdOrFailureReason: $reason,
            mappingMetadata: LegacyPayloadSanitizer::stripCredentials($mappingMetadata),
        );
    }

    /**
     * @param  array<string, mixed>  $mappingMetadata
     */
    public static function failed(
        string $code,
        string $reason,
        array $mappingMetadata = [],
    ): self {
        return new self(
            status: LegacyConversionUnitStatus::Failed,
            holdOrFailureCode: $code,
            holdOrFailureReason: $reason,
            mappingMetadata: LegacyPayloadSanitizer::stripCredentials($mappingMetadata),
        );
    }
}
