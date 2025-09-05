<?php

namespace Gokulsingh\IncrementalBackup\Commands;

use Illuminate\Console\Command;
use Gokulsingh\IncrementalBackup\Services\RestoreService;

class RestoreBackupCommand extends Command
{
    protected $signature = 'backup:restore {id} {--connection=mysql} {--dbname=}';
    protected $description = 'Restore a backup by ID';

    public function handle(RestoreService $restoreService)
    {
        $id = $this->argument('id');
        $connection = $this->option('connection');
        $dbname = $this->option('dbname');

        $this->info("Restoring backup {$id} into connection={$connection} dbname=" . ($dbname ?: 'default') . "...");
        $restoreService->run((int)$id, $connection, $dbname);
        $this->info("Restore completed.");
    }
}
