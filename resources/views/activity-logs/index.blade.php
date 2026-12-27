<x-app-layout title="Audit Log">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="shield-check" class="h-4 w-4" />
                </span>
                Audit Log
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Jejak aksi sensitif: void, retur, tukar barang, tutup kasir, perubahan harga, pengguna, dan pengaturan.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('activity-logs.index') }}" class="card mt-3 flex flex-wrap items-end gap-2 p-3.5">
        <div>
            <label for="action" class="label">Aksi</label>
            <select id="action" name="action" class="input w-48">
                <option value="">Semua aksi</option>
                @foreach ($actions as $value => $label)
                    <option value="{{ $value }}" @selected(request('action') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="user_id" class="label">Pengguna</label>
            <select id="user_id" name="user_id" class="input w-40">
                <option value="">Semua</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((string) request('user_id') === (string) $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="from" class="label">Dari</label>
            <input id="from" type="date" name="from" value="{{ request('from') }}" class="input tabular-nums" />
        </div>
        <div>
            <label for="to" class="label">Sampai</label>
            <input id="to" type="date" name="to" value="{{ request('to') }}" class="input tabular-nums" />
            @error('to')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn btn-ghost btn-sm"><x-icon name="filter" /> Filter</button>
        @if (request()->hasAny(['action', 'user_id', 'from', 'to']))
            <a href="{{ route('activity-logs.index') }}" class="btn btn-ghost btn-sm">Reset</a>
        @endif
    </form>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Waktu</th>
                        <th class="th">Pengguna</th>
                        <th class="th">Aksi</th>
                        <th class="th">Keterangan</th>
                        <th class="th">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr class="align-top">
                            <td data-label="Waktu" class="td whitespace-nowrap tabular-nums text-slate-500">
                                @waktu($log->created_at, 'd/m/Y H:i')
                                @if ($log->ip_address)
                                    <span class="block text-[10px] text-slate-400">{{ $log->ip_address }}</span>
                                @endif
                            </td>
                            <td data-label="Pengguna" class="td whitespace-nowrap">{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td data-label="Aksi" class="td whitespace-nowrap"><span class="badge badge-slate">{{ $log->actionLabel() }}</span></td>
                            <td class="stack-title td text-slate-700">{{ $log->description }}</td>
                            <td class="stack-actions td">
                                @if ($log->properties)
                                    <details>
                                        <summary class="cursor-pointer text-[11px] font-medium text-cyan-600">Lihat</summary>
                                        <pre class="mt-1 max-w-md overflow-x-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-2 text-[10px] text-slate-600">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                    </details>
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="shield-check" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada aktivitas yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-2.5">{{ $logs->links('components.pagination') }}</div>
</x-app-layout>
