<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

pest()->extend(TestCase::class);

test('debugbar endpoint is unavailable even in debug mode', function (): void {
    config(['app.debug' => true]);

    $this->get('/_debugbar/open')->assertNotFound();
});

test('basic test', function (): void {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});
