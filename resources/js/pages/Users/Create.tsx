import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import type { SharedProps } from '../../types';

type RoleOption = { value: string; label: string };

export default function Create({ roles, branches }: { roles: RoleOption[]; branches: { id: number; name: string }[] }) {
    const { branch } = usePage<SharedProps>().props;
    const [form, setForm] = useState({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: 'kasir',
        active: true,
        branch_id: branch.id,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.post('/users', form, {
            onError: (bag: Record<string, string>) => setErrors(bag),
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <AppLayout title="Tambah Pengguna">
            <Head title="Tambah Pengguna" />

            <div className="flex items-center gap-2">
                <Link
                    href="/users"
                    className="flex size-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600"
                >
                    <Icon name="arrow-left" className="size-4" />
                </Link>
                <h2 className="text-[15px] font-semibold tracking-tight text-slate-900">Tambah Pengguna</h2>
            </div>

            <form onSubmit={submit} className="mt-3 max-w-md card p-3">
                <div className="space-y-2">
                    <div>
                        <label htmlFor="name" className="field-label">
                            Nama
                        </label>
                        <input
                            id="name"
                            type="text"
                            value={form.name}
                            onChange={(event) => setForm({ ...form, name: event.target.value })}
                            className="field"
                            required
                        />
                        {errors.name && <p className="field-error">{errors.name}</p>}
                    </div>
                    <div>
                        <label htmlFor="email" className="field-label">
                            Email
                        </label>
                        <input
                            id="email"
                            type="email"
                            value={form.email}
                            onChange={(event) => setForm({ ...form, email: event.target.value.toLowerCase() })}
                            className="field"
                            required
                        />
                        {errors.email && <p className="field-error">{errors.email}</p>}
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <div>
                            <label htmlFor="password" className="field-label">
                                Kata sandi
                            </label>
                            <input
                                id="password"
                                type="password"
                                value={form.password}
                                onChange={(event) => setForm({ ...form, password: event.target.value })}
                                className="field"
                                required
                            />
                            {errors.password && <p className="field-error">{errors.password}</p>}
                        </div>
                        <div>
                            <label htmlFor="password_confirmation" className="field-label">
                                Ulangi kata sandi
                            </label>
                            <input
                                id="password_confirmation"
                                type="password"
                                value={form.password_confirmation}
                                onChange={(event) => setForm({ ...form, password_confirmation: event.target.value })}
                                className="field"
                                required
                            />
                        </div>
                    </div>
                    <div>
                        <label htmlFor="role" className="field-label">
                            Peran
                        </label>
                        <select
                            id="role"
                            value={form.role}
                            onChange={(event) => setForm({ ...form, role: event.target.value })}
                            className="field"
                        >
                            {roles.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        {errors.role && <p className="field-error">{errors.role}</p>}
                    </div>
                    {branches.length > 1 && (
                        <div>
                            <label htmlFor="branch_id" className="field-label">
                                Cabang
                            </label>
                            <select
                                id="branch_id"
                                value={form.branch_id}
                                onChange={(event) => setForm({ ...form, branch_id: Number(event.target.value) })}
                                className="field"
                            >
                                {branches.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </select>
                            <p className="mt-1 text-[11px] text-slate-500">
                                Kasir hanya bekerja di cabang ini. Admin bisa pindah kapan saja.
                            </p>
                            {errors.branch_id && <p className="field-error">{errors.branch_id}</p>}
                        </div>
                    )}
                    <label className="flex items-center gap-2 text-xs text-slate-700">
                        <input
                            type="checkbox"
                            checked={form.active}
                            onChange={(event) => setForm({ ...form, active: event.target.checked })}
                            className="size-4 rounded border-slate-300 text-cyan-600"
                        />
                        Akun aktif (bisa masuk)
                    </label>
                </div>

                <button
                    type="submit"
                    disabled={processing}
                    className="mt-3 inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                >
                    <Icon name="check" className="size-3.5" /> Simpan Pengguna
                </button>
            </form>
        </AppLayout>
    );
}
