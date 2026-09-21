<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Rules\Cif;
use App\Rules\Nie;
use App\Rules\Nif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function show(Request $request, Checkout $checkout): View|RedirectResponse
    {
        if (! $checkout->user->password) {
            return redirect()->route('preusers.show', [
                'user' => $checkout->user,
                'checkout' => $checkout,
                'redirect' => url()->full(),
            ]);
        }

        $checkout = Checkout::where('token', $request->t)
            ->where(function ($q) {
                $q->where('status', 'accepted');
                $q->orWhere('status', 'processing');
            })
            ->firstOrFail();

        if ($checkout->status === 'processing') {
            $checkout = $checkout->regenerateId();
        }

        return view('checkouts.show', [
            'discount' => Session::has('discount') ? true : false,
            'checkout' => $checkout,
            'addresses' => $checkout->user->addresses,
            'products' => $checkout->productsArray(),
        ]);
    }

    public function update(Request $request, Checkout $checkout): RedirectResponse
    {
        if ($request->has('address_id')) {
            $request->validate([
                'address_id' => ['required', 'exists:addresses,id'],
            ]);

            $address = Address::find($request->address_id);
        } else {
            switch ($request->tax_type) {
                case 'NIF':
                    $taxId = ['alpha_num', 'required', 'size:9', 'regex:/(\d{8}[TRWAGMYFPDXBNJZSQVHLCKE]{1})/', new Nif()];
                    break;
                case 'NIE':
                    $taxId = ['alpha_num', 'required', 'size:9', 'regex:/([XYZ]\d{7,8}[A-Z])/', new Nie()];
                    break;
                case 'CIF':
                    $taxId = ['alpha_num', 'required', 'size:9', 'regex:/([ABCDEFGHJKLMNPQRSUVW])(\d{7})([0-9A-J])/', new Cif()];
                    break;
                case 'Pasaporte':
                    $taxId = ['alpha_num', 'required', 'min:6', 'max:12'];
                    break;
                default:
                    $taxId = ['required'];
                    break;
            }

            $request->validate([
                'name' => 'required|max:255',
                'tax_type' => 'required|in:CIF,NIF,NIE,Pasaporte,Extranjero',
                'tax_id' => $taxId,
                'street' => 'required',
                'street_number' => 'required',
                'zip' => 'required',
                'city' => 'required',
                'country' => 'required|string|max:2',
                'state' => 'required|string',
                'ofcont' => 'nullable|string',
                'gestor' => 'nullable|string',
                'untram' => 'nullable|string',
            ]);

            $address = $checkout->user->addresses()->create($request->all());
        }

        $invoice = Invoice::updateOrCreate(['checkout_id' => $checkout->id], [
            'address_id' => $address->id,
            'checkout_id' => $checkout->id,
        ]);

        $checkout->invoice()->save($invoice);

        return redirect(route('checkouts.payment', ['checkout' => $checkout]));
    }

    public function payment(Checkout $checkout): View|RedirectResponse
    {
        if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
            return redirect()->route('checkouts', [
                'checkout' => $checkout,
                't' => $checkout->token,
            ])->withErrors([
                'billing' => 'Debes completar los datos de facturación antes de pagar.',
            ]);
        }

        if (empty($checkout->products)) {
            abort(404);
        }

        // $form = $checkout->generatePaymentForm();

        if ($checkout->status === 'accepted') {
            $checkout->apply('process');
            $checkout->save();
        }

        return view('checkouts.payment', [
            'checkout' => $checkout,
            // 'form' => $form,
            'discount' => Session::has('discount') ? true : false,
            'products' => $checkout->productsArray(),
        ]);
    }

    public function purchase(Checkout $checkout)
    {
        if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
            return redirect()->route('checkouts', [
                'checkout' => $checkout,
                't' => $checkout->token,
            ])->withErrors([
                'billing' => 'Debes completar los datos de facturación antes de pagar.',
            ]);
        }

        $checkout->method = 'card';
        $checkout->save();

        $response = $checkout->gateway();

        $response->redirect();
    }
}
