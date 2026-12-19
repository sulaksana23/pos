<x-app-layout :title="'Edit Pengguna · '.$user->name">
    <div class="flex items-center gap-2">
        <a href="{{ route('users.index') }}" class="btn btn-ghost btn-sm" title="Kembali">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali
        </a>
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="pencil" class="h-4 w-4" /></span> Edit Pengguna</h2>
            <p class="mt-0.5 text-xs text-slate-500">{{ $user->email }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('users.update', $user) }}" class="card mt-3 max-w-xl p-4">
        @csrf
        @method('PUT')
        <div class="space-y-3">
            @include('users._fields')
        </div>
        <div class="mt-4 flex items-center gap-2 border-t border-slate-100 pt-3">
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Perubahan</button>
            <a href="{{ route('users.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
        </div>
    </form>
</x-app-layout>
