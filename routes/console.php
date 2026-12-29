<?php
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use App\Models\MonitorSetting;

// Run the lightweight dispatcher in-process rather than starting a new PHP
// executable every two seconds. The queue worker performs the real probes.
Schedule::call(fn()=>Artisan::call('netpulse:poll'))->name('netpulse:poll')->everyTwoSeconds()->withoutOverlapping(1);
Schedule::call(function () {
    $cutoff=now()->subDays(MonitorSetting::preferences()['retention_days']);
    foreach (['measurements','interface_samples'] as $table) {
        DB::table($table)->where('measured_at','<',$cutoff)->select('id')->orderBy('id')->chunkById(1000, function ($rows) use ($table) {
            DB::table($table)->whereIn('id',$rows->pluck('id'))->delete();
        });
    }
})->dailyAt('03:00')->name('netpulse:retention')->withoutOverlapping();
