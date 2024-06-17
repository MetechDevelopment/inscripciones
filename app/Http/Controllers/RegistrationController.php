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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $registrations = Registration::with('product')
            ->latest()
            ->paginate(50);

        return view('registrations.index', [
            'registrations' => $registrations,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $products = Product::active()->get();

        $users = User::where('role', 'customer')->get();

        return view('registrations.create', [
            'products' => $products,
            'users' => $users,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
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

        $registration = Registration::create($request->except('_token'));

        return redirect()->route('registrations.show', [
            'registration' => $registration,
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Registration $registration)
    {
        return view('registrations.show', [
            'registration' => $registration,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function edit(Registration $registration)
    {
        $products = Product::active()->get();

        $users = User::where('role', 'customer')->get();

        return view('registrations.edit', [
            'registration' => $registration,
            'products' => $products,
            'users' => $users,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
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

        return redirect()->route('registrations.show', [
            'registration' => $registration,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function reassign(Request $request, Registration $registration)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            $user = User::create([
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

        return redirect()->back();
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function status(Request $request, Registration $registration)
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

        return redirect()->back();
    }

    /**
     * Resend the last email
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     */
    public function resend(Registration $registration)
    {
        $registration->checkout->resendLastEmail();

        return redirect()->back();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(Registration $registration)
    {
        $checkout = $registration->checkout()->where('status', '!=', 'disabled')->first();

        if ($checkout) {
            $checkout->delete();
        }

        $registration->delete();

        return redirect()->route('registrations.index');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function import(Request $request)
    {
        $request->validate([
            'import' => 'required|mimes:csv,txt',
            'product_id' => [
                'required',
                'exists:products,id',
            ],
        ]);

        $errors = [];
        $fileName = $request->file('import')->store('registrations/import');
        $path = Storage::disk('local')->path($fileName);

        $delimiter = $this->detectDelimiter($path);

        $data = array_map(function ($v) use ($delimiter) {
            return str_getcsv($v, $delimiter);
        }, file($path));

        $headers = array_shift($data);

        if (! in_array('name', $headers) || ! in_array('last_name', $headers) || ! in_array('email', $headers) || ! in_array('type', $headers)) {
            $errors[] = 'El archivo debe contener las columnas: name, last_name, email y type';
        }

        if (empty($errors)) {
            foreach ($data as $index => $import) {
                foreach ($import as $key => $value) {
                    $import[$headers[$key]] = $value;
                    unset($import[$key]);
                }

                $user = User::firstOrCreate([
                    'email' => $import['email'],
                ], [
                    'name' => $import['name'],
                    'last_name' => $import['last_name'],
                    'email' => $import['email'],
                ]);

                $filteredData = [...$import];
                unset($filteredData['name'], $filteredData['last_name'], $filteredData['email'], $filteredData['type']);

                if ($user) {
                    $product = Product::findOrFail($request->product_id);
                    $amount = $product->price;

                    $checkout = Checkout::where('user_id', $user->id)
                        ->whereHas('products', function (Builder $query) use ($product) {
                            $query->where('products.id', $product->id);
                        })->first();

                    if (! $checkout || ($product->max_quantity > 1 || $product->max_quantity === 0)) {
                        $registrationsCount = 0;

                        if (! $checkout) {
                            $checkout = Checkout::create([
                                'user_id' => $user->id,
                                'amount' => $amount,
                                'token' => uniqid(),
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
                                CheckoutCreatedEvent::dispatch($checkout);

                                $checkout->user->notify(new CheckoutCreated($checkout));
                            }
                        } else {
                            $errors[$index] = implode(array: $import, separator: ' ').': Registro duplicado';
                        }
                    } else {
                        $errors[$index] = implode(array: $import, separator: ' ').': Registro duplicado';
                    }
                } else {
                    $errors[$index] = implode(array: $import, separator: ' ').': Datos no válidos';
                }
            }
        }

        if (! empty($errors)) {
            $errorMessage = '';

            foreach ($errors as $error) {
                $errorMessage .= "$error<br>";
            }

            return redirect()->back()->with('danger', '<strong>Errores en la importación</strong>:<br />'.$errorMessage);
        } else {
            return redirect()->back()->with('success', '<strong>Registros añadidos correctamente</strong>');
        }
    }

    private function detectDelimiter($csvFile)
    {
        $delimiters = [';' => 0, ',' => 0, "\t" => 0, '|' => 0];

        $handle = fopen($csvFile, 'r');
        $firstLine = fgets($handle);
        fclose($handle);
        foreach ($delimiters as $delimiter => &$count) {
            $count = count(str_getcsv($firstLine, $delimiter));
        }

        return array_search(max($delimiters), $delimiters);
    }
}
