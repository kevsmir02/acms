<?php

namespace Database\Factories;

use App\Models\CogsControlNumberRequest;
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
        return [
            'pma_remittance_filing_id' => PmaRemittanceFiling::factory(),
            'cogs_control_number_request_id' => CogsControlNumberRequest::factory(),
            'relationship_evidence_source' => 'PMA National request logbook entry #14',
            'relationship_evidence_basis' => 'Confirmed via PMA National request logbook matching the filed remittance report.',
            'relationship_confirmed' => true,
            'linked_by_user_id' => User::factory(),
            'linked_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'link_fingerprint' => hash('sha256', Str::uuid()->toString()),
        ];
    }
}
