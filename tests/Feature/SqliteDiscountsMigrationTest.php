<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('the sqlite rebuild preserves discounts and linked deals', function (): void {
    $migration = '2022_05_19_100110_modify_discounts_table.php';
    $migrations = glob(database_path('migrations/*.php'));
    Assert::assertNotFalse($migrations);
    $earlierMigrations = array_filter(
        $migrations,
        fn (string $file): bool => basename($file) < $migration
    );

    // Start another empty in-memory connection and run the real migrations up to the old schema.
    DB::purge('tenant');
    Schema::clearResolvedInstance('db.schema');
    expect(Artisan::call('migrate', ['--realpath' => true, '--path' => array_values($earlierMigrations)]))->toBe(0);
    $database = DB::connection('tenant');
    $timestamp = '2022-05-01 09:00:00';
    $productId = $database->table('products')->insertGetId([
        'product_id' => 'legacy-product',
        'name' => 'Legacy Product',
        'start_date' => $timestamp,
        'end_date' => $timestamp,
    ]);
    $checkoutId = $database->table('checkouts')->insertGetId([
        'user_id' => 1,
        'product_id' => $productId,
        'method' => 'test',
        'token' => 'legacy-checkout',
    ]);
    $discount = [
        'id' => 41,
        'code' => 'LEGACY',
        'uses' => 2,
        'due_at' => '2022-06-01 10:00:00',
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ];
    $database->table('discounts')->insert($discount + ['quantity' => 25, 'product_id' => $productId]);
    $database->table('discounts')->insert([
        'id' => 100,
        'code' => 'DELETED',
        'quantity' => 10,
        'product_id' => $productId,
    ]);
    $database->table('discounts')->where('id', 100)->delete();
    $deal = [
        'id' => 5,
        'checkout_id' => $checkoutId,
        'discount_id' => $discount['id'],
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ];
    $database->table('deals')->insert($deal);

    expect(Artisan::call('migrate', ['--path' => ['database/migrations/'.$migration]]))->toBe(0);

    $this->assertDatabaseHas('discounts', $discount + [
        'discountable_id' => $productId,
        'discountable_type' => Product::class,
        'value' => 25,
        'type' => 'percentage',
        'concept' => null,
        'automatic' => false,
        'cumulable' => false,
        'min_amount' => 0,
        'min_quantity' => 0,
    ]);
    expect(Schema::hasColumn('discounts', 'product_id'))->toBeFalse()
        ->and(Schema::hasColumn('discounts', 'quantity'))->toBeFalse()
        ->and($database->select('PRAGMA foreign_key_list(discounts)'))->toBeEmpty()
        ->and(array_column($database->select('PRAGMA index_info(discounts_discountable_type_discountable_id_index)'), 'name'))->toBe(['discountable_type', 'discountable_id']);
    $this->assertDatabaseHas('deals', $deal);
    expect($database->select('PRAGMA foreign_key_check'))->toBeEmpty()
        ->and((int) $database->scalar('PRAGMA foreign_keys'))->toBe(1);

    $newDiscountId = $database->table('discounts')->insertGetId([
        'code' => 'NEW',
        'discountable_type' => Product::class,
        'discountable_id' => $productId,
        'value' => 10,
    ]);
    expect($newDiscountId)->toBe(101);

    $database->table('discounts')->where('id', $discount['id'])->update(['id' => 42]);
    $this->assertDatabaseHas('deals', ['id' => $deal['id'], 'discount_id' => 42]);
    $database->table('discounts')->where('id', 42)->delete();
    $this->assertDatabaseMissing('deals', ['id' => $deal['id']]);
    expect(fn () => $database->table('deals')->insert(['checkout_id' => $checkoutId, 'discount_id' => 42]))->toThrow(QueryException::class, 'FOREIGN KEY constraint failed');
});
