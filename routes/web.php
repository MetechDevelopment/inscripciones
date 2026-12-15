<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\OneTimePasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignTokenController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SwitchPartnerController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TpvController;
use App\Http\Controllers\User\StatusController;
use App\Http\Controllers\User\TokenController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\PublicLinkHeaders;
use App\Http\Middleware\RequireCheckoutAccess;
use App\Http\Middleware\UseSelectedPartner;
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
    return to_route('login');
});

Route::get('/terminos-y-condiciones', [PageController::class, 'terminos'])->name('terminos-y-condiciones');
Route::get('/politica-de-privacidad', [PageController::class, 'politica'])->name('politica-de-privacidad');

Route::middleware(PublicLinkHeaders::class)->group(function (): void {
    Route::middleware(RequireCheckoutAccess::class)->group(function (): void {
        Route::get('/checkouts/{checkout:public_id}', [CheckoutController::class, 'show'])->name('checkouts');
        Route::post('/checkouts/{checkout:public_id}', [CheckoutController::class, 'update'])->name('checkouts.update');
        Route::get('/checkouts/payment/{checkout:public_id}', [CheckoutController::class, 'payment'])->name('checkouts.payment');
        Route::post('/checkouts/purchase/{checkout:public_id}', [CheckoutController::class, 'purchase'])->name('checkouts.purchase');
        Route::post('/deals/{checkout:public_id}', [DealController::class, 'store'])->name('deals.store');
        Route::get('/tpv/return/{checkout:public_id}', [TpvController::class, 'return'])->name('tpv.return');
    });

    Route::get('/tickets/checkout/{checkout:public_id}/{token}', [TicketController::class, 'showCheckout'])->name('tickets.show.checkout');
    Route::get('/tickets/registrations/{checkout:public_id}/{token}', [TicketController::class, 'showRegistrations'])->name('tickets.show.registrations');
    Route::get('/tickets/{registration:public_id}/{id}', [TicketController::class, 'show'])->name('tickets.show');
    Route::get('/tickets/assign/{registration:public_id}/{id}', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::put('/tickets/update/{registration:public_id}/{id}', [TicketController::class, 'update'])->name('tickets.update');
});

// TPV
Route::post('tpv/notify/{checkout:public_id}', [TpvController::class, 'notify'])->name('tpv.notify');
// Route::get('tpv/error/{checkout}', [TpvController::class, 'error'])->name('tpv.error');

// Calendar
Route::get('/calendar/{product:public_id}', [CalendarController::class, 'show'])->name('calendar.show');

Auth::routes(['register' => false, 'reset' => false, 'confirm' => true]);

Route::middleware(['guest', 'throttle:30,1', 'cache.headers:no_store;private'])->group(function (): void {
    Route::get('/login/code', [OneTimePasswordController::class, 'show'])->name('login.code');
    Route::post('/login/code', [OneTimePasswordController::class, 'verify'])->name('login.code.verify');
    Route::post('/login/code/resend', [OneTimePasswordController::class, 'resend'])->name('login.code.resend');
});

Route::middleware(['auth:web', 'admin', UseSelectedPartner::class])->group(function (): void {
    Route::post('/partners/switch', SwitchPartnerController::class)->name('partners.switch');
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('account.password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/verify-email', [EmailVerificationPromptController::class, '__invoke'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [VerifyEmailController::class, '__invoke'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')->name('verification.send');

    Route::get('/confirm-password', [ConfirmablePasswordController::class, 'show']);
    Route::post('/confirm-password', [ConfirmablePasswordController::class, 'store']);
});

Route::middleware(['auth', 'admin', UseSelectedPartner::class])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('products', ProductController::class);
    Route::post('campaigns/{campaign}/token', CampaignTokenController::class)
        ->middleware('cache.headers:no_store;private')->name('campaigns.token');
    Route::resource('campaigns', CampaignController::class)->middleware('cache.headers:no_store;private');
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
    Route::post('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::post('invoices/import', [InvoiceController::class, 'import'])->name('invoices.import');
    Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::match(['put', 'patch'], 'invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::get('products/claim/{product}', [EmailController::class, 'claim'])->name('emails.claim');
});
