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
