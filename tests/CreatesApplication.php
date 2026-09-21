<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Multitenancy\Models\Tenant;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        if ($app->environment('testing')) {
            // Tests must never run RefreshDatabase against a real tenant.
            // Reuse the local MySQL credentials but point the tenant connection
            // at the dedicated test database created for this suite.
            $database = env('TEST_DB_DATABASE', 'inscripcionesexp_test');
            $tenantConnection = $app['config']->get('database.connections.mysql');
            $tenantConnection['database'] = $database;
            $tenantConnection['url'] = null;

            $app['config']->set('database.default', 'tenant');
            $app['config']->set('database.connections.tenant', $tenantConnection);

            DB::purge('tenant');
            DB::reconnect('tenant');

            if (! RefreshDatabaseState::$migrated) {
                Artisan::call('migrate:fresh', [
                    '--database' => 'tenant',
                    '--force' => true,
                ]);

                $this->normalizeTestSchema();
                $this->seedTestPartner();
                RefreshDatabaseState::$migrated = true;
            }

            $tenant = new Tenant;
            $tenant->setAttribute('id', 1);
            $tenant->setAttribute('name', 'Test Tenant');
            $tenant->setAttribute('domain', 'inscripciones.expansion.com.test');
            $tenant->setAttribute('database', $database);

            $app->instance('currentTenant', $tenant);
        }

        return $app;
    }

    private function normalizeTestSchema(): void
    {
        $schema = Schema::connection('tenant');

        if ($schema->hasColumn('addresses', 'street_address')
            && ! $schema->hasColumn('addresses', 'street_number')) {
            $schema->table('addresses', function (Blueprint $table): void {
                $table->string('street_number', 100)->nullable();
            });

            DB::connection('tenant')->statement(
                'UPDATE addresses SET street_number = street_address WHERE street_number IS NULL'
            );

            $schema->table('addresses', function (Blueprint $table): void {
                $table->dropColumn('street_address');
            });
        }
    }

    private function seedTestPartner(): void
    {
        $partners = DB::connection('tenant')->table('partners');

        if ($partners->where('slug', 'expansion')->exists()) {
            return;
        }

        $clientId = DB::connection('tenant')->table('clients')->insertGetId([
            'name' => 'Test Client',
            'slug' => 'test-client',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $partners->insert([
            'name' => 'Test Partner',
            'slug' => 'expansion',
            'image' => 'test-partner.png',
            'corporation' => 'Test Corporation',
            'client_id' => $clientId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
