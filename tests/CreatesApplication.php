<?php

namespace Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        throw_if($app->configurationIsCached(), RuntimeException::class, 'Tests require uncached configuration.');

        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(ApplicationContract $app): void
            {
                // PHPUnit provides the test environment; do not read any environment files.
            }
        });

        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            throw_unless($app->environment('testing'), RuntimeException::class, 'Tests require the testing environment.');

            $app->make(Repository::class)->set('database.default', 'tenant');
            $app->make(Repository::class)->set('database.connections', [
                'landlord' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
                'tenant' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ]);
        });

        $app->make(Kernel::class)->bootstrap();

        $exitCode = Artisan::call('migrate', ['--database' => 'tenant']);

        if ($exitCode !== 0) {
            throw new RuntimeException(Artisan::output());
        }

        $exitCode = Artisan::call('migrate', ['--database' => 'landlord', '--path' => 'database/migrations/landlord']);

        if ($exitCode !== 0) {
            throw new RuntimeException(Artisan::output());
        }

        $this->normalizeTestSchema();
        $this->seedTestPartner();

        $tenant = new Tenant;
        $tenant->setAttribute('id', 1);
        $tenant->setAttribute('name', 'Test Tenant');
        $tenant->setAttribute('domain', 'inscripciones.expansion.com.test');
        $tenant->setAttribute('database', ':memory:');

        $app->instance('currentTenant', $tenant);

        RefreshDatabaseState::$inMemoryConnections = [];
        RefreshDatabaseState::$migrated = true;

        return $app;
    }

    protected function removeLegacyCheckoutProductColumn(): void
    {
        Schema::connection('tenant')->table('checkouts', function (Blueprint $table): void {
            $table->dropUnique(['product_id', 'user_id', 'amount']);
            $table->dropColumn('product_id');
        });
    }

    private function normalizeTestSchema(): void
    {
        $schema = Schema::connection('tenant');

        if ($schema->hasColumn('products', 'domain')
            && ! $schema->hasColumn('products', 'url')) {
            $schema->table('products', function (Blueprint $table): void {
                $table->renameColumn('domain', 'url');
            });
        }

        if ($schema->hasColumn('addresses', 'street_address')
            && ! $schema->hasColumn('addresses', 'street_number')) {
            $schema->table('addresses', function (Blueprint $table): void {
                $table->renameColumn('street_address', 'street_number');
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
            'legal' => 'Test Terms',
            'privacy' => 'Test Privacy Policy',
            'url' => 'https://inscripciones.expansion.com.test',
            'legal_name' => 'Test Corporation',
            'bank_name' => 'Test Bank',
            'bank_account' => '',
            'iban' => '',
            'bic' => '',
            'client_id' => $clientId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
