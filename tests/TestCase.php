<?php

namespace Tests;

use App\Support\Database\DatabaseTargetGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        $uses = $this->traitsUsedByTest ?? class_uses_recursive(static::class);

        if (
            isset($uses[RefreshDatabase::class])
            || isset($uses[DatabaseMigrations::class])
            || isset($uses[DatabaseTruncation::class])
            || isset($uses[DatabaseTransactions::class])
        ) {
            $this->assertSafeTestDatabaseTargets();
        }

        /** @var array<class-string, class-string> $booted */
        $booted = parent::setUpTraits();

        return $booted;
    }

    protected function assertSafeTestDatabaseTargets(): void
    {
        $guard = $this->app->make(DatabaseTargetGuard::class);

        $connections = method_exists($this, 'connectionsToTransact')
            ? $this->connectionsToTransact()
            : [config('database.default')];

        if (! is_array($connections) || $connections === []) {
            $guard->assertSafeForDestructiveTestOperation();

            return;
        }

        foreach ($connections as $connection) {
            $guard->assertSafeForDestructiveTestOperation(is_string($connection) ? $connection : null);
        }
    }
}
