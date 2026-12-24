<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('pos:restore {file : Nama file di storage/app/backups atau path lengkap} {--force : Jalankan tanpa konfirmasi}')]
#[Description('Pulihkan data POS dari file backup (MENGGANTI semua data saat ini)')]
class RestoreDatabase extends Command
{
    public function handle(DatabaseBackup $backup): int
    {
        $file = (string) $this->argument('file');
        $path = is_file($file) ? $file : $backup->find($file);

        if ($path === null) {
            $this->error("File backup {$file} tidak ditemukan.");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Semua data saat ini akan DIGANTI dengan isi backup '.basename($path).'. Lanjutkan?')) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        // Backup kondisi sekarang dulu sebagai jaring pengaman.
        $safety = $backup->create();
        $this->line('Backup pengaman dibuat: '.basename($safety));

        try {
            $counts = $backup->restore($path);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Restore selesai: '.count($counts).' tabel, '.array_sum($counts).' baris.');

        return self::SUCCESS;
    }
}
