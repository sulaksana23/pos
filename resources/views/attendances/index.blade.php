@use(App\Models\Attendance)

<x-app-layout title="Absensi">
    <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="clock" class="h-4 w-4" /></span>
        Absensi
    </h2>
    <p class="mt-0.5 text-xs text-slate-500">Absen masuk saat mulai bekerja dan absen pulang saat selesai. Membuka shift kasir juga mencatat absen masuk.</p>

    <div class="card mt-3 flex flex-wrap items-center justify-between gap-3 p-4">
        <div>
            <p class="text-[11px] text-slate-500">{{ $current ? 'Sedang bekerja sejak' : 'Belum absen masuk' }}</p>
            <p class="text-base font-semibold text-slate-900 tabular-nums">
                @if ($current) @waktu($current->clock_in_at) · {{ Attendance::hours($current->minutes()) }} @else — @endif
            </p>
        </div>
        @if ($current)
            <form method="POST" action="{{ route('attendances.update', $current->id) }}" onsubmit="return confirm('Absen pulang sekarang?')">
                @csrf
                @method('PUT')
                <button type="submit" class="btn btn-danger h-11 px-6 text-sm">Absen pulang</button>
            </form>
        @else
            <form method="POST" action="{{ route('attendances.store') }}">
                @csrf
                <button type="submit" class="btn btn-primary h-11 px-6 text-sm">Absen masuk</button>
            </form>
        @endif
    </div>

    <form method="GET" class="mt-3 flex flex-wrap items-end gap-2">
        <div>
            <label for="from" class="label">Dari</label>
            <input id="from" type="date" name="from" value="{{ $from }}" class="input" />
        </div>
        <div>
            <label for="to" class="label">Sampai</label>
            <input id="to" type="date" name="to" value="{{ $to }}" class="input" />
        </div>
        <button type="submit" class="btn btn-ghost">Tampilkan</button>
    </form>

    @if (auth()->user()->isAdmin())
        <div class="card mt-3 overflow-hidden">
            <div class="card-head"><h3 class="card-title">Rekap per orang</h3></div>
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr><th class="th">Nama</th><th class="th text-right">Kali masuk</th><th class="th text-right">Total jam</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($summary as $row)
                        <tr>
                            <td class="td font-medium text-slate-800">{{ $row['name'] }}</td>
                            <td class="td text-right tabular-nums">{{ $row['count'] }}</td>
                            <td class="td text-right font-semibold tabular-nums">{{ Attendance::hours($row['minutes']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="td text-slate-400">Belum ada absensi di rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <ul class="card mt-3 divide-y divide-slate-100 text-xs">
        @forelse ($entries as $entry)
            <li class="flex flex-wrap items-center justify-between gap-3 px-3.5 py-2.5">
                <span>
                    @if (auth()->user()->isAdmin())<span class="block font-semibold text-slate-800">{{ $entry->user->name }}</span>@endif
                    <span class="text-slate-600 tabular-nums">@waktu($entry->clock_in_at) → {{ \App\Support\StoreClock::format($entry->clock_out_at) ?? 'masih bekerja' }}</span>
                </span>
                <span class="flex items-center gap-2">
                    <span class="font-semibold text-slate-700 tabular-nums">{{ Attendance::hours($entry->minutes()) }}</span>
                    @if (! $entry->clock_out_at && $entry->user_id !== auth()->id())
                        <form method="POST" action="{{ route('attendances.update', $entry->id) }}" data-question="Absen pulangkan {{ $entry->user->name }} sekarang?" onsubmit="return confirm(this.dataset.question)">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-sm btn-ghost">Absen pulang</button>
                        </form>
                    @endif
                </span>
            </li>
        @empty
            <li class="px-3.5 py-4 text-slate-400">Belum ada absensi.</li>
        @endforelse
    </ul>
</x-app-layout>
