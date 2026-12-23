<?php

namespace App\Console\Commands;

use App\Enums\ImportRunStatus;
use App\Imports\CompanyImporter;
use App\Models\Company;
use App\Models\ImportRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use SplFileObject;
use Throwable;

class ImportCompanies extends Command
{
    protected $signature = 'companies:import
        {file : JSON Lines file, one company per line (see docs/imports.md)}
        {--source= : Name of the data source, e.g. "kr-ftc" (records are matched per source on re-import)}
        {--translate : Machine-translate descriptions into all languages (DeepL costs per character)}
        {--dry-run : Validate and report without saving anything}';

    protected $description = 'Import public company profiles from a JSON Lines file';

    private const BATCH = 500;

    /** Invalid records kept on the run for the admin dashboard (all of them go to the error file). */
    private const ERRORS_KEPT = 50;

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $source = (string) $this->option('source');
        $dryRun = (bool) $this->option('dry-run');

        if (! is_readable($path)) {
            $this->error("Cannot read {$path}");

            return self::FAILURE;
        }
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $source)) {
            $this->error('Give --source: lowercase letters, digits, ".", "_" or "-" (e.g. --source=kr-ftc).');

            return self::FAILURE;
        }

        $importer = new CompanyImporter($source, translate: (bool) $this->option('translate') && ! $dryRun);
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped_claimed' => 0, 'suppressed' => 0, 'invalid' => 0];
        $errorLog = $dryRun ? null : fopen("{$path}.errors.jsonl", 'w');
        $shown = 0;

        // Recorded for the admin dashboard, outside the import's transaction.
        $run = ImportRun::create([
            'source' => $source,
            'file' => basename($path),
            'dry_run' => $dryRun,
            'translate' => (bool) $this->option('translate'),
            'status' => ImportRunStatus::Running,
            'started_at' => now(),
        ]);
        $keptErrors = [];

        $file = new SplFileObject($path);
        $inBatch = 0;
        $changed = [];
        DB::beginTransaction();

        // Search is updated in bulk per batch rather than once per saved company.
        Company::disableSearchSyncing();

        try {
            foreach ($file as $index => $line) {
                $line = trim((string) $line);
                if ($line === '') {
                    continue;
                }
                $lineNumber = $index + 1;

                $record = json_decode($line, true);
                $outcome = is_array($record)
                    ? $importer->import($record)
                    : ['result' => 'invalid', 'errors' => ['line' => ['Not a JSON object.']]];

                $counts[$outcome['result']]++;
                if (in_array($outcome['result'], ['created', 'updated'], true) && isset($outcome['company'])) {
                    $changed[] = $outcome['company']->id;
                }

                if ($outcome['result'] === 'invalid') {
                    $errors = $outcome['errors'] ?? [];
                    if (count($keptErrors) < self::ERRORS_KEPT) {
                        $keptErrors[] = ['line' => $lineNumber, 'errors' => $errors];
                    }
                    if ($errorLog) {
                        fwrite($errorLog, json_encode(['line' => $lineNumber, 'errors' => $errors], JSON_UNESCAPED_UNICODE)."\n");
                    }
                    if ($shown++ < 20) {
                        $this->warn("Line {$lineNumber}: ".collect($errors)->flatten()->implode(' '));
                    }
                }

                if (++$inBatch >= self::BATCH) {
                    // A dry run is undone batch by batch: one transaction for a whole large
                    // file holds every pending after-commit callback in memory.
                    $dryRun ? DB::rollBack() : DB::commit();
                    if (! $dryRun) {
                        $this->index($changed);
                    }
                    $changed = [];
                    DB::beginTransaction();
                    $inBatch = 0;
                }
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
                $this->index($changed);
            }
        } catch (Throwable $e) {
            DB::rollBack();
            $run->update([
                'status' => ImportRunStatus::Failed,
                'counts' => $counts,
                'errors' => $keptErrors,
                'failure' => mb_substr($e->getMessage(), 0, 2000),
                'finished_at' => now(),
            ]);
            throw $e;
        } finally {
            Company::enableSearchSyncing();
            if ($errorLog) {
                fclose($errorLog);
            }
        }

        $run->update([
            'status' => ImportRunStatus::Completed,
            'counts' => $counts,
            'errors' => $keptErrors,
            'error_file' => $errorLog && $counts['invalid'] > 0 ? "{$path}.errors.jsonl" : null,
            'finished_at' => now(),
        ]);

        $this->table(['Created', 'Updated', 'Unchanged', 'Claimed (kept)', 'Removed on request', 'Invalid'], [array_values($counts)]);
        if ($dryRun) {
            $this->info('Dry run: nothing was saved.');
        } elseif ($counts['invalid'] > 0) {
            $this->warn("Invalid records are listed in {$path}.errors.jsonl");
        }

        return self::SUCCESS;
    }

    /** @param  list<int>  $ids */
    private function index(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Company::enableSearchSyncing();
        $companies = Company::with('products')->whereIn('id', $ids)->get()->filter->shouldBeSearchable()->values();
        (new Company)->queueMakeSearchable($companies); // one request per batch
        Company::disableSearchSyncing();
    }
}
