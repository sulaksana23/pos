<x-app-layout title="Stok Opname">
    <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="clipboard" class="h-4 w-4" /></span>
        Stok Opname
    </h2>
    <p class="mt-0.5 text-xs text-slate-500">Hitung barang di rak tanpa melihat angka sistem. Admin memeriksa selisihnya lalu menyetujui; penjualan selama penghitungan tetap terhitung.</p>

    @unless ($hasOpen)
        <form method="POST" action="{{ route('stock-counts.store') }}" class="card mt-3 flex flex-wrap items-end gap-2 p-3.5">
            @csrf
            <div class="min-w-48 flex-1">
                <label for="note" class="label">Catatan (opsional)</label>
                <input id="note" type="text" name="note" maxlength="255" value="{{ old('note') }}" placeholder="mis. Opname akhir bulan, rak minuman" class="input" />
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="plus" /> Mulai stok opname</button>
        </form>
    @endunless
    @error('note')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror

    <ul class="card mt-3 divide-y divide-slate-100 overflow-hidden text-xs">
        @forelse ($counts as $count)
            <li>
                <a href="{{ route('stock-counts.show', $count) }}" class="flex items-center justify-between gap-3 px-3.5 py-3 transition hover:bg-slate-50">
                    <span class="min-w-0">
                        <span class="block font-semibold text-slate-800">Opname #{{ $count->id }} · {{ $count->items_count }} barang</span>
                        <span class="block truncate text-[11px] text-slate-500">@waktu($count->created_at) · {{ $count->user->name }}{{ $count->note ? " · {$count->note}" : '' }}</span>
                    </span>
                    <span class="badge {{ ['counting' => 'badge-cyan', 'submitted' => 'badge-amber', 'approved' => 'badge-emerald'][$count->status] ?? 'badge-slate' }}">{{ $count->statusLabel() }}</span>
                </a>
            </li>
        @empty
            <li class="px-4 py-10 text-center text-slate-400">Belum ada stok opname.</li>
        @endforelse
    </ul>
    <div class="mt-3">{{ $counts->links('components.pagination') }}</div>
</x-app-layout>
