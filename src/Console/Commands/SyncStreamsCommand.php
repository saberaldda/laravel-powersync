<?php

namespace Saberaldda\LaravelPowerSync\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Saberaldda\LaravelPowerSync\Services\SyncStreamsGenerator;

class SyncStreamsCommand extends Command
{
    protected $signature = 'powersync:sync-streams
                            {--output=sync_streams.yaml : Output file path relative to the project root}
                            {--stdout : Print to stdout instead of writing a file}
                            {--force : Overwrite the file if it already exists}';

    protected $description = 'Generate sync_streams.yaml from your PowerSync table configuration';

    public function __construct(protected SyncStreamsGenerator $generator)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $tables = config('powersync.tables', []);

        if (empty($tables)) {
            $this->error('No tables found in config/powersync.php.');
            $this->line('  Add tables with a <comment>sync_by</comment> key to generate sync rules.');
            return self::FAILURE;
        }

        ['yaml' => $yaml, 'skipped' => $skipped, 'buckets' => $buckets] = $this->generator->generate();

        $this->printSkipped($skipped);
        $this->printBucketSummary($buckets);

        if ($this->option('stdout')) {
            $this->newLine();
            $this->line($yaml);
            return self::SUCCESS;
        }

        return $this->writeFile($yaml);
    }

    // -------------------------------------------------------------------------

    private function writeFile(string $yaml): int
    {
        $outputPath = base_path($this->option('output'));

        if (File::exists($outputPath) && ! $this->option('force')) {
            $this->warn(basename($outputPath).' already exists.');
            $this->line('  Use <comment>--force</comment> to overwrite, or <comment>--stdout</comment> to preview.');
            return self::FAILURE;
        }

        File::put($outputPath, $yaml);

        $this->info('Generated: '.$outputPath);
        $this->newLine();
        $this->line('Next steps:');
        $this->line('  1. Review the generated file');
        $this->line('  2. Copy it to your <comment>PowerSync dashboard → Sync Rules</comment> tab');
        $this->line('     or reference it in your self-hosted PowerSync service YAML');
        $this->newLine();
        $this->line('Re-run with <comment>--force</comment> any time your table config changes.');

        return self::SUCCESS;
    }

    private function printSkipped(array $skipped): void
    {
        if (empty($skipped)) {
            return;
        }

        $this->warn('Skipped (no sync_by set):');
        foreach ($skipped as $entry) {
            $this->line("  - {$entry}");
        }
        $this->line('  → Set <comment>sync_by</comment> to <comment>tenant</comment>, <comment>user</comment>, or <comment>global</comment> in config/powersync.php');
        $this->newLine();
    }

    private function printBucketSummary(array $buckets): void
    {
        if (empty($buckets)) {
            $this->warn('No buckets generated — all tables were skipped.');
            return;
        }

        $this->line('<info>Buckets:</info>');

        foreach ($buckets as $name => $bucket) {
            $tableCount = count($bucket['data']);
            $hasParams  = ! empty($bucket['parameters']);
            $paramNote  = $hasParams
                ? '  ('.implode(', ', $bucket['parameters']).')'
                : '  (public — no filter)';

            $this->line("  <comment>{$name}</comment> — {$tableCount} table".($tableCount !== 1 ? 's' : '').$paramNote);
        }
    }
}
