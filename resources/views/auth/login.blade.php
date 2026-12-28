<x-guest-layout>
    <div class="mb-4">
        <h1 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="user" class="h-4 w-4" /></span> Masuk ke Kasir</h1>
        <p class="mt-0.5 text-xs text-slate-500">Selamat datang kembali! Silakan masuk ke akun kamu.</p>
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="space-y-3">
        @csrf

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
                    autofocus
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
                    autocomplete="current-password"
                    placeholder="••••••••"
                    class="input pl-8 pr-9"
                />
                <x-password-toggle />
            </div>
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
            <x-icon name="arrow-right-end" /> Masuk
        </button>
    </form>

    @if (\App\Http\Controllers\Auth\RegisterController::isRegistrationOpen())
        <p class="mt-4 text-center text-xs text-slate-500">
            Belum punya akun?
            <a href="{{ route('register') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Daftar</a>
        </p>
    @endif
</x-guest-layout>
