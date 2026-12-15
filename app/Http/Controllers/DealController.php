<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Checkout;
use App\Models\Deal;
use App\Models\Discount as ModelsDiscount;
use App\Rules\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DealController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): void
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return Response
     */
    public function store(Request $request, Checkout $checkout)
    {
        abort_unless(in_array($checkout->status, ['new', 'accepted', 'processing'], true), 404);

        $request->validate([
            'code' => ['alpha_num', new Discount($checkout), 'required'],
        ]);

        $discount = ModelsDiscount::query()->where('code', $request->code)->firstOrFail();

        $discount->apply($checkout);

        $checkout = $checkout->fresh();

        if ((float) $checkout->amount === 0.0) {
            return redirect(route('tpv.return', ['checkout' => $checkout, 't' => $checkout->token]));
        }

        $value = $discount->type === 'fixed' ? 'de '.$discount->value.'€' : 'del '.$discount->value.'%';

        return back()
            ->with('message', sprintf('Descuento %s aplicado correctamente', $value))
            ->with('discount', true);
    }

    /**
     * Display the specified resource.
     */
    public function show(Deal $deal): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Deal $deal): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Deal $deal): void
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Deal $deal): void
    {
        //
    }
}
