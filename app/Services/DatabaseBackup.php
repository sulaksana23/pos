<?php

namespace App\Services;

use App\Models\User;
use App\Support\StoreClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Backup & restore seluruh data aplikasi ke file JSON terkompresi (.json.gz),
 * tanpa bergantung pada pg_dump/mysqldump sehingga jalan di semua driver.
 */
class DatabaseBackup
{
    /**
     * Tabel sementara/sistem yang tidak perlu dibackup.
     *
     * @var array<int, string>
     */
    public const EXCLUDED_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
    ];

    public function directory(): string
    {
        return (string) config('pos.backup_path', storage_path('app/backups'));
    }

    /**
     * Buat file backup baru dan kembalikan path lengkapnya.
     *
     * Semua tabel dibaca dari satu snapshot, supaya penjualan yang masuk saat backup berjalan tidak
     * tersimpan setengah (item tanpa transaksinya) dan membuat restore ditolak.
     */
    public function create(): string
    {
        $outermost = DB::transactionLevel() === 0;

        $path = DB::transaction(function () use ($outermost): string {
            if ($outermost && DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            return $this->write();
        });

        $this->copyElsewhere($path);

        return $path;
    }

    /**
     * Salin backup ke folder kedua (POS_BACKUP_COPY_PATH), misalnya disk lain atau folder yang disinkronkan.
     * Backup utamanya tetap berhasil walau salinannya gagal; kegagalannya dicatat di log.
     */
    private function copyElsewhere(string $path): void
    {
        $directory = trim((string) config('pos.backup_copy_path'));

        if ($directory === '') {
            return;
        }

        try {
            File::ensureDirectoryExists($directory);

            if (! File::copy($path, $directory.'/'.basename($path))) {
                throw new RuntimeException('File tidak bisa disalin.');
            }
        } catch (Throwable $error) {
            Log::error("Salinan backup ke {$directory} gagal: {$error->getMessage()}");
        }
    }

    private function write(): string
    {
        File::ensureDirectoryExists($this->directory());

        // Nama unik per detik; bila sudah ada (mis. backup pengaman saat restore), geser ke detik berikutnya.
        $moment = StoreClock::now();

        do {
            $path = $this->directory().'/backup-'.$moment->format('Ymd-His').'.json.gz';
            $moment = $moment->addSecond();
        } while (File::exists($path));
        $handle = gzopen($path, 'wb6');

        if ($handle === false) {
            throw new RuntimeException("Tidak bisa menulis file backup {$path}.");
        }

        try {
            gzwrite($handle, '{"meta":'.json_encode([
                'app' => config('app.name'),
                'driver' => DB::connection()->getDriverName(),
                'created_at' => now()->toIso8601String(),
                'migration' => DB::table('migrations')->max('migration'),
            ]).',"tables":{');

            foreach ($this->tables() as $index => $table) {
                gzwrite($handle, ($index > 0 ? ',' : '').json_encode($table).':[');

                $first = true;
                $query = DB::table($table);

                if (Schema::hasColumn($table, 'id')) {
                    $query->orderBy('id');
                }

                foreach ($query->cursor() as $row) {
                    gzwrite($handle, ($first ? '' : ',').json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                    $first = false;
                }

                gzwrite($handle, ']');
            }

            gzwrite($handle, '}}');
        } finally {
            gzclose($handle);
        }

        return $path;
    }

    /**
     * Pulihkan data dari file backup. Semua data di tabel yang ada di backup diganti.
     *
     * @return array<string, int> jumlah baris yang dipulihkan per tabel
     */
    public function restore(string $path): array
    {
        $contents = @gzdecode((string) @file_get_contents($path));
        $payload = $contents === false ? null : json_decode($contents, true);

        if (! is_array($payload) || ! isset($payload['tables']) || ! is_array($payload['tables'])) {
            throw new RuntimeException('File backup tidak valid atau rusak.');
        }

        $existing = $this->tables();
        $ordered = array_values(array_filter($existing, fn (string $table) => array_key_exists($table, $payload['tables'])));
        $counts = [];

        DB::transaction(function () use ($ordered, $payload, &$counts): void {
            // Hapus dari tabel anak ke induk agar foreign key tidak dilanggar.
            foreach (array_reverse($ordered) as $table) {
                DB::table($table)->delete();
            }

            foreach ($ordered as $table) {
                $rows = $payload['tables'][$table];
                $columns = Schema::getColumnListing($table);

                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($table)->insert(array_map(
                        fn (array $row) => array_intersect_key($row, array_flip($columns)),
                        $chunk,
                    ));
                }

                $counts[$table] = count($rows);
            }
        });

        $this->fillNewColumns();
        $this->resetSequences($ordered);

        return $counts;
    }

    /**
     * Backup dari versi lama belum memuat UUID meja dan peran superadmin.
     */
    private function fillNewColumns(): void
    {
        foreach (DB::table('dining_tables')->whereNull('uuid')->pluck('id') as $id) {
            DB::table('dining_tables')->where('id', $id)->update(['uuid' => (string) Str::uuid()]);
        }

        if (DB::table('users')->where('role', User::ROLE_SUPERADMIN)->doesntExist()) {
            DB::table('users')
                ->where('id', DB::table('users')->where('role', User::ROLE_ADMIN)->min('id'))
                ->update(['role' => User::ROLE_SUPERADMIN]);
        }
    }

    /**
     * Daftar file backup terbaru lebih dulu.
     *
     * @return array<int, array{name: string, path: string, size: int, created_at: Carbon}>
     */
    public function list(): array
    {
        if (! File::isDirectory($this->directory())) {
            return [];
        }

        return collect(File::files($this->directory()))
            ->filter(fn ($file) => str_ends_with($file->getFilename(), '.json.gz'))
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'path' => $file->getPathname(),
                'size' => $file->getSize(),
                'created_at' => Carbon::createFromTimestamp($file->getMTime()),
            ])
            ->sortByDesc('name')
            ->values()
            ->all();
    }

    /**
     * Hapus backup lama, sisakan $keep file terbaru.
     */
    public function prune(int $keep): int
    {
        $old = array_slice($this->list(), max(1, $keep));

        foreach ($old as $file) {
            File::delete($file['path']);
        }

        return count($old);
    }

    /**
     * Path file backup berdasarkan nama, atau null bila tidak ada / nama tidak aman.
     */
    public function find(string $name): ?string
    {
        if (! preg_match('/^backup-\d{8}-\d{6}\.json\.gz$/', $name)) {
            return null;
        }

        $path = $this->directory().'/'.$name;

        return File::exists($path) ? $path : null;
    }

    /**
     * Tabel aplikasi diurutkan dari induk ke anak berdasarkan foreign key.
     *
     * @return array<int, string>
     */
    public function tables(): array
    {
        $tables = array_values(array_diff(
            Schema::getTableListing(schemaQualified: false),
            self::EXCLUDED_TABLES,
        ));

        $dependencies = [];

        foreach ($tables as $table) {
            $dependencies[$table] = collect(Schema::getForeignKeys($table))
                ->pluck('foreign_table')
                ->filter(fn ($foreign) => $foreign !== $table && in_array($foreign, $tables, true))
                ->unique()
                ->values()
                ->all();
        }

        $sorted = [];
        $visiting = [];

        $visit = function (string $table) use (&$visit, &$sorted, &$visiting, $dependencies): void {
            if (in_array($table, $sorted, true) || isset($visiting[$table])) {
                return;
            }

            $visiting[$table] = true;

            foreach ($dependencies[$table] as $dependency) {
                $visit($dependency);
            }

            $sorted[] = $table;
        };

        sort($tables);

        foreach ($tables as $table) {
            $visit($table);
        }

        return $sorted;
    }

    /**
     * Setelah insert id manual, sequence PostgreSQL perlu disetel ke id terbesar.
     *
     * @param  array<int, string>  $tables
     */
    private function resetSequences(array $tables): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($tables as $table) {
            if (! Schema::hasColumn($table, 'id')) {
                continue;
            }

            DB::statement(
                "SELECT setval(pg_get_serial_sequence(?, 'id'), COALESCE((SELECT MAX(id) FROM \"{$table}\"), 1), (SELECT MAX(id) IS NOT NULL FROM \"{$table}\"))",
                [$table],
            );
        }
    }
}
