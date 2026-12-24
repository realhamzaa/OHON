<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Prepare an isolated schema additively. RefreshDatabase rolls test fixtures back. */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();
        // Multi-tenant fixture rows exercise the boundary around the primary test organization.
        \App\Modules\Core\Models\Organization::created(function ($organization) {
            if (config('ohon.organization_id') === null) {
                config(['ohon.organization_id'=>$organization->id]);
            }
        });
        $conn = config('database.default');
        if ($conn !== 'sqlite') {
            $db = (string) config("database.connections.$conn.database");
            if (! str_ends_with($db, '_test')) {
                throw new \RuntimeException("Refusing to run tests on database '$db'. Use a database whose name ends with _test (see phpunit.pgsql.xml).");
            }
        }
        if (!\Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated
            && in_array(\Illuminate\Foundation\Testing\RefreshDatabase::class,class_uses_recursive(static::class),true)) {
            if (!$this->app->environment('testing')) {
                throw new \RuntimeException('Database tests require APP_ENV=testing.');
            }
            $kernel = $this->app->make(\Illuminate\Contracts\Console\Kernel::class);
            if ($kernel->call('migrate',['--no-interaction'=>true]) !== 0) {
                throw new \RuntimeException($kernel->output());
            }
            if (config("database.connections.$conn.database") === ':memory:') {
                \Illuminate\Foundation\Testing\RefreshDatabaseState::$inMemoryConnections[$conn] = $this->app['db']->connection()->getPdo();
            }
            \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = true;
        }
    }
}
