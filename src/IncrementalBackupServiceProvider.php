<?php

namespace Gokulsingh\IncrementalBackup;

use Illuminate\Support\ServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Gokulsingh\IncrementalBackup\Commands\RunBackupCommand;
use Gokulsingh\IncrementalBackup\Commands\RestoreBackupCommand;
use Gokulsingh\IncrementalBackup\Commands\ListBackupsCommand;

class IncrementalBackupServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/incremental-backup.php', 'incremental-backup');
    }

    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                RunBackupCommand::class,
                RestoreBackupCommand::class,
                ListBackupsCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/incremental-backup.php' => config_path('incremental-backup.php'),
            ], 'config');

            $this->publishes([__DIR__ . '/../config/payment.php' => config_path('payment.php')], 'config');
            $this->publishes([__DIR__ . '/../database/migrations' => database_path('migrations')], 'migrations');
        }

        $this->app->booted(function () {
            $scheduleConfig = config('incremental-backup.schedule', []);
            if (!empty($scheduleConfig) && ($scheduleConfig['enabled'] ?? false)) {
                $frequency = $scheduleConfig['frequency'] ?? 'daily';
                $type = $scheduleConfig['type'] ?? 'full';
                $connection = $scheduleConfig['connection'] ?? 'mysql';
                $dbname = $scheduleConfig['dbname'] ?? null;

                $command = "backup:run --type={$type} --connection={$connection}";
                if ($dbname) {
                    $command .= " --dbname={$dbname}";
                }

                $schedule = $this->app->make(Schedule::class);
                $event = $schedule->command($command);

                if ($frequency === 'daily') {
                    $event->daily();
                } elseif ($frequency === 'weekly') {
                    $event->weekly();
                } elseif ($frequency === 'hourly') {
                    $event->hourly();
                } else {
                    // allow cron-like expression
                    $event->cron($frequency);
                }
            }
        });
    }
}
