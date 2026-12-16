<?php

namespace App\Http\Controllers;

use App\Models\Checkout;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationAsigned as RegistrationAsignedNotification;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

class TicketController extends Controller
{
    public function __construct()
    {
        Date::setLocale('es');
        setlocale(LC_TIME, 'es_ES');
    }

    public function showCheckout(Checkout $checkout, string $token): Factory|View
    {
        abort_unless(hash_equals($checkout->token, $token), 404);

        $user = $checkout->user;

        return view('tickets.checkout', [
            'checkout' => $checkout,
            'brand' => $this->getBrand($checkout),
            'user' => $user,
        ]);
    }

    public function showRegistrations(Checkout $checkout, string $token): Factory|View
    {
        abort_unless(hash_equals($checkout->token, $token), 404);

        $user = $checkout->user;

        return view('tickets.registrations', [
            'checkout' => $checkout,
            'registrations' => $checkout->registrations,
            'brand' => $this->getBrand($checkout),
            'user' => $user,
        ]);
    }

    public function show(Registration $registration, string $id): Factory|View|RedirectResponse
    {
        abort_unless(hash_equals($registration->unique_id, $id), 404);

        if (! $registration->asigned) {
            return to_route('tickets.assign', ['registration' => $registration, 'id' => $registration->unique_id]);
        }

        return view('tickets.show', [
            'registration' => $registration,
            'brand' => $this->getBrand($registration->checkout),
        ]);
    }

    public function assign(Registration $registration, string $id): Factory|View
    {
        abort_unless(hash_equals($registration->unique_id, $id), 404);

        return view('tickets.assign', [
            'registration' => $registration,
        ]);
    }

    public function update(Request $request, Registration $registration, string $id): RedirectResponse
    {
        abort_unless(hash_equals($registration->unique_id, $id), 404);

        $user = User::query()->where('email', $request->email)->first();

        $unique = $user !== null ? null : 'unique:users';

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $unique],
            'advertising' => ['nullable', 'boolean'],
        ]);

        if ($user === null) {
            $user = User::query()->create([
                'name' => $request->name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'role' => 'customer',
                'password' => null,
                'advertising' => $request->boolean('advertising'),
            ]);
        } elseif ($user->role === 'customer') {
            $user->update([
                'name' => $request->name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'advertising' => $request->boolean('advertising'),
            ]);
        }

        $registration->update([
            'user_id' => $user->id,
            'asigned' => true,
        ]);

        $registration = $registration->fresh();

        $registration->user->notify(new RegistrationAsignedNotification($registration));

        return to_route('tickets.show', [
            'registration' => $registration,
            'id' => $registration->unique_id,
        ]);
    }

    /** @return array{logo: null, color: array{int, int, int}} */
    private function getBrand(Checkout $checkout): array
    {
        $domain = $checkout->campaign->partner->slug;

        if ($domain === 'telva') {
            $color = [0, 0, 0];
            $logo = null;
        } else {
            $color = [28, 119, 107];
            $logo = null;
        }

        return [
            'logo' => $logo,
            'color' => $color,
        ];
    }
}
