<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

Route::post('payments', [PaymentController::class, 'store'])
    ->name('payments.store');

