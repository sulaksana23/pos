<x-app-layout title="Beban Operasional">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('expenses.index') }}" class="flex flex-wrap items-end gap-2">
                <div class="relative w-full sm:w-52">
                    <div class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </div>
                    <label for="q" class="label">Cari deskripsi</label>
                    <input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="mis. listrik" class="input pl-8" />
                </div>
                <div>
                    <label for="from" class="label">Dari</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="input tabular-nums" />
                </div>
                <div>
                    <label for="to" class="label">Sampai</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="input tabular-nums" />
                </div>
                <div>
                    <label for="category" class="label">Kategori</label>
                    <select id="category" name="category" class="input w-36">
                        <option value="">Semua</option>
                        @foreach (\App\Models\Expense::CATEGORIES as $value => $label)
                            <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="method" class="label">Metode</label>
                    <select id="method" name="method" class="input w-28">
                        <option value="">Semua</option>
                        @foreach (\App\Models\Expense::PAYMENT_METHODS as $value => $label)
                            <option value="{{ $value }}" @selected(request('method') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-ghost btn-sm"><x-icon name="filter" /> Filter</button>
                @if (request()->hasAny(['q', 'from', 'to', 'category', 'method']))
                    <a href="{{ route('expenses.index') }}" class="btn btn-ghost btn-sm"><x-icon name="refresh" /> Reset</a>
                @endif
            </form>

            <div class="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                    @angka($summary['count']) beban
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                    Total @rupiah($summary['total'])
                </span>
                <span class="hidden items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-slate-500 sm:inline-flex">
                    Tunai @rupiah($summary['cash']) &middot; non-tunai @rupiah($summary['non_cash'])
                </span>
            </div>
        </div>

        <a href="{{ route('expenses.create') }}" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            Catat Beban
        </a>
    </div>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Tanggal</th>
                        <th class="th">Kategori</th>
                        <th class="th">Metode</th>
                        <th class="th">Deskripsi</th>
                        <th class="th">Petugas</th>
                        <th class="th text-right">Jumlah</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($expenses as $expense)
                        <tr class="transition hover:bg-slate-50/70">
                            <td data-label="Tanggal" class="td whitespace-nowrap tabular-nums">{{ $expense->date->format('d/m/Y') }}</td>
                            <td data-label="Kategori" class="td"><span class="badge badge-slate">{{ $expense->categoryLabel() }}</span></td>
                            <td data-label="Metode" class="td">
                                @php($methodIcon = ['cash' => 'banknotes', 'qris' => 'qr-code', 'transfer' => 'arrows-right-left', 'card' => 'credit-card'][$expense->payment_method] ?? 'wallet')
                                <span class="inline-flex items-center gap-1 text-[11px] font-medium {{ $expense->isCash() ? 'text-slate-700' : 'text-slate-500' }}">
                                    <x-icon name="{{ $methodIcon }}" class="h-3.5 w-3.5 text-slate-400" /> {{ $expense->methodLabel() }}
                                </span>
                            </td>
                            <td class="stack-title td">
                                <p class="font-medium text-slate-800">{{ $expense->description }}</p>
                                @if ($expense->note)
                                    <p class="mt-0.5 text-[10px] text-slate-400">{{ $expense->note }}</p>
                                @endif
                            </td>
                            <td data-label="Petugas" class="td text-slate-500">{{ $expense->user->name ?? '—' }}</td>
                            <td data-label="Jumlah" class="td text-right font-semibold text-slate-800 tabular-nums">@rupiah($expense->amount)</td>
                            <td class="stack-actions td text-right whitespace-nowrap">
                                <div class="inline-flex items-center overflow-hidden rounded-lg border border-slate-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.03)]">
                                    <a href="{{ route('expenses.edit', $expense) }}" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-cyan-700 transition hover:bg-cyan-50"><x-icon name="pencil" class="h-3 w-3" /> Edit</a>
                                    <span class="h-4 w-px bg-slate-200"></span>
                                    <form method="POST" action="{{ route('expenses.destroy', $expense) }}" class="inline"
                                          onsubmit="return confirm('Hapus beban {{ $expense->description }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-50"><x-icon name="trash" class="h-3 w-3" /> Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="banknotes" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada beban operasional. Klik "Catat Beban" untuk menambah.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($expenses->hasPages())
        <div class="mt-3">{{ $expenses->links('components.pagination') }}</div>
    @endif
</x-app-layout>
