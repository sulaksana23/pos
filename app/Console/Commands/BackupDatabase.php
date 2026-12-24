<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pos:backup {--keep= : Jumlah file backup terbaru yang disimpan (default dari POS_BACKUP_KEEP)}')]
#[Description('Backup seluruh data POS ke storage/app/backups (.json.gz)')]
class BackupDatabase extends Command
{
    public function handle(DatabaseBackup $backup): int
    {
        $path = $backup->create();
        $keep = (int) ($this->option('keep') ?? config('pos.backup_keep', 14));
        $pruned = $backup->prune($keep);

        $this->info('Backup dibuat: '.basename($path).' ('.number_format(filesize($path) / 1024, 1).' KB)');

        if ($pruned > 0) {
            $this->line("{$pruned} backup lama dihapus (menyimpan {$keep} terbaru).");
        }

        return self::SUCCESS;
    }
}
