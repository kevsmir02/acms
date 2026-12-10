<?php

namespace App\Http\Presenters;

use App\Models\BalanceDefinition;

class BalanceDefinitionPresenter
{
    /**
     * @return array{
     *     id: string,
     *     title: string,
     *     description: string|null,
     *     isActive: bool,
     *     deactivatedAt: string|null,
     * }
     */
    public static function row(BalanceDefinition $balanceDefinition): array
    {
        return [
            'id' => (string) $balanceDefinition->id,
            'title' => $balanceDefinition->title,
            'description' => $balanceDefinition->description,
            'isActive' => $balanceDefinition->is_active,
            'deactivatedAt' => $balanceDefinition->deactivated_at?->utc()->toIso8601String(),
        ];
    }
}
