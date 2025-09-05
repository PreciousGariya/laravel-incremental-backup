<?php

namespace Gokulsingh\IncrementalBackup\Commands;

use Illuminate\Console\Command;
use Gokulsingh\IncrementalBackup\Services\BackupService;

class RunBackupCommand extends Command
{
    protected $signature = 'backup:run
        {--type=full : Backup type (full|incremental|differential)}
        {--connection=mysql : Laravel DB connection}
        {--dbname= : Optional database name override}';

    protected $description = 'Run a full, incremental, or differential backup';

    public function handle(BackupService $backupService)
    {
        $type = $this->option('type');
        $connection = $this->option('connection');
        $dbname = $this->option('dbname');

        $this->info("Starting {$type} backup for connection={$connection} dbname=" . ($dbname ?: 'default') . "...");
        $path = $backupService->run($type, $connection, $dbname);
        $this->info("Backup created: {$path}");
    }
}
