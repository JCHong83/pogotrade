<?php

namespace App\Health;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/**
 * Dispatched by the scheduler every minute and run by a queue worker, so
 * /health can tell whether both are alive.
 */
class Heartbeat implements ShouldQueue
{
    use Dispatchable, Queueable;

    public const SCHEDULER = 'heartbeat:scheduler';

    public const QUEUE = 'heartbeat:queue';

    public function handle(): void
    {
        Cache::put(self::QUEUE, now()->getTimestamp(), now()->addDay());
    }

    public static function beat(): void
    {
        Cache::put(self::SCHEDULER, now()->getTimestamp(), now()->addDay());
        self::dispatch();
    }
}
