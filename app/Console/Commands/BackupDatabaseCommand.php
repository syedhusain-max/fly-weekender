<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'travel:backup-db
        {--keep=7 : Number of recent backup files to retain}
        {--dir= : Override backup destination directory}';

    protected $description = 'Create a timestamped SQLite database backup and prune older backups.';

    public function handle(): int
    {
        $source = (string) config('database.connections.sqlite.database', database_path('database.sqlite'));
        if ($source === ':memory:' || ! is_file($source)) {
            $this->error("SQLite database file not found at [{$source}].");

            return self::FAILURE;
        }

        $backupDir = trim((string) $this->option('dir')) ?: storage_path('app/backups');
        File::ensureDirectoryExists($backupDir);

        $filename = 'fly-weekender-' . now()->format('Ymd-His') . '.sqlite';
        $targetPath = rtrim($backupDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;

        if (! File::copy($source, $targetPath)) {
            $this->error("Failed to copy database to [{$targetPath}].");

            return self::FAILURE;
        }

        $keep = max(1, (int) $this->option('keep'));
        $existing = glob(rtrim($backupDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'fly-weekender-*.sqlite') ?: [];
        rsort($existing, SORT_STRING);

        $pruned = 0;
        foreach (array_slice($existing, $keep) as $oldFile) {
            if (is_file($oldFile) && @unlink($oldFile)) {
                $pruned++;
            }
        }

        $bytes = filesize($targetPath) ?: 0;
        $this->info("Backup created: {$targetPath} ({$bytes} bytes). Pruned {$pruned} old backup(s).");

        return self::SUCCESS;
    }
}

