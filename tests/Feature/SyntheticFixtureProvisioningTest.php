<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureGuardException;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SyntheticFixtureProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_invocation_refuses_in_production_environment_before_any_write(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
        config()->set('app.env', 'production');
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['acms_test']);

        $this->expectException(SyntheticFixtureGuardException::class);

        try {
            app(SyntheticFixtureSeeder::class)->seed();
        } finally {
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
            $this->assertSame(0, LegacyIdentityCandidate::query()->count());
        }
    }

    public function test_direct_invocation_refuses_when_resolved_database_target_is_unapproved(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['some_other_approved_db']);

        $this->expectException(SyntheticFixtureGuardException::class);

        try {
            app(SyntheticFixtureSeeder::class)->seed();
        } finally {
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
            $this->assertSame(0, LegacyIdentityCandidate::query()->count());
        }
    }

    public function test_direct_invocation_refuses_when_synthetic_fixtures_flag_is_disabled(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', false);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['acms_test']);

        $this->expectException(SyntheticFixtureGuardException::class);

        try {
            app(SyntheticFixtureSeeder::class)->seed();
        } finally {
            $this->assertSame(0, Member::query()->count());
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_artisan_command_fails_closed_for_unapproved_database_target(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['not_the_resolved_db']);

        $this->artisan('acms:seed-synthetic-fixtures')
            ->assertFailed();

        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, User::query()->count());
    }

    public function test_artisan_command_seeds_deterministic_synthetic_fixtures_idempotently(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);

        $this->artisan('acms:seed-synthetic-fixtures')
            ->assertSuccessful();

        $this->artisan('acms:seed-synthetic-fixtures')
            ->assertSuccessful();

        $primaryMemberAccount = User::query()
            ->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)
            ->firstOrFail();
        $primaryMember = $primaryMemberAccount->member;

        $this->assertNotNull($primaryMember);
        $this->assertTrue($primaryMemberAccount->isActivated());
        $this->assertSame('Life Member - Past President', $primaryMember->historical_classification);
        $this->assertSame('synthetic-legacy-2026-12', $primaryMember->legacy_source_dataset);
        $this->assertSame('legacy_members', $primaryMember->legacy_source_collection);
        $this->assertSame('syn-member-1001', $primaryMember->legacy_source_record_ref);
        $this->assertNotSame($primaryMemberAccount->email, $primaryMember->contact_email);

        $secondMemberAccount = User::query()
            ->where('email', SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL)
            ->firstOrFail();
        $secondMember = $secondMemberAccount->member;

        $this->assertNotNull($secondMember);
        $this->assertContains('Past President', $secondMember->designations);
        $this->assertContains('Officer', $secondMember->designations);
        $this->assertFalse($secondMemberAccount->hasPermission(Permission::BrowseRoster));

        $staffOperator = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)
            ->firstOrFail();

        $this->assertTrue($staffOperator->isActivated());
        $this->assertTrue($staffOperator->hasPermission(Permission::BrowseRoster));
        $this->assertNull($staffOperator->member_id);

        $outsider = User::query()
            ->where('email', SyntheticFixtureSeeder::OUTSIDER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($outsider->isActivated());
        $this->assertNull($outsider->member_id);
        $this->assertFalse($outsider->hasPermission(Permission::BrowseRoster));

        $candidate = LegacyIdentityCandidate::query()
            ->where('legacy_source_record_ref', 'syn-ambiguous-9001')
            ->firstOrFail();

        $this->assertNull($candidate->resolved_member_id);

        $this->assertSame(2, Member::query()->count());
        $this->assertSame(4, User::query()->count());
        $this->assertSame(1, LegacyIdentityCandidate::query()->count());
    }

    public function test_no_public_http_route_exposes_synthetic_fixture_provisioning(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = strtolower($route->uri());
            $name = strtolower((string) $route->getName());

            $this->assertStringNotContainsString('fixture', $uri);
            $this->assertStringNotContainsString('seed', $uri);
            $this->assertStringNotContainsString('fixture', $name);
            $this->assertStringNotContainsString('seed', $name);
        }
    }
}
