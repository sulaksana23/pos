<x-app-layout title="Backup">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="archive-box" class="h-4 w-4" />
                </span>
                Backup Data
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Backup otomatis setiap hari pukul {{ $time }}, menyimpan {{ $keep }} file terbaru. Simpan salinan di tempat lain (flashdisk / cloud) secara berkala.
            </p>
        </div>
        <form method="POST" action="{{ route('backups.store') }}">
            @csrf
            <button type="submit" class="btn btn-primary"><x-icon name="plus-circle" /> Backup Sekarang</button>
        </form>
    </div>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">File</th>
                        <th class="th">Waktu</th>
                        <th class="th text-right">Ukuran</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($backups as $backup)
                        <tr>
                            <td class="stack-title td font-mono text-slate-700">{{ $backup['name'] }}</td>
                            <td data-label="Waktu" class="td tabular-nums text-slate-500">@waktu($backup['created_at'], 'd/m/Y H:i')</td>
                            <td data-label="Ukuran" class="td text-right tabular-nums">{{ number_format($backup['size'] / 1024, 1, ',', '.') }} KB</td>
                            <td class="stack-actions td text-right">
                                <a href="{{ route('backups.download', $backup['name']) }}" class="btn btn-ghost btn-sm"><x-icon name="download" /> Unduh</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="archive-box" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada backup. Klik "Backup Sekarang" atau tunggu jadwal otomatis.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-2.5 p-3.5 text-[11px] leading-relaxed text-slate-500">
        <p class="font-semibold text-slate-700">Cara memulihkan (restore)</p>
        <p class="mt-1">Restore mengganti seluruh data saat ini, jadi dijalankan lewat terminal server:</p>
        <pre class="mt-1 overflow-x-auto rounded-lg bg-slate-50 p-2 font-mono text-[11px] text-slate-700">php artisan pos:restore nama-file-backup.json.gz</pre>
        <p class="mt-1">Sebelum restore, sistem otomatis membuat backup pengaman dari data saat ini.</p>
    </div>
</x-app-layout>
