<x-app-layout title="Neraca">
    @php
        $rupiah = fn (int $value): string => ($value < 0 ? '- Rp ' : 'Rp ').number_format(abs($value), 0, ',', '.');
        $sections = [
            ['title' => 'Aset', 'rows' => $sheet['assets'], 'total' => $sheet['total_assets']],
            ['title' => 'Kewajiban', 'rows' => $sheet['liabilities'], 'total' => $sheet['total_liabilities']],
            ['title' => 'Modal', 'rows' => $sheet['equity'], 'total' => $sheet['total_equity']],
        ];
    @endphp

    <p class="page-eyebrow">Laporan</p>
    <h2 class="mt-0.5 text-[17px] font-semibold tracking-tight text-slate-900">Neraca</h2>
    <p class="mt-0.5 max-w-2xl text-xs text-slate-500">
        Keadaan cabang ini sekarang, dihitung dari semua transaksi. Aset selalu sama dengan kewajiban ditambah modal.
        @if ($manyBranches) Kasbon yang dibayar di cabang lain bisa membuat piutang satu cabang tampak negatif. @endif
    </p>

    <div class="mt-3 grid gap-2.5 lg:grid-cols-2">
        @foreach ($sections as $section)
            <section class="card overflow-hidden {{ $loop->first ? 'lg:row-span-2' : '' }}">
                <div class="card-head"><h3 class="card-title">{{ $section['title'] }}</h3></div>
                <dl class="divide-y divide-slate-100 text-xs">
                    @foreach ($section['rows'] as $label => $amount)
                        <div class="flex justify-between gap-3 px-4 py-2.5">
                            <dt class="text-slate-600">{{ $label }}</dt>
                            <dd class="font-medium tabular-nums {{ $amount < 0 ? 'text-rose-600' : 'text-slate-800' }}">{{ $rupiah($amount) }}</dd>
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-3 bg-slate-50 px-4 py-2.5 font-semibold text-slate-900">
                        <dt>Total {{ strtolower($section['title']) }}</dt>
                        <dd class="tabular-nums">{{ $rupiah($section['total']) }}</dd>
                    </div>
                </dl>
            </section>
        @endforeach
    </div>

    <div class="card mt-2.5 overflow-hidden">
        <div class="card-head">
            <div>
                <h3 class="card-title">Isian manual</h3>
                <p class="mt-0.5 text-[11px] text-slate-500">Untuk yang tidak tercatat dari transaksi. Isi angka negatif untuk mengurangi, misalnya cicilan pinjaman atau penyusutan alat. Uang pinjaman yang diterima atau dibayar dicatat juga di Saldo kas &amp; bank.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('reports.balance-sheet.store') }}" class="grid gap-2 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-[180px_1fr_160px_150px_auto] lg:items-end">
            @csrf
            <div>
                <label for="kind" class="label">Jenis</label>
                <select id="kind" name="kind" class="input">
                    @foreach (\App\Models\BalanceEntry::KINDS as $kind => $label)
                        <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="name" class="label">Keterangan</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="mis. Saldo awal BCA" class="input" />
            </div>
            <div>
                <label for="amount" class="label">Jumlah (Rp)</label>
                <input id="amount" type="number" name="amount" value="{{ old('amount') }}" required step="1" class="input tabular-nums" />
            </div>
            <div>
                <label for="date" class="label">Tanggal</label>
                <input id="date" type="date" name="date" value="{{ old('date', \App\Support\StoreClock::today()->toDateString()) }}" max="{{ \App\Support\StoreClock::today()->toDateString() }}" required class="input tabular-nums" />
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="plus" /> Tambah</button>
            @foreach ($errors->all() as $message)
                <p class="col-span-full text-[11px] text-rose-600">{{ $message }}</p>
            @endforeach
        </form>
        <ul class="divide-y divide-slate-100 text-xs">
            @forelse ($entries as $entry)
                <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <span>
                        <span class="font-medium text-slate-800">{{ $entry->name }}</span>
                        <span class="block text-[11px] text-slate-500">{{ \App\Models\BalanceEntry::KINDS[$entry->kind] ?? $entry->kind }} · {{ $entry->date->format('d/m/Y') }}</span>
                    </span>
                    <span class="flex items-center gap-3">
                        <span class="font-semibold tabular-nums">{{ $rupiah($entry->amount) }}</span>
                        <form method="POST" action="{{ route('reports.balance-sheet.destroy', $entry) }}" onsubmit="return confirm('Hapus isian ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Hapus {{ $entry->name }}" class="btn btn-sm btn-danger"><x-icon name="trash" /></button>
                        </form>
                    </span>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-slate-500">Belum ada isian. Mulai dari saldo awal kas dan bank.</li>
            @endforelse
        </ul>
    </div>
</x-app-layout>
