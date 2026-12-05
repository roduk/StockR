<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('stockr:digest')->everyMinute()->withoutOverlapping();
