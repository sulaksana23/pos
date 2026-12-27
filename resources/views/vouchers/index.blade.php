<x-app-layout title="Voucher">
    <div>
        <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                <x-icon name="tag" class="h-4 w-4" />
            </span>
            Voucher Promo
        </h2>
        <p class="mt-0.5 text-xs text-slate-500">Kode promo yang bisa dimasukkan kasir untuk memotong total belanja.</p>
    </div>

    <div class="mt-3 grid gap-2.5 lg:grid-cols-[minmax(0,1fr)_380px]">
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="stack-table w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Kode</th>
                            <th class="th">Potongan</th>
                            <th class="th">Berlaku</th>
                            <th class="th text-center">Terpakai</th>
                            <th class="th text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($vouchers as $item)
                            @php $reason = $item->unavailableReason(PHP_INT_MAX); @endphp
                            <tr class="{{ $reason ? 'text-slate-400' : '' }}">
                                <td class="stack-title td">
                                    <span class="font-mono font-semibold {{ $reason ? '' : 'text-slate-900' }}">{{ $item->code }}</span>
                                    <span class="block text-[11px] text-slate-500">{{ $item->name }}</span>
                                    @if ($reason)
                                        <span class="badge badge-slate mt-0.5">{{ rtrim($reason, '.') }}</span>
                                    @endif
                                </td>
                                <td data-label="Potongan" class="td">
                                    {{ $item->valueLabel() }}
                                    @if ($item->min_spend > 0)
                                        <span class="block text-[11px] text-slate-400">min. @rupiah($item->min_spend)</span>
                                    @endif
                                </td>
                                <td data-label="Berlaku" class="td tabular-nums text-slate-500">
                                    {{ $item->starts_at?->format('d/m/Y') ?? '—' }} s/d {{ $item->ends_at?->format('d/m/Y') ?? '—' }}
                                </td>
                                <td data-label="Terpakai" class="td text-center tabular-nums">{{ $item->used_count }}{{ $item->usage_limit ? ' / '.$item->usage_limit : '' }}</td>
                                <td class="stack-actions td whitespace-nowrap text-right">
                                    <a href="{{ route('vouchers.edit', $item) }}" class="btn btn-ghost btn-sm"><x-icon name="pencil" /> Ubah</a>
                                    <form method="POST" action="{{ route('vouchers.destroy', $item) }}" class="ml-1 inline" onsubmit="return confirm('Hapus voucher {{ $item->code }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger"><x-icon name="trash" /></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-xs text-slate-400">
                                    <x-icon name="tag" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                    Belum ada voucher.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card h-fit">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Tambah Voucher</h2>
            </div>
            <form method="POST" action="{{ route('vouchers.store') }}" class="space-y-3 p-3.5">
                @csrf
                @include('vouchers._fields')
                <button type="submit" class="btn btn-primary w-full"><x-icon name="check" /> Simpan</button>
            </form>
        </div>
    </div>

    <div class="mt-3">{{ $vouchers->links('components.pagination') }}</div>
</x-app-layout>
