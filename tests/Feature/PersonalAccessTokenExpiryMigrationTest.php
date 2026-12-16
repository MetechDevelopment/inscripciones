<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('expiration migration round trip preserves legacy tokens', function (): void {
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

    expect((array) (clone $row)->first())->toBe($legacy + ['expires_at' => null])
        ->and(array_column($database->select('PRAGMA index_info(personal_access_tokens_expires_at_index)'), 'name'))->toBe(['expires_at']);
    $expiry = ['expires_at' => '2027-01-01 09:00:00'];
    $row->update($expiry);
    expect((array) $row->first())->toBe($legacy + $expiry);

    $migration->down();

    expect(Schema::hasColumn('personal_access_tokens', 'expires_at'))->toBeFalse()
        ->and((array) $row->first())->toBe($legacy)
        ->and($database->select('PRAGMA index_list(personal_access_tokens)'))->toEqual($legacyIndexes);
});
