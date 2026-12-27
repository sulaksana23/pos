import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { number, parseNumber } from '../../lib/format';

type RoleOption = { value: string; label: string };
type EditableUser = {
    id: number;
    name: string;
    email: string;
    role: string;
    active: boolean;
    branch_id: number;
    commission_bps: number;
    monthly_target: number;
};

export default function Edit({
    user,
    roles,
    branches,
}: {
    user: EditableUser;
    roles: RoleOption[];
    branches: { id: number; name: string }[];
}) {
    const [form, setForm] = useState({
        name: user.name,
        email: user.email,
        password: '',
        password_confirmation: '',
        role: user.role,
        active: user.active,
        branch_id: user.branch_id,
        commission_percent: String(user.commission_bps / 100),
        monthly_target: user.monthly_target,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);

        const base = {
            name: form.name,
            email: form.email,
            role: form.role,
            active: form.active,
            branch_id: form.branch_id,
            commission_bps: Math.round((parseFloat(form.commission_percent.replace(',', '.')) || 0) * 100),
            monthly_target: form.monthly_target,
        };
        const payload =
            form.password !== ''
                ? { ...base, password: form.password, password_confirmation: form.password_confirmation }
                : base;

        router.put(`/users/${user.id}`, payload, {
            onError: (bag: Record<string, string>) => setErrors(bag),
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <AppLayout title="Ubah Pengguna">
            <Head title="Ubah Pengguna" />

            <div className="flex items-center gap-2">
                <Link
                    href="/users"
                    className="flex size-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600"
                >
                    <Icon name="arrow-left" className="size-4" />
                </Link>
                <h2 className="text-[15px] font-semibold tracking-tight text-slate-900">Ubah Pengguna</h2>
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
                                Kata sandi baru
                            </label>
                            <input
                                id="password"
                                type="password"
                                value={form.password}
                                onChange={(event) => setForm({ ...form, password: event.target.value })}
                                className="field"
                                placeholder="Kosongkan jika tetap"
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
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label htmlFor="commission_percent" className="field-label">
                                Komisi (%)
                            </label>
                            <input
                                id="commission_percent"
                                inputMode="decimal"
                                value={form.commission_percent}
                                onChange={(event) => setForm({ ...form, commission_percent: event.target.value })}
                                className="field"
                            />
                            {errors.commission_bps && <p className="field-error">Komisi harus antara 0 dan 100%.</p>}
                        </div>
                        <div>
                            <label htmlFor="monthly_target" className="field-label">
                                Target penjualan per bulan
                            </label>
                            <input
                                id="monthly_target"
                                inputMode="numeric"
                                value={form.monthly_target === 0 ? '' : number(form.monthly_target)}
                                placeholder="Tanpa target"
                                onChange={(event) =>
                                    setForm({ ...form, monthly_target: parseNumber(event.target.value) })
                                }
                                className="field"
                            />
                            {errors.monthly_target && <p className="field-error">{errors.monthly_target}</p>}
                        </div>
                    </div>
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
                    <Icon name="check" className="size-3.5" /> Simpan Perubahan
                </button>
            </form>
        </AppLayout>
    );
}
