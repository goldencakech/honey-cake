<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sessions:expire')->everyFiveMinutes()->withoutOverlapping();
