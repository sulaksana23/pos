<x-app-layout title="Dapur">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="fire" class="h-4 w-4" />
                </span>
                Dapur
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Tiket pesanan masuk yang perlu disiapkan. Halaman ini memuat ulang otomatis saat ada tiket baru.</p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                {{ $stats['pending'] }} antri
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-cyan-200 bg-cyan-50 px-2 py-1 text-cyan-700">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                {{ $stats['cooking'] }} dimasak
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                {{ $stats['ready'] }} siap
            </span>
            <span class="hidden items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-slate-500 sm:inline-flex">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>
                {{ $stats['completed_today'] }} selesai hari ini
            </span>
            <a href="{{ route('kitchen.index') }}" class="btn btn-ghost btn-sm"><x-icon name="refresh" /> Muat ulang</a>
        </div>
    </div>

    <div class="mt-3 grid items-start gap-2.5 lg:grid-cols-3">
        @foreach ([
            \App\Models\KitchenTicket::STATUS_PENDING => ['title' => 'Antri', 'hint' => 'Belum mulai dimasak', 'accent' => 'amber'],
            \App\Models\KitchenTicket::STATUS_COOKING => ['title' => 'Dimasak', 'hint' => 'Sedang dikerjakan', 'accent' => 'cyan'],
            \App\Models\KitchenTicket::STATUS_READY => ['title' => 'Siap', 'hint' => 'Menunggu diambil', 'accent' => 'emerald'],
        ] as $status => $meta)
            @php($tickets = $columns[$status])
            <div class="card overflow-hidden">
                <div class="card-head">
                    <h3 class="card-title flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-{{ $meta['accent'] }}-500"></span>
                        {{ $meta['title'] }}
                        <span class="badge badge-slate ml-1">{{ $tickets->count() }}</span>
                    </h3>
                    <span class="text-[11px] text-slate-400">{{ $meta['hint'] }}</span>
                </div>

                <div class="space-y-2 p-2.5">
                    @forelse ($tickets as $ticket)
                        <div class="rounded-xl border border-slate-200 bg-white p-2.5 shadow-[0_1px_2px_rgba(15,23,42,0.03)]">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800">
                                        <span class="font-mono text-[11px] text-slate-500">{{ $ticket->ticket_no }}</span>
                                        <span class="text-slate-300"> · </span>
                                        <span>{{ $ticket->orderLabel() }}</span>
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-slate-400">
                                        @waktu($ticket->created_at, 'H:i') · {{ $ticket->created_at->diffForHumans() }}
                                        @if ($ticket->transaction_id)
                                            <span class="badge badge-emerald ml-1">Lunas</span>
                                        @else
                                            <span class="badge badge-amber ml-1">Belum bayar</span>
                                        @endif
                                    </p>
                                </div>
                                <a href="{{ route('kitchen.labels', $ticket) }}" target="_blank" rel="noopener" title="Cetak label"
                                   class="ml-auto flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 text-slate-500 transition hover:border-cyan-300 hover:text-cyan-700">
                                    <x-icon name="tag" class="h-3.5 w-3.5" />
                                </a>
                                <a href="{{ route('kitchen.print', $ticket) }}" target="_blank" rel="noopener" title="Cetak tiket dapur"
                                   class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 text-slate-500 transition hover:border-cyan-300 hover:text-cyan-700">
                                    <x-icon name="printer" class="h-3.5 w-3.5" />
                                </a>
                            </div>

                            <ul class="mt-2 space-y-1 border-t border-dashed border-slate-200 pt-2">
                                @foreach ($ticket->items as $item)
                                    <li class="flex items-start justify-between gap-2 text-xs">
                                        <div class="min-w-0">
                                            <span class="font-semibold text-slate-800 tabular-nums">{{ $item->qty }}&times;</span>
                                            <span class="text-slate-700">{{ $item->product_name }}</span>
                                            @if ($item->modifiers)
                                                <span class="mt-0.5 block text-[11px] font-medium text-cyan-700">{{ collect($item->modifiers)->pluck('name')->implode(', ') }}</span>
                                            @endif
                                            @if (filled($item->note))
                                                <span class="mt-0.5 block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">Catatan: {{ $item->note }}</span>
                                            @endif
                                        </div>
                                        <span class="shrink-0 text-[10px] text-slate-400">{{ $item->product_category }}</span>
                                    </li>
                                @endforeach
                            </ul>

                            @if (filled($ticket->note))
                                <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-2 py-1 text-[11px] font-medium text-amber-800">
                                    Catatan pesanan: {{ $ticket->note }}
                                </p>
                            @endif

                            <div class="mt-2.5 flex items-center gap-1.5">
                                @if ($status === \App\Models\KitchenTicket::STATUS_PENDING)
                                    <form method="POST" action="{{ route('kitchen.status', $ticket) }}" class="flex-1">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ \App\Models\KitchenTicket::STATUS_COOKING }}">
                                        <button type="submit" class="btn btn-primary btn-sm w-full"><x-icon name="fire" /> Mulai masak</button>
                                    </form>
                                @elseif ($status === \App\Models\KitchenTicket::STATUS_COOKING)
                                    <form method="POST" action="{{ route('kitchen.status', $ticket) }}">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ \App\Models\KitchenTicket::STATUS_PENDING }}">
                                        <button type="submit" class="btn btn-ghost btn-sm" title="Kembalikan ke antrian"><x-icon name="arrow-uturn-left" /></button>
                                    </form>
                                    <form method="POST" action="{{ route('kitchen.status', $ticket) }}" class="flex-1">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ \App\Models\KitchenTicket::STATUS_READY }}">
                                        <button type="submit" class="btn btn-primary btn-sm w-full"><x-icon name="check" /> Siap diambil</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('kitchen.status', $ticket) }}">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ \App\Models\KitchenTicket::STATUS_COOKING }}">
                                        <button type="submit" class="btn btn-ghost btn-sm" title="Kembalikan ke dimasak"><x-icon name="arrow-uturn-left" /></button>
                                    </form>
                                    <form method="POST" action="{{ route('kitchen.status', $ticket) }}" class="flex-1">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ \App\Models\KitchenTicket::STATUS_COMPLETED }}">
                                        <button type="submit" class="btn btn-primary btn-sm w-full"><x-icon name="check-circle" /> Selesai</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="py-8 text-center text-xs text-slate-400">
                            <x-icon name="inbox" class="mx-auto mb-1.5 block h-6 w-6 text-slate-300" />
                            Tidak ada tiket {{ strtolower($meta['title']) }}.
                        </p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    <script>
        (() => {
            const initial = @json($signature);
            const feedUrl = @json(route('kitchen.feed'));

            let lastPolledAt = 0;

            const poll = async () => {
                if (document.hidden) return;

                lastPolledAt = Date.now();

                try {
                    const response = await fetch(feedUrl, { headers: { 'Accept': 'application/json' } });
                    if (!response.ok) return;

                    const data = await response.json();
                    if ((data.signature || '') !== initial) {
                        window.location.reload();
                    }
                } catch (error) {
                    // Abaikan gangguan jaringan sesaat; percobaan berikutnya tetap jalan.
                }
            };

            // Polling cadangan: tiap 8 detik, atau tiap 30 detik bila WebSocket tersambung.
            setInterval(() => {
                const interval = window.echoConnected?.() ? 30000 : 8000;

                if (Date.now() - lastPolledAt >= interval - 500) {
                    poll();
                }
            }, 8000);

            // Siaran real-time dari Reverb: langsung cek ulang papan dapur.
            const listen = () => {
                if (!window.Echo) return;

                window.Echo.private('kitchen').listen('.kitchen.changed', () => poll());
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', listen);
            } else {
                listen();
            }
        })();
    </script>
</x-app-layout>
