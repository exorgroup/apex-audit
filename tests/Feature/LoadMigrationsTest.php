<?php

use Apex\Audit\AuditServiceProvider;
use Orchestra\Testbench\TestCase;

/** A multi-tenant host turns migration loading off and publishes them into its tenant folder. */
abstract class NoMigrationsTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AuditServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('apex.audit.audit.load_migrations', false);
    }
}

uses(NoMigrationsTestCase::class);

it('does not load its migrations when load_migrations is false', function () {
    expect(collect(app('migrator')->paths())->filter(fn ($path) => str_contains($path, 'apex-audit') || str_contains($path, '/database/migrations')))->toBeEmpty();
});

it('loads them by default', function () {
    config()->set('apex.audit.audit.load_migrations', true);
    (new AuditServiceProvider(app()))->boot();

    expect(collect(app('migrator')->paths())->filter(fn ($path) => str_ends_with(rtrim($path, '/'), 'database/migrations')))->not->toBeEmpty();
});
