<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TestDatabaseIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_application_gets_its_own_migrated_and_seeded_database(): void
    {
        $database = DB::connection();
        $pdo = $database->getPdo();

        $this->assertSame('tenant', $database->getName());
        $this->assertSame(['landlord', 'tenant'], array_keys(config('database.connections')));
        $landlord = DB::connection('landlord');
        $this->assertSame('sqlite', $landlord->getDriverName());
        $this->assertSame(':memory:', $landlord->getDatabaseName());
        $this->assertNull($landlord->getConfig('url'));
        $this->assertNotSame($pdo, $landlord->getPdo());
        $this->assertTrue(Schema::connection('landlord')->hasTable('mail_safety_counters'));
        $this->assertSame('sqlite', $database->getDriverName());
        $this->assertSame(':memory:', $database->getDatabaseName());
        $this->assertNull($database->getConfig('url'));
        $this->assertSame(1, (int) $database->scalar('PRAGMA foreign_keys'));
        $this->assertTrue(Schema::hasColumn('discounts', 'discountable_id'));
        $this->assertTrue(Schema::hasColumn('addresses', 'street_number'));
        $this->assertSame(1, (int) $database->scalar(
            'SELECT "notnull" FROM pragma_table_info(\'addresses\') WHERE name = ?',
            ['street_number'],
        ));
        $this->assertDatabaseHas('partners', ['slug' => 'expansion']);
        $this->assertDatabaseHas('clients', ['slug' => 'test-client']);

        $database->table('partners')->where('slug', 'expansion')->update(['name' => 'Changed']);
        $this->assertDatabaseHas('partners', ['slug' => 'expansion', 'name' => 'Changed']);

        $this->refreshApplication();

        $this->assertNotSame($pdo, DB::connection()->getPdo());
        $this->assertTrue(Schema::hasTable('deals'));
        $this->assertDatabaseHas('partners', ['slug' => 'expansion', 'name' => 'Test Partner']);
        $this->assertDatabaseHas('clients', ['slug' => 'test-client']);
    }
}
