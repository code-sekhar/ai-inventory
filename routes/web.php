<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\FoundationController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PlatformController;
use App\Http\Controllers\PurchasingController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\ServiceController;
use App\Http\Middleware\EnsurePlatformAdministrator;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->controller(FoundationController::class)->group(function () {
    Route::get('dashboard', 'dashboard')->name('dashboard');
    Route::get('getting-started', fn () => Inertia::render('getting-started'))->name('getting-started');
    Route::get('workspace/{section}', 'index')->whereIn('section', ['branches', 'locations', 'members', 'roles', 'invitations', 'company', 'audit'])->name('workspace.index');
    Route::post('companies', 'createCompany')->middleware('throttle:10,1')->name('company.store');
    Route::put('company', 'updateCompany')->name('company.update');
    Route::post('context', 'switchContext')->name('context.switch');
    Route::post('branches', 'saveBranch')->name('branches.store');
    Route::put('branches/{id}', 'saveBranch')->whereNumber('id')->name('branches.update');
    Route::delete('branches/{id}', 'deleteBranch')->whereNumber('id')->name('branches.destroy');
    Route::post('locations', 'saveLocation')->name('locations.store');
    Route::put('locations/{id}', 'saveLocation')->whereNumber('id')->name('locations.update');
    Route::delete('locations/{id}', 'deleteLocation')->whereNumber('id')->name('locations.destroy');
    Route::put('members/{id}', 'saveMember')->whereNumber('id')->name('members.update');
    Route::delete('members/{id}', 'saveMember')->whereNumber('id')->name('members.destroy');
    Route::post('roles', 'saveRole')->name('roles.store');
    Route::put('roles/{id}', 'saveRole')->whereNumber('id')->name('roles.update');
    Route::delete('roles/{id}', 'deleteRole')->whereNumber('id')->name('roles.destroy');
    Route::post('invitations', 'invite')->middleware('throttle:20,1')->name('invitations.store');
    Route::delete('invitations/{id}', 'revoke')->whereNumber('id')->name('invitations.revoke');
    Route::get('invitations/accept/{token}', 'showInvitation')->name('invitations.show');
    Route::post('invitations/accept/{token}', 'acceptInvitation')->middleware('throttle:10,1')->name('invitations.accept');
});

Route::prefix('platform')->name('platform.')->middleware(['auth', EnsurePlatformAdministrator::class])
    ->controller(PlatformController::class)->group(function () {
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('companies', 'companies')->name('companies');
        Route::get('companies/{id}', 'company')->whereNumber('id')->name('companies.show');
        Route::get('users', 'users')->name('users');
        Route::get('audit', 'audit')->name('audit');
    });

Route::middleware('auth')->group(function () {
    Route::get('catalog/{section}', [CatalogController::class, 'index'])->whereIn('section', ['categories', 'brands', 'units'])->name('catalog.index');
    Route::post('catalog/{section}', [CatalogController::class, 'save'])->whereIn('section', ['categories', 'brands', 'units'])->name('catalog.store');
    Route::put('catalog/{section}/{id}', [CatalogController::class, 'save'])->whereIn('section', ['categories', 'brands', 'units'])->whereNumber('id')->name('catalog.update');
    Route::get('products', [CatalogController::class, 'products'])->name('products.index');
    Route::get('products/create', [CatalogController::class, 'form'])->name('products.create');
    Route::post('products', [CatalogController::class, 'saveProduct'])->name('products.store');
    Route::get('products/{id}/edit', [CatalogController::class, 'form'])->whereNumber('id')->name('products.edit');
    Route::put('products/{id}', [CatalogController::class, 'saveProduct'])->whereNumber('id')->name('products.update');
    Route::get('products/{id}', [CatalogController::class, 'show'])->whereNumber('id')->name('products.show');
    Route::get('inventory/documents/create', [InventoryController::class, 'create'])->name('inventory.documents.create');
    Route::post('inventory/documents', [InventoryController::class, 'store'])->name('inventory.documents.store');
    Route::get('inventory/documents/{id}', [InventoryController::class, 'show'])->whereNumber('id')->name('inventory.documents.show');
    Route::post('inventory/documents/{id}/post', [InventoryController::class, 'post'])->whereNumber('id')->name('inventory.documents.post');
    Route::post('inventory/documents/{id}/reverse', [InventoryController::class, 'reverse'])->whereNumber('id')->name('inventory.documents.reverse');
    Route::get('inventory/serials/{id}', [InventoryController::class, 'serial'])->whereNumber('id')->name('inventory.serials.show');
    Route::get('inventory/{section?}', [InventoryController::class, 'index'])->whereIn('section', ['overview', 'low-stock', 'ledger', 'documents', 'serials'])->name('inventory.index');
});

