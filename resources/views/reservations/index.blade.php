<x-app-layout title="Reservasi">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="calendar-days" class="h-4 w-4" />
                </span>
                Reservasi Meja
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Catat reservasi tamu per meja dan waktu. Saat tamu datang, tekan <span class="font-medium text-slate-700">Dudukkan</span> untuk lanjut membuat pesanan di kasir.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-cyan-200 bg-cyan-50 px-2 py-1 text-cyan-700">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                {{ $summary['booked'] }} dipesan
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                {{ $summary['seated'] }} duduk
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                {{ $summary['done'] }} selesai
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>
                {{ $summary['guests'] }} tamu
            </span>
        </div>
    </div>

    {{-- Filter tanggal & status --}}
    <div class="card mt-3 p-3.5">
        <form method="GET" action="{{ route('reservations.index') }}" class="flex flex-wrap items-end gap-2">
            <div>
                <label for="reservation-date" class="label">Tanggal</label>
                <input id="reservation-date" type="date" name="date" value="{{ $date->toDateString() }}" class="input h-9 w-40" />
            </div>
            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}" />
            @endif
            <button type="submit" class="btn btn-primary h-9"><x-icon name="search" /> Tampilkan</button>
            <a href="{{ route('reservations.index') }}" class="btn btn-ghost h-9"><x-icon name="calendar" /> Hari ini</a>
            <div class="ml-auto flex flex-wrap items-center gap-1.5">
                <a href="{{ route('reservations.index', ['date' => $date->toDateString()]) }}"
                   class="rounded-full border px-2.5 py-1 text-[11px] font-semibold transition {{ $status ? 'border-slate-200 bg-white text-slate-500' : 'border-cyan-600 bg-cyan-600 text-white' }}">
                    Semua ({{ $summary['total'] }})
                </a>
                @foreach ($statuses as $key => $label)
                    <a href="{{ route('reservations.index', ['date' => $date->toDateString(), 'status' => $key]) }}"
                       class="rounded-full border px-2.5 py-1 text-[11px] font-semibold transition {{ $status === $key ? 'border-cyan-600 bg-cyan-600 text-white' : 'border-slate-200 bg-white text-slate-500' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </form>
        <p class="mt-2 text-[11px] text-slate-400">
            Menampilkan reservasi {{ $date->translatedFormat('l, d M Y') }}.
            @if ($date->isToday())
                <span class="font-medium text-cyan-700">Hari ini</span>
            @endif
        </p>
    </div>

    {{-- Form tambah reservasi --}}
    <div class="card mt-2.5">
        <div class="card-head">
            <h2 class="card-title flex items-center gap-1.5">
                <x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Tambah Reservasi
            </h2>
        </div>

        @if ($tables->isEmpty())
            <div class="p-3.5 text-xs text-slate-500">
                Belum ada meja aktif. Tambahkan meja terlebih dahulu di menu
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('tables.index') }}" class="font-semibold text-cyan-700 hover:underline">Meja</a>.
                @else
                    <span class="font-semibold">Meja</span> (minta admin menambahkannya).
                @endif
            </div>
        @else
            <form method="POST" action="{{ route('reservations.store') }}" class="grid gap-2.5 p-3.5 sm:grid-cols-12 sm:items-end">
                @csrf
                <div class="sm:col-span-2">
                    <label for="dining_table_id" class="label">Meja <span class="text-rose-500">*</span></label>
                    <select id="dining_table_id" name="dining_table_id" required class="input h-9">
                        <option value="">Pilih</option>
                        @foreach ($tables as $table)
                            <option value="{{ $table->id }}" @selected((string) old('dining_table_id') === (string) $table->id)>
                                Meja {{ $table->number }}{{ $table->capacity ? ' · '.$table->capacity.' org' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('dining_table_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="customer_name" class="label">Nama tamu <span class="text-rose-500">*</span></label>
                    <input id="customer_name" type="text" name="customer_name" value="{{ old('customer_name') }}" required maxlength="100"
                           placeholder="mis. Budi" class="input h-9" />
                    @error('customer_name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="customer_phone" class="label">No. HP</label>
                    <input id="customer_phone" type="text" name="customer_phone" value="{{ old('customer_phone') }}" maxlength="30"
                           placeholder="opsional" class="input h-9" />
                    @error('customer_phone')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-1">
                    <label for="party_size" class="label">Tamu <span class="text-rose-500">*</span></label>
                    <input id="party_size" type="number" name="party_size" value="{{ old('party_size', 2) }}" required min="1" max="100" step="1"
                           class="input h-9 tabular-nums" />
                    @error('party_size')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="reserved_date" class="label">Tanggal <span class="text-rose-500">*</span></label>
                    <input id="reserved_date" type="date" name="reserved_date" value="{{ old('reserved_date', $date->toDateString()) }}" required
                           class="input h-9" />
                    @error('reserved_date')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="reserved_time" class="label">Jam <span class="text-rose-500">*</span></label>
                    <input id="reserved_time" type="time" name="reserved_time" value="{{ old('reserved_time', '19:00') }}" required
                           class="input h-9" />
                    @error('reserved_time')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-8">
                    <label for="note" class="label">Catatan</label>
                    <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255"
                           placeholder="mis. dekat jendela, ada ulang tahun" class="input h-9" />
                    @error('note')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-4">
                    <button type="submit" class="btn btn-primary h-9 w-full"><x-icon name="check" /> Simpan Reservasi</button>
                </div>
            </form>
        @endif
    </div>

    {{-- Daftar reservasi --}}
    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Jam</th>
                        <th class="th">Meja</th>
                        <th class="th">Tamu</th>
                        <th class="th text-center">Jumlah</th>
                        <th class="th">Status</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                @forelse ($reservations as $reservation)
                    @php
                        $badge = match ($reservation->status) {
                            \App\Models\TableReservation::STATUS_BOOKED => 'badge-cyan',
                            \App\Models\TableReservation::STATUS_SEATED => 'badge-amber',
                            \App\Models\TableReservation::STATUS_DONE => 'badge-emerald',
                            default => 'badge-rose',
                        };
                    @endphp
                    <tbody x-data="{ edit: false }" class="divide-y divide-slate-100 border-b border-slate-100 last:border-b-0">
                        <tr>
                            <td data-label="Jam" class="td font-semibold tabular-nums text-slate-800">
                                {{ $reservation->reserved_at->format('H:i') }}
                            </td>
                            <td data-label="Meja" class="td">
                                <span class="font-semibold text-slate-800">Meja {{ $reservation->table_number }}</span>
                            </td>
                            <td class="stack-title td">
                                <p class="font-medium text-slate-800">{{ $reservation->customer_name }}</p>
                                @if ($reservation->customer_phone)
                                    <p class="mt-0.5 text-[11px] text-slate-400">{{ $reservation->customer_phone }}</p>
                                @endif
                                @if ($reservation->note)
                                    <p class="mt-0.5 text-[11px] text-slate-400">{{ $reservation->note }}</p>
                                @endif
                            </td>
                            <td data-label="Jumlah" class="td text-center tabular-nums text-slate-600">{{ $reservation->party_size }} org</td>
                            <td data-label="Status" class="td">
                                <span class="badge {{ $badge }}">{{ $reservation->statusLabel() }}</span>
                                @if ($reservation->seated_at)
                                    <p class="mt-1 text-[10px] text-slate-400">Duduk @waktu($reservation->seated_at, 'H:i')</p>
                                @endif
                            </td>
                            <td class="stack-actions td text-right whitespace-nowrap">
                                @if ($reservation->status === \App\Models\TableReservation::STATUS_BOOKED)
                                    <form method="POST" action="{{ route('reservations.seat', $reservation) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <x-icon name="user" /> Dudukkan
                                        </button>
                                    </form>
                                    <button type="button" @click="edit = ! edit" class="btn btn-ghost btn-sm">
                                        <x-icon name="pencil" /> Ubah
                                    </button>
                                    <form method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="ml-1 inline"
                                          onsubmit="return confirm('Batalkan reservasi {{ $reservation->customer_name }}?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            <x-icon name="x-circle" /> Batal
                                        </button>
                                    </form>
                                @elseif ($reservation->status === \App\Models\TableReservation::STATUS_SEATED)
                                    <form method="POST" action="{{ route('reservations.complete', $reservation) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn btn-ghost btn-sm">
                                            <x-icon name="check-circle" /> Selesai
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>

                        @if ($reservation->status === \App\Models\TableReservation::STATUS_BOOKED)
                            <tr x-show="edit" x-cloak class="bg-slate-50/60">
                                <td colspan="6" class="px-3 py-3">
                                    <form method="POST" action="{{ route('reservations.update', $reservation) }}"
                                          class="grid gap-2.5 sm:grid-cols-12 sm:items-end">
                                        @csrf
                                        @method('PUT')
                                        <div class="sm:col-span-2">
                                            <label class="label">Meja</label>
                                            <select name="dining_table_id" required class="input h-9">
                                                @foreach ($tables as $table)
                                                    <option value="{{ $table->id }}" @selected((int) $reservation->dining_table_id === $table->id)>
                                                        Meja {{ $table->number }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="sm:col-span-3">
                                            <label class="label">Nama tamu</label>
                                            <input type="text" name="customer_name" value="{{ $reservation->customer_name }}" required maxlength="100" class="input h-9" />
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="label">No. HP</label>
                                            <input type="text" name="customer_phone" value="{{ $reservation->customer_phone }}" maxlength="30" class="input h-9" />
                                        </div>
                                        <div class="sm:col-span-1">
                                            <label class="label">Tamu</label>
                                            <input type="number" name="party_size" value="{{ $reservation->party_size }}" required min="1" max="100" step="1" class="input h-9 tabular-nums" />
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="label">Tanggal</label>
                                            <input type="date" name="reserved_date" value="{{ $reservation->reserved_at->toDateString() }}" required class="input h-9" />
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="label">Jam</label>
                                            <input type="time" name="reserved_time" value="{{ $reservation->reserved_at->format('H:i') }}" required class="input h-9" />
                                        </div>
                                        <div class="sm:col-span-8">
                                            <label class="label">Catatan</label>
                                            <input type="text" name="note" value="{{ $reservation->note }}" maxlength="255" class="input h-9" />
                                        </div>
                                        <div class="sm:col-span-4 flex gap-1.5">
                                            <button type="submit" class="btn btn-primary h-9 flex-1"><x-icon name="check" /> Simpan</button>
                                            <button type="button" @click="edit = false" class="btn btn-ghost h-9"><x-icon name="x-mark" /> Tutup</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="calendar-days" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada reservasi untuk {{ $date->translatedFormat('d M Y') }}.
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>
    </div>
</x-app-layout>
