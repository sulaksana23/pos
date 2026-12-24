<x-app-layout title="Varian & Tambahan">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="adjustments-horizontal" class="h-4 w-4" />
                </span>
                Varian &amp; Tambahan
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Grup pilihan seperti ukuran, level pedas, atau topping berbayar. Hubungkan ke produk agar muncul di kasir dan pesan mandiri QR.</p>
        </div>
        <a href="{{ route('modifier-groups.create') }}" class="btn btn-primary"><x-icon name="plus-circle" /> Tambah Grup</a>
    </div>

    <div class="mt-3 grid gap-2.5 md:grid-cols-2">
        @forelse ($groups as $group)
            <div class="card p-3.5 {{ $group->is_active ? '' : 'opacity-60' }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $group->name }}</p>
                        <p class="text-[11px] text-slate-500">{{ $group->ruleLabel() }} · {{ $group->products_count }} produk</p>
                    </div>
                    @unless ($group->is_active)
                        <span class="badge badge-slate shrink-0">Nonaktif</span>
                    @endunless
                </div>
                <div class="mt-2 flex flex-wrap gap-1">
                    @foreach ($group->modifiers as $modifier)
                        <span class="inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] {{ $modifier->is_active ? 'border-slate-200 text-slate-700' : 'border-dashed border-slate-200 text-slate-400 line-through' }}">
                            {{ $modifier->name }}
                            @if ($modifier->price > 0)
                                <span class="tabular-nums text-slate-400">+{{ number_format($modifier->price, 0, ',', '.') }}</span>
                            @endif
                        </span>
                    @endforeach
                </div>
                <div class="mt-3 flex items-center justify-end gap-1">
                    <a href="{{ route('modifier-groups.edit', $group) }}" class="btn btn-ghost btn-sm"><x-icon name="pencil" /> Ubah</a>
                    <form method="POST" action="{{ route('modifier-groups.destroy', $group) }}" class="inline"
                          onsubmit="return confirm('Hapus grup {{ $group->name }}? Riwayat transaksi tidak berubah.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                            <x-icon name="trash" /> Hapus
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <div class="card px-4 py-10 text-center text-xs text-slate-400 md:col-span-2">
                <x-icon name="adjustments-horizontal" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                Belum ada grup. Contoh: "Ukuran" (pilih satu, wajib) atau "Topping" (pilih beberapa, opsional).
            </div>
        @endforelse
    </div>
</x-app-layout>
