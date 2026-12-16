<?php

declare(strict_types=1);

namespace Tests\Unit;

/**
 * A basic test example.
 */
test('basic test', function (): void {
    expect(random_int(0, 1))->toBeGreaterThanOrEqual(0);
});
