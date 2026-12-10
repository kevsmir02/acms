<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\MemberProfileEvent;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\Database\DatabaseTargetGuardException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TestDatabaseSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_destructive_guard_refuses_non_testing_environments_even_with_approved_database_name(): void
    {
        $sentinel = Member::factory()->create(['last_name' => 'Sentinel']);

        foreach (['production', 'local', 'staging'] as $environment) {
            $this->app->detectEnvironment(static fn (): string => $environment);
            config()->set('app.env', $environment);

            $this->artisan('acms:prepare-test-database')->assertFailed();
            $this->artisan('acms:clear-test-roster')->assertFailed();
        }

        $this->assertDatabaseHas('members', ['id' => $sentinel->id, 'last_name' => 'Sentinel']);
    }

    public function test_destructive_guard_refuses_when_destructive_flag_is_disabled(): void
    {
        $sentinel = Member::factory()->create(['last_name' => 'Sentinel']);
        config()->set('acms.test_database.allow_destructive', false);

        $this->artisan('acms:prepare-test-database')->assertFailed();
        $this->artisan('acms:clear-test-roster')->assertFailed();

        $this->assertDatabaseHas('members', ['id' => $sentinel->id]);
    }

    public function test_destructive_guard_refuses_db_url_override_before_any_operation(): void
    {
        $sentinel = Member::factory()->create(['last_name' => 'Sentinel']);
        config()->set(
            'database.connections.pgsql.url',
            'postgres://acms_test:acms_test_secret@127.0.0.1:5433/acms_test',
        );

        $this->artisan('acms:prepare-test-database')->assertFailed();
        $this->artisan('acms:clear-test-roster')->assertFailed();

        $this->assertDatabaseHas('members', ['id' => $sentinel->id]);
    }

    public function test_destructive_guard_refuses_unapproved_host_port_username_and_database(): void
    {
        $sentinel = Member::factory()->create(['last_name' => 'Sentinel']);
        $guard = app(DatabaseTargetGuard::class);

        $originalConnectionConfig = config('database.connections.pgsql');

        $invalidOverrides = [
            'unapproved host' => ['host' => 'db.remote.internal'],
            'dev port' => ['port' => '5432'],
            'unapproved username' => ['username' => 'acms_dev'],
            'unapproved database' => ['database' => 'acms_dev'],
            'unapproved driver' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'read write split' => ['read' => ['host' => ['127.0.0.1']], 'write' => ['host' => ['127.0.0.1']]],
        ];

        foreach ($invalidOverrides as $label => $override) {
            config()->set('database.connections.pgsql', array_merge((array) $originalConnectionConfig, $override));

            try {
                $guard->assertSafeForDestructiveTestOperation('pgsql');
                $this->fail(sprintf('Expected refusal for %s.', $label));
            } catch (DatabaseTargetGuardException) {
                $this->addToAssertionCount(1);
            } finally {
                config()->set('database.connections.pgsql', $originalConnectionConfig);
            }
        }

        $this->assertDatabaseHas('members', ['id' => $sentinel->id]);
    }

    public function test_destructive_guard_refuses_ambient_libpq_and_db_url_env_overrides(): void
    {
        $sentinel = Member::factory()->create(['last_name' => 'Sentinel']);
        $guard = app(DatabaseTargetGuard::class);

        foreach (['DB_URL', 'PGHOST', 'PGPORT', 'PGDATABASE', 'PGUSER', 'PGSERVICE', 'PGOPTIONS'] as $variable) {
            $previousGetenv = getenv($variable);
            $hadServer = array_key_exists($variable, $_SERVER);
            $previousServer = $_SERVER[$variable] ?? null;
            $hadEnv = array_key_exists($variable, $_ENV);
            $previousEnv = $_ENV[$variable] ?? null;

            try {
                putenv($variable.'=unapproved_override');
                $_SERVER[$variable] = 'unapproved_override';
                $_ENV[$variable] = 'unapproved_override';

                try {
                    $guard->assertSafeForDestructiveTestOperation('pgsql');
                    $this->fail(sprintf('Expected refusal when %s is set.', $variable));
                } catch (DatabaseTargetGuardException $exception) {
                    $this->assertStringContainsString($variable, $exception->getMessage());
                }
            } finally {
                if ($previousGetenv === false) {
                    putenv($variable);
                } else {
                    putenv($variable.'='.$previousGetenv);
                }

                if ($hadServer) {
                    $_SERVER[$variable] = $previousServer;
                } else {
                    unset($_SERVER[$variable]);
                }

                if ($hadEnv) {
                    $_ENV[$variable] = $previousEnv;
                } else {
                    unset($_ENV[$variable]);
                }
            }
        }

        $this->assertSame('pgsql', $guard->assertSafeForDestructiveTestOperation('pgsql'));
        $this->assertDatabaseHas('members', ['id' => $sentinel->id]);
    }

    public function test_clear_test_roster_command_clears_members_and_events_on_approved_test_database(): void
    {
        $member = Member::factory()->create();
        $memberAccount = User::factory()->forMember($member)->create();
        $staffAccount = User::factory()->create(['member_id' => null]);
        $staffAccount->grantPermission(Permission::BrowseRoster);

        MemberProfileEvent::query()->create([
            'actor_user_id' => $memberAccount->id,
            'member_id' => $member->id,
            'occurred_at' => now(),
            'changed_fields' => ['phone'],
        ]);

        $this->artisan('acms:clear-test-roster')
            ->assertSuccessful();

        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, MemberProfileEvent::query()->count());
        $this->assertNull($memberAccount->fresh()?->member_id);
        $this->assertTrue($staffAccount->fresh()?->hasPermission(Permission::BrowseRoster));
    }

    public function test_no_public_http_route_exposes_destructive_test_database_commands(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = strtolower($route->uri());
            $name = strtolower((string) $route->getName());

            foreach (['prepare-test', 'clear-test', 'test-database', 'test-roster', 'migrate'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $uri);
                $this->assertStringNotContainsString($forbidden, $name);
            }
        }
    }
}
