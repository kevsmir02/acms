<?php

namespace App\Http\Presenters;

use App\Models\MembershipClassification;

class MembershipClassificationPresenter
{
    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     description: string|null,
     *     isActive: bool,
     *     isDefault: bool,
     *     memberCount: int,
     *     createdAt: string|null,
     *     updatedAt: string|null,
     *     legacySourceRecordRef: string|null,
     *     legacySourceCreatedAt: string|null,
     *     legacySourceUpdatedAt: string|null,
     * }
     */
    public static function catalogueRow(MembershipClassification $classification): array
    {
        $memberCount = $classification->getAttribute('members_count');

        return [
            'id' => (string) $classification->id,
            'name' => $classification->name,
            'description' => $classification->description,
            'isActive' => $classification->is_active,
            'isDefault' => $classification->is_default,
            'memberCount' => is_numeric($memberCount) ? (int) $memberCount : 0,
            'createdAt' => $classification->created_at?->utc()->toIso8601String(),
            'updatedAt' => $classification->updated_at?->utc()->toIso8601String(),
            'legacySourceRecordRef' => $classification->legacy_source_record_ref,
            'legacySourceCreatedAt' => $classification->legacy_source_created_at,
            'legacySourceUpdatedAt' => $classification->legacy_source_updated_at,
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     isActive: bool,
     *     isDefault: bool,
     * }
     */
    public static function option(MembershipClassification $classification): array
    {
        return [
            'id' => (string) $classification->id,
            'name' => $classification->name,
            'isActive' => $classification->is_active,
            'isDefault' => $classification->is_default,
        ];
    }
}
