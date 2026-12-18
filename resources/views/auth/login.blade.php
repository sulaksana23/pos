<x-guest-layout>
    <div class="mb-4">
        <h1 class="text-[15px] font-semibold tracking-tight text-slate-900">Masuk ke Kasir</h1>
        <p class="mt-0.5 text-xs text-slate-500">Selamat datang kembali! Silakan masuk ke akun kamu.</p>
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="space-y-3">
        @csrf

        <div>
            <label for="email" class="label">Email</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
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
                autocomplete="current-password"
                placeholder="••••••••"
                class="input"
            />
            @error('password')
                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 pt-0.5">
            <input id="remember" type="checkbox" name="remember"
                   class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
            <span class="text-xs text-slate-600">Ingat saya</span>
        </label>

        <button type="submit" class="btn btn-primary h-9 w-full">
            Masuk
        </button>
    </form>

    <p class="mt-4 text-center text-xs text-slate-500">
        Belum punya akun?
        <a href="{{ route('register') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Daftar</a>
    </p>
</x-guest-layout>
