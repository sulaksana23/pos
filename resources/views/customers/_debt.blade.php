@if ($customer->debt > 0 || $debtPayments->isNotEmpty())
    <div class="card mt-2.5 p-3.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="card-title">
                Sisa kasbon
                @if ($customer->debt > 0)
                    <span class="text-rose-700 tabular-nums">@rupiah($customer->debt)</span>
                @else
                    <span class="text-emerald-700">lunas</span>
                @endif
            </h2>
            @if ($customer->debt > 0 && $customer->phone)
                <a href="{{ \App\Support\WhatsApp::debtReminder($customer) }}" target="_blank" rel="noopener"
                   class="text-[11px] font-semibold text-emerald-700 hover:underline">Ingatkan lewat WA</a>
            @endif
        </div>

        @if ($customer->debt > 0)
            <form method="POST" action="{{ route('customers.debt-payments.store', $customer) }}"
                  x-data="{ amount: @js(old('amount', '')) }"
                  class="mt-2.5 grid items-start gap-2 sm:grid-cols-[1fr_120px_1fr_auto]">
                @csrf
                <div>
                    <div class="flex gap-1.5">
                        <input type="number" name="amount" x-model="amount" min="1" max="{{ $customer->debt }}" required
                               aria-label="Jumlah bayar" placeholder="Jumlah bayar (Rp)" class="input tabular-nums" />
                        <button type="button" @click="amount = {{ $customer->debt }}" class="btn btn-ghost shrink-0">Lunasi</button>
                    </div>
                    @error('amount')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <select name="method" aria-label="Metode bayar" class="input">
                    @foreach (\App\Models\Transaction::PAYMENT_CHOICES as $value => $label)
                        <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <input type="text" name="note" value="{{ old('note') }}" maxlength="255" aria-label="Catatan"
                       placeholder="Catatan (opsional)" class="input" />
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Catat pembayaran</button>
            </form>
        @endif

        @if ($debtPayments->isNotEmpty())
            <ul class="mt-3 divide-y divide-slate-100 border-t border-slate-100 text-xs">
                @foreach ($debtPayments as $payment)
                    <li class="flex justify-between gap-3 py-2">
                        <span class="text-slate-500">
                            @waktu($payment->created_at), {{ $payment->methodLabel() }}, {{ $payment->user->name }}
                            @if ($payment->note)
                                <span class="block text-slate-400">{{ $payment->note }}</span>
                            @endif
                        </span>
                        <span class="whitespace-nowrap text-right">
                            <span class="block font-semibold text-emerald-700 tabular-nums">@rupiah($payment->amount)</span>
                            <span class="text-[10px] text-slate-400 tabular-nums">Sisa @rupiah($payment->debt_after)</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
