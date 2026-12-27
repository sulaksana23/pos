<x-app-layout title="Pelanggan">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="users" class="h-4 w-4" />
                </span>
                Pelanggan
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Data member, riwayat belanja, dan saldo poin loyalitas.</p>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('customers.index') }}" class="relative w-full sm:w-64">
                <div class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400">
                    <x-icon name="search" class="h-3.5 w-3.5" />
                </div>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama atau no. HP..." class="input pl-8" />
            </form>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-[11px] font-medium text-slate-500">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                {{ $totalCustomers }} pelanggan
            </span>
        </div>
    </div>

    <div class="mt-3 grid gap-2.5 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="stack-table w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Pelanggan</th>
                            <th class="th text-center">Transaksi</th>
                            <th class="th text-right">Total belanja</th>
                            <th class="th text-right">Poin</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($customers as $customer)
                            <tr class="hover:bg-slate-50/60">
                                <td class="stack-title td">
                                    <a href="{{ route('customers.show', $customer) }}" class="font-semibold text-slate-800 hover:text-cyan-700">{{ $customer->name }}</a>
                                    <span class="block text-[11px] text-slate-400">{{ $customer->phone ?: 'Tanpa no. HP' }}</span>
                                    @if ($customer->debt > 0)
                                        <span class="block text-[10px] font-semibold text-rose-700 tabular-nums">Kasbon @rupiah($customer->debt)</span>
                                    @endif
                                </td>
                                <td data-label="Transaksi" class="td text-center tabular-nums">{{ $customer->transactions_count }}</td>
                                <td data-label="Total belanja" class="td text-right tabular-nums">@rupiah((int) $customer->transactions_sum_total)</td>
                                <td data-label="Poin" class="td text-right font-semibold text-cyan-700 tabular-nums">@angka($customer->points)</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-10 text-center text-xs text-slate-400">
                                    <x-icon name="users" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                    {{ request('q') ? 'Pelanggan tidak ditemukan.' : 'Belum ada pelanggan. Tambahkan lewat form di samping atau dari layar kasir.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card h-fit">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Tambah Pelanggan</h2>
            </div>
            <form method="POST" action="{{ route('customers.store') }}" class="space-y-2.5 p-3.5">
                @csrf
                @include('customers._fields', ['customer' => null])
                <button type="submit" class="btn btn-primary w-full"><x-icon name="check" /> Simpan</button>
            </form>
        </div>
    </div>

    <div class="mt-3">{{ $customers->links('components.pagination') }}</div>
</x-app-layout>
