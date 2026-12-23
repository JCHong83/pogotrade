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

// Retention (config/retention.php, stated in the privacy policy).
Schedule::command('privacy:prune')->dailyAt('03:10')->name('privacy-prune');
// Expired password-reset tokens (with the email address they were for).
Schedule::command('auth:clear-resets')->dailyAt('03:20');
// Failed jobs hold names and email addresses in their payloads.
Schedule::command('queue:prune-failed', ['--hours' => 24 * (int) config('retention.failed_jobs_days')])->dailyAt('03:30');
