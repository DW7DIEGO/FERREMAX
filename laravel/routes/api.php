<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderAdminController;
use App\Http\Controllers\OrdersController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StoreAdminController;
use Illuminate\Support\Facades\Route;

Route::get('products', [CatalogController::class, 'index']);
Route::get('products/{id}', [CatalogController::class, 'show'])->whereNumber('id');
Route::get('categories', [CatalogController::class, 'categories']);
Route::post('products', [CatalogController::class, 'save']);
Route::put('products/{id}', [CatalogController::class, 'save'])->whereNumber('id');
Route::delete('products/{id}', [CatalogController::class, 'destroy'])->whereNumber('id');

Route::post('register', [SessionController::class, 'register']);
Route::post('login', [SessionController::class, 'login']);
Route::post('logout', [SessionController::class, 'logout']);
Route::get('me', [SessionController::class, 'me']);
Route::get('preferences', [PreferencesController::class, 'show']);
Route::put('preferences', [PreferencesController::class, 'update']);

Route::get('orders', [OrdersController::class, 'index']);
Route::get('orders/{id}', [OrdersController::class, 'show'])->whereNumber('id');
Route::post('orders', [CheckoutController::class, 'web']);
Route::get('settings', fn () => response()->json(['settings' => CheckoutController::rates()]));

Route::prefix('admin')->group(function () {
    Route::get('reports/sales', [OrdersController::class, 'sales']);
    Route::post('pos', [CheckoutController::class, 'pos']);
    Route::get('stats', [OrderAdminController::class, 'stats']);
    Route::get('orders', [OrderAdminController::class, 'index']);
    Route::get('orders/{id}', [OrderAdminController::class, 'show'])->whereNumber('id');
    Route::put('orders/{id}', [OrderAdminController::class, 'update'])->whereNumber('id');
    Route::get('customers', [StoreAdminController::class, 'customers']);
    Route::match(['GET', 'PUT'], 'store', [StoreAdminController::class, 'store']);
    Route::put('settings', [StoreAdminController::class, 'settings']);
    Route::put('categories', [StoreAdminController::class, 'renameCategory']);
    Route::get('activity', [StoreAdminController::class, 'activity']);
});
