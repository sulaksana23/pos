<x-app-layout title="Pengguna">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('users.index') }}" class="flex flex-wrap items-center gap-2">
                <div class="relative w-full sm:w-56">
                    <div class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </div>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama atau email..." class="input pl-8" />
                </div>
                <select name="role" class="input w-full sm:w-36" onchange="this.form.submit()">
                    <option value="">Semua peran</option>
                    @foreach (\App\Models\User::ROLES as $value => $label)
                        <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-ghost btn-sm"><x-icon name="search" /> Cari</button>
                @if (request()->hasAny(['q', 'role']))
                    <a href="{{ route('users.index') }}" class="btn btn-ghost btn-sm"><x-icon name="refresh" /> Reset</a>
                @endif
            </form>

            <div class="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                    {{ $summary['total'] }} pengguna
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                    {{ $summary['admin'] }} admin
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                    {{ $summary['kasir'] }} kasir
                </span>
                @if ($summary['inactive'] > 0)
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                        {{ $summary['inactive'] }} nonaktif
                    </span>
                @endif
            </div>
        </div>

        <a href="{{ route('users.create') }}" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            Tambah Pengguna
        </a>
    </div>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Nama</th>
                        <th class="th">Email</th>
                        <th class="th text-center">Peran</th>
                        <th class="th text-center">Status</th>
                        <th class="th text-center">Transaksi</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($users as $user)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="stack-title td font-medium text-slate-800">
                                {{ $user->name }}
                                @if ($user->id === auth()->id())
                                    <span class="ml-1.5 text-[10px] font-semibold text-cyan-600">(Anda)</span>
                                @endif
                            </td>
                            <td data-label="Email" class="td text-slate-500">{{ $user->email }}</td>
                            <td data-label="Peran" class="td text-center">
                                <span class="badge {{ $user->isAdmin() ? 'badge-cyan' : 'badge-slate' }}">{{ $user->roleLabel() }}</span>
                                @if (\App\Models\Branch::hasSeveral())
                                    <span class="ml-1.5 text-[11px] text-slate-500">{{ $user->branch->name }}</span>
                                @endif
                            </td>
                            <td data-label="Status" class="td text-center">
                                @if ($user->isActive())
                                    <span class="badge badge-emerald">Aktif</span>
                                @else
                                    <span class="badge badge-rose">Nonaktif</span>
                                @endif
                            </td>
                            <td data-label="Transaksi" class="td text-center tabular-nums">{{ $user->transactions_count }}</td>
                            <td class="stack-actions td text-right whitespace-nowrap">
                                @if (! $user->isSuperadmin() || auth()->user()->isSuperadmin())
                                <a href="{{ route('users.edit', $user) }}" class="inline-flex items-center gap-1 text-xs font-medium text-cyan-600 hover:text-cyan-700"><x-icon name="pencil" class="h-3.5 w-3.5" /> Edit</a>
                                @if ($user->id !== auth()->id())
                                    @if ($user->transactions_count > 0)
                                        <span class="ml-3 inline-flex cursor-not-allowed items-center gap-1 text-xs font-medium text-slate-300" title="Sudah ada transaksi — nonaktifkan sebagai gantinya"><x-icon name="trash" class="h-3.5 w-3.5" /> Hapus</span>
                                    @else
                                        <form method="POST" action="{{ route('users.destroy', $user) }}" class="ml-3 inline"
                                              onsubmit="return confirm('Hapus pengguna {{ $user->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center gap-1 text-xs font-medium text-rose-600 hover:text-rose-700"><x-icon name="trash" class="h-3.5 w-3.5" /> Hapus</button>
                                        </form>
                                    @endif
                                @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="users" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Tidak ada pengguna yang cocok.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($users->hasPages())
        <div class="mt-3">{{ $users->links('components.pagination') }}</div>
    @endif
</x-app-layout>
