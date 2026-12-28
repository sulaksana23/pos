<x-app-layout title="Pembelian">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="truck" class="h-4 w-4" />
                </span>
                Pembelian Stok
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Pesanan barang ke supplier, penerimaan stok, dan pelunasan hutang.</p>
        </div>
        <a href="{{ route('purchases.create') }}" class="btn btn-primary"><x-icon name="plus-circle" /> Pembelian Baru</a>
    </div>

    <div class="card mt-3 p-3.5">
        <form method="GET" action="{{ route('purchases.index') }}" class="flex flex-wrap items-end gap-2">
            <div>
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="input w-32">
                    <option value="">Semua</option>
                    @foreach (\App\Models\Purchase::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="supplier_id" class="label">Supplier</label>
                <select id="supplier_id" name="supplier_id" class="input w-44">
                    <option value="">Semua</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) request('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex h-9 items-center gap-1.5 text-xs text-slate-600">
                <input type="checkbox" name="unpaid" value="1" @checked(request()->boolean('unpaid')) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                Belum lunas
            </label>
            <button type="submit" class="btn btn-ghost btn-sm"><x-icon name="filter" /> Filter</button>
        </form>
    </div>

    <div class="mt-2.5 grid gap-2.5 sm:grid-cols-3">
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Menunggu diterima</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">{{ $summary['ordered'] }}</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Total hutang supplier</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-rose-600 tabular-nums">@rupiah($summary['debt'])</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Lewat jatuh tempo</p>
            <p class="mt-1 text-lg font-semibold tracking-tight {{ $summary['overdue'] > 0 ? 'text-rose-600' : 'text-slate-900' }} tabular-nums">{{ $summary['overdue'] }}</p>
        </div>
    </div>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Kode</th>
                        <th class="th">Tanggal</th>
                        <th class="th">Supplier</th>
                        <th class="th">Status</th>
                        <th class="th text-right">Total</th>
                        <th class="th text-right">Sisa hutang</th>
                        <th class="th">Jatuh tempo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($purchases as $purchase)
                        <tr class="hover:bg-slate-50/60">
                            <td class="stack-title td"><a href="{{ route('purchases.show', $purchase) }}" class="font-mono font-medium text-cyan-700 hover:text-cyan-800">{{ $purchase->code }}</a></td>
                            <td data-label="Tanggal" class="td tabular-nums text-slate-500">{{ $purchase->ordered_at->format('d/m/Y') }}</td>
                            <td data-label="Supplier" class="td text-slate-700">{{ $purchase->supplier?->name }}</td>
                            <td data-label="Status" class="td">
                                <span class="badge {{ ['ordered' => 'badge-amber', 'partially_received' => 'badge-cyan', 'received' => 'badge-emerald', 'cancelled' => 'badge-rose'][$purchase->status] ?? 'badge-slate' }}">{{ $purchase->statusLabel() }}</span>
                                @if ($purchase->isPastNotAfter())
                                    <span class="badge badge-rose">Lewat batas terima</span>
                                @endif
                            </td>
                            <td data-label="Total" class="td text-right tabular-nums">@rupiah($purchase->total)</td>
                            <td data-label="Sisa hutang" class="td text-right tabular-nums {{ $purchase->outstanding() > 0 ? 'font-semibold text-rose-600' : 'text-slate-400' }}">
                                @if ($purchase->outstanding() > 0)
                                    @rupiah($purchase->outstanding())
                                @else
                                    Lunas
                                @endif
                            </td>
                            <td data-label="Jatuh tempo" class="td tabular-nums {{ $purchase->isOverdue() ? 'font-semibold text-rose-600' : 'text-slate-500' }}">
                                {{ $purchase->due_date?->format('d/m/Y') ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="truck" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada pembelian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $purchases->links('components.pagination') }}</div>
</x-app-layout>
