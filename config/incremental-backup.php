<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Storage disk & path (local)
    |--------------------------------------------------------------------------
    |
    | 'storage' is the filesystem disk used for local temporary storage.
    | 'path' is the path within that disk where backup files will be stored.
    |
    */
    'storage' => env('BACKUP_DISK', 'local'),
    'path' => env('BACKUP_PATH', 'backups'),

    /*
    |--------------------------------------------------------------------------
    | Schedule
    |--------------------------------------------------------------------------
    | Configure automatic scheduled backups. The package auto-registers a
    | scheduled command based on these settings when enabled.
    */
    'schedule' => [
        'enabled' => env('BACKUP_SCHEDULE_ENABLED', true),
        // 'daily', 'weekly', 'hourly' or a cron expression
        'frequency' => env('BACKUP_SCHEDULE_FREQUENCY', 'daily'),
        'type' => env('BACKUP_SCHEDULE_TYPE', 'full'),
        'connection' => env('BACKUP_SCHEDULE_CONNECTION', 'mysql'),
        'dbname' => env('BACKUP_SCHEDULE_DBNAME', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloud upload
    |--------------------------------------------------------------------------
    | If enabled, backup files will be uploaded to the configured filesystem disk.
    | Use any Laravel filesystem disk (s3, dropbox, google, etc).
    */
    'cloud' => [
        'enabled' => env('BACKUP_CLOUD_ENABLED', false),
        'disk' => env('BACKUP_CLOUD_DISK', 's3'),
        'path' => env('BACKUP_CLOUD_PATH', 'cloud_backups'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Commands (override to use full path or custom flags)
    |--------------------------------------------------------------------------
    */
    'commands' => [
        'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('BACKUP_MYSQL', 'mysql'),
        'mysqlbinlog' => env('BACKUP_MYSQLBINLOG', 'mysqlbinlog'),
        'gzip' => env('BACKUP_GZIP', 'gzip'),
    ],
];
