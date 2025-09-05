<?php

namespace Gokulsingh\IncrementalBackup\Services;

use Gokulsingh\IncrementalBackup\Models\Backup;
use Illuminate\Support\Facades\Storage;

class RestoreService
{
    /**
     * Restore a backup record id into a given connection/database.
     * If cloud is enabled and the backup is stored in cloud, this method will
     * try to fetch it to local temporary path before restoring.
     */
    public function run(int $id, string $connection = 'mysql', ?string $dbname = null): void
    {
        $backup = Backup::findOrFail($id);

        $dbConfig = config("database.connections.{$connection}");
        if (!$dbConfig) {
            throw new \RuntimeException("Database connection [{$connection}] not found.");
        }
        $database = $dbname ?? ($dbConfig['database'] ?? null);
        if (!$database) {
            throw new \RuntimeException('Database name not provided.');
        }

        $localPath = $backup->path;

        // if file not present locally but cloud enabled, attempt download
        if (!file_exists($localPath)) {
            $cloudCfg = config('incremental-backup.cloud', []);
            if (!empty($cloudCfg['enabled'])) {
                $cloudDisk = $cloudCfg['disk'] ?? 's3';
                $cloudPath = rtrim($cloudCfg['path'] ?? 'cloud_backups', '/') . '/' . basename($localPath);
                try {
                    $tmpLocal = storage_path('app/' . trim(config('incremental-backup.path','backups'), '/') . '/' . basename($localPath));
                    $contents = Storage::disk($cloudDisk)->get($cloudPath);
                    file_put_contents($tmpLocal, $contents);
                    $localPath = $tmpLocal;
                } catch (\Exception $e) {
                    throw new \RuntimeException('Backup file not found locally and failed to download from cloud: ' . $e->getMessage());
                }
            } else {
                throw new \RuntimeException('Backup file not found locally: ' . $localPath);
            }
        }

        // run restore: support .sql and .sql.gz
        $commands = config('incremental-backup.commands', []);
        $mysql = $commands['mysql'] ?? 'mysql';
        $gzip = $commands['gzip'] ?? 'gzip';

        if (substr($localPath, -3) === '.gz') {
            $cmd = sprintf('gunzip < %s | %s -h%s -P%s -u%s -p%s %s',
                escapeshellarg($localPath),
                escapeshellcmd($mysql),
                escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                escapeshellarg($dbConfig['port'] ?? 3306),
                escapeshellarg($dbConfig['username'] ?? 'root'),
                escapeshellarg($dbConfig['password'] ?? ''),
                escapeshellarg($database)
            );
        } else {
            $cmd = sprintf('%s -h%s -P%s -u%s -p%s %s < %s',
                escapeshellcmd($mysql),
                escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                escapeshellarg($dbConfig['port'] ?? 3306),
                escapeshellarg($dbConfig['username'] ?? 'root'),
                escapeshellarg($dbConfig['password'] ?? ''),
                escapeshellarg($database),
                escapeshellarg($localPath)
            );
        }

        exec($cmd, $out, $code);
        if ($code !== 0) {
            throw new \RuntimeException('Restore command failed: ' . $cmd);
        }
    }
}
