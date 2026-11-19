<?php

use Illuminate\Support\Facades\Schedule;

// Fallback for missed webhooks: bring stale in-flight generations up to date.
Schedule::command('generations:sync')->everyMinute()->withoutOverlapping();
