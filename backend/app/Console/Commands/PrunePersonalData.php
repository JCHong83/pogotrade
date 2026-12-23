<?php

namespace App\Console\Commands;

use App\Privacy\Retention;
use Illuminate\Console\Command;

class PrunePersonalData extends Command
{
    protected $signature = 'privacy:prune';

    protected $description = 'Remove personal data past its retention period (config/retention.php)';

    public function handle(Retention $retention): int
    {
        foreach ($retention->prune() as $kind => $count) {
            $this->components->twoColumnDetail($kind, (string) $count);
        }

        return self::SUCCESS;
    }
}
