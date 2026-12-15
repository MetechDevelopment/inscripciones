<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_debugbar_endpoint_is_unavailable_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $this->get('/_debugbar/open')->assertNotFound();
    }

    public function test_basic_test(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }
}
