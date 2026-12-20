<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Http\AuthenticatePrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Http\CloudPrntController;

Route::middleware([...(array) config('receipt-printer-cloudprnt.middleware', []), AuthenticatePrinter::class])
    ->name('receipt-printer.cloudprnt.')
    ->group(static function (): void {
        $path = config('receipt-printer-cloudprnt.route', '/cloudprnt');

        Route::post($path, [CloudPrntController::class, 'poll'])->name('poll');
        Route::get($path, [CloudPrntController::class, 'download'])->name('job');
        Route::delete($path, [CloudPrntController::class, 'confirm'])->name('confirm');
    });
