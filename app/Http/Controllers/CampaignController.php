<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCampaignRequest;
use App\Models\Campaign;
use App\Models\Partner;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CampaignController extends Controller
{
    public function index(): Factory|View
    {
        return view('campaigns.index');
    }

    public function create(Request $request): Factory|View
    {
        $source = $request->has('duplicate')
            ? Campaign::query()->findOrFail($request->integer('duplicate'))
            : null;

        return view('campaigns.create', [
            'campaign' => $source,
            'partners' => Partner::query()->orderBy('name')->get(),
        ]);
    }

    public function store(SaveCampaignRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['image', 'source_campaign_id']);
        $path = null;

        try {
            if ($request->hasFile('image')) {
                $path = $request->file('image')->store('campaigns', 'public');
                throw_unless($path, RuntimeException::class, 'No se pudo guardar la imagen.');
            } elseif ($request->filled('source_campaign_id')) {
                $source = Campaign::query()->findOrFail($request->integer('source_campaign_id'));
                if (! in_array($source->image, [null, '', '0'], true)) {
                    $path = 'campaigns/'.Str::uuid().'.'.pathinfo($source->image, PATHINFO_EXTENSION);
                    if (! Storage::disk('public')->copy($source->image, $path)) {
                        throw ValidationException::withMessages([
                            'image' => 'No se pudo copiar la imagen original. Selecciona una nueva imagen.',
                        ]);
                    }
                }
            }

            $campaign = Campaign::query()->create($data + ['image' => $path]);
        } catch (Throwable $throwable) {
            if (is_string($path) && $path !== '' && $path !== '0') {
                Storage::disk('public')->delete($path);
            }
            throw $throwable;
        }

        $response = to_route('campaigns.edit', ['campaign' => $campaign]);
        if ($request->user()?->role === 'superadmin') {
            $response->with('campaign_registration_token.'.$campaign->id, Crypt::encryptString($campaign->plainTextRegistrationToken));
        }

        return $response;
    }

    public function show(Campaign $campaign): void
    {
        //
    }

    public function edit(Request $request, Campaign $campaign): Factory|View
    {
        $encryptedToken = $request->session()->pull('campaign_registration_token.'.$campaign->id);
        $token = $request->user()?->role === 'superadmin' && is_string($encryptedToken)
            ? Crypt::decryptString($encryptedToken)
            : null;

        return view('campaigns.edit', [
            'campaign' => $campaign,
            'partners' => Partner::query()->orderBy('name')->get(),
            'registrationToken' => $token,
        ]);
    }

    public function update(SaveCampaignRequest $request, Campaign $campaign): RedirectResponse
    {
        $data = $request->safe()->except(['image', 'source_campaign_id']);
        $path = null;

        try {
            if ($request->hasFile('image')) {
                $path = $request->file('image')->store('campaigns', 'public');
                throw_unless($path, RuntimeException::class, 'No se pudo guardar la imagen.');
                $data['image'] = $path;
            }

            $campaign->update($data);
        } catch (Throwable $throwable) {
            if (is_string($path) && $path !== '' && $path !== '0') {
                Storage::disk('public')->delete($path);
            }
            throw $throwable;
        }

        return to_route('campaigns.edit', ['campaign' => $campaign]);
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        $campaign->delete();

        return to_route('campaigns.index');
    }
}
