<?php

namespace Gokulsingh\IncrementalBackup\Services;

use Gokulsingh\IncrementalBackup\Models\Backup;
use Illuminate\Support\Facades\Storage;

class BackupService
{
    public function run(string $type = 'full', string $connection = 'mysql', ?string $dbname = null): string
    {
        $dbConfig = config("database.connections.{$connection}");
        if (!$dbConfig) {
            throw new \RuntimeException("Database connection [{$connection}] not found in config/database.php");
        }

        $database = $dbname ?? ($dbConfig['database'] ?? null);
        if (!$database) {
            throw new \RuntimeException('Database name not provided and not present in connection config.');
        }

        $cfg = config('incremental-backup');
        $commands = $cfg['commands'] ?? [];

        $mysqldump = $commands['mysqldump'] ?? 'mysqldump';
        $mysql = $commands['mysql'] ?? 'mysql';
        $mysqlbinlog = $commands['mysqlbinlog'] ?? 'mysqlbinlog';
        $gzip = $commands['gzip'] ?? 'gzip';

        $filename = now()->format('Y_m_d_His') . "_{$connection}_{$database}_{$type}.sql.gz";
        $localDir = storage_path('app/' . trim($cfg['path'], '/'));
        if (!is_dir($localDir)) {
            @mkdir($localDir, 0755, true);
        }
        $localPath = $localDir . '/' . $filename;

        if ($type === 'full') {
            $cmd = sprintf('%s -h%s -P%s -u%s -p%s %s | %s > %s',
                escapeshellcmd($mysqldump),
                escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                escapeshellarg($dbConfig['port'] ?? 3306),
                escapeshellarg($dbConfig['username'] ?? 'root'),
                escapeshellarg($dbConfig['password'] ?? ''),
                escapeshellarg($database),
                escapeshellcmd($gzip),
                escapeshellarg($localPath)
            );
            exec($cmd, $out, $code);
            if ($code !== 0 || !file_exists($localPath)) {
                throw new \RuntimeException('Full backup failed. Command: ' . $cmd);
            }

            $metadata = [
                'last_full_backup_at' => now()->toDateTimeString(),
                'connection' => $connection,
                'database' => $database,
            ];
        } elseif ($type === 'incremental') {
            $binlogService = new BinlogService();
            $res = $binlogService->dumpSinceLastPosition($dbConfig, $database);
            // res: ['local_path'=>..., 'metadata'=>...]
            $localPath = $res['local_path'];
            $metadata = $res['metadata'];
            $metadata['connection'] = $connection;
            $metadata['database'] = $database;
        } elseif ($type === 'differential') {
            $lastFull = Backup::where('type', 'full')
                ->where('metadata->connection', $connection)
                ->where('metadata->database', $database)
                ->latest()
                ->first();

            if (!$lastFull) {
                throw new \RuntimeException('No full backup found to base differential on for ' . $connection . ':' . $database);
            }

            $since = $lastFull->metadata['last_full_backup_at'] ?? $lastFull->created_at->toDateTimeString();

            // NOTE: This simplistic approach assumes tables have updated_at columns and may not capture all changes.
            $tmpSql = storage_path('app/' . trim($cfg['path'], '/') . '/' . 'tmp_diff_' . uniqid() . '.sql');
            $cmd = sprintf('%s -h%s -P%s -u%s -p%s --single-transaction --skip-lock-tables %s --where="updated_at >= \'%s\'" | %s > %s',
                escapeshellcmd($mysqldump),
                escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                escapeshellarg($dbConfig['port'] ?? 3306),
                escapeshellarg($dbConfig['username'] ?? 'root'),
                escapeshellarg($dbConfig['password'] ?? ''),
                escapeshellarg($database),
                $since,
                escapeshellcmd($gzip),
                escapeshellarg($tmpSql)
            );

            // Fallback: if complex where fails, create a full dump and mark it as differential (safer than nothing)
            exec($cmd, $out, $code);
            if ($code !== 0 || !file_exists($tmpSql)) {
                // try full dump as fallback
                $fallbackCmd = sprintf('%s -h%s -P%s -u%s -p%s %s | %s > %s',
                    escapeshellcmd($mysqldump),
                    escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                    escapeshellarg($dbConfig['port'] ?? 3306),
                    escapeshellarg($dbConfig['username'] ?? 'root'),
                    escapeshellarg($dbConfig['password'] ?? ''),
                    escapeshellarg($database),
                    escapeshellcmd($gzip),
                    escapeshellarg($localPath)
                );
                exec($fallbackCmd, $out2, $code2);
                if ($code2 !== 0 || !file_exists($localPath)) {
                    throw new \RuntimeException('Differential backup failed (both WHERE-based and fallback full dump failed).');
                }
            } else {
                // compress temp file to gz and move to localPath
                $localPath = str_replace('tmp_diff_', '', $localPath); // ensure name proper
                // define final path
                $finalPath = $localDir . '/' . $filename;
                exec(escapeshellcmd($gzip) . ' ' . escapeshellarg($tmpSql));
                $gz = $tmpSql . '.gz';
                if (!file_exists($gz)) {
                    // fallback copy
                    rename($tmpSql, $finalPath);
                    $localPath = $finalPath;
                } else {
                    rename($gz, $finalPath);
                    $localPath = $finalPath;
                }
                @unlink($tmpSql);
            }

            $metadata = [
                'based_on_full' => $lastFull->id,
                'since' => $since,
                'connection' => $connection,
                'database' => $database,
            ];
        } else {
            throw new \InvalidArgumentException('Unknown backup type: ' . $type);
        }

        // Save record
        Backup::create([
            'type' => $type,
            'path' => $localPath,
            'metadata' => $metadata,
        ]);

        // Upload to cloud if enabled
        $cloudCfg = config('incremental-backup.cloud', []);
        if (!empty($cloudCfg['enabled'])) {
            $cloudDisk = $cloudCfg['disk'] ?? 's3';
            $cloudPath = rtrim($cloudCfg['path'] ?? 'cloud_backups', '/') . '/' . basename($localPath);
            try {
                Storage::disk($cloudDisk)->put($cloudPath, fopen($localPath, 'r'));
            } catch (\Exception $e) {
                // log but do not break the backup
                if (function_exists('logger')) {
                    logger('Backup cloud upload failed: ' . $e->getMessage());
                }
            }
        }

        return $localPath;
    }
}
