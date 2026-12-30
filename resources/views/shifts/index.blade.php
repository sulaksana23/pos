<x-app-layout title="Shift Kasir">
    <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="clock" class="h-4 w-4" /></span>
        Shift Kasir
    </h2>
    <p class="mt-0.5 text-xs text-slate-500">Hitung uang laci tiap kasir sendiri-sendiri, dari buka sampai tutup shift.</p>

    <div class="card mt-3 p-3.5">
        @if ($current)
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="card-title">Shift Anda sedang berjalan</p>
                    <p class="mt-0.5 text-xs text-slate-500">Sejak @waktu($current->opened_at), uang awal @rupiah($current->opening_cash)</p>
                </div>
                <a href="{{ route('shifts.show', $current) }}" class="btn btn-primary">Lihat dan tutup shift</a>
            </div>
        @else
            <form method="POST" action="{{ route('shifts.store') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="w-full sm:w-56">
                    <label for="opening_cash" class="label">Uang awal di laci (Rp)</label>
                    <input id="opening_cash" type="text" inputmode="numeric" x-number name="opening_cash" required value="{{ old('opening_cash') }}" class="input tabular-nums" />
                </div>
                <button type="submit" class="btn btn-primary">Buka shift</button>
                @error('opening_cash')<p class="w-full text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </form>
        @endif
    </div>

    <ul class="card mt-3 divide-y divide-slate-100 overflow-hidden">
        @forelse ($shifts as $shift)
            <li>
                <a href="{{ route('shifts.show', $shift) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 px-3.5 py-3 transition hover:bg-slate-50">
                    <span class="min-w-40 flex-1">
                        <span class="block text-[13px] font-medium text-slate-800">{{ $shift->user->name }}</span>
                        <span class="text-[11px] text-slate-500 tabular-nums">@waktu($shift->opened_at){{ $shift->closed_at ? ' sampai '.\App\Support\StoreClock::format($shift->closed_at) : '' }}</span>
                    </span>
                    @if ($shift->closed_at)
                        <span class="text-xs text-slate-600 tabular-nums">Dihitung @rupiah($shift->counted_cash)</span>
                        <x-shift-difference :difference="$shift->difference" />
                    @else
                        <span class="badge badge-cyan">Berjalan</span>
                    @endif
                </a>
            </li>
        @empty
            <li class="px-4 py-10 text-center text-xs text-slate-400">Belum ada shift. Isi uang awal lalu buka shift pertama.</li>
        @endforelse
    </ul>
    <div class="mt-3">{{ $shifts->links('components.pagination') }}</div>
</x-app-layout>
