<x-app-layout title="Supplier">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="truck" class="h-4 w-4" />
                </span>
                Supplier
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Pemasok barang untuk pembelian stok.</p>
        </div>
        <div class="flex items-center gap-1.5">
            <span class="inline-flex items-center gap-1.5 rounded-full border px-2 py-1 text-[11px] font-medium {{ $totalDebt > 0 ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-slate-200 bg-white text-slate-500' }}">
                Total hutang @rupiah($totalDebt)
            </span>
            <a href="{{ route('purchases.create') }}" class="btn btn-primary"><x-icon name="plus-circle" /> Pembelian Baru</a>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-head">
            <h2 class="card-title flex items-center gap-1.5"><x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Tambah Supplier</h2>
        </div>
        <form method="POST" action="{{ route('suppliers.store') }}" class="grid gap-2.5 p-3.5 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_150px_minmax(0,1fr)_110px_auto] lg:items-end">
            @csrf
            <div>
                <label for="name" class="label">Nama <span class="text-rose-500">*</span></label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" class="input" />
                @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="phone" class="label">No. HP</label>
                <input id="phone" type="text" name="phone" value="{{ old('phone') }}" maxlength="30" class="input tabular-nums" />
            </div>
            <div>
                <label for="address" class="label">Alamat / catatan</label>
                <input id="address" type="text" name="address" value="{{ old('address') }}" maxlength="255" class="input" />
            </div>
            <div>
                <label for="payment_terms" class="label">Tempo (hari)</label>
                <input id="payment_terms" type="number" name="payment_terms" value="{{ old('payment_terms', 0) }}" min="0" max="365" title="0 = bayar tunai" class="input tabular-nums" />
                @error('payment_terms')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Tambah</button>
        </form>
    </div>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Supplier</th>
                        <th class="th">No. HP</th>
                        <th class="th">Alamat</th>
                        <th class="th">Tempo (hari)</th>
                        <th class="th text-center">Pembelian</th>
                        <th class="th text-right">Sisa hutang</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($suppliers as $supplier)
                        @php $debt = (int) $supplier->outstanding_total - (int) $supplier->outstanding_returned - (int) $supplier->outstanding_paid; @endphp
                        <tr>
                            <td class="stack-title td">
                                <form id="supplier-update-{{ $supplier->id }}" method="POST" action="{{ route('suppliers.update', $supplier) }}" class="flex flex-col gap-1">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="name" value="{{ $supplier->name }}" required maxlength="100" aria-label="Nama supplier" class="input h-8 font-semibold" />
                                    <label class="flex items-center gap-1.5 text-[11px] text-slate-500">
                                        <input type="checkbox" name="is_active" value="1" @checked($supplier->is_active) class="h-3 w-3 rounded border-slate-300 accent-cyan-600" />
                                        Aktif
                                    </label>
                                </form>
                            </td>
                            <td data-label="No. HP" class="td"><input type="text" name="phone" form="supplier-update-{{ $supplier->id }}" value="{{ $supplier->phone }}" maxlength="30" aria-label="No. HP" class="input h-8 w-32 tabular-nums" /></td>
                            <td data-label="Alamat" class="td"><input type="text" name="address" form="supplier-update-{{ $supplier->id }}" value="{{ $supplier->address }}" maxlength="255" aria-label="Alamat" class="input h-8 w-full min-w-40" /></td>
                            <td data-label="Tempo (hari)" class="td"><input type="number" name="payment_terms" form="supplier-update-{{ $supplier->id }}" value="{{ $supplier->payment_terms }}" min="0" max="365" aria-label="Tempo (hari)" title="0 = bayar tunai" class="input h-8 w-16 tabular-nums" /></td>
                            <td data-label="Pembelian" class="td text-center tabular-nums">
                                <a href="{{ route('purchases.index', ['supplier_id' => $supplier->id]) }}" class="font-medium text-cyan-600 hover:text-cyan-700">{{ $supplier->purchases_count }}</a>
                            </td>
                            <td data-label="Sisa hutang" class="td text-right tabular-nums {{ $debt > 0 ? 'font-semibold text-rose-600' : 'text-slate-400' }}">@rupiah($debt)</td>
                            <td class="stack-actions td whitespace-nowrap text-right">
                                <button type="submit" form="supplier-update-{{ $supplier->id }}" class="btn btn-ghost btn-sm"><x-icon name="check" /> Simpan</button>
                                <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" class="ml-1 inline" onsubmit="return confirm('Hapus supplier {{ $supplier->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger"><x-icon name="trash" /> Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="truck" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada supplier.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
