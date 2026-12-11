<?php

namespace Database\Factories;

use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CogsControlNumberRequestLink>
 */
class CogsControlNumberRequestLinkFactory extends Factory
{
    protected $model = CogsControlNumberRequestLink::class;

    public function definition(): array
    {
        $requestReference = 'COGS-REQ-'.fake()->unique()->numerify('2026-####');

        return [
            'pma_remittance_filing_id' => PmaRemittanceFiling::factory(),
            'request_reference' => $requestReference,
            'request_reference_normalized' => mb_strtolower($requestReference, 'UTF-8'),
            'relationship_evidence_source' => 'PMA National request logbook entry #14',
            'relationship_evidence_basis' => 'Confirmed via PMA National request logbook matching the filed remittance report.',
            'external_custody_reference' => null,
            'relationship_confirmed' => true,
            'linked_by_user_id' => User::factory(),
            'linked_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'link_fingerprint' => hash('sha256', Str::uuid()->toString()),
        ];
    }
}
