<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterInvoicesRequest;
use App\Http\Requests\UpdateInvoiceBillingRequest;
use App\Models\Campaign;
use App\Models\Invoice;
use App\Notifications\InvoiceCreated as InvoiceCreatedNotification;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(FilterInvoicesRequest $request): Factory|View
    {
        $campaignId = $request->integer('campaign');
        $campaignId = $campaignId === 0 ? null : $campaignId;

        $campaigns = Campaign::query()->whereIn('partner_id', Invoice::PARTNERS_UE)
            ->whereHas('products', function (Builder $q): void {
                $q->where('price', '>', 0);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return view('invoices.index', [
            'campaigns' => $campaigns,
            'campaignId' => $campaignId,
        ]);
    }

    /**
     * An invoice is editable only while it is still a pending invoice:
     * not yet billed, without number, marked to bill, and with a
     * non-zero checkout amount.
     */
    private function assertEditable(Invoice $invoice): void
    {
        $isEditable = $invoice->billed_at === null
            && $invoice->number === null
            && $invoice->to_bill === true
            && (float) $invoice->checkout->amount !== 0.0;

        abort_unless($isEditable, 404);
    }

    /**
     * Show the form for editing the billing data of a pending invoice.
     *
     * @return \Illuminate\View\View
     */
    public function edit(Invoice $invoice): View
    {
        $this->assertEditable($invoice);

        $invoice->load(['checkout.user', 'address']);

        abort_unless($invoice->address !== null, 404);

        return view('invoices.edit', [
            'invoice' => $invoice,
        ]);
    }

    /**
     * Update the billing data attached to a pending invoice, in place
     * on its existing address (which may be shared by other invoices).
     */
    public function update(UpdateInvoiceBillingRequest $request, Invoice $invoice): RedirectResponse
    {
        $updated = DB::transaction(function () use ($invoice, $request): bool {
            $invoice = Invoice::query()
                ->whereKey($invoice->getKey())
                ->lockForUpdate()
                ->with('checkout')
                ->firstOrFail();

            $this->assertEditable($invoice);

            $address = $invoice->address;

            if ($address === null) {
                return false;
            }

            $address->update($request->only([
                'name',
                'tax_type',
                'tax_id',
                'street',
                'street_number',
                'zip',
                'city',
                'country',
                'state',
                'ofcont',
                'gestor',
                'untram',
            ]));

            return true;
        });

        abort_unless($updated, 404);

        return to_route('invoices.index')
            ->with('success', '<strong>Datos de facturación actualizados correctamente</strong>');
    }

    public function export(Request $request): RedirectResponse|StreamedResponse
    {
        return (new Invoice)->getConnection()->transaction(function () use ($request) {
            $invoices = Invoice::billingBatch()->orderBy('id')->lockForUpdate()->get();
            if ($invoices->isEmpty() || $request->input('batch') !== hash('sha256', $invoices->pluck('id')->implode(','))) {
                abort_if($request->ajax(), 409);

                return to_route('invoices.index')->with('warning', 'Las facturas pendientes han cambiado. Revisa el lote antes de generarlo.');
            }

            $counter = 1;
            $fileName = 'bills-'.now()->format('Ymd-His').'-'.Str::uuid().'.txt';
            $contents = "\xEF\xBB\xBF";

            foreach ($invoices as $invoice) {
                $checkout = $invoice->checkout;
                $products = $invoice->checkout->products()->distinct()->get();
                $address = $invoice->address;

                $taxId = strtoupper($address->tax_id);
                $taxType = $address->tax_type;

                $corporation = $checkout->campaign->partner->corporation;

                if ($taxType === 'CIF') {
                    $tax = 'ATIC';
                } elseif ($taxType === 'Pasaporte' || $taxType === 'Extranjero') {
                    $tax = 'COEX';
                } elseif ($taxType === 'NIF' || $taxType === 'NIE') {
                    $tax = 'ATIN';
                } else {
                    $tax = 'ATIN';
                }

                // $vat = $type === 'COEX' ? 0.00 : 21.00;
                $vat = 21.00;

                if (strlen($taxId) > 9) {
                    $taxId = substr($taxId, 0, 9);
                } elseif (strlen($taxId) < 9) {
                    $taxId = str_pad($taxId, 9, '0', STR_PAD_LEFT);
                }

                if (strlen($address->zip) > 5) {
                    $address->zip = substr($address->zip, 0, 5);
                }

                if (strlen($address->zip) < 9) {
                    $address->zip = str_pad($address->zip, 5, '0', STR_PAD_LEFT);
                }

                if ($taxType === 'CIF') {
                    $clientCode = '@'.$taxId;
                } elseif ($taxType === 'Pasaporte' || $taxType === 'Extranjero') {
                    $clientCode = 'CEX9'.str_pad((string) $checkout->user->id, 6, '0', STR_PAD_LEFT);
                } else {
                    $clientCode = '0'.$taxId;
                }

                $method = $checkout->method === 'transfer' ? 7 : 6;

                $conditions = 'ZU01';

                $deals = $checkout->deals;
                $productsGrossAmount = $checkout->grossAmountForInvoice();

                foreach ($products as $product) {
                    $concept = substr(strip_tags(trim(preg_replace('/\t+/', '', $product->name))), 0, 132);
                    $quantity = $checkout->productQuantity($product->id);
                    $productGrossAmount = $products->count() === 1
                        ? $productsGrossAmount / $quantity
                        : $product->price;

                    $hasOrder = ! in_array($product->order, [null, '', '0'], true);
                    $class = $hasOrder ? 'ZCF' : 'ZFO';
                    if ($hasOrder) {
                        $type = $checkout->amount > 0 ? 'ZL2N' : 'ZG2N';
                    } else {
                        $type = $checkout->amount > 0 ? 'L2N' : 'G2N';
                    }

                    $input = [
                        $counter,
                        $class,
                        str_pad($corporation, 4, '0', STR_PAD_LEFT),
                        str_pad($corporation, 4, '0', STR_PAD_LEFT),
                        '02',
                        '08',
                        $clientCode,
                        ' ',
                        ' ',
                        ' ',
                        date('d.m.Y'),
                        $vat > 0 ? 'SDPATROCPUB' : 'SDPATROCPUB0',
                        $checkout->id,
                        $type,
                        $product->product_id,
                        $product->order,
                        $quantity,
                        number_format(($productGrossAmount / (1 + ($vat / 100))), 2, ',', ''),
                        $quantity,
                        $method,
                        $conditions,
                        ' ',
                        ' ',
                        'C10',
                        ' ',
                        $concept,
                        $tax,
                        $clientCode,
                        strtoupper($address->name),
                        strtoupper($address->getAttribute('contact')),
                        strtoupper(in_array($address->street, ['', '0'], true) ? ' ' : $address->street),
                        strtoupper(in_array($address->getAttribute('street_number'), [null, false, 0, 0.0, '', '0', []], true) ? ' ' : $address->getAttribute('street_number')), // Debe existir?
                        strtoupper($address->city),
                        strtoupper($address->zip),
                        strtoupper($address->country),
                        ' ',
                        ' ',
                        strtoupper($checkout->user->email),
                        strtoupper($address->name),
                        strtoupper($address->getAttribute('contact')),
                        strtoupper($address->street),
                        strtoupper($address->getAttribute('street_number')), // Debe existir?
                        strtoupper($address->city),
                        strtoupper($address->zip),
                        strtoupper($address->country),
                        ' ',
                        ' ',
                        strtoupper($checkout->user->email),
                        '999999',
                        'C10',
                        $taxId,
                        strtoupper($address->country.$taxId),
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        '430700',
                        ' ',
                        $conditions,
                        'X',
                        $method,
                        '0001',
                        ' ',
                        'MY',
                        'MY',
                        'A',
                        ' ',
                        ' ',
                        ' ',
                        $conditions,
                        '02',
                        0,
                        0,
                        $checkout->campaign->partner->iban,
                        ' ',
                        ' ',
                        ' ',
                        ' ',
                        in_array($address->ofcont, [null, '', '0'], true) ? ' ' : $address->ofcont,
                        in_array($address->gestor, [null, '', '0'], true) ? ' ' : $address->gestor,
                        in_array($address->untram, [null, '', '0'], true) ? ' ' : $address->untram,
                    ];

                    $contents .= implode("\t", $input).PHP_EOL;
                }

                if ($checkout->amount > 0) {
                    foreach ($deals as $deal) {
                        $input = [
                            $counter,
                            'ZFO',
                            str_pad($corporation, 4, '0', STR_PAD_LEFT),
                            str_pad($corporation, 4, '0', STR_PAD_LEFT),
                            '02',
                            '08',
                            $clientCode,
                            ' ',
                            ' ',
                            ' ',
                            date('d.m.Y'),
                            $vat > 0 ? 'SDPATROCPUB' : 'SDPATROCPUB0',
                            $checkout->id,
                            $type,
                            $products[0]->product_id,
                            ' ',
                            1,
                            number_format((abs($deal->amount) / (1 + ($vat / 100))), 2, ',', ''),
                            1,
                            $method,
                            $conditions,
                            ' ',
                            ' ',
                            'C10',
                            ' ',
                            $deal->discount->concept,
                            $tax,
                            $clientCode,
                            strtoupper($address->name),
                            strtoupper($address->getAttribute('contact')),
                            strtoupper(in_array($address->street, ['', '0'], true) ? ' ' : $address->street),
                            strtoupper(in_array($address->getAttribute('street_number'), [null, false, 0, 0.0, '', '0', []], true) ? ' ' : $address->getAttribute('street_number')), // Debe existir?
                            strtoupper($address->city),
                            strtoupper($address->zip),
                            strtoupper($address->country),
                            ' ',
                            ' ',
                            strtoupper($checkout->user->email),
                            strtoupper($address->name),
                            strtoupper($address->getAttribute('contact')),
                            strtoupper($address->street),
                            strtoupper($address->getAttribute('street_number')), // Debe existir?
                            strtoupper($address->city),
                            strtoupper($address->zip),
                            strtoupper($address->country),
                            ' ',
                            ' ',
                            strtoupper($checkout->user->email),
                            '999999',
                            'C10',
                            $taxId,
                            strtoupper($address->country.$taxId),
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            '430700',
                            ' ',
                            $conditions,
                            'X',
                            $method,
                            '0001',
                            ' ',
                            'MY',
                            'MY',
                            'A',
                            ' ',
                            ' ',
                            ' ',
                            $conditions,
                            '02',
                            0,
                            0,
                            $checkout->campaign->partner->iban,
                            ' ',
                            ' ',
                            ' ',
                            ' ',
                            in_array($address->ofcont, [null, '', '0'], true) ? ' ' : $address->ofcont,
                            in_array($address->gestor, [null, '', '0'], true) ? ' ' : $address->gestor,
                            in_array($address->untram, [null, '', '0'], true) ? ' ' : $address->untram,
                        ];

                        $contents .= implode("\t", $input).PHP_EOL;
                    }
                }

                $invoice->billed_at = Date::now();
                $invoice->save();

                $counter++;
            }

            $headers = [
                'Content-Encoding: UTF-8',
                'Content-Type' => 'text/plain',
            ];

            $disk = Storage::disk('local');
            throw_unless($disk->put('invoices/'.$fileName, $contents), RuntimeException::class, 'No se pudo guardar el lote.');
            session()->flash('success', sprintf('Lote generado con %d facturas. Puedes consultarlas en «Enviadas a facturar».', $invoices->count()));

            return $disk->download('invoices/'.$fileName, null, $headers);
        });
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'import' => ['required', 'mimes:csv,txt'],
        ]);

        $fileName = $request->file('import')->store('invoices/import');
        throw_if($fileName === false, RuntimeException::class, 'Unable to store the invoice import.');
        $path = Storage::disk('local')->path($fileName);
        $lines = file($path);
        throw_if($lines === false, RuntimeException::class, 'Unable to read the invoice import.');
        $data = array_map(function (string $v): array {
            return str_getcsv($v, ';');
        }, $lines);
        $errors = [];

        foreach ($data as $index => $import) {
            if (isset($import[1]) && $import[1] === 'Factura') {
                continue;
            }

            if ($index === 0) {
                continue;
            }

            $invoice = Invoice::query()->where('checkout_id', $import[0])
                ->first();

            if ($invoice !== null) {
                if (in_array($invoice->number, [null, '', '0'], true) && ! in_array($import[1], [null, '', '0'], true)) {
                    $timestamp = strtotime($import[2]);
                    if ($timestamp === false) {
                        $errors[$index] = $import;

                        continue;
                    }
                    $invoice->number = $import[1];
                    $invoice->billed_at = date('Y-m-d H:i:s', $timestamp);

                    $invoice->save();

                    $invoice->checkout->user->notify(new InvoiceCreatedNotification($invoice));
                }
            } else {
                $errors[$index] = $import;
            }
        }

        $errorMessage = '';
        foreach ($errors as $error) {
            $errorMessage .= 'Compra '.$error[0].' con precio '.$error[3].'<br />';
        }

        return back()->with('danger', '<strong>Errores en el archivo</strong>:<br />'.$errorMessage);
    }

    public function resend(Invoice $invoice): RedirectResponse
    {
        $invoice->checkout->user->notify(new InvoiceCreatedNotification($invoice));

        return back();
    }

    public function forceToBill(Invoice $invoice): RedirectResponse
    {
        $invoice->update([
            'to_bill' => true,
        ]);

        return back();
    }
}
