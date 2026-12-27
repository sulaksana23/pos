<x-app-layout :title="$customer->name">
    <a href="{{ route('customers.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
        </svg>
        Kembali ke daftar pelanggan
    </a>

    <div class="mt-2.5 flex flex-wrap items-start justify-between gap-2.5">
        <div>
            <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">{{ $customer->name }}</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                {{ $customer->phone ?: 'Tanpa no. HP' }}@if ($customer->email) · {{ $customer->email }}@endif
            </p>
            @if ($customer->note)
                <p class="mt-1 text-[11px] text-amber-700">Catatan: {{ $customer->note }}</p>
            @endif
        </div>
        @if (auth()->user()->isAdmin())
            <div class="flex items-center gap-1.5">
                <a href="{{ route('customers.edit', $customer) }}" class="btn btn-ghost btn-sm"><x-icon name="pencil" /> Ubah</a>
                <form method="POST" action="{{ route('customers.destroy', $customer) }}"
                      onsubmit="return confirm('Hapus pelanggan {{ $customer->name }}? Riwayat transaksi tetap ada.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-danger">
                        <x-icon name="trash" /> Hapus
                    </button>
                </form>
            </div>
        @endif
    </div>

    <div class="mt-3 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Saldo poin</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-cyan-700 tabular-nums">@angka($customer->points)</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Total belanja</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($stats['total'])</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Jumlah transaksi</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">{{ $stats['count'] }}</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Terakhir belanja</p>
            <p class="mt-1 text-sm font-semibold text-slate-900">
                {{ $stats['last_at'] ? \App\Support\StoreClock::format(\Illuminate\Support\Carbon::parse($stats['last_at'])) : '—' }}
            </p>
        </div>
    </div>

    @include('customers._debt')

    <div class="card mt-2.5 overflow-hidden">
        <div class="card-head">
            <h2 class="card-title">Riwayat Transaksi</h2>
            <span class="text-[11px] text-slate-400">Poin didapat {{ $stats['points_earned'] }} · ditukar {{ $stats['points_redeemed'] }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">No. struk</th>
                        <th class="th">Waktu</th>
                        <th class="th">Kasir</th>
                        <th class="th text-right">Total</th>
                        <th class="th text-right">Poin</th>
                        <th class="th">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $transaction)
                        <tr>
                            <td class="stack-title td"><a href="{{ route('transactions.show', $transaction) }}" class="font-mono font-medium text-cyan-700 hover:text-cyan-800">{{ $transaction->receipt_no }}</a></td>
                            <td data-label="Waktu" class="td tabular-nums text-slate-500">@waktu($transaction->created_at, 'd/m/Y H:i')</td>
                            <td data-label="Kasir" class="td text-slate-600">{{ $transaction->user?->name }}</td>
                            <td data-label="Total" class="td text-right tabular-nums">@rupiah($transaction->total)</td>
                            <td data-label="Poin" class="td text-right tabular-nums text-slate-500">
                                @if ($transaction->points_earned > 0)<span class="text-emerald-600">+{{ $transaction->points_earned }}</span>@endif
                                @if ($transaction->points_redeemed > 0)<span class="text-rose-600">-{{ $transaction->points_redeemed }}</span>@endif
                                @if ($transaction->points_earned === 0 && $transaction->points_redeemed === 0)—@endif
                            </td>
                            <td data-label="Status" class="td">
                                @if ($transaction->isVoided())
                                    <span class="badge badge-slate">Void</span>
                                @else
                                    <span class="badge badge-emerald">{{ $transaction->payment_method === 'credit' ? 'Kasbon' : 'Selesai' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="receipt" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada transaksi.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $transactions->links('components.pagination') }}</div>
</x-app-layout>
