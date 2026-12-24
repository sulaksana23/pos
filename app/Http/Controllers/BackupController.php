<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\DatabaseBackup;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function __construct(private DatabaseBackup $backup) {}

    public function index(): View
    {
        return view('backups.index', [
            'backups' => $this->backup->list(),
            'keep' => (int) config('pos.backup_keep', 14),
            'time' => (string) config('pos.backup_time', '23:30'),
        ]);
    }

    /**
     * Buat backup manual sekarang.
     */
    public function store(): RedirectResponse
    {
        $path = $this->backup->create();
        $this->backup->prune((int) config('pos.backup_keep', 14));

        ActivityLog::record('backup.create', 'Buat backup '.basename($path));

        return redirect()->route('backups.index')->with('success', 'Backup '.basename($path).' berhasil dibuat.');
    }

    public function download(string $name): BinaryFileResponse
    {
        $path = $this->backup->find($name);
        abort_if($path === null, 404);

        ActivityLog::record('backup.download', "Unduh backup {$name}");

        return response()->download($path);
    }
}
