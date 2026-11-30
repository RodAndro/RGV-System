<?php

namespace App\Console\Commands;

use App\Jobs\RunBackup;
use App\Models\BackupMonitoring;
use Illuminate\Console\Command;

class TrackedBackup extends Command
{
    protected $signature = 'backup:tracked';

    protected $description = 'Run a database backup and record it in backup monitoring';

    public function handle(): int
    {
        $monitor = BackupMonitoring::create([
            'disk' => 'local',
            'status' => 'queued',
            'started_at' => now(),
        ]);

        RunBackup::dispatchSync($monitor->id);

        $monitor->refresh();

        if ($monitor->status === 'success') {
            $this->info('Backup completed: '.$monitor->file_path);

            return self::SUCCESS;
        }

        $this->error('Backup failed: '.$monitor->message);

        return self::FAILURE;
    }
}
