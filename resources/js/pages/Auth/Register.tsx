import { Head, Link, useForm } from '@inertiajs/react';

import Flash from '../../components/Flash';
import Icon from '../../components/Icon';
import GuestLayout from '../../layouts/GuestLayout';

export default function Register() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/register');
    }

    return (
        <GuestLayout title="Daftar Akun" subtitle="Akun pertama menjadi admin toko, akun berikutnya menjadi kasir.">
            <Head title="Daftar" />
            <Flash />

            <form onSubmit={submit} className="space-y-3">
                <div>
                    <label htmlFor="name" className="mb-1 block text-[11px] font-medium text-slate-600">
                        Nama
                    </label>
                    <input
                        id="name"
                        type="text"
                        required
                        autoFocus
                        autoComplete="name"
                        placeholder="Nama lengkap"
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                    />
                    {errors.name && <p className="mt-1 text-[11px] text-rose-600">{errors.name}</p>}
                </div>

                <div>
                    <label htmlFor="email" className="mb-1 block text-[11px] font-medium text-slate-600">
                        Email
                    </label>
                    <input
                        id="email"
                        type="email"
                        required
                        autoComplete="email"
                        placeholder="nama@contoh.com"
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                    />
                    {errors.email && <p className="mt-1 text-[11px] text-rose-600">{errors.email}</p>}
                </div>

                <div>
                    <label htmlFor="password" className="mb-1 block text-[11px] font-medium text-slate-600">
                        Password
                    </label>
                    <input
                        id="password"
                        type="password"
                        required
                        autoComplete="new-password"
                        placeholder="Minimal 8 karakter"
                        value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                        className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                    />
                    {errors.password && <p className="mt-1 text-[11px] text-rose-600">{errors.password}</p>}
                </div>

                <div>
                    <label
                        htmlFor="password_confirmation"
                        className="mb-1 block text-[11px] font-medium text-slate-600"
                    >
                        Konfirmasi password
                    </label>
                    <input
                        id="password_confirmation"
                        type="password"
                        required
                        autoComplete="new-password"
                        placeholder="Ulangi password"
                        value={data.password_confirmation}
                        onChange={(event) => setData('password_confirmation', event.target.value)}
                        className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                    />
                </div>

                <button
                    type="submit"
                    disabled={processing}
                    className="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                >
                    <Icon name="check" className="h-3.5 w-3.5" />
                    {processing ? 'Memproses...' : 'Daftar'}
                </button>
            </form>

            <p className="mt-4 text-center text-xs text-slate-500">
                Sudah punya akun?{' '}
                <Link href="/login" className="font-semibold text-cyan-600 hover:text-cyan-700">
                    Masuk
                </Link>
            </p>
        </GuestLayout>
    );
}
