import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import type { SharedProps } from '../../types';

type Settings = {
    store_name: string;
    store_address: string;
    store_phone: string;
    receipt_footer: string;
    timezone: string;
    require_shift: boolean;
    max_cashier_discount: number;
    cash_rounding: string;
    default_tax_rate: string;
    loyalty_earn_per: number;
    loyalty_point_value: number;
    printer_enabled: boolean;
    printer_host: string;
    printer_port: number;
    printer_paper_width: string;
    printer_auto_kitchen: boolean;
};

export default function Edit({
    settings,
    timezones,
}: {
    settings: Settings;
    timezones: { value: string; label: string }[];
}) {
    const { version } = usePage<SharedProps>().props;
    const [form, setForm] = useState({
        store_name: settings.store_name,
        store_address: settings.store_address,
        store_phone: settings.store_phone,
        receipt_footer: settings.receipt_footer,
        timezone: settings.timezone,
        require_shift: settings.require_shift,
        max_cashier_discount: String(settings.max_cashier_discount),
        cash_rounding: settings.cash_rounding,
        default_tax_rate: settings.default_tax_rate,
        loyalty_earn_per: String(settings.loyalty_earn_per),
        loyalty_point_value: String(settings.loyalty_point_value),
        printer_enabled: settings.printer_enabled,
        printer_host: settings.printer_host,
        printer_port: String(settings.printer_port),
        printer_paper_width: settings.printer_paper_width,
        printer_auto_kitchen: settings.printer_auto_kitchen,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.put(
            '/settings',
            {
                ...form,
                loyalty_earn_per: Number(form.loyalty_earn_per) || 0,
                loyalty_point_value: Number(form.loyalty_point_value) || 0,
                printer_port: Number(form.printer_port) || 9100,
                max_cashier_discount: form.max_cashier_discount === '' ? 100 : Number(form.max_cashier_discount),
            },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setErrors(bag),
                onSuccess: () => setErrors({}),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <AppLayout title="Pengaturan Toko">
            <Head title="Pengaturan Toko" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="lock" className="size-4" />
                        </span>
                        Pengaturan Toko
                    </h2>
                    <p className="page-subtitle">
                        Identitas toko, zona waktu, pajak, poin member, dan printer thermal. Cabang bisa punya alamat,
                        zona waktu, dan printer sendiri di menu Cabang.
                    </p>
                </div>
            </div>

            <form onSubmit={submit} className="mt-3 grid gap-3 lg:grid-cols-2">
                <div className="card p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">Toko</h3>
                    <div className="mt-2 space-y-2">
                        <div>
                            <label htmlFor="store_name" className="field-label">
                                Nama toko
                            </label>
                            <input
                                id="store_name"
                                type="text"
                                value={form.store_name}
                                onChange={(event) => setForm({ ...form, store_name: event.target.value })}
                                className="field"
                                required
                            />
                            {errors.store_name && <p className="field-error">{errors.store_name}</p>}
                        </div>
                        <div>
                            <label htmlFor="store_address" className="field-label">
                                Alamat
                            </label>
                            <textarea
                                id="store_address"
                                value={form.store_address}
                                onChange={(event) => setForm({ ...form, store_address: event.target.value })}
                                className={`field h-16 py-2`}
                            />
                            {errors.store_address && <p className="field-error">{errors.store_address}</p>}
                        </div>
                        <div>
                            <label htmlFor="store_phone" className="field-label">
                                Telepon
                            </label>
                            <input
                                id="store_phone"
                                type="text"
                                value={form.store_phone}
                                onChange={(event) => setForm({ ...form, store_phone: event.target.value })}
                                className="field"
                            />
                            {errors.store_phone && <p className="field-error">{errors.store_phone}</p>}
                        </div>
                        <div>
                            <label htmlFor="receipt_footer" className="field-label">
                                Kalimat penutup struk
                            </label>
                            <input
                                id="receipt_footer"
                                type="text"
                                value={form.receipt_footer}
                                onChange={(event) => setForm({ ...form, receipt_footer: event.target.value })}
                                className="field"
                            />
                            {errors.receipt_footer && <p className="field-error">{errors.receipt_footer}</p>}
                        </div>
                        <div>
                            <label htmlFor="timezone" className="field-label">
                                Zona waktu
                            </label>
                            <select
                                id="timezone"
                                value={form.timezone}
                                onChange={(event) => setForm({ ...form, timezone: event.target.value })}
                                className="field"
                            >
                                {timezones.map((zone) => (
                                    <option key={zone.value} value={zone.value}>
                                        {zone.label}
                                    </option>
                                ))}
                            </select>
                            <p className="mt-1 text-[11px] text-slate-400">
                                Menentukan jam di struk serta pergantian hari pada laporan dan tutup kasir.
                            </p>
                            {errors.timezone && <p className="field-error">{errors.timezone}</p>}
                        </div>
                        <label className="flex items-center gap-2 text-xs text-slate-700">
                            <input
                                type="checkbox"
                                checked={form.require_shift}
                                onChange={(event) => setForm({ ...form, require_shift: event.target.checked })}
                                className="size-4 rounded border-slate-300 text-cyan-600"
                            />
                            Kasir wajib buka shift sebelum mencatat penjualan
                        </label>
                        <div className="mt-3 grid gap-2 sm:grid-cols-2">
                            <div>
                                <label htmlFor="max_cashier_discount" className="field-label">
                                    Batas diskon manual kasir (%)
                                </label>
                                <input
                                    id="max_cashier_discount"
                                    type="number"
                                    min={0}
                                    max={100}
                                    value={form.max_cashier_discount}
                                    onChange={(event) => setForm({ ...form, max_cashier_discount: event.target.value })}
                                    className="field"
                                />
                                <p className="mt-1 text-[11px] text-slate-500">
                                    Dari subtotal. 100 berarti tanpa batas. Admin tidak dibatasi.
                                </p>
                                {errors.max_cashier_discount && (
                                    <p className="field-error">{errors.max_cashier_discount}</p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="cash_rounding" className="field-label">
                                    Pembulatan tunai
                                </label>
                                <select
                                    id="cash_rounding"
                                    value={form.cash_rounding}
                                    onChange={(event) => setForm({ ...form, cash_rounding: event.target.value })}
                                    className="field"
                                >
                                    <option value="0">Tidak dibulatkan</option>
                                    <option value="100">Ke bawah Rp 100</option>
                                    <option value="500">Ke bawah Rp 500</option>
                                    <option value="1000">Ke bawah Rp 1.000</option>
                                </select>
                                <p className="mt-1 text-[11px] text-slate-500">Hanya untuk pembayaran tunai penuh.</p>
                                {errors.cash_rounding && <p className="field-error">{errors.cash_rounding}</p>}
                            </div>
                        </div>
                    </div>
                </div>

                <div className="space-y-3">
                    <div className="card p-3">
                        <h3 className="text-[13px] font-semibold text-slate-800">Pajak & Poin</h3>
                        <div className="mt-2 grid gap-2 sm:grid-cols-3">
                            <div>
                                <label htmlFor="default_tax_rate" className="field-label">
                                    PPN bawaan (%)
                                </label>
                                <input
                                    id="default_tax_rate"
                                    type="text"
                                    inputMode="decimal"
                                    value={form.default_tax_rate}
                                    onChange={(event) => setForm({ ...form, default_tax_rate: event.target.value })}
                                    className={`field tabular-nums`}
                                    required
                                />
                                {errors.default_tax_rate && <p className="field-error">{errors.default_tax_rate}</p>}
                            </div>
                            <div>
                                <label htmlFor="loyalty_earn_per" className="field-label">
                                    Belanja per 1 poin (Rp)
                                </label>
                                <input
                                    id="loyalty_earn_per"
                                    type="number"
                                    min={0}
                                    value={form.loyalty_earn_per}
                                    onChange={(event) => setForm({ ...form, loyalty_earn_per: event.target.value })}
                                    className={`field tabular-nums`}
                                />
                                {errors.loyalty_earn_per && <p className="field-error">{errors.loyalty_earn_per}</p>}
                            </div>
                            <div>
                                <label htmlFor="loyalty_point_value" className="field-label">
                                    Nilai 1 poin (Rp)
                                </label>
                                <input
                                    id="loyalty_point_value"
                                    type="number"
                                    min={0}
                                    value={form.loyalty_point_value}
                                    onChange={(event) => setForm({ ...form, loyalty_point_value: event.target.value })}
                                    className={`field tabular-nums`}
                                />
                                {errors.loyalty_point_value && (
                                    <p className="field-error">{errors.loyalty_point_value}</p>
                                )}
                            </div>
                        </div>
                        <p className="mt-1 text-[11px] text-slate-400">
                            Isi 0 untuk menonaktifkan perolehan atau penukaran poin.
                        </p>
                    </div>

                    <div className="card p-3">
                        <h3 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-800">
                            <Icon name="printer" className="size-4 text-slate-400" /> Printer Thermal
                        </h3>
                        <label className="mt-2 flex items-center gap-2 text-xs text-slate-700">
                            <input
                                type="checkbox"
                                checked={form.printer_enabled}
                                onChange={(event) => setForm({ ...form, printer_enabled: event.target.checked })}
                                className="size-4 rounded border-slate-300 text-cyan-600"
                            />
                            Aktifkan cetak langsung ke printer thermal (ESC/POS jaringan)
                        </label>

                        <div className="mt-2 grid gap-2 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <label htmlFor="printer_host" className="field-label">
                                    IP / host printer
                                </label>
                                <input
                                    id="printer_host"
                                    type="text"
                                    value={form.printer_host}
                                    onChange={(event) => setForm({ ...form, printer_host: event.target.value })}
                                    className="field"
                                    placeholder="mis. 192.168.1.100"
                                />
                                {errors.printer_host && <p className="field-error">{errors.printer_host}</p>}
                            </div>
                            <div>
                                <label htmlFor="printer_port" className="field-label">
                                    Port
                                </label>
                                <input
                                    id="printer_port"
                                    type="number"
                                    min={1}
                                    max={65535}
                                    value={form.printer_port}
                                    onChange={(event) => setForm({ ...form, printer_port: event.target.value })}
                                    className={`field tabular-nums`}
                                />
                                {errors.printer_port && <p className="field-error">{errors.printer_port}</p>}
                            </div>
                        </div>

                        <div className="mt-2 grid gap-2 sm:grid-cols-2">
                            <div>
                                <label htmlFor="printer_paper_width" className="field-label">
                                    Lebar kertas
                                </label>
                                <select
                                    id="printer_paper_width"
                                    value={form.printer_paper_width}
                                    onChange={(event) => setForm({ ...form, printer_paper_width: event.target.value })}
                                    className="field"
                                >
                                    <option value="80">80 mm (48 karakter)</option>
                                    <option value="58">58 mm (32 karakter)</option>
                                </select>
                                {errors.printer_paper_width && (
                                    <p className="field-error">{errors.printer_paper_width}</p>
                                )}
                            </div>
                            <label className="flex items-end gap-2 pb-2 text-xs text-slate-700">
                                <input
                                    type="checkbox"
                                    checked={form.printer_auto_kitchen}
                                    onChange={(event) =>
                                        setForm({ ...form, printer_auto_kitchen: event.target.checked })
                                    }
                                    className="size-4 rounded border-slate-300 text-cyan-600"
                                />
                                Cetak tiket dapur otomatis
                            </label>
                        </div>
                    </div>
                </div>

                <div className="flex items-center justify-between gap-3 lg:col-span-2">
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                    >
                        <Icon name="check" className="size-3.5" /> Simpan Pengaturan
                    </button>
                    <span className="text-[11px] tabular-nums text-slate-400">POS versi {version}</span>
                </div>
            </form>
        </AppLayout>
    );
}
