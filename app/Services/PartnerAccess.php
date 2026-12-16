<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @phpstan-type Entry array{slug: string, name: string, partner_id: int}
 */
class PartnerAccess
{
    public const string SESSION_KEY = 'partner.slug';

    public function __construct(private WebSession $webSession) {}

    /** @return array<string, Entry> */
    public function entries(Request $request): array
    {
        $user = $request->user('web');

        if (! $user instanceof User
            || Tenant::current()?->domain !== 'unidadeditorial.es'
            || ! $request->hasSession()
            || ! in_array($user->role, ['admin', 'financial', 'superadmin'], true)
            || ! $this->webSession->matches($request, $user)) {
            return [];
        }

        $catalogue = config('partners');
        $partners = Partner::query()->whereIn('slug', array_keys($catalogue))->get(['id', 'slug'])->groupBy('slug');
        $entries = [];

        foreach ($catalogue as $slug => $name) {
            $matches = $partners->get($slug);
            if ($matches?->count() === 1) {
                $entries[$slug] = ['slug' => $slug, 'name' => $name, 'partner_id' => $matches->first()->id];
            }
        }

        return $entries;
    }
}
