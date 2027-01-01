<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{AuthController, DeviceController, SettingsController, AlertController, TopologyController, DiscoveryController, ReportController, SimulationController};
use App\Http\Middleware\RequireAdmin;

Route::middleware('guest')->group(function () {
    Route::get('/login',[AuthController::class,'show'])->name('login');
    Route::post('/login',[AuthController::class,'login'])->middleware('throttle:8,1')->name('login.submit');
    Route::get('/register',[AuthController::class,'showRegister'])->name('register');
    Route::post('/register',[AuthController::class,'register'])->middleware('throttle:8,1')->name('register.submit');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout',[AuthController::class,'logout'])->name('logout');
    Route::get('/',[DeviceController::class,'dashboard'])->name('dashboard');
    Route::get('/api/status',[DeviceController::class,'status'])->name('devices.status');
    Route::get('/devices',[DeviceController::class,'index'])->name('devices.index');
    Route::get('/devices/{device}',[DeviceController::class,'show'])->whereNumber('device')->name('devices.show');
    Route::get('/topology',[TopologyController::class,'index'])->name('topology.index');
    Route::get('/alerts',[AlertController::class,'index'])->name('alerts.index');
    Route::get('/reports',[ReportController::class,'index'])->name('reports.index');
    Route::get('/reports/export/{format}',[ReportController::class,'export'])->whereIn('format',['csv','pdf'])->name('reports.export');
    Route::view('/about','about')->name('about');
    Route::view('/account','account')->name('account');
    Route::post('/account/password',[SettingsController::class,'password'])->name('account.password');
    Route::middleware(RequireAdmin::class)->group(function () {
        Route::get('/simulation',[SimulationController::class,'index'])->name('simulation.index');
        Route::post('/simulation/devices',[SimulationController::class,'store'])->name('simulation.store');
        Route::put('/simulation/devices/{device}',[SimulationController::class,'update'])->name('simulation.update');
        Route::post('/simulation/devices/{device}/scenario',[SimulationController::class,'scenario'])->name('simulation.scenario');
        Route::post('/simulation/demo',[SimulationController::class,'demo'])->name('simulation.demo');
        Route::delete('/simulation/devices',[SimulationController::class,'clear'])->name('simulation.clear');
        Route::get('/devices/create',[DeviceController::class,'create'])->name('devices.create');
        Route::post('/devices',[DeviceController::class,'store'])->name('devices.store');
        Route::get('/devices/{device}/edit',[DeviceController::class,'edit'])->name('devices.edit');
        Route::put('/devices/{device}',[DeviceController::class,'update'])->name('devices.update');
        Route::delete('/devices/{device}',[DeviceController::class,'destroy'])->name('devices.destroy');
        Route::post('/devices/poll',[DeviceController::class,'poll'])->middleware('throttle:6,1')->name('devices.poll');
        Route::post('/devices/{device}/poll',[DeviceController::class,'poll'])->middleware('throttle:6,1')->name('devices.pollOne');
        Route::post('/alerts/{alert}/ack',[AlertController::class,'ack'])->name('alerts.ack');
        Route::delete('/alerts',[AlertController::class,'clear'])->name('alerts.clear');
        Route::post('/topology/positions',[TopologyController::class,'positions'])->name('topology.positions');
        Route::post('/topology/links',[TopologyController::class,'link'])->name('topology.link');
        Route::delete('/topology/links/{link}',[TopologyController::class,'delete'])->name('topology.delete');
        Route::get('/discovery',[DiscoveryController::class,'index'])->name('discovery.index');
        Route::post('/discovery',[DiscoveryController::class,'start'])->middleware('throttle:2,1')->name('discovery.start');
        Route::get('/settings',[SettingsController::class,'index'])->name('settings.index');
        Route::put('/settings',[SettingsController::class,'update'])->name('settings.update');
        Route::get('/users',[SettingsController::class,'users'])->name('users.index');
        Route::post('/users',[SettingsController::class,'createUser'])->name('users.store');
        Route::delete('/users/{user}',[SettingsController::class,'deleteUser'])->name('users.destroy');
    });
});
