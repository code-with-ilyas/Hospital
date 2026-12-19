<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/**
 * Phase 7 scheduled backup — runs daily at 02:00 Asia/Karachi
 * (see routes/console.php). Also runnable by hand: php artisan backup:run
 */
class RunBackup extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Create a hospital backup (database + uploaded files) in private storage';

    public function handle(BackupService $backups): int
    {
        $backup = $backups->create('scheduled');

        $this->info("Backup created: {$backup->filename} · ".$backup->sizeLabel()." · {$backup->file_count} file(s).");

        return self::SUCCESS;
    }
}
