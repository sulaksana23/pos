<x-app-layout title="Tambah Pengguna">
    <div class="flex items-center gap-2">
        <a href="{{ route('users.index') }}" class="btn btn-ghost btn-sm" title="Kembali">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali
        </a>
        <div>
            <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">Tambah Pengguna</h2>
            <p class="mt-0.5 text-xs text-slate-500">Buat akun admin atau kasir baru.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('users.store') }}" class="card mt-3 max-w-xl p-4">
        @csrf
        <div class="space-y-3">
            @include('users._fields')
        </div>
        <div class="mt-4 flex items-center gap-2 border-t border-slate-100 pt-3">
            <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
            <a href="{{ route('users.index') }}" class="btn btn-ghost">Batal</a>
        </div>
    </form>
</x-app-layout>
