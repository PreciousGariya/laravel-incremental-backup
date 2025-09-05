<?php

namespace Gokulsingh\IncrementalBackup\Commands;

use Illuminate\Console\Command;
use Gokulsingh\IncrementalBackup\Models\Backup;

class ListBackupsCommand extends Command
{
    protected $signature = 'backup:list {--limit=100}';
    protected $description = 'List backups stored in database';

    public function handle()
    {
        $limit = (int)$this->option('limit');
        $backups = Backup::latest()->limit($limit)->get();

        if ($backups->isEmpty()) {
            $this->info('No backups found.');
            return 0;
        }

        $rows = $backups->map(function ($b) {
            return [
                'id' => $b->id,
                'type' => $b->type,
                'path' => $b->path,
                'connection' => $b->metadata['connection'] ?? '',
                'database' => $b->metadata['database'] ?? '',
                'created_at' => $b->created_at,
            ];
        })->toArray();

        $this->table(['id','type','path','connection','database','created_at'], $rows);
        return 0;
    }
}
