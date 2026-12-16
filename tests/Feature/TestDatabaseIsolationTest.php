<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('each application gets its own migrated and seeded database', function (): void {
    $database = DB::connection();
    $pdo = $database->getPdo();

    expect($database->getName())->toBe('tenant')
        ->and(array_keys(config('database.connections')))->toBe(['landlord', 'tenant']);
    $landlord = DB::connection('landlord');
    expect($landlord->getDriverName())->toBe('sqlite')
        ->and($landlord->getDatabaseName())->toBe(':memory:')
        ->and($landlord->getConfig('url'))->toBeNull()
        ->and($landlord->getPdo())->not->toBe($pdo)
        ->and(Schema::connection('landlord')->hasTable('mail_safety_counters'))->toBeTrue()
        ->and($database->getDriverName())->toBe('sqlite')
        ->and($database->getDatabaseName())->toBe(':memory:')
        ->and($database->getConfig('url'))->toBeNull()
        ->and((int) $database->scalar('PRAGMA foreign_keys'))->toBe(1)
        ->and(Schema::hasColumn('discounts', 'discountable_id'))->toBeTrue()
        ->and(Schema::hasColumn('addresses', 'street_number'))->toBeTrue()
        ->and((int) $database->scalar(
            'SELECT "notnull" FROM pragma_table_info(\'addresses\') WHERE name = ?',
            ['street_number'],
        ))->toBe(1);
    $this->assertDatabaseHas('partners', ['slug' => 'expansion']);
    $this->assertDatabaseHas('clients', ['slug' => 'test-client']);

    $database->table('partners')->where('slug', 'expansion')->update(['name' => 'Changed']);
    $this->assertDatabaseHas('partners', ['slug' => 'expansion', 'name' => 'Changed']);

    $this->refreshApplication();

    expect(DB::connection()->getPdo())->not->toBe($pdo)
        ->and(Schema::hasTable('deals'))->toBeTrue();
    $this->assertDatabaseHas('partners', ['slug' => 'expansion', 'name' => 'Test Partner']);
    $this->assertDatabaseHas('clients', ['slug' => 'test-client']);
});
