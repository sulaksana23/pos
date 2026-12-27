<x-app-layout title="Meja">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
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
            <span class="inline-flex items-center gap-1.5 rounded-full border border-cyan-200 bg-cyan-50 px-2 py-1 text-cyan-700">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                {{ $summary['reserved'] }} terpesan
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-slate-500">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>
                {{ $summary['active'] }} aktif
            </span>
        </div>
    </div>

    {{-- Denah meja visual: status terisi, reservasi hari ini, kosong, nonaktif. --}}
    <div class="card mt-3">
        <div class="card-head">
            <h2 class="card-title flex items-center gap-1.5">
                <x-icon name="squares-2x2" class="h-4 w-4 shrink-0 text-slate-400" /> Denah Meja
            </h2>
            <div class="flex flex-wrap items-center gap-2 text-[10px] font-medium text-slate-500">
                <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-400"></span>Kosong</span>
                <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-400"></span>Terisi</span>
                <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-cyan-400"></span>Reservasi</span>
                <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-slate-300"></span>Nonaktif</span>
            </div>
        </div>

        @if ($tables->isEmpty())
            <div class="px-3.5 py-8 text-center text-xs text-slate-400">
                Belum ada meja. Tambahkan meja pertama lewat form di bawah.
            </div>
        @else
            <div class="grid gap-2.5 p-3.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($tables as $table)
                    @php
                        $occupied = $table->open_bills_count > 0;
                        $nextReservation = $table->reservations->first();
                        $tileClass = ! $table->is_active
                            ? 'border-slate-200 bg-slate-50'
                            : ($occupied
                                ? 'border-amber-200 bg-amber-50/60'
                                : ($nextReservation ? 'border-cyan-200 bg-cyan-50/50' : 'border-emerald-200 bg-emerald-50/40'));
                        $statusBadge = ! $table->is_active
                            ? ['badge-slate', 'Nonaktif']
                            : ($occupied ? ['badge-amber', 'Terisi'] : ['badge-emerald', 'Kosong']);
                    @endphp
                    <div class="rounded-xl border p-3 transition hover:shadow-sm {{ $tileClass }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-900">Meja {{ $table->number }}</p>
                                <p class="text-[11px] text-slate-500">
                                    {{ $table->capacity ? $table->capacity.' kursi' : 'Tanpa kapasitas' }}
                                </p>
                            </div>
                            <span class="badge {{ $statusBadge[0] }} shrink-0">{{ $statusBadge[1] }}</span>
                        </div>

                        <div class="mt-2 space-y-1">
                            @if (! $table->is_active)
                                <p class="text-[11px] text-slate-400">Meja dinonaktifkan, tidak muncul di kasir.</p>
                            @elseif ($occupied)
                                @php $firstBill = $table->openBills->first(); @endphp
                                <p class="flex items-center gap-1 text-[11px] font-medium text-amber-800">
                                    <x-icon name="receipt" class="h-3.5 w-3.5 shrink-0" />
                                    <span class="truncate">{{ $firstBill->code }} · {{ $firstBill->orderTypeLabel() }}</span>
                                </p>
                                @if ($firstBill->customer_name)
                                    <p class="truncate text-[11px] text-amber-700">Pemesan: {{ $firstBill->customer_name }}</p>
                                @endif
                                @if ($table->open_bills_count > 1)
                                    <p class="text-[11px] text-amber-700">+{{ $table->open_bills_count - 1 }} pesanan lain</p>
                                @endif
                            @else
                                <p class="flex items-center gap-1 text-[11px] text-emerald-700">
                                    <x-icon name="check-circle" class="h-3.5 w-3.5 shrink-0" /> Siap dipakai
                                </p>
                            @endif

                            @if ($nextReservation && $table->is_active)
                                <div class="mt-1 flex flex-wrap items-center gap-1.5 rounded-lg bg-white/80 px-2 py-1.5 text-[11px] text-cyan-800">
                                    <x-icon name="calendar-days" class="h-3.5 w-3.5 shrink-0" />
                                    <span class="font-semibold tabular-nums">{{ $nextReservation->reserved_at->format('H:i') }}</span>
                                    <span class="truncate">{{ $nextReservation->customer_name }} · {{ $nextReservation->party_size }} org</span>
                                    @if ($table->reservations->count() > 1)
                                        <span class="text-[10px] text-slate-400">+{{ $table->reservations->count() - 1 }} lagi</span>
                                    @endif
                                    <span class="badge {{ $nextReservation->status === \App\Models\TableReservation::STATUS_SEATED ? 'badge-amber' : 'badge-cyan' }} px-1.5 py-0 text-[10px]">
                                        {{ $nextReservation->statusLabel() }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card mt-2.5">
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
            <table class="stack-table w-full text-left text-xs">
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
                            <td class="stack-title td">
                                <form id="table-update-{{ $table->id }}" method="POST" action="{{ route('tables.update', $table) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="number" value="{{ $table->number }}" required maxlength="20" aria-label="Nomor meja"
                                           class="input h-8 w-24 font-semibold tabular-nums" />
                                </form>
                            </td>
                            <td data-label="Kapasitas" class="td text-center">
                                <input type="number" name="capacity" form="table-update-{{ $table->id }}" value="{{ $table->capacity }}" min="1" max="100" step="1"
                                       placeholder="—" aria-label="Kapasitas meja" class="input mx-auto h-8 w-20 text-center tabular-nums" />
                            </td>
                            <td data-label="Status" class="td">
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
                            <td data-label="Pesanan terbuka" class="td text-slate-500">
                                @if ($table->open_bills_count > 0)
                                    <span class="font-medium text-amber-700">{{ $table->open_bills_count }} pesanan</span>
                                    <span class="text-slate-400">· belum dibayar</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="stack-actions td text-right whitespace-nowrap">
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
                                    <button type="submit" class="btn btn-sm btn-danger">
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
