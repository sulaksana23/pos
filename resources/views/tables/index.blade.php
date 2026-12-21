<x-app-layout title="Meja">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="squares-2x2" class="h-4 w-4" />
                </span>
                Meja
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Daftar meja untuk pesanan dine-in. Meja aktif muncul sebagai pilihan di layar kasir.</p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                {{ $summary['total'] }} meja
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                {{ $summary['occupied'] }} terisi
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-slate-500">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>
                {{ $summary['active'] }} aktif
            </span>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-head">
            <h2 class="card-title flex items-center gap-1.5"><x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Tambah Meja</h2>
        </div>
        <form method="POST" action="{{ route('tables.store') }}" class="grid gap-2.5 p-3.5 sm:grid-cols-[minmax(0,1fr)_140px_auto_auto] sm:items-end">
            @csrf
            <div>
                <label for="number" class="label">Nomor / nama meja <span class="text-rose-500">*</span></label>
                <input id="number" type="text" name="number" value="{{ old('number') }}" required maxlength="20"
                       placeholder="mis. 5 atau A1" class="input" />
                @error('number')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="capacity" class="label">Kapasitas</label>
                <input id="capacity" type="number" name="capacity" value="{{ old('capacity') }}" min="1" max="100" step="1"
                       placeholder="opsional" class="input tabular-nums" />
                @error('capacity')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <label class="flex h-9 items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="is_active" value="1" checked class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                Aktif
            </label>
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Tambah</button>
        </form>
    </div>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Meja</th>
                        <th class="th text-center">Kapasitas</th>
                        <th class="th">Status</th>
                        <th class="th">Pesanan terbuka</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($tables as $table)
                        <tr>
                            <td class="td">
                                <form id="table-update-{{ $table->id }}" method="POST" action="{{ route('tables.update', $table) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="number" value="{{ $table->number }}" required maxlength="20" aria-label="Nomor meja"
                                           class="input h-8 w-24 font-semibold tabular-nums" />
                                </form>
                            </td>
                            <td class="td text-center">
                                <input type="number" name="capacity" form="table-update-{{ $table->id }}" value="{{ $table->capacity }}" min="1" max="100" step="1"
                                       placeholder="—" aria-label="Kapasitas meja" class="input mx-auto h-8 w-20 text-center tabular-nums" />
                            </td>
                            <td class="td">
                                <div class="flex flex-col gap-1">
                                    @if ($table->open_bills_count > 0)
                                        <span class="badge badge-amber w-fit">Terisi</span>
                                    @else
                                        <span class="badge badge-emerald w-fit">Kosong</span>
                                    @endif
                                    <label class="flex items-center gap-1.5 text-[11px] text-slate-500">
                                        <input type="checkbox" name="is_active" value="1" form="table-update-{{ $table->id }}" @checked($table->is_active)
                                               class="h-3 w-3 rounded border-slate-300 accent-cyan-600" />
                                        Aktif
                                    </label>
                                </div>
                            </td>
                            <td class="td text-slate-500">
                                @if ($table->open_bills_count > 0)
                                    <span class="font-medium text-amber-700">{{ $table->open_bills_count }} pesanan</span>
                                    <span class="text-slate-400">· belum dibayar</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="td text-right whitespace-nowrap">
                                <a href="{{ route('tables.qr', $table) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"
                                   title="Cetak QR pesan mandiri">
                                    <x-icon name="qr-code" /> QR
                                </a>
                                <button type="submit" form="table-update-{{ $table->id }}" class="btn btn-ghost btn-sm">
                                    <x-icon name="check" /> Simpan
                                </button>
                                <form method="POST" action="{{ route('tables.destroy', $table) }}" class="ml-1 inline"
                                      onsubmit="return confirm('Hapus meja {{ $table->number }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                                        <x-icon name="trash" /> Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="squares-2x2" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada meja. Tambahkan meja di atas agar muncul di layar kasir.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
