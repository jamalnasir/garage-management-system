<?php

namespace App\Console\Commands;

use App\Support\Backup;
use Illuminate\Console\Command;

class MakeBackup extends Command
{
    protected $signature = 'garage:backup';

    protected $description = 'Back up the database and uploaded files to storage/app/backups';

    public function handle(): int
    {
        foreach (Backup::run() as $file) {
            $this->components->info("Wrote {$file}");
        }

        return self::SUCCESS;
    }
}
