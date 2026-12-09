<?php

namespace Apex\Audit\Tests;

use Apex\Audit\AuditServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [AuditServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('apex.audit.audit.signature.secret_key', base64_encode(str_repeat('k', 64)));
        $app['config']->set('apex.audit.tenancy.enabled', false);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        $this->artisan('migrate')->run();

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->integer('total');
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
