<?php

namespace App\Http\Controllers;

use App\Health\Heartbeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * For uptime monitors: 200 when the database, cache, search engine,
 * scheduler and queue worker all work; 503 with the failing checks otherwise.
 * (/up only says that the application boots.)
 */
class HealthController extends Controller
{
    /** A heartbeat older than this means the scheduler or the queue worker is down. */
    private const STALE_AFTER = 300;

    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => fn () => DB::select('select 1') !== [],
            'cache' => function () {
                Cache::put('health:probe', $value = bin2hex(random_bytes(8)), 10);

                return Cache::get('health:probe') === $value;
            },
            'search' => fn () => Http::timeout(3)
                ->get(rtrim((string) config('scout.meilisearch.host'), '/').'/health')->successful(),
            'scheduler' => fn () => $this->fresh(Heartbeat::SCHEDULER),
            'attachments' => fn () => self::attachmentsArePrivate(),
            'queue' => fn () => $this->fresh(Heartbeat::QUEUE),
        ];

        $results = [];
        foreach ($checks as $name => $check) {
            try {
                $results[$name] = (bool) $check();
            } catch (Throwable) {
                $results[$name] = false;
            }
        }
        $ok = ! in_array(false, $results, true);

        return response()->json(['status' => $ok ? 'ok' : 'failing', 'checks' => $results], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    /**
     * In production, message attachments must be on a private bucket of their
     * own: the local disk is lost on redeploys and isn't shared between
     * servers, and the media bucket is publicly readable.
     */
    public static function attachmentsArePrivate(): bool
    {
        if (! app()->isProduction()) {
            return true;
        }

        $disk = (string) config('messaging.disk');
        $config = (array) config("filesystems.disks.{$disk}");

        return ($config['driver'] ?? null) === 's3'
            && ! empty($config['bucket'])
            && $config['bucket'] !== config('filesystems.disks.'.config('media.disk').'.bucket')
            && ($config['visibility'] ?? 'private') === 'private';
    }

    private function fresh(string $key): bool
    {
        // Redis hands numbers back as strings.
        $at = Cache::get($key);

        return is_numeric($at) && now()->getTimestamp() - (int) $at < self::STALE_AFTER;
    }
}
