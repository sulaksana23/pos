import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import Flash from '../../components/Flash';
import Icon from '../../components/Icon';
import GuestLayout from '../../layouts/GuestLayout';
import { forgetKasirPage } from '../../lib/offlineSales';

export default function Login({ registrationOpen }: { registrationOpen: boolean }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });
    const [showPassword, setShowPassword] = useState(false);

    useEffect(forgetKasirPage, []);

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/login');
    }

    return (
        <GuestLayout title="Masuk ke Kasir" subtitle="Selamat datang kembali! Silakan masuk ke akun kamu.">
            <Head title="Masuk" />
            <Flash />

            <form onSubmit={submit} className="space-y-3">
                <div>
                    <label htmlFor="email" className="field-label">
                        Email
                    </label>
                    <div className="relative">
                        <Icon
                            name="envelope"
                            className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            id="email"
                            type="email"
                            required
                            autoFocus
                            autoComplete="email"
                            placeholder="nama@contoh.com"
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            className="h-9 w-full rounded-lg border border-slate-200 bg-white pr-3 pl-8 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                        />
                    </div>
                    {errors.email && <p className="field-error">{errors.email}</p>}
                </div>

                <div>
                    <label htmlFor="password" className="field-label">
                        Password
                    </label>
                    <div className="relative">
                        <Icon
                            name="lock"
                            className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            required
                            autoComplete="current-password"
                            placeholder="••••••••"
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            className="h-9 w-full rounded-lg border border-slate-200 bg-white pr-9 pl-8 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                        />
                        <button
                            type="button"
                            aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
                            aria-pressed={showPassword}
                            onClick={() => setShowPassword((shown) => !shown)}
                            className={`absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-lg transition-colors hover:text-slate-700 ${showPassword ? 'text-cyan-600' : 'text-slate-400'}`}
                        >
                            <Icon name="eye" className="size-4" />
                        </button>
                    </div>
                    {errors.password && <p className="field-error">{errors.password}</p>}
                </div>

                <label className="flex items-center gap-2 pt-0.5">
                    <input
                        type="checkbox"
                        checked={data.remember}
                        onChange={(event) => setData('remember', event.target.checked)}
                        className="size-3.5 rounded border-slate-300 accent-cyan-600"
                    />
                    <span className="text-xs text-slate-600">Ingat saya</span>
                </label>

                <button
                    type="submit"
                    disabled={processing}
                    className="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                >
                    <Icon name="check" className="size-3.5" />
                    {processing ? 'Memproses...' : 'Masuk'}
                </button>
            </form>

            {registrationOpen && (
                <p className="mt-4 text-center text-xs text-slate-500">
                    Belum punya akun?{' '}
                    <Link href="/register" className="font-semibold text-cyan-600 hover:text-cyan-700">
                        Daftar
                    </Link>
                </p>
            )}
        </GuestLayout>
    );
}
