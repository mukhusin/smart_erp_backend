<?php

use Illuminate\Support\Facades\Route;
use Modules\Facilities\Http\Controllers\Api\DashboardController;
use Modules\Facilities\Http\Controllers\Api\EstateController;
use Modules\Facilities\Http\Controllers\Api\WorkOrderController;

Route::middleware(['auth:sanctum', 'module:facilities'])->prefix('facilities')->name('facilities.')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('lookups', [EstateController::class, 'lookups'])->name('lookups');
    Route::get('estate', [EstateController::class, 'index'])->name('estate.index');
    Route::post('sites', [EstateController::class, 'storeSite'])->name('sites.store');
    Route::put('sites/{site}', [EstateController::class, 'updateSite'])->name('sites.update');
    Route::post('buildings', [EstateController::class, 'storeBuilding'])->name('buildings.store');
    Route::put('buildings/{building}', [EstateController::class, 'updateBuilding'])->name('buildings.update');
    Route::post('rooms', [EstateController::class, 'storeRoom'])->name('rooms.store');
    Route::put('rooms/{room}', [EstateController::class, 'updateRoom'])->name('rooms.update');

    Route::get('work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
    Route::post('work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');
    Route::get('work-orders/{workOrder}', [WorkOrderController::class, 'show'])->name('work-orders.show');
    Route::get('work-orders/{workOrder}/photos/{index}', [WorkOrderController::class, 'photo'])->whereNumber('index')->name('work-orders.photo');
    Route::post('work-orders/{workOrder}/assign', [WorkOrderController::class, 'assign'])->name('work-orders.assign');
    Route::post('work-orders/{workOrder}/start', [WorkOrderController::class, 'start'])->name('work-orders.start');
    Route::post('work-orders/{workOrder}/parts', [WorkOrderController::class, 'parts'])->name('work-orders.parts');
    Route::post('work-orders/{workOrder}/quote', [WorkOrderController::class, 'quote'])->name('work-orders.quote');
    Route::post('work-orders/{workOrder}/withdraw-cost', [WorkOrderController::class, 'withdrawCost'])->name('work-orders.withdraw-cost');
    Route::post('work-orders/{workOrder}/complete', [WorkOrderController::class, 'complete'])->name('work-orders.complete');
    Route::post('work-orders/{workOrder}/confirm', [WorkOrderController::class, 'confirm'])->name('work-orders.confirm');
    Route::post('work-orders/{workOrder}/cancel', [WorkOrderController::class, 'cancel'])->name('work-orders.cancel');
});
