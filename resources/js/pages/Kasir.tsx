import { Head, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

import Icon from '../components/Icon';
import AppLayout from '../layouts/AppLayout';
import { number, rupiah } from '../lib/format';

type KasirProduct = {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    price: number;
    stock: number;
};

type ReceiptItem = {
    name: string;
    price: number;
    qty: number;
    subtotal: number;
    discount: number;
    net_subtotal: number;
};

type ReceiptPayment = { method: string; method_label: string; amount: number };

type Receipt = {
    id: number;
    receipt_no: string;
    receipt_url: string;
    date: string;
    items: ReceiptItem[];
    subtotal: number;
    discount: number;
    tax_rate: number;
    tax: number;
    total: number;
    cash: number;
    change: number;
    payment_method: string;
    payment_method_label: string;
    payments: ReceiptPayment[];
};

type CartItem = {
    productId: number;
    name: string;
    price: number;
    stock: number;
    qty: number;
    discountValue: number;
    discountMode: 'nominal' | 'percent';
};

type Payment = { method: string; amount: number };

const paymentMethods = [
    { value: 'cash', label: 'Tunai' },
    { value: 'qris', label: 'QRIS' },
    { value: 'transfer', label: 'Transfer' },
    { value: 'card', label: 'Kartu' },
];

const quickCash = [5_000, 10_000, 20_000, 50_000];

function lineTotal(item: CartItem): number {
    return item.price * item.qty;
}

/** The rupiah value of a line's discount, whether it was typed as an amount or a percentage. */
function lineDiscount(item: CartItem): number {
    const gross = lineTotal(item);

    if (item.discountMode === 'percent') {
        return Math.min(Math.floor((gross * item.discountValue) / 100), gross);
    }

    return Math.min(item.discountValue, gross);
}

export default function Kasir({ products, defaultTaxRate }: { products: KasirProduct[]; defaultTaxRate: number }) {
    const [keyword, setKeyword] = useState('');
    const [activeCategory, setActiveCategory] = useState('all');
    const [cart, setCart] = useState<CartItem[]>([]);
    const [discountValue, setDiscountValue] = useState(0);
    const [discountMode, setDiscountMode] = useState<'nominal' | 'percent'>('nominal');
    const [taxRate, setTaxRate] = useState(defaultTaxRate);
    const [payments, setPayments] = useState<Payment[]>([{ method: 'cash', amount: 0 }]);
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);
    const [receipt, setReceipt] = useState<Receipt | null>(null);
    const [mobileCartOpen, setMobileCartOpen] = useState(false);
    const searchRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        function onKeydown(event: KeyboardEvent) {
            const target = event.target as HTMLElement | null;
            const typing =
                target instanceof HTMLInputElement ||
                target instanceof HTMLTextAreaElement ||
                target instanceof HTMLSelectElement;

            if (event.key === '/' && !typing) {
                event.preventDefault();
                searchRef.current?.focus();
            }

            if (event.key === 'Escape') {
                setMobileCartOpen(false);
            }
        }

        window.addEventListener('keydown', onKeydown);

        return () => window.removeEventListener('keydown', onKeydown);
    }, []);

    const categories = useMemo(() => {
        const found = new Set<string>();

        for (const product of products) {
            if (product.category) {
                found.add(product.category);
            }
        }

        return [...found].sort();
    }, [products]);

    const filtered = useMemo(() => {
        const term = keyword.trim().toLowerCase();

        return products.filter((product) => {
            const inCategory = activeCategory === 'all' || product.category === activeCategory;
            const matches =
                term === '' ||
                product.name.toLowerCase().includes(term) ||
                product.sku.toLowerCase().includes(term) ||
                (product.category ?? '').toLowerCase().includes(term);

            return inCategory && matches;
        });
    }, [products, keyword, activeCategory]);

    const subtotal = cart.reduce((sum, item) => sum + lineTotal(item), 0);
    const itemDiscountTotal = cart.reduce((sum, item) => sum + lineDiscount(item), 0);
    const netSubtotal = subtotal - itemDiscountTotal;
    const transactionDiscount =
        discountMode === 'percent'
            ? Math.min(Math.floor((netSubtotal * discountValue) / 100), netSubtotal)
            : Math.min(discountValue, netSubtotal);
    const taxable = netSubtotal - transactionDiscount;
    const tax = Math.round((taxable * taxRate) / 100);
    const total = taxable + tax;
    const itemCount = cart.reduce((sum, item) => sum + item.qty, 0);

    /** A single non-cash payment is always taken as the exact total. */
    function paymentAmount(payment: Payment): number {
        if (payments.length === 1 && payment.method !== 'cash') {
            return total;
        }

        return payment.amount;
    }

    const paidTotal = payments.reduce((sum, payment) => sum + paymentAmount(payment), 0);
    const nonCashTotal = payments.reduce(
        (sum, payment) => (payment.method === 'cash' ? sum : sum + paymentAmount(payment)),
        0,
    );
    const change = paidTotal - total;
    const canSubmit = cart.length > 0 && paidTotal >= total && nonCashTotal <= total;

    function cartQty(productId: number): number {
        return cart.find((item) => item.productId === productId)?.qty ?? 0;
    }

    function addToCart(product: KasirProduct) {
        if (product.stock <= 0) {
            return;
        }

        setErrors([]);
        setCart((current) => {
            const existing = current.find((item) => item.productId === product.id);

            if (existing) {
                if (existing.qty >= product.stock) {
                    return current;
                }

                return current.map((item) => (item.productId === product.id ? { ...item, qty: item.qty + 1 } : item));
            }

            return [
                ...current,
                {
                    productId: product.id,
                    name: product.name,
                    price: product.price,
                    stock: product.stock,
                    qty: 1,
                    discountValue: 0,
                    discountMode: 'nominal',
                },
            ];
        });
    }

    function changeQty(item: CartItem, delta: number) {
        setCart((current) =>
            current
                .map((line) =>
                    line.productId === item.productId
                        ? { ...line, qty: Math.min(Math.max(line.qty + delta, 0), line.stock) }
                        : line,
                )
                .filter((line) => line.qty > 0),
        );
    }

    function updateItem(productId: number, patch: Partial<CartItem>) {
        setCart((current) => current.map((item) => (item.productId === productId ? { ...item, ...patch } : item)));
    }

    function clearCart() {
        setCart([]);
        setDiscountValue(0);
        setPayments([{ method: 'cash', amount: 0 }]);
        setErrors([]);
    }

    function updatePayment(index: number, patch: Partial<Payment>) {
        setPayments((current) =>
            current.map((payment, position) => (position === index ? { ...payment, ...patch } : payment)),
        );
    }

    function addPayment() {
        setPayments((current) => [...current, { method: 'qris', amount: 0 }]);
    }

    function removePayment(index: number) {
        setPayments((current) => current.filter((_, position) => position !== index));
    }

    async function submit() {
        if (!canSubmit || submitting) {
            return;
        }

        setSubmitting(true);
        setErrors([]);

        const body = {
            items: cart.map((item) => ({
                product_id: item.productId,
                qty: item.qty,
                discount: lineDiscount(item),
            })),
            payments: payments.map((payment) => ({
                method: payment.method,
                amount: paymentAmount(payment),
            })),
            discount: transactionDiscount,
            tax_rate: taxRate,
        };

        try {
            const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const response = await fetch('/kasir', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify(body),
            });

            if (response.status === 422) {
                const payload = (await response.json()) as { message?: string; errors?: Record<string, string[]> };
                const messages = Object.values(payload.errors ?? {}).flat();

                setErrors(messages.length > 0 ? messages : [payload.message ?? 'Transaksi tidak valid.']);

                return;
            }

            if (!response.ok) {
                setErrors([`Transaksi gagal disimpan (${response.status}). Coba lagi.`]);

                return;
            }

            const saved = (await response.json()) as Receipt;

            setReceipt(saved);
            clearCart();
            setMobileCartOpen(false);
            router.reload({ only: ['products'] });
        } catch {
            setErrors(['Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.']);
        } finally {
            setSubmitting(false);
        }
    }

    const cardClass = 'rounded-xl border border-slate-200 bg-white';
    const currencyInput =
        'h-6 w-14 rounded-md border border-slate-200 bg-white px-1 text-right text-[10px] font-medium text-slate-700 tabular-nums outline-none focus:border-cyan-500';

    return (
        <AppLayout title="Kasir" padded={false}>
            <Head title="Kasir" />

            <div className="grid min-h-0 flex-1 gap-3 lg:grid-cols-[minmax(0,1fr)_336px]">
                <div className="flex min-h-0 flex-col">
                    <div className="relative">
                        <Icon
                            name="search"
                            className="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            ref={searchRef}
                            type="text"
                            value={keyword}
                            onChange={(event) => setKeyword(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' && filtered.length === 1) {
                                    event.preventDefault();
                                    addToCart(filtered[0]);
                                }
                            }}
                            placeholder="Cari produk, SKU, atau kategori..."
                            className="h-9 w-full rounded-lg border border-slate-200 bg-white pr-10 pl-8 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                        />
                        <kbd className="pointer-events-none absolute top-1/2 right-2 hidden -translate-y-1/2 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-400 sm:block">
                            /
                        </kbd>
                    </div>

                    <div className="mt-2 flex items-center gap-1.5 overflow-x-auto pb-0.5">
                        <button
                            type="button"
                            onClick={() => setActiveCategory('all')}
                            className={`shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition ${
                                activeCategory === 'all'
                                    ? 'border-cyan-500 bg-cyan-50 text-cyan-700'
                                    : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'
                            }`}
                        >
                            Semua
                        </button>
                        {categories.map((category) => (
                            <button
                                key={category}
                                type="button"
                                onClick={() => setActiveCategory(category)}
                                className={`shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition ${
                                    activeCategory === category
                                        ? 'border-cyan-500 bg-cyan-50 text-cyan-700'
                                        : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'
                                }`}
                            >
                                {category}
                            </button>
                        ))}
                    </div>

                    <div className="mt-2.5 min-h-0 flex-1 overflow-y-auto pr-0.5">
                        {products.length === 0 ? (
                            <div className="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
                                <div className="text-center">
                                    <Icon name="box" className="mx-auto block h-7 w-7 text-slate-300" />
                                    <p className="mt-2 text-xs font-medium text-slate-600">Belum ada produk aktif</p>
                                </div>
                            </div>
                        ) : filtered.length === 0 ? (
                            <div className="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
                                <div className="text-center">
                                    <Icon name="search" className="mx-auto block h-7 w-7 text-slate-300" />
                                    <p className="mt-2 text-xs font-medium text-slate-600">
                                        Tidak ada produk yang cocok
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-slate-400">
                                        Coba kata kunci lain, mis. "{keyword}"
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <div className="grid grid-cols-2 gap-2.5 pb-1 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                                {filtered.map((product) => {
                                    const qty = cartQty(product.id);
                                    const soldOut = product.stock <= 0;

                                    return (
                                        <button
                                            key={product.id}
                                            type="button"
                                            disabled={soldOut}
                                            onClick={() => addToCart(product)}
                                            className={`group relative rounded-xl border p-3 text-left transition duration-150 ${
                                                soldOut
                                                    ? 'cursor-not-allowed border-dashed border-slate-200 bg-slate-50/70 opacity-70'
                                                    : 'border-slate-200 bg-white hover:-translate-y-0.5 hover:border-cyan-300 hover:shadow-[0_2px_4px_rgba(15,23,42,0.04),0_16px_30px_-18px_rgba(8,145,178,0.35)]'
                                            }`}
                                        >
                                            <span
                                                className={`absolute top-2.5 right-2.5 rounded-full px-1.5 py-0.5 text-[10px] leading-none font-semibold ${
                                                    soldOut
                                                        ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200'
                                                        : product.stock <= 5
                                                          ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'
                                                          : 'bg-slate-100 text-slate-500'
                                                }`}
                                            >
                                                {soldOut ? 'Habis' : `Stok ${product.stock}`}
                                            </span>

                                            <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-sm font-semibold text-cyan-700">
                                                {product.name.slice(0, 1).toUpperCase()}
                                            </div>

                                            <p
                                                className="mt-2.5 truncate text-[13px] font-medium text-slate-800"
                                                title={product.name}
                                            >
                                                {product.name}
                                            </p>
                                            <p className="truncate text-[10px] text-slate-400">
                                                {product.category ?? product.sku}
                                            </p>

                                            <div className="mt-1.5 flex items-center justify-between gap-2">
                                                <p className="text-sm font-semibold text-slate-900 tabular-nums">
                                                    {rupiah(product.price)}
                                                </p>
                                                <span
                                                    className={`flex h-6 min-w-6 items-center justify-center rounded-lg px-1 text-[11px] font-bold transition ${
                                                        qty > 0
                                                            ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.8)]'
                                                            : soldOut
                                                              ? 'border border-slate-200 bg-white text-slate-300'
                                                              : 'border border-slate-200 bg-white text-slate-400 group-hover:border-cyan-400 group-hover:text-cyan-600'
                                                    }`}
                                                >
                                                    {qty > 0 ? qty : '+'}
                                                </span>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </div>

                {mobileCartOpen && (
                    <div
                        className="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-sm lg:hidden"
                        onClick={() => setMobileCartOpen(false)}
                    />
                )}

                <div
                    className={`fixed inset-y-0 right-0 z-40 w-[88%] max-w-sm bg-slate-50 p-3 transition-transform duration-300 lg:static lg:z-auto lg:w-auto lg:max-w-none lg:bg-transparent lg:p-0 lg:transition-none ${
                        mobileCartOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'
                    }`}
                >
                    <div className={`${cardClass} flex h-full w-full flex-col overflow-hidden`}>
                        <div className="flex items-center justify-between border-b border-slate-100 px-3.5 py-2.5">
                            <div className="flex items-center gap-2">
                                <span className="relative text-slate-600">
                                    <Icon name="cart" className="h-4 w-4" />
                                    {itemCount > 0 && (
                                        <span className="absolute -top-1.5 -right-2 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-cyan-600 px-1 text-[9px] leading-none font-bold text-white">
                                            {itemCount}
                                        </span>
                                    )}
                                </span>
                                <span className="text-[13px] font-semibold text-slate-800">Keranjang</span>
                            </div>

                            <div className="flex items-center gap-1">
                                {cart.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={clearCart}
                                        title="Kosongkan keranjang"
                                        className="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-rose-600"
                                    >
                                        <Icon name="trash" className="h-3.5 w-3.5" />
                                    </button>
                                )}
                                <button
                                    type="button"
                                    title="Tutup"
                                    onClick={() => setMobileCartOpen(false)}
                                    className="flex h-7 w-7 items-center justify-center rounded-md text-xs text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 lg:hidden"
                                >
                                    ×
                                </button>
                            </div>
                        </div>

                        {cart.length === 0 ? (
                            <div className="flex flex-1 flex-col items-center justify-center gap-1.5 p-6 text-center">
                                <Icon name="cart" className="h-8 w-8 text-slate-300" />
                                <p className="text-xs font-medium text-slate-400">Pilih produk untuk mulai transaksi</p>
                            </div>
                        ) : (
                            <div className="min-h-0 flex-1 space-y-1.5 overflow-y-auto px-2.5 py-2">
                                {cart.map((item) => (
                                    <div
                                        key={item.productId}
                                        className="rounded-lg border border-slate-100 bg-slate-50/70 p-1.5"
                                    >
                                        <div className="flex items-center gap-2">
                                            <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-[11px] font-semibold text-slate-600">
                                                {item.name.slice(0, 1).toUpperCase()}
                                            </div>
                                            <div className="min-w-0 flex-1 leading-tight">
                                                <p className="truncate text-xs font-medium text-slate-800">
                                                    {item.name}
                                                </p>
                                                <p className="text-[10px] text-slate-400 tabular-nums">
                                                    {rupiah(item.price)}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-1">
                                                <button
                                                    type="button"
                                                    onClick={() => changeQty(item, -1)}
                                                    className="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
                                                >
                                                    <Icon name="minus" className="h-3 w-3" />
                                                </button>
                                                <span className="w-5 text-center text-xs font-semibold text-slate-800 tabular-nums">
                                                    {item.qty}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => changeQty(item, 1)}
                                                    className="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
                                                >
                                                    <Icon name="plus" className="h-3 w-3" />
                                                </button>
                                            </div>
                                        </div>
                                        <div className="mt-1 flex items-center justify-between gap-1.5 pl-9">
                                            <span className="text-[10px] text-slate-400 tabular-nums">
                                                Netto{' '}
                                                <span className="font-medium text-slate-600">
                                                    {rupiah(lineTotal(item) - lineDiscount(item))}
                                                </span>
                                            </span>
                                            <div className="flex items-center gap-1">
                                                <span className="text-[10px] text-slate-400">Diskon</span>
                                                <input
                                                    type="text"
                                                    inputMode="numeric"
                                                    placeholder="0"
                                                    value={item.discountValue || ''}
                                                    onChange={(event) =>
                                                        updateItem(item.productId, {
                                                            discountValue: Math.max(
                                                                Number(event.target.value.replace(/[^0-9]/g, '')) || 0,
                                                                0,
                                                            ),
                                                        })
                                                    }
                                                    className={currencyInput}
                                                />
                                                <button
                                                    type="button"
                                                    title="Ganti mode diskon item (Rp / %)"
                                                    onClick={() =>
                                                        updateItem(item.productId, {
                                                            discountMode:
                                                                item.discountMode === 'nominal' ? 'percent' : 'nominal',
                                                        })
                                                    }
                                                    className="h-6 min-w-6 rounded-md border border-slate-200 bg-slate-50 px-1 text-[9px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                                >
                                                    {item.discountMode === 'nominal' ? 'Rp' : '%'}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="border-t border-slate-100 px-3.5 py-3">
                            <div className="space-y-1 border-b border-slate-100 pb-2.5">
                                <div className="flex items-center justify-between">
                                    <span className="text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                        Subtotal
                                    </span>
                                    <span className="text-xs font-semibold text-slate-700 tabular-nums">
                                        {rupiah(subtotal)}
                                    </span>
                                </div>
                                {itemDiscountTotal > 0 && (
                                    <div className="flex items-center justify-between">
                                        <span className="text-[10px] font-medium text-slate-400">
                                            Setelah diskon item
                                        </span>
                                        <span className="text-[11px] font-semibold text-slate-600 tabular-nums">
                                            {rupiah(netSubtotal)}
                                        </span>
                                    </div>
                                )}

                                <div
                                    className={`grid grid-cols-2 gap-2 pt-1 ${cart.length === 0 ? 'pointer-events-none opacity-50' : ''}`}
                                >
                                    <div>
                                        <label className="mb-0.5 block text-[10px] font-medium text-slate-500">
                                            Diskon transaksi
                                        </label>
                                        <div className="flex gap-1">
                                            <input
                                                type="text"
                                                inputMode="numeric"
                                                placeholder="0"
                                                value={discountValue || ''}
                                                onChange={(event) =>
                                                    setDiscountValue(
                                                        Number(event.target.value.replace(/[^0-9]/g, '')) || 0,
                                                    )
                                                }
                                                className="h-7 w-full rounded-md border border-slate-200 bg-white px-1.5 text-right text-[11px] font-medium text-slate-800 tabular-nums outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                                            />
                                            <button
                                                type="button"
                                                title="Ganti mode diskon (Rp / %)"
                                                onClick={() =>
                                                    setDiscountMode(discountMode === 'nominal' ? 'percent' : 'nominal')
                                                }
                                                className="h-7 min-w-8 rounded-md border border-slate-200 bg-slate-50 px-1.5 text-[10px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                            >
                                                {discountMode === 'nominal' ? 'Rp' : '%'}
                                            </button>
                                        </div>
                                    </div>
                                    <div>
                                        <label className="mb-0.5 block text-[10px] font-medium text-slate-500">
                                            PPN (%)
                                        </label>
                                        <input
                                            type="number"
                                            min={0}
                                            max={100}
                                            step={0.1}
                                            value={taxRate}
                                            onChange={(event) =>
                                                setTaxRate(Math.min(Math.max(Number(event.target.value) || 0, 0), 100))
                                            }
                                            className="h-7 w-full rounded-md border border-slate-200 bg-white px-1.5 text-right text-[11px] font-medium text-slate-800 tabular-nums outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                                        />
                                    </div>
                                </div>

                                {itemDiscountTotal > 0 && (
                                    <div className="flex justify-between text-[11px] font-medium text-rose-600">
                                        <span>Diskon item</span>
                                        <span className="tabular-nums">- {rupiah(itemDiscountTotal)}</span>
                                    </div>
                                )}
                                {transactionDiscount > 0 && (
                                    <div className="flex justify-between text-[11px] font-medium text-rose-600">
                                        <span>Diskon{discountMode === 'percent' && <> ({discountValue}%)</>}</span>
                                        <span className="tabular-nums">- {rupiah(transactionDiscount)}</span>
                                    </div>
                                )}
                                {tax > 0 && (
                                    <div className="flex justify-between text-[11px] font-medium text-slate-500">
                                        <span>PPN {taxRate}%</span>
                                        <span className="tabular-nums">{rupiah(tax)}</span>
                                    </div>
                                )}
                            </div>

                            <div className="mt-2 flex items-center justify-between">
                                <span className="text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                    Total
                                </span>
                                <span className="text-base font-semibold text-slate-900 tabular-nums">
                                    {rupiah(total)}
                                </span>
                            </div>

                            <div
                                className={`mt-2 space-y-1.5 ${cart.length === 0 ? 'pointer-events-none opacity-50' : ''}`}
                            >
                                {payments.map((payment, index) => (
                                    <div key={index} className="rounded-lg border border-slate-200 bg-slate-50/70 p-2">
                                        <div className="flex items-center gap-1.5">
                                            <select
                                                value={payment.method}
                                                onChange={(event) =>
                                                    updatePayment(index, { method: event.target.value })
                                                }
                                                className="h-7 min-w-0 flex-1 rounded-md border border-slate-200 bg-white px-1.5 text-[11px] font-medium text-slate-700 outline-none focus:border-cyan-500"
                                            >
                                                {paymentMethods.map((method) => (
                                                    <option key={method.value} value={method.value}>
                                                        {method.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <div className="flex items-center gap-1">
                                                <span className="text-[10px] font-medium text-slate-400">Rp</span>
                                                <input
                                                    type="text"
                                                    inputMode="numeric"
                                                    placeholder="0"
                                                    disabled={payments.length === 1 && payment.method !== 'cash'}
                                                    value={paymentAmount(payment) || ''}
                                                    onChange={(event) =>
                                                        updatePayment(index, {
                                                            amount:
                                                                Number(event.target.value.replace(/[^0-9]/g, '')) || 0,
                                                        })
                                                    }
                                                    className="h-7 w-24 rounded-md border border-slate-200 bg-white px-2 text-right text-[12px] font-semibold text-slate-900 tabular-nums outline-none transition focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15 disabled:bg-slate-50 disabled:text-slate-500"
                                                />
                                            </div>
                                            {payments.length > 1 && (
                                                <button
                                                    type="button"
                                                    onClick={() => removePayment(index)}
                                                    title="Hapus metode pembayaran"
                                                    className="flex h-7 w-6 shrink-0 items-center justify-center rounded-md text-sm text-slate-400 transition hover:bg-white hover:text-rose-600"
                                                >
                                                    ×
                                                </button>
                                            )}
                                        </div>

                                        {payments.length === 1 && payment.method === 'cash' && (
                                            <div className="mt-1.5 grid grid-cols-5 gap-1">
                                                <button
                                                    type="button"
                                                    disabled={cart.length === 0}
                                                    onClick={() => updatePayment(index, { amount: total })}
                                                    className="h-7 rounded-md border border-cyan-600 bg-cyan-600 px-0.5 text-[10px] font-semibold text-white transition hover:bg-cyan-700 disabled:cursor-not-allowed disabled:opacity-40"
                                                >
                                                    Pas
                                                </button>
                                                {quickCash.map((money) => (
                                                    <button
                                                        key={money}
                                                        type="button"
                                                        onClick={() =>
                                                            updatePayment(index, {
                                                                amount: (payment.amount || 0) + money,
                                                            })
                                                        }
                                                        className="h-7 rounded-md border border-slate-200 bg-white px-0.5 text-[10px] font-medium text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                                    >
                                                        +{number(money)}
                                                    </button>
                                                ))}
                                            </div>
                                        )}

                                        {payments.length === 1 && payment.method !== 'cash' && (
                                            <p className="mt-1.5 text-[10px] text-slate-500">
                                                Non-tunai: uang pas sebesar total.
                                            </p>
                                        )}
                                    </div>
                                ))}

                                <button
                                    type="button"
                                    onClick={addPayment}
                                    className="h-7 w-full rounded-md border border-dashed border-slate-300 bg-white text-[10px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                >
                                    + Tambah pembayaran (split)
                                </button>
                            </div>

                            {cart.length > 0 && nonCashTotal > total && (
                                <div className="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700">
                                    Pembayaran non-tunai melebihi total belanja.
                                </div>
                            )}
                            {cart.length > 0 && nonCashTotal <= total && paidTotal > 0 && paidTotal < total && (
                                <div className="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700">
                                    Kurang {rupiah(total - paidTotal)}
                                </div>
                            )}
                            {cart.length > 0 && paidTotal >= total && nonCashTotal <= total && (
                                <div className="mt-2 flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-2">
                                    <span className="text-[11px] font-semibold tracking-wide text-emerald-700 uppercase">
                                        {change > 0 ? 'Kembalian' : 'Uang pas'}
                                    </span>
                                    <span className="text-[13px] font-semibold text-emerald-700 tabular-nums">
                                        {rupiah(change)}
                                    </span>
                                </div>
                            )}

                            {errors.length > 0 && (
                                <ul className="mt-2 space-y-0.5 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-[10px] font-medium text-rose-700">
                                    {errors.map((message) => (
                                        <li key={message}>{message}</li>
                                    ))}
                                </ul>
                            )}

                            <button
                                type="button"
                                onClick={submit}
                                disabled={!canSubmit || submitting}
                                className={`mt-2.5 flex h-10 w-full items-center justify-center gap-2 rounded-xl text-[13px] font-semibold transition ${
                                    canSubmit && !submitting
                                        ? 'bg-cyan-600 text-white shadow-[0_2px_4px_rgba(8,145,178,0.25),0_12px_20px_-12px_rgba(8,145,178,0.6)] hover:bg-cyan-700'
                                        : 'cursor-not-allowed bg-slate-200 text-slate-400'
                                }`}
                            >
                                {submitting ? 'Memproses...' : 'Bayar'}
                            </button>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    onClick={() => setMobileCartOpen(true)}
                    className="fixed right-3 bottom-16 z-20 flex h-11 w-11 items-center justify-center rounded-full bg-cyan-600 text-white shadow-lg shadow-cyan-600/25 lg:hidden"
                >
                    <span className="relative">
                        <Icon name="cart" className="h-5 w-5" />
                        {itemCount > 0 && (
                            <span className="absolute -top-1.5 -right-2 flex h-4 min-w-4 items-center justify-center rounded-full bg-white px-1 text-[10px] font-bold text-cyan-600">
                                {itemCount}
                            </span>
                        )}
                    </span>
                </button>
            </div>

            {receipt && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-sm">
                    <div className="w-full max-w-[320px] overflow-hidden rounded-xl bg-white shadow-xl">
                        <div className="p-4">
                            <div className="text-center">
                                <span className="mx-auto flex h-9 w-9 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                    <Icon name="check" className="h-4 w-4" />
                                </span>
                                <h2 className="mt-2 text-[13px] font-semibold tracking-tight text-slate-900">
                                    Transaksi Berhasil
                                </h2>
                                <p className="mt-0.5 text-[11px] text-slate-400">Struk pembayaran</p>
                            </div>

                            <div className="mt-3 flex justify-between font-mono text-[10px] text-slate-400">
                                <span>No: {receipt.receipt_no}</span>
                                <span>{receipt.date}</span>
                            </div>
                            <hr className="my-2 border-dashed border-slate-200" />

                            <table className="w-full text-[11px]">
                                <tbody className="text-slate-600">
                                    {receipt.items.map((item, index) => (
                                        <tr key={index} className="align-top">
                                            <td className="py-1">
                                                <span className="font-medium text-slate-800">{item.name}</span>
                                                <br />
                                                <small className="text-slate-400 tabular-nums">
                                                    {rupiah(item.price)} x {item.qty}
                                                </small>
                                                {item.discount > 0 && (
                                                    <div>
                                                        <small className="text-rose-500 tabular-nums">
                                                            Diskon - {rupiah(item.discount)}
                                                        </small>
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-1 text-right whitespace-nowrap tabular-nums">
                                                {rupiah(item.net_subtotal)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            <hr className="my-2 border-dashed border-slate-200" />

                            <div className="space-y-1 text-[11px] font-medium text-slate-600">
                                <div className="flex justify-between">
                                    <span>Subtotal</span>
                                    <span className="tabular-nums">{rupiah(receipt.subtotal)}</span>
                                </div>
                                {receipt.discount > 0 && (
                                    <div className="flex justify-between text-rose-600">
                                        <span>Total diskon</span>
                                        <span className="tabular-nums">- {rupiah(receipt.discount)}</span>
                                    </div>
                                )}
                                {receipt.tax > 0 && (
                                    <div className="flex justify-between">
                                        <span>PPN {receipt.tax_rate}%</span>
                                        <span className="tabular-nums">{rupiah(receipt.tax)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t border-dashed border-slate-200 pt-1">
                                    <span>Total</span>
                                    <span className="tabular-nums">{rupiah(receipt.total)}</span>
                                </div>
                                {receipt.payments.length > 1 ? (
                                    receipt.payments.map((payment, index) => (
                                        <div key={index} className="flex justify-between">
                                            <span>{payment.method_label}</span>
                                            <span className="tabular-nums">{rupiah(payment.amount)}</span>
                                        </div>
                                    ))
                                ) : (
                                    <div className="flex justify-between">
                                        <span>{receipt.payment_method_label}</span>
                                        <span className="tabular-nums">{rupiah(receipt.cash)}</span>
                                    </div>
                                )}
                                {receipt.change > 0 && (
                                    <div className="flex justify-between text-xs font-semibold text-emerald-700">
                                        <span>Kembalian</span>
                                        <span className="tabular-nums">{rupiah(receipt.change)}</span>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="flex gap-2 p-4 pt-0">
                            <a
                                href={receipt.receipt_url}
                                target="_blank"
                                rel="noopener"
                                className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                            >
                                <Icon name="printer" className="h-3.5 w-3.5" /> Cetak Struk
                            </a>
                            <button
                                type="button"
                                onClick={() => {
                                    setReceipt(null);
                                    setMobileCartOpen(false);
                                }}
                                className="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700"
                            >
                                Transaksi Baru
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
