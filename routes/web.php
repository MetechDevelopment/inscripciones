<?php

use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TpvController;
use App\Http\Controllers\User\StatusController;
use App\Http\Controllers\User\TokenController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/terminos-y-condiciones', [PageController::class, 'terminos'])->name('terminos-y-condiciones');
Route::get('/politica-de-privacidad', [PageController::class, 'politica'])->name('politica-de-privacidad');

Route::get('/checkouts/{checkout}', [CheckoutController::class, 'show'])->name('checkouts');
Route::post('/checkouts/{checkout}', [CheckoutController::class, 'update'])->name('checkouts.update');
Route::get('/checkouts/payment/{checkout}', [CheckoutController::class, 'payment'])->name('checkouts.payment');
Route::get('/checkouts/purchase/{checkout}', [CheckoutController::class, 'purchase'])->name('checkouts.purchase');

Route::get('/tickets/checkout/{checkout}/{token}', [TicketController::class, 'showCheckout'])->name('tickets.show.checkout');
Route::get('/tickets/registrations/{checkout}/{token}', [TicketController::class, 'showRegistrations'])->name('tickets.show.registrations');
Route::get('/tickets/{registration}/{id}', [TicketController::class, 'show'])->name('tickets.show');
Route::get('/tickets/assign/{registration}/{id}', [TicketController::class, 'assign'])->name('tickets.assign');
Route::put('/tickets/update/{registration}/{id}', [TicketController::class, 'update'])->name('tickets.update');

Route::post('/deals/{checkout_id}', [DealController::class, 'store'])->name('deals.store');

// TPV
Route::post('tpv/notify/{checkout}', [TpvController::class, 'notify'])->name('tpv.notify');
Route::get('tpv/return/{checkout}', [TpvController::class, 'return'])->name('tpv.return');
// Route::get('tpv/error/{checkout}', [TpvController::class, 'error'])->name('tpv.error');

// Calendar
Route::get('/calendar/{product}', [CalendarController::class, 'show'])->name('calendar.show');

Auth::routes(['register' => false, 'reset' => false]);

Route::middleware('auth')->group(function () {
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('account.password.update');
});

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('products', ProductController::class);
    Route::resource('campaigns', CampaignController::class);
    Route::resource('registrations', RegistrationController::class);
    Route::post('registrations/status/{registration}', [RegistrationController::class, 'status'])->name('registrations.update-status');
    Route::post('registrations/reassign/{registration}', [RegistrationController::class, 'reassign'])->name('registrations.reassign');
    Route::get('registrations/resend/{registration}', [RegistrationController::class, 'resend'])->name('registrations.resend-email');
    Route::get('registrations/resend/invoice/{invoice}', [InvoiceController::class, 'resend'])->name('invoices.resend');
    Route::post('registrations/force/invoice/{invoice}', [InvoiceController::class, 'forceToBill'])->name('registrations.force-bill');
    Route::post('registrations/import', [RegistrationController::class, 'import'])->name('registrations.import');
    Route::post('users/canapero/{user}', [StatusController::class, 'update'])->name('users.canapero');
    Route::post('tokens/{user}', [TokenController::class, 'store'])->name('tokens.store');
    Route::delete('tokens/{user}/{id}', [TokenController::class, 'destroy'])->name('tokens.destroy');
    Route::resource('users', UserController::class);
    Route::resource('partners', PartnerController::class);
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::post('invoices/import', [InvoiceController::class, 'import'])->name('invoices.import');
    Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::match(['put', 'patch'], 'invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::get('products/claim/{product}', [EmailController::class, 'claim'])->name('emails.claim');
});