Route::prefix('purchasing')->name('purchasing.')->middleware('auth')->controller(PurchasingController::class)->group(function () {
    Route::get('{section}', 'index')->whereIn('section', ['suppliers', 'orders', 'receipts', 'bills', 'payments', 'payables'])->name('index');
    Route::get('{section}/create', 'form')->whereIn('section', ['suppliers', 'orders', 'receipts', 'bills', 'payments'])->name('create');
    Route::post('{section}', 'save')->whereIn('section', ['suppliers', 'orders', 'receipts', 'bills', 'payments'])->name('store');
    Route::get('{section}/{id}/edit', 'form')->whereNumber('id')->whereIn('section', ['suppliers', 'orders', 'bills'])->name('edit');
    Route::put('{section}/{id}', 'save')->whereNumber('id')->whereIn('section', ['suppliers', 'orders', 'bills'])->name('update');
    Route::get('{section}/{id}', 'show')->whereNumber('id')->whereIn('section', ['suppliers', 'orders', 'receipts', 'bills', 'payments'])->name('show');
    Route::post('{section}/{id}/{action}', 'action')->whereNumber('id')->whereIn('section', ['orders', 'receipts', 'bills', 'payments', 'allocations'])->whereIn('action', ['confirm', 'close', 'cancel', 'post', 'void', 'allocate', 'reverse'])->name('action');
});

Route::middleware('auth')->controller(SalesController::class)->group(function () {
    Route::get('pos', 'pos')->name('pos.index');
    Route::get('pos/search/{resource}', 'search')->whereIn('resource', ['products', 'customers', 'invoices', 'returns'])->name('pos.search');
    Route::get('pos/products/{id}/serials', 'serials')->whereNumber('id')->name('pos.serials');
    Route::post('pos/quote', 'quote')->name('pos.quote');
    Route::post('pos/checkout', 'checkout')->name('pos.checkout');
    Route::post('pos/customer', 'quickCustomer')->name('pos.customer');
    Route::post('pos/carts', 'hold')->name('pos.cart.store');
    Route::put('pos/carts/{id}', 'hold')->whereNumber('id')->name('pos.cart.update');
    Route::get('sales/{section}', 'index')->whereIn('section', ['customers', 'registers', 'sessions', 'invoices', 'collections', 'returns', 'refunds', 'receivables', 'reports', 'carts'])->name('sales.index');
    Route::get('sales/{section}/create', 'form')->whereIn('section', ['customers', 'registers', 'sessions', 'collections', 'refunds', 'returns'])->name('sales.create');
    Route::post('sales/{section}', 'store')->whereIn('section', ['customers', 'registers', 'sessions', 'collections', 'refunds'])->name('sales.store');
    Route::get('sales/{section}/{id}/edit', 'form')->whereNumber('id')->whereIn('section', ['customers', 'registers'])->name('sales.edit');
    Route::put('sales/{section}/{id}', 'store')->whereNumber('id')->whereIn('section', ['customers', 'registers'])->name('sales.update');
    Route::get('sales/invoices/{id}/print', 'print')->whereNumber('id')->name('sales.print');
    Route::post('sales/invoices/{id}/return', 'postReturn')->whereNumber('id')->name('sales.return');
    Route::get('sales/{section}/{id}', 'show')->whereNumber('id')->whereIn('section', ['customers', 'registers', 'sessions', 'invoices', 'collections', 'returns', 'refunds'])->name('sales.show');
    Route::post('sales/{section}/{id}/{action}', 'action')->whereNumber('id')->whereIn('section', ['sessions', 'collections', 'allocations'])->whereIn('action', ['close', 'cash', 'allocate', 'reverse'])->name('sales.action');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

Route::middleware(['auth'])->controller(ServiceController::class)->group(function () {
    Route::get('service/jobs', 'index')->name('service.index');
    Route::get('service/jobs/create', 'create')->name('service.create');
    Route::post('service/jobs', 'store')->name('service.store');
    Route::get('service/credits', 'credits')->name('service.credits');
    Route::get('service/devices', 'devices')->name('service.devices');
    Route::get('service/reports', 'reports')->name('service.reports');
    Route::get('service/products', 'products')->name('service.products');
    Route::get('service/products/{id}/serials', 'serials')->whereNumber('id')->name('service.serials');
    Route::get('service/photos/{id}', 'photo')->whereNumber('id')->name('service.photo');
    Route::get('service/jobs/{id}/card', 'card')->whereNumber('id')->name('service.card');
    Route::get('service/jobs/{id}', 'show')->whereNumber('id')->name('service.show');
    Route::post('service/jobs/{id}/{action}', 'action')->whereNumber('id')->whereIn('action', ['assign', 'transition', 'diagnosis', 'note', 'estimate', 'approval', 'reserve', 'release', 'consume', 'part-return', 'install', 'deposit', 'deposit-release', 'invoice', 'qc', 'deliver', 'cancel', 'rework', 'photos'])->name('service.action');
});
