<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PartnerController extends Controller
{
    public function index(): Factory|View
    {
        $partners = Partner::all();

        return view('partners.index', [
            'partners' => $partners,
        ]);
    }

    public function create(): Factory|View
    {
        return view('partners.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'image' => ['required', 'mimes:png'],
            'merchant_code' => ['required', 'string', 'max:255'],
            'merchant_key' => ['required', 'string', 'max:255'],
            'corporation' => ['required', 'string', 'max:255'],
        ]);

        $path = $request->file('image')->store('partners', 'public');

        $partner = Partner::query()->create([
            'name' => $request->name,
            'merchant_code' => $request->merchant_code,
            'merchant_key' => $request->merchant_key,
            'corporation' => $request->corporation,
            'image' => $path,
        ]);

        return to_route('partners.show', ['partner' => $partner]);
    }

    public function show(Partner $partner): Factory|View
    {
        $partner = Partner::with(['products' => function (HasManyThrough $query): void {
            $query->withCount(['registrations' => function (Builder $query): void {
                $query->where('status', '!=', 'cancelled');
                $query->where('status', '!=', 'denied');
            }]);
        }])
            ->find($partner->id);

        return view('partners.show', [
            'partner' => $partner,
        ]);
    }

    public function edit(Partner $partner): Factory|View
    {
        return view('partners.edit', [
            'partner' => $partner,
        ]);
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'mimes:png'],
            'merchant_code' => ['required', 'string', 'max:255'],
            'merchant_key' => ['required', 'string', 'max:255'],
            'corporation' => ['required', 'string', 'max:255'],
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('partners', 'public');
        }

        $data = [
            'name' => $request->name,
            'merchant_code' => $request->merchant_code,
            'merchant_key' => $request->merchant_key,
            'corporation' => $request->corporation,
        ];

        if (isset($path)) {
            $data['image'] = $path;
        }

        $partner->update($data);

        return to_route('partners.show', ['partner' => $partner]);
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        $partner->delete();

        return to_route('partners.index');
    }
}
