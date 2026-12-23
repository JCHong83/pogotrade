<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends a test email through the queue. Used by `php artisan app:check-services`.
 */
class SendServiceCheckEmail implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $to) {}

    public function handle(): void
    {
        Mail::raw('If you can read this, the queue worker and mail settings work.', function ($message) {
            $message->to($this->to)->subject(config('app.name').' service check');
        });
    }
}
