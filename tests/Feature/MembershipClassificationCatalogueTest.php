<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MembershipClassification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MembershipClassificationCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_member_is_seeded_as_the_single_active_default_classification(): void
    {
        $default = MembershipClassification::activeDefault();

        $this->assertSame('Regular Member', $default->name);
        $this->assertTrue($default->is_active);
        $this->assertTrue($default->is_default);
        $this->assertSame(1, MembershipClassification::query()->where('is_default', true)->count());
    }

    public function test_database_rejects_duplicate_case_insensitive_classification_names(): void
    {
        MembershipClassification::factory()->create([
            'name' => 'Associate Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        try {
            DB::table('membership_classifications')->insert([
                'name' => '  associate member  ',
                'description' => 'Duplicate variant',
                'is_active' => true,
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('Expected unique constraint violation for duplicate case-insensitive classification name.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', $exception->getCode());
        }
    }

    public function test_database_prevents_more_than_one_active_default_classification_concurrently(): void
    {
        try {
            DB::table('membership_classifications')->insert([
                'name' => 'Second Default Classification',
                'description' => null,
                'is_active' => true,
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('Expected partial unique index violation for second active default classification.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', $exception->getCode());
        }
    }

    public function test_selectable_options_exclude_deactivated_classifications_while_filter_options_and_members_preserve_them(): void
    {
        $activeLife = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $inactiveHonorary = MembershipClassification::factory()->inactive()->create([
            'name' => 'Honorary Member',
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($inactiveHonorary)
            ->create([
                'historical_classification' => 'Legacy Honorary',
                'legacy_source_dataset' => 'synthetic-legacy-2026-12',
                'legacy_source_collection' => 'legacy_members',
                'legacy_source_record_ref' => 'syn-cat-1001',
            ]);

        $selectableNames = MembershipClassification::selectableOptions()
            ->pluck('name')
            ->all();

        $this->assertContains('Regular Member', $selectableNames);
        $this->assertContains($activeLife->name, $selectableNames);
        $this->assertNotContains($inactiveHonorary->name, $selectableNames);

        $filterNames = MembershipClassification::filterOptions()
            ->pluck('name')
            ->all();

        $this->assertContains('Regular Member', $filterNames);
        $this->assertContains($activeLife->name, $filterNames);
        $this->assertContains($inactiveHonorary->name, $filterNames);

        $reloadedMember = Member::query()->with('classification')->findOrFail($member->id);

        $this->assertSame($inactiveHonorary->id, $reloadedMember->membership_classification_id);
        $this->assertSame('Honorary Member', $reloadedMember->membershipClassificationLabel());
        $this->assertSame('Legacy Honorary', $reloadedMember->historical_classification);
        $this->assertSame('synthetic-legacy-2026-12', $reloadedMember->legacy_source_dataset);
        $this->assertSame('legacy_members', $reloadedMember->legacy_source_collection);
        $this->assertSame('syn-cat-1001', $reloadedMember->legacy_source_record_ref);
    }
}
