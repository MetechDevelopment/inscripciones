<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('login accepts only the four exact https origins', function (string $referer): void {
    $user = User::factory()->create(['role' => 'staff']);

    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ], ['User-Agent' => 'Trackit browser', 'Referer' => $referer])->assertOk();
    $token = $response->json('access_token');

    expect($token)->toBeString();
    $response->assertExactJson(['status' => 'OK', 'access_token' => $token]);
    $this->withToken($token)->getJson('/api/v1/products')->assertOk();
})->with('allowedReferers');

dataset('allowedReferers', function (): array {
    return [
        ['https://trackit.expomark.es'],
        ['https://trackit.metech.es/login'],
        ['https://trackit-2.pages.dev/'],
        ['https://trackit-unified.metech.workers.dev/login?next=events'],
        ['https://TRACKIT.EXPOMARK.ES:443/login'],
    ];
});

test('login rejects other origins and missing headers without changing tokens', function (?string $referer, ?string $userAgent): void {
    $user = User::factory()->create(['role' => 'staff']);
    $token = $user->createToken('existing');
    $original = $user->fresh()->getAttributes();

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
        'referer' => 'https://trackit.expomark.es',
        'user_agent' => 'Browser',
    ], [
        'User-Agent' => $userAgent,
        'Referer' => $referer,
        'Origin' => 'https://trackit.expomark.es',
    ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

    expect($user->tokens()->whereKey($token->accessToken->id)->exists())->toBeTrue()
        ->and($user->tokens()->count())->toBe(1)
        ->and($user->fresh()->getAttributes())->toBe($original);
})->with('blockedHeaders');

dataset('blockedHeaders', function (): array {
    $headers = [];
    foreach ([
        null,
        '',
        '   ',
        'not a URL',
        '//trackit.expomark.es/login',
        'https://expomark.es/',
        'https://metech.es/',
        'https://pages.dev/',
        'https://trackitsuite.com/',
        'https://other.pages.dev/',
        'https://sub.trackit.expomark.es/',
        'https://trackit.expomark.es.evil.test/',
        'https://evil.test/?next=https://trackit.expomark.es',
        'https://trackit.expomark.es@evil.test/',
        'https://user@trackit.expomark.es/',
        'https://user:password@trackit.expomark.es/',
        'http://trackit.expomark.es/',
        'https://trackit.expomark.es:8443/',
        'https://trackit.expomark.es./',
    ] as $referer) {
        $headers[] = [$referer, 'Trackit browser'];
    }

    foreach ([null, '', '   '] as $userAgent) {
        $headers[] = ['https://trackit.expomark.es/', $userAgent];
    }

    return $headers;
});
