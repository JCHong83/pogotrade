<?php

use App\Health\Heartbeat;
use App\Models\CompanyInvitation;
use Illuminate\Support\Facades\Schedule;

// Run with `php artisan schedule:work` (compose service "scheduler") or a
// cron entry calling `php artisan schedule:run` every minute in production.

// Lets /health see that the scheduler and the queue worker are running.
Schedule::call(fn () => Heartbeat::beat())->everyMinute()->name('heartbeat');

// Invitations that expired over a month ago are no longer shown anywhere.
Schedule::call(fn () => CompanyInvitation::where('expires_at', '<', now()->subDays(30))->delete())
    ->daily()->name('prune-invitations');
