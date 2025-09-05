<?php

namespace Gokulsingh\IncrementalBackup\Services;

use Illuminate\Support\Facades\Storage;

class BinlogService
{
    /**
     * Dump binlog events since the last recorded position.
     * This MVP implementation will:
     * - attempt to read the current master status (binlog file)
     * - if previous metadata exists, use mysqlbinlog --start-position or --start-datetime
     * - produce a local file (gz) and return its path and metadata
     *
     * Note: Requires binary logging enabled on MySQL (log-bin, server-id, binlog_format=ROW).
     */
    public function dumpSinceLastPosition(array $dbConfig, string $database): array
    {
        $commands = config('incremental-backup.commands', []);
        $mysql = $commands['mysql'] ?? 'mysql';
        $mysqlbinlog = $commands['mysqlbinlog'] ?? 'mysqlbinlog';
        $gzip = $commands['gzip'] ?? 'gzip';
        $cfg = config('incremental-backup');

        // get last incremental metadata
        $last = \Gokulsingh\IncrementalBackup\Models\Backup::where('type', 'incremental')
            ->where('metadata->connection', $dbConfig['driver'] ?? '')
            ->where('metadata->database', $database)
            ->latest()
            ->first();

        $startFile = null;
        $startPos = null;
        if ($last && is_array($last->metadata)) {
            $startFile = $last->metadata['binlog_file'] ?? null;
            $startPos = $last->metadata['binlog_position'] ?? null;
            $startDatetime = $last->metadata['binlog_datetime'] ?? null;
        } else {
            $startDatetime = null;
        }

        // Get master status via mysql client
        $tmpStatus = sys_get_temp_dir() . '/master_status_' . uniqid() . '.txt';
        $cmdStatus = sprintf('%s -h%s -P%s -u%s -p%s -N -s -e "SHOW MASTER STATUS" > %s',
            escapeshellcmd($mysql),
            escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
            escapeshellarg($dbConfig['port'] ?? 3306),
            escapeshellarg($dbConfig['username'] ?? 'root'),
            escapeshellarg($dbConfig['password'] ?? ''),
            escapeshellarg($tmpStatus)
        );
        exec($cmdStatus, $out, $codeStatus);

        $currentFile = null;
        if ($codeStatus === 0 && file_exists($tmpStatus)) {
            $line = trim(file_get_contents($tmpStatus));
            // first column is File, second is Position usually
            $parts = preg_split('/\s+/', $line);
            $currentFile = $parts[0] ?? null;
        }
        @unlink($tmpStatus);

        // choose target binlog file(s)
        $filename = now()->format('Y_m_d_His') . "_{$database}_incremental.sql";
        $localDir = storage_path('app/' . trim($cfg['path'], '/'));
        if (!is_dir($localDir)) {
            @mkdir($localDir, 0755, true);
        }
        $localPath = $localDir . '/' . $filename;

        // build mysqlbinlog command
        // If we have a start datetime, prefer using --start-datetime
        if (!empty($startDatetime)) {
            $cmd = sprintf('%s --read-from-remote-server --host=%s --user=%s --password=%s --database=%s --start-datetime="%s" %s > %s',
                escapeshellcmd($mysqlbinlog),
                escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                escapeshellarg($dbConfig['username'] ?? 'root'),
                escapeshellarg($dbConfig['password'] ?? ''),
                escapeshellarg($database),
                escapeshellarg($startDatetime),
                escapeshellarg($currentFile ?? ''),
                escapeshellarg($localPath)
            );
        } else {
            // dump current file (MVP) - in production you'd iterate files between startFile..currentFile and use positions
            $targetFile = $currentFile ?? '';
            $cmd = sprintf('%s --read-from-remote-server --host=%s --user=%s --password=%s --raw %s > %s',
                escapeshellcmd($mysqlbinlog),
                escapeshellarg($dbConfig['host'] ?? '127.0.0.1'),
                escapeshellarg($dbConfig['username'] ?? 'root'),
                escapeshellarg($dbConfig['password'] ?? ''),
                escapeshellarg($targetFile),
                escapeshellarg($localPath)
            );
        }

        exec($cmd, $out2, $code2);
        if ($code2 !== 0 || !file_exists($localPath)) {
            throw new \RuntimeException('mysqlbinlog failed or produced no output. Command: ' . $cmd);
        }

        // compress
        $gz = $localPath . '.gz';
        exec(escapeshellcmd($gzip) . ' ' . escapeshellarg($localPath));
        if (file_exists($gz)) {
            @unlink($localPath);
            $finalLocal = $gz;
        } else {
            $finalLocal = $localPath;
        }

        $metadata = [
            'binlog_file' => $currentFile,
            'binlog_position' => 0,
            'binlog_datetime' => $startDatetime,
        ];

        return ['local_path' => $finalLocal, 'metadata' => $metadata];
    }
}
