import { Link, useForm, usePage } from '@inertiajs/react';

import type { SharedProps } from '../types';
import Icon from './Icon';

export type Option = { value: string; label: string };

export type ExpenseValues = {
    id: number;
    date: string;
    category: string;
    description: string;
    amount: number;
    payment_method: string;
    note: string | null;
};

type Props = {
    expense?: ExpenseValues;
    categories: Option[];
    methods: Option[];
    action: string;
    method: 'post' | 'put';
};

export default function ExpenseForm({ expense, categories, methods, action, method }: Props) {
    const { today } = usePage<SharedProps>().props;
    const { data, setData, post, put, processing, errors, transform } = useForm({
        date: expense?.date ?? today,
        category: expense?.category ?? 'listrik',
        description: expense?.description ?? '',
        amount: expense?.amount ? String(expense.amount) : '',
        payment_method: expense?.payment_method ?? 'cash',
        note: expense?.note ?? '',
    });

    transform((values) => ({
        date: values.date,
        category: values.category,
        description: values.description,
        amount: Number(values.amount || 0),
        payment_method: values.payment_method,
        note: values.note.trim() === '' ? null : values.note,
    }));

    function submit(event: React.FormEvent) {
        event.preventDefault();

        if (method === 'put') {
            put(action, { preserveScroll: true });
        } else {
            post(action, { preserveScroll: true });
        }
    }

    return (
        <form onSubmit={submit} className="overflow-hidden card">
            <div className="space-y-3 p-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label htmlFor="date" className="field-label">
                            Tanggal <span className="text-rose-500">*</span>
                        </label>
                        <input
                            id="date"
                            type="date"
                            value={data.date}
                            onChange={(event) => setData('date', event.target.value)}
                            required
                            max={today}
                            className={`field tabular-nums`}
                        />
                        {errors.date && <p className="field-error">{errors.date}</p>}
                    </div>

                    <div>
                        <label htmlFor="category" className="field-label">
                            Kategori <span className="text-rose-500">*</span>
                        </label>
                        <select
                            id="category"
                            value={data.category}
                            onChange={(event) => setData('category', event.target.value)}
                            required
                            className="field"
                        >
                            {categories.map((category) => (
                                <option key={category.value} value={category.value}>
                                    {category.label}
                                </option>
                            ))}
                        </select>
                        {errors.category && <p className="field-error">{errors.category}</p>}
                    </div>
                </div>

                <div>
                    <label htmlFor="description" className="field-label">
                        Deskripsi <span className="text-rose-500">*</span>
                    </label>
                    <input
                        id="description"
                        type="text"
                        value={data.description}
                        onChange={(event) => setData('description', event.target.value)}
                        required
                        maxLength={255}
                        placeholder="mis. Tagihan listrik Desember"
                        className="field"
                    />
                    {errors.description && <p className="field-error">{errors.description}</p>}
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label htmlFor="amount" className="field-label">
                            Jumlah (Rp) <span className="text-rose-500">*</span>
                        </label>
                        <input
                            id="amount"
                            type="number"
                            value={data.amount}
                            onChange={(event) => setData('amount', event.target.value)}
                            required
                            min={1}
                            max={1_000_000_000}
                            step={1}
                            placeholder="0"
                            className={`field tabular-nums`}
                        />
                        {errors.amount && <p className="field-error">{errors.amount}</p>}
                    </div>

                    <div>
                        <label htmlFor="payment_method" className="field-label">
                            Metode pembayaran <span className="text-rose-500">*</span>
                        </label>
                        <select
                            id="payment_method"
                            value={data.payment_method}
                            onChange={(event) => setData('payment_method', event.target.value)}
                            required
                            className="field"
                        >
                            {methods.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <p className="mt-1 text-[11px] text-slate-400">
                            Hanya metode Tunai yang mengurangi kas di laci saat tutup kasir.
                        </p>
                        {errors.payment_method && <p className="field-error">{errors.payment_method}</p>}
                    </div>
                </div>

                <div>
                    <label htmlFor="note" className="field-label">
                        Catatan
                    </label>
                    <input
                        id="note"
                        type="text"
                        value={data.note}
                        onChange={(event) => setData('note', event.target.value)}
                        maxLength={255}
                        placeholder="opsional"
                        className="field"
                    />
                    {errors.note && <p className="field-error">{errors.note}</p>}
                </div>
            </div>

            <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                >
                    <Icon name="check" className="size-3.5" />
                    {method === 'put' ? 'Simpan Perubahan' : 'Simpan Beban'}
                </button>
                <Link
                    href="/expenses"
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                >
                    Batal
                </Link>
            </div>
        </form>
    );
}
