<?php

use App\Http\Controllers\QrisChargeController;
use Illuminate\Support\Facades\Route;

Route::post('/midtrans/notification', [QrisChargeController::class, 'notify'])->name('midtrans.notification');
