<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('netpulse:poll')->everyMinute()->withoutOverlapping();
