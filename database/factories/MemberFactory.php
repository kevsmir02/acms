<?php

namespace Database\Factories;

use App\Enums\MemberStanding;
use App\Models\Member;
use App\Models\MembershipClassification;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Member> */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->optional()->firstName(),
            'last_name' => fake()->lastName(),
            'pma_number' => 'PMA-'.fake()->numerify('######'),
            'prc_number' => fake()->numerify('00#####'),
            'contact_email' => fake()->unique()->safeEmail(),
            'phone' => '+63 9'.fake()->numerify('## ### ####'),
            'mailing_address' => fake()->streetAddress().', Angeles City, Pampanga',
            'birth_date' => fake()->dateTimeBetween('-70 years', '-28 years')->format('Y-m-d'),
            'field_of_practice' => fake()->randomElement([
                'Internal Medicine',
                'Pediatrics',
                'Family Medicine',
                'General Surgery',
                'Obstetrics and Gynecology',
            ]),
            'licence_expiry_date' => fake()->dateTimeBetween('+6 months', '+3 years')->format('Y-m-d'),
            'membership_classification' => 'Regular Member',
            'historical_classification' => null,
            'designations' => [],
            'standing' => MemberStanding::Active->value,
            'closed_at' => null,
            'closed_by_user_id' => null,
            'closure_reason' => null,
            'closure_approval_reference' => null,
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ];
    }

    public function deceased(
        ?string $reason = 'Documented synthetic membership closure.',
        ?string $approvalReference = 'SYN-CLOSURE-2026-001',
    ): static {
        return $this->state(fn (): array => [
            'standing' => MemberStanding::Deceased->value,
            'closed_at' => now()->utc(),
            'closure_reason' => $reason,
            'closure_approval_reference' => $approvalReference,
        ]);
    }

    public function forClassification(MembershipClassification $classification): static
    {
        return $this->state(fn (): array => [
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
        ]);
    }

    public function withHistoricalProvenance(
        string $dataset,
        string $collection,
        string $recordRef,
        string $historicalClassification,
    ): static {
        return $this->state(fn (): array => [
            'membership_classification' => $historicalClassification,
            'historical_classification' => $historicalClassification,
            'legacy_source_dataset' => $dataset,
            'legacy_source_collection' => $collection,
            'legacy_source_record_ref' => $recordRef,
        ]);
    }
}
