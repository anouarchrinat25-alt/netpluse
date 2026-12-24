<?php

use App\Http\Controllers\DeviceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DeviceController::class, 'index'])->name('devices.index');
Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
Route::post('/devices/poll', [DeviceController::class, 'poll'])->name('devices.poll');
Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
