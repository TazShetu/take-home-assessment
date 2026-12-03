<?php

use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

// Webhooks can be late or lost, so every minute ask Pixelforge about quiet
// generations. A run makes at most 10 requests of up to 13 seconds each, so
// the 5-minute lock only matters if a run crashes without releasing it.
Schedule::command('pixelforge:reconcile')->everyMinute()->withoutOverlapping(5);
