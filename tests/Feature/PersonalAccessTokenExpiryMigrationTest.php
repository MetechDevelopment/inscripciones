<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PersonalAccessTokenExpiryMigrationTest extends TestCase
{
    public function test_expiration_migration_round_trip_preserves_legacy_tokens(): void
    {
        $migration = require database_path('migrations/2026_12_10_000000_add_expires_at_to_personal_access_tokens_table.php');
        $database = DB::connection('tenant');
        $migration->down();

        $tokens = $database->table('personal_access_tokens');
        $id = $tokens->insertGetId([
            'tokenable_type' => User::class,
            'tokenable_id' => 1,
            'name' => 'Legacy fixture',
            'token' => str_repeat('0', 64),
            'abilities' => '["*"]',
            'created_at' => '2024-01-01 09:00:00',
            'updated_at' => '2024-01-01 10:00:00',
            'last_used_at' => '2024-01-01 10:00:00',
        ]);
        $row = $tokens->where('id', $id);
        $legacy = (array) (clone $row)->first();
        $legacyIndexes = $database->select('PRAGMA index_list(personal_access_tokens)');

        $migration->up();

        $this->assertSame($legacy + ['expires_at' => null], (array) (clone $row)->first());
        $this->assertSame(
            ['expires_at'],
            array_column($database->select('PRAGMA index_info(personal_access_tokens_expires_at_index)'), 'name')
        );
        $expiry = ['expires_at' => '2027-01-01 09:00:00'];
        $row->update($expiry);
        $this->assertSame($legacy + $expiry, (array) $row->first());

        $migration->down();

        $this->assertFalse(Schema::hasColumn('personal_access_tokens', 'expires_at'));
        $this->assertSame($legacy, (array) $row->first());
        $this->assertEquals($legacyIndexes, $database->select('PRAGMA index_list(personal_access_tokens)'));
    }
}
