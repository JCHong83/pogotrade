<?php

namespace App\Models;

use App\Enums\ImportRunStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A run of the companies:import command: what it read and what came of it.
 *
 * @property ImportRunStatus $status
 * @property array<string, int>|null $counts
 * @property list<array{line: int, errors: array<string, mixed>}>|null $errors
 * @property Carbon $started_at
 * @property ?Carbon $finished_at
 */
class ImportRun extends Model
{
    protected $fillable = ['source', 'file', 'dry_run', 'translate', 'status', 'counts', 'errors', 'error_file', 'failure', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'status' => ImportRunStatus::class,
            'dry_run' => 'boolean',
            'translate' => 'boolean',
            'counts' => 'array',
            'errors' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** Records read: every outcome counted. */
    public function total(): int
    {
        return array_sum($this->counts ?? []);
    }
}
