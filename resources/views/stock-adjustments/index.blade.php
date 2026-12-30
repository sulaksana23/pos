<x-app-layout title="Stok">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('stock-adjustments.index') }}" class="relative w-full sm:w-60">
                <div class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama atau SKU produk..." class="input pl-8" />
            </form>

            <div class="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                    {{ $summary['count'] }} penyesuaian
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
                    +@angka($summary['in']) masuk
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                    -@angka($summary['out']) keluar
                </span>
            </div>
        </div>

        <div class="flex items-center gap-1.5">
            <a href="{{ route('products.index') }}" class="btn btn-ghost"><x-icon name="archive-box" /> Produk</a>
            <a href="{{ route('stock-adjustments.create') }}" class="btn btn-primary">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Sesuaikan Stok
            </a>
        </div>
    </div>

    <div class="card mt-3 p-3.5">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="flex items-center gap-1.5 text-[13px] font-semibold text-slate-800"><x-icon name="arrows-right-left" class="h-4 w-4 text-slate-400" /> Impor / Ekspor Stok Massal</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">
                    Unduh CSV berisi SKU &amp; stok saat ini, ubah kolom <span class="font-mono">stok</span>, lalu impor kembali untuk memperbarui banyak produk sekaligus.
                </p>
            </div>
            <a href="{{ route('stock-adjustments.export') }}" class="btn btn-ghost">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                Ekspor CSV
            </a>
        </div>

        <form method="POST" action="{{ route('stock-adjustments.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <div class="min-w-[220px] flex-1">
                <label for="import-file" class="label">File CSV (kolom <span class="font-mono">sku, stok</span>)</label>
                <input id="import-file" type="file" name="file" accept=".csv,text/csv,text/plain" required
                       class="input h-auto py-1.5 text-xs" />
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="upload" /> Impor Stok</button>
        </form>
        @error('file')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
    </div>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Waktu</th>
                        <th class="th">Produk</th>
                        <th class="th text-center">Sebelum</th>
                        <th class="th text-center">Perubahan</th>
                        <th class="th text-center">Sesudah</th>
                        <th class="th">Alasan</th>
                        <th class="th">Petugas</th>
                        <th class="th">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($adjustments as $adjustment)
                        <tr class="transition hover:bg-slate-50/70">
                            <td data-label="Waktu" class="td whitespace-nowrap tabular-nums">
                                @waktu($adjustment->created_at, 'd/m/Y')
                                <span class="text-slate-400">@waktu($adjustment->created_at, 'H:i')</span>
                            </td>
                            <td class="stack-title td">
                                <p class="font-medium text-slate-800">{{ $adjustment->product->name ?? '—' }}</p>
                                <p class="font-mono text-[10px] text-slate-400">{{ $adjustment->product->sku ?? '' }}</p>
                            </td>
                            <td data-label="Sebelum" class="td text-center tabular-nums">@angka($adjustment->qty_before)</td>
                            <td data-label="Perubahan" class="td text-center font-semibold tabular-nums {{ $adjustment->qty_change > 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                {{ $adjustment->qty_change > 0 ? '+' : '' }}@angka($adjustment->qty_change)
                            </td>
                            <td data-label="Sesudah" class="td text-center font-semibold text-slate-800 tabular-nums">@angka($adjustment->qty_after)</td>
                            <td data-label="Alasan" class="td">
                                <span class="badge badge-slate">{{ $adjustment->reasonLabel() }}</span>
                            </td>
                            <td data-label="Petugas" class="td">{{ $adjustment->user->name ?? '—' }}</td>
                            <td data-label="Catatan" class="td max-w-[220px] truncate text-slate-500" title="{{ $adjustment->note }}">{{ $adjustment->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="archive-box" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                @if (request('q'))
                                    Tidak ada penyesuaian stok untuk "{{ request('q') }}".
                                @else
                                    Belum ada penyesuaian stok. Klik "Sesuaikan Stok" untuk mulai.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($adjustments->hasPages())
        <div class="mt-3">{{ $adjustments->links('components.pagination') }}</div>
    @endif
</x-app-layout>
