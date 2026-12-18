<x-guest-layout>
    <div class="mb-4">
        <h1 class="text-[15px] font-semibold tracking-tight text-slate-900">Buat Akun Kasir</h1>
        <p class="mt-0.5 text-xs text-slate-500">Daftar untuk mulai kelola transaksi toko kamu.</p>
    </div>

    <form method="POST" action="{{ route('register.store') }}" class="space-y-3">
        @csrf

        <div>
            <label for="name" class="label">Nama</label>
            <input
                id="name"
                type="text"
                name="name"
                value="{{ old('name') }}"
                required
                autofocus
                autocomplete="name"
                placeholder="Nama lengkap"
                class="input"
            />
            @error('name')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="email" class="label">Email</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ old('email') }}"
                required
                autocomplete="email"
                placeholder="nama@contoh.com"
                class="input"
            />
            @error('email')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="label">Password</label>
            <input
                id="password"
                type="password"
                name="password"
                required
                autocomplete="new-password"
                placeholder="Minimal 8 karakter"
                class="input"
            />
            @error('password')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password_confirmation" class="label">Konfirmasi password</label>
            <input
                id="password_confirmation"
                type="password"
                name="password_confirmation"
                required
                autocomplete="new-password"
                placeholder="Ulangi password"
                class="input"
            />
        </div>

        <button type="submit" class="btn btn-primary h-9 w-full">
            Daftar
        </button>
    </form>

    <p class="mt-4 text-center text-xs text-slate-500">
        Sudah punya akun?
        <a href="{{ route('login') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Masuk</a>
    </p>
</x-guest-layout>
