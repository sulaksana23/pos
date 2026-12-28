<x-guest-layout>
    <div class="mb-4">
        <h1 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="user" class="h-4 w-4" /></span> Buat Akun Kasir</h1>
        <p class="mt-0.5 text-xs text-slate-500">Daftar untuk mulai kelola transaksi toko kamu.</p>
    </div>

    <form method="POST" action="{{ route('register.store') }}" class="space-y-3">
        @csrf

        <div>
            <label for="name" class="label">Nama</label>
            <div class="relative">
                <x-icon name="user" class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    id="name"
                    type="text"
                    name="name"
                    value="{{ old('name') }}"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Nama lengkap"
                    class="input pl-8"
                />
            </div>
            @error('name')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="email" class="label">Email</label>
            <div class="relative">
                <x-icon name="envelope" class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    required
                    autocomplete="email"
                    placeholder="nama@contoh.com"
                    class="input pl-8"
                />
            </div>
            @error('email')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="label">Password</label>
            <div class="relative">
                <x-icon name="lock-closed" class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Minimal 8 karakter"
                    class="input pl-8 pr-9"
                />
                <x-password-toggle />
            </div>
            @error('password')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password_confirmation" class="label">Konfirmasi password</label>
            <div class="relative">
                <x-icon name="lock-closed" class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    id="password_confirmation"
                    type="password"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Ulangi password"
                    class="input pl-8 pr-9"
                />
                <x-password-toggle />
            </div>
        </div>

        <button type="submit" class="btn btn-primary h-9 w-full">
            <x-icon name="arrow-right-on-rectangle" /> Daftar
        </button>
    </form>

    <p class="mt-4 text-center text-xs text-slate-500">
        Sudah punya akun?
        <a href="{{ route('login') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Masuk</a>
    </p>
</x-guest-layout>
