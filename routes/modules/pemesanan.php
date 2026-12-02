<?php

use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:kelola-pesanan')->group(function () {
    Route::get('/order/pesanan', [OrderController::class, 'pesanan'])->name('order.pesanan');
    Route::post('/order/pesanan', [OrderController::class, 'store'])->name('order.store');

    Route::get('/order/delivery', [OrderController::class, 'delivery'])->name('order.delivery');

    Route::patch('/order/{order}/proses', [OrderController::class, 'process'])->name('order.process');
    Route::post('/order/simulasi', [OrderController::class, 'simulate'])->name('order.simulate');
    Route::delete('/order/{order}', [OrderController::class, 'destroy'])->name('order.destroy');
});

Route::middleware('can:kelola-menu')->group(function () {
    Route::get('/order/menu', [MenuController::class, 'index'])->name('order.menu.index');
    Route::post('/order/menu', [MenuController::class, 'store'])->name('order.menu.store');
    Route::put('/order/menu/{menu}', [MenuController::class, 'update'])->name('order.menu.update');
    Route::delete('/order/menu/{menu}', [MenuController::class, 'destroy'])->name('order.menu.destroy');
});