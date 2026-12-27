import { Link, useForm } from '@inertiajs/react';

import Icon from './Icon';
import { rupiah } from '../lib/format';

export type VoucherValues = {
    id: number;
    code: string;
    name: string;
    type: 'nominal' | 'percent';
    value: number;
    min_spend: number;
    max_discount: number | null;
    starts_at: string | null;
    ends_at: string | null;
    usage_limit: number | null;
    used_count: number;
    is_active: boolean;
    value_label: string;
};

type Props = {
    voucher?: VoucherValues;
    action: string;
    method: 'post' | 'put';
    onDone?: () => void;
};

export default function VoucherForm({ voucher, action, method, onDone }: Props) {
    const { data, setData, post, put, processing, errors, reset, transform } = useForm({
        code: voucher?.code ?? '',
        name: voucher?.name ?? '',
        type: voucher?.type ?? 'nominal',
        value: voucher?.value ?? 10_000,
        min_spend: voucher?.min_spend ?? 0,
        max_discount:
            voucher?.max_discount !== null && voucher?.max_discount !== undefined ? String(voucher.max_discount) : '',
        starts_at: voucher?.starts_at ?? '',
        ends_at: voucher?.ends_at ?? '',
        usage_limit:
            voucher?.usage_limit !== null && voucher?.usage_limit !== undefined ? String(voucher.usage_limit) : '',
        is_active: voucher?.is_active ?? true,
    });

    transform((values) => ({
        code: values.code.toUpperCase(),
        name: values.name,
        type: values.type,
        value: Number(values.value || 0),
        min_spend: Number(values.min_spend || 0),
        max_discount: values.type === 'percent' && values.max_discount !== '' ? Number(values.max_discount) : null,
        starts_at: values.starts_at === '' ? null : values.starts_at,
        ends_at: values.ends_at === '' ? null : values.ends_at,
        usage_limit: values.usage_limit === '' ? null : Number(values.usage_limit),
        is_active: values.is_active,
    }));

    function submit(event: React.FormEvent) {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onDone?.() };

        if (method === 'put') {
            put(action, options);
        } else {
            post(action, {
                ...options,
                onSuccess: () => {
                    reset();
                    onDone?.();
                },
            });
        }
    }

    return (
        <form onSubmit={submit} className="overflow-hidden card">
            <div className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label className="field-label">Kode voucher</label>
                    <input
                        type="text"
                        required
                        maxLength={32}
                        placeholder="HEMAT10"
                        value={data.code}
                        onChange={(event) => setData('code', event.target.value.toUpperCase())}
                        className={`field font-mono uppercase`}
                    />
                    {errors.code && <p className="field-error">{errors.code}</p>}
                </div>
                <div>
                    <label className="field-label">Nama</label>
                    <input
                        type="text"
                        required
                        maxLength={100}
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        className="field"
                    />
                    {errors.name && <p className="field-error">{errors.name}</p>}
                </div>
                <div>
                    <label className="field-label">Tipe</label>
                    <select
                        value={data.type}
                        onChange={(event) => setData('type', event.target.value as 'nominal' | 'percent')}
                        className="field"
                    >
                        <option value="nominal">Nominal (Rp)</option>
                        <option value="percent">Persen (%)</option>
                    </select>
                    {errors.type && <p className="field-error">{errors.type}</p>}
                </div>
                <div>
                    <label className="field-label">{data.type === 'percent' ? 'Nilai (%)' : 'Nilai (Rp)'}</label>
                    <input
                        type="number"
                        required
                        min={1}
                        max={data.type === 'percent' ? 100 : undefined}
                        value={data.value}
                        onChange={(event) => setData('value', Number(event.target.value || 0))}
                        className="field"
                    />
                    {errors.value && <p className="field-error">{errors.value}</p>}
                </div>
                <div>
                    <label className="field-label">Minimal belanja (Rp)</label>
                    <input
                        type="number"
                        min={0}
                        value={data.min_spend}
                        onChange={(event) => setData('min_spend', Number(event.target.value || 0))}
                        className="field"
                    />
                    {errors.min_spend && <p className="field-error">{errors.min_spend}</p>}
                </div>
                <div>
                    <label className="field-label">Batas potongan (Rp)</label>
                    <input
                        type="number"
                        min={1}
                        disabled={data.type !== 'percent'}
                        placeholder="Tanpa batas"
                        value={data.max_discount}
                        onChange={(event) => setData('max_discount', event.target.value)}
                        className={`field disabled:bg-slate-50 disabled:text-slate-400`}
                    />
                    {errors.max_discount && <p className="field-error">{errors.max_discount}</p>}
                </div>
                <div>
                    <label className="field-label">Mulai berlaku</label>
                    <input
                        type="date"
                        value={data.starts_at}
                        onChange={(event) => setData('starts_at', event.target.value)}
                        className="field"
                    />
                    {errors.starts_at && <p className="field-error">{errors.starts_at}</p>}
                </div>
                <div>
                    <label className="field-label">Berakhir</label>
                    <input
                        type="date"
                        value={data.ends_at}
                        onChange={(event) => setData('ends_at', event.target.value)}
                        className="field"
                    />
                    {errors.ends_at && <p className="field-error">{errors.ends_at}</p>}
                </div>
                <div>
                    <label className="field-label">Kuota pemakaian</label>
                    <input
                        type="number"
                        min={1}
                        placeholder="Tanpa batas"
                        value={data.usage_limit}
                        onChange={(event) => setData('usage_limit', event.target.value)}
                        className="field"
                    />
                    {errors.usage_limit && <p className="field-error">{errors.usage_limit}</p>}
                </div>
                <label className="flex items-center gap-2 text-xs text-slate-600 sm:col-span-2 lg:col-span-1">
                    <input
                        type="checkbox"
                        checked={data.is_active}
                        onChange={(event) => setData('is_active', event.target.checked)}
                        className="size-3.5 rounded border-slate-300 accent-cyan-600"
                    />
                    Aktif
                </label>
            </div>

            <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                >
                    <Icon name="check" className="size-3.5" />
                    {processing ? 'Menyimpan...' : method === 'put' ? 'Simpan Perubahan' : 'Tambah Voucher'}
                </button>
                {method === 'put' ? (
                    <Link
                        href="/vouchers"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                    >
                        Batal
                    </Link>
                ) : (
                    <span className="text-[11px] text-slate-400">
                        Contoh:{' '}
                        {data.type === 'percent'
                            ? `${data.value}%${data.max_discount ? ` maks ${rupiah(Number(data.max_discount))}` : ''}`
                            : rupiah(data.value)}{' '}
                        · min. {rupiah(data.min_spend)}
                    </span>
                )}
            </div>
        </form>
    );
}
