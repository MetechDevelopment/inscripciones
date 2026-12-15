<?php

namespace App\Http\Controllers;

use App\Events\CheckoutCreated as CheckoutCreatedEvent;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\CheckoutCreated;
use App\Notifications\RegistrationAsigned as RegistrationAsignedNotification;
use App\Notifications\RegistrationDenied;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    public function index(): Factory|View
    {
        $registrations = Registration::with('product')
            ->latest()
            ->paginate(50);

        return view('registrations.index', [
            'registrations' => $registrations,
        ]);
    }

    public function create(): Factory|View
    {
        $products = Product::query()->active()->get();

        $users = User::query()->where('role', 'customer')->get();

        return view('registrations.create', [
            'products' => $products,
            'users' => $users,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'user_id' => [
                'required',
                'exists:users,id',
                Rule::unique('registrations')->where(function ($query) use ($request) {
                    return $query->where('user_id', $request->user_id)
                        ->where('product_id', $request->product_id);
                }),
            ],
            'product_id' => [
                'required',
                'exists:products,id',
            ],
        ]);

        $registration = Registration::query()->create($request->except('_token'));

        return to_route('registrations.show', [
            'registration' => $registration,
        ]);
    }

    public function show(Registration $registration): Factory|View
    {
        return view('registrations.show', [
            'registration' => $registration,
        ]);
    }

    public function edit(Registration $registration): Factory|View
    {
        $products = Product::query()->active()->get();

        $users = User::query()->where('role', 'customer')->get();

        return view('registrations.edit', [
            'registration' => $registration,
            'products' => $products,
            'users' => $users,
        ]);
    }

    public function update(Request $request, Registration $registration)
    {
        $request->validate([
            'user_id' => [
                'required',
                'exists:users,id',
                Rule::unique('registrations')->where(function ($query) use ($request) {
                    return $query->where('user_id', $request->user_id)
                        ->where('product_id', $request->product_id);
                }),
            ],
            'product_id' => [
                'required',
                'exists:products,id',
            ],
        ]);

        $registration->update($request->except('_token'));

        return to_route('registrations.show', [
            'registration' => $registration,
        ]);
    }

    public function reassign(Request $request, Registration $registration): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()->where('email', $request->email)->first();

        if (! $user) {
            $user = User::query()->create([
                'name' => $request->name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'company' => $request->company,
                'position' => $request->position,
                'advertising' => 0,
            ]);
        }

        $registration->update([
            'user_id' => $user->id,
        ]);

        $registration->user->notify(new RegistrationAsignedNotification($registration));

        return back();
    }

    public function status(Request $request, Registration $registration): RedirectResponse
    {
        $request->validate([
            'action' => [
                'required',
                'in:accept,deny,cancel,pay,invite',
            ],
        ]);

        $action = $request->action;

        if ($registration->checkout->canApply($action) && ($action !== 'deny' || $registration->checkout->amount > 0)) {
            $registration->checkout->apply($action);
            $registration->checkout->save();
        } else {
            $registration->$action();
        }

        if ($action === 'deny') {
            $registration->user->notify(new RegistrationDenied($registration));
        }

        return back();
    }

    public function resend(Registration $registration): RedirectResponse
    {
        $registration->checkout->resendLastEmail();

        return back();
    }

    public function destroy(Registration $registration)
    {
        $checkout = $registration->checkout()->where('status', '!=', 'disabled')->first();

        if ($checkout) {
            $checkout->delete();
        }

        $registration->delete();

        return to_route('registrations.index');
    }

    public function import(Request $request)
    {
        $request->validate([
            'import' => ['required', 'mimes:csv,txt'],
            'product_id' => [
                'required',
                'exists:products,id',
            ],
        ]);

        $errors = [];
        $fileName = $request->file('import')->store('registrations/import');
        $path = Storage::disk('local')->path($fileName);

        $delimiter = $this->detectDelimiter($path);

        $data = array_map(function ($v) use ($delimiter): array {
            return str_getcsv($v, $delimiter);
        }, file($path));

        $headers = array_shift($data);

        if (! in_array('name', $headers) || ! in_array('last_name', $headers) || ! in_array('email', $headers) || ! in_array('type', $headers)) {
            $errors[] = 'El archivo debe contener las columnas: name, last_name, email y type';
        }

        if ($errors === []) {
            foreach ($data as $index => $import) {
                foreach ($import as $key => $value) {
                    $import[$headers[$key]] = $value;
                    unset($import[$key]);
                }

                $user = User::query()->firstOrCreate([
                    'email' => $import['email'],
                ], [
                    'name' => $import['name'],
                    'last_name' => $import['last_name'],
                    'email' => $import['email'],
                    'company' => $import['company'] ?? null,
                    'position' => $import['position'] ?? null,
                ]);

                $filteredData = [...$import];
                unset($filteredData['name'], $filteredData['last_name'], $filteredData['email'], $filteredData['type'], $filteredData['company'], $filteredData['position']);

                if ($user) {
                    $product = Product::query()->findOrFail($request->product_id);
                    $amount = $product->price;

                    $checkout = Checkout::query()->where('user_id', $user->id)
                        ->whereHas('products', function (Builder $query) use ($product): void {
                            $query->where('products.id', $product->id);
                        })->first();

                    if (! $checkout || ($product->max_quantity > 1 || $product->max_quantity === 0)) {
                        $registrationsCount = 0;

                        if (! $checkout) {
                            $checkout = Checkout::query()->create([
                                'user_id' => $user->id,
                                'amount' => $amount,
                                'token' => Str::random(64),
                            ]);
                        } else {
                            $registrationsCount = $checkout->registrations()->count();
                        }

                        if ($product->max_quantity > $registrationsCount) {
                            $user->registrations()->create([
                                'product_id' => $product->id,
                                'checkout_id' => $checkout->id,
                                'promo' => $request->promo,
                                'type' => $import['type'],
                                'metadata' => $filteredData,
                            ]);

                            $firstAction = $product->first_action;

                            if ($import['type'] !== 'asistente') {
                                $firstAction = 'pay';
                            }

                            $checkout = $checkout->fresh();

                            if ($firstAction) {
                                $checkout->apply($firstAction);
                                $checkout->save();
                            } else {
                                event(new CheckoutCreatedEvent($checkout));

                                $checkout->user->notify(new CheckoutCreated($checkout));
                            }
                        } else {
                            $errors[$index] = implode(separator: ' ', array: $import).': Registro duplicado';
                        }
                    } else {
                        $errors[$index] = implode(separator: ' ', array: $import).': Registro duplicado';
                    }
                } else {
                    $errors[$index] = implode(separator: ' ', array: $import).': Datos no válidos';
                }
            }
        }

        if ($errors !== []) {
            $errorMessage = '';

            foreach ($errors as $error) {
                $errorMessage .= $error.'<br>';
            }

            return back()->with('danger', '<strong>Errores en la importación</strong>:<br />'.$errorMessage);
        }

        return back()->with('success', '<strong>Registros añadidos correctamente</strong>');
    }

    private function detectDelimiter($csvFile): string
    {
        $delimiters = [';' => 0, ',' => 0, "\t" => 0, '|' => 0];

        $handle = fopen($csvFile, 'r');
        $firstLine = fgets($handle);
        fclose($handle);
        foreach ($delimiters as $delimiter => &$count) {
            $count = count(str_getcsv($firstLine, $delimiter));
        }

        return array_search(max($delimiters), $delimiters, true);
    }
}
