<x-app-layout title="Kasbon">
    <div class="flex flex-wrap items-end justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="wallet" class="h-4 w-4" />
                </span>
                Kasbon Pelanggan
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Catat kasbon baru dari layar Kasir dengan metode bayar Kasbon.</p>
        </div>
        <div class="sm:text-right">
            <p class="text-[11px] font-medium text-slate-500">Belum dibayar oleh {{ $customers->total() }} pelanggan</p>
            <p class="text-lg font-semibold text-rose-700 tabular-nums">@rupiah($totalDebt)</p>
        </div>
    </div>

    <div class="mt-3 grid items-start gap-2.5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div>
            <ul class="card divide-y divide-slate-100 overflow-hidden">
                @forelse ($customers as $customer)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3.5 py-3">
                        <div class="min-w-32 flex-1">
                            <a href="{{ route('customers.show', $customer) }}" class="block truncate text-[13px] font-medium text-slate-800 hover:text-cyan-700">{{ $customer->name }}</a>
                            <p class="text-[11px] text-slate-400">{{ $customer->phone ?: 'Tanpa no. HP' }}</p>
                        </div>
                        <p class="text-[13px] font-semibold text-rose-700 tabular-nums">@rupiah($customer->debt)</p>
                        <div class="flex gap-1.5">
                            @if ($customer->phone)
                                <a href="{{ \App\Support\WhatsApp::debtReminder($customer) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm text-emerald-700">Ingatkan lewat WA</a>
                            @endif
                            <a href="{{ route('customers.show', $customer) }}" class="btn btn-primary btn-sm">Bayar</a>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-xs text-slate-400">Tidak ada kasbon yang belum dibayar.</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $customers->links('components.pagination') }}</div>
        </div>

        <div class="card p-3.5">
            <h3 class="card-title">Pembayaran terakhir</h3>
            <ul class="mt-2 divide-y divide-slate-100">
                @forelse ($recent as $payment)
                    <li class="flex justify-between gap-2 py-2 text-xs">
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-slate-700">{{ $payment->customer->name ?? 'Pelanggan dihapus' }}</span>
                            <span class="text-[10px] text-slate-400">@waktu($payment->created_at), {{ $payment->methodLabel() }}, {{ $payment->user->name }}</span>
                        </span>
                        <span class="whitespace-nowrap font-semibold text-emerald-700 tabular-nums">@rupiah($payment->amount)</span>
                    </li>
                @empty
                    <li class="py-4 text-center text-xs text-slate-400">Belum ada pembayaran.</li>
                @endforelse
            </ul>
        </div>
    </div>
</x-app-layout>
