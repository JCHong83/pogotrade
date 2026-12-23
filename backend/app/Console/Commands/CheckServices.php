<?php

namespace App\Console\Commands;

use App\Jobs\SendServiceCheckEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class CheckServices extends Command
{
    protected $signature = 'app:check-services {--mail-to=test@example.com : Recipient of the queued test email}';

    protected $description = 'Check the connections to the database, cache, Meilisearch, and queue the test email';

    public function handle(): int
    {
        $checks = [
            'Database' => fn () => DB::select('select 1') && true,
            'Cache (Redis)' => function () {
                Cache::put('service-check', 'ok', 10);

                return Cache::pull('service-check') === 'ok';
            },
            'Meilisearch' => fn () => Http::timeout(3)
                ->get(rtrim((string) config('services.meilisearch.host'), '/').'/health')
                ->json('status') === 'available',
            'Queue → email' => function () {
                SendServiceCheckEmail::dispatch((string) $this->option('mail-to'));

                return true;
            },
        ];

        $failed = false;

        foreach ($checks as $name => $check) {
            try {
                $ok = (bool) $check();
                $error = $ok ? '' : 'unexpected response';
            } catch (Throwable $e) {
                $ok = false;
                $error = $e->getMessage();
            }

            $failed = $failed || ! $ok;
            $this->components->twoColumnDetail($name, $ok ? '<fg=green>OK</>' : "<fg=red>FAIL</> {$error}");
        }

        $this->newLine();
        $this->line('The test email is processed by the queue worker; look for it in Mailpit.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
