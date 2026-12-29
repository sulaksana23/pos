import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

import BottomSheet from '../../components/BottomSheet';
import Icon from '../../components/Icon';
import ProductImage from '../../components/ProductImage';
import { echo, echoConnected } from '../../echo';
import { number, rupiah } from '../../lib/format';
import { errorMessage, getJson, postJson } from '../../lib/http';

type Option = { id: number; name: string; price: number };
type Group = { id: number; name: string; is_multiple: boolean; is_required: boolean; options: Option[] };
type Product = {
    id: number;
    name: string;
    category: string | null;
    image: string | null;
    price: number;
    stock: number;
    modifier_groups: Group[];
};

const fallbackArt: Record<string, { tone: string; emoji: string }> = {
    Minuman: { tone: 'from-sky-400 to-cyan-500', emoji: '🥤' },
    Makanan: { tone: 'from-amber-400 to-orange-500', emoji: '🍽️' },
    Camilan: { tone: 'from-yellow-400 to-amber-500', emoji: '🍿' },
};
type BillItem = {
    id: number;
    product_id: number;
    name: string;
    price: number;
    qty: number;
    discount: number;
    note: string | null;
    modifier_ids: number[];
    modifiers: string | null;
};
type TimelineStep = { key: string; label: string; description: string; at: string | null; done: boolean };
type Bill = {
    id: number;
    code: string;
    label: string;
    total: number;
    items_count: number;
    updated_at: string;
    items: BillItem[];
    status_key: string;
    status_label: string;
    status_hint: string;
    status_step: number;
    status_time: string | null;
    queue_ahead: number;
    timeline: TimelineStep[];
    payment: { status: 'pending' | 'paid'; amount: number; qr_svg: string | null } | null;
};
type CartLine = {
    key: string;
    productId: number;
    name: string;
    price: number;
    qty: number;
    note: string;
    modifierIds: number[];
    modifierLabel: string | null;
};

export default function Show({
    table,
    storeUrl,
    statusUrl,
    cancelUrl,
    payUrl,
    products,
    existingBill: initialBill,
}: {
    table: { id: number; number: string; label: string };
    storeUrl: string;
    statusUrl: string;
    cancelUrl: string;
    /** Null while the shop has no online QRIS. */
    payUrl: string | null;
    products: Product[];
    existingBill: Bill | null;
}) {
    const [bill, setBill] = useState<Bill | null>(initialBill);
    const [paid, setPaid] = useState(false);
    const [cart, setCart] = useState<CartLine[]>([]);
    const [keyword, setKeyword] = useState('');
    const [category, setCategory] = useState('all');
    const [customerName, setCustomerName] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<string[]>([]);
    const [submitting, setSubmitting] = useState(false);
    const [picking, setPicking] = useState<Product | null>(null);
    const [selection, setSelection] = useState<Record<number, number[]>>({});
    const [lineNote, setLineNote] = useState('');
    const [paying, setPaying] = useState(false);

    const hasBill = bill !== null;
    const awaitingPayment = bill?.payment?.status === 'pending';

    useEffect(() => {
        if (!hasBill) return;

        let lastPolledAt = 0;
        let polling = false;

        async function pollStatus() {
            if (polling) return;

            polling = true;
            lastPolledAt = Date.now();

            try {
                const result = await getJson<{ open_bill: Bill | null; paid: boolean }>(statusUrl);
                if (!result.ok) return;
                setBill(result.data.open_bill);
                if (!result.data.open_bill && result.data.paid) setPaid(true);
            } finally {
                polling = false;
            }
        }

        // Fallback polling: every 5 seconds, or every 30 while the WebSocket is connected.
        const timer = window.setInterval(() => {
            if (document.hidden) return;

            // Payments aren't announced over the WebSocket, so a code on screen keeps the quick pace.
            const interval = echoConnected() && !awaitingPayment ? 30000 : 5000;

            if (Date.now() - lastPolledAt >= interval - 500) {
                void pollStatus();
            }
        }, 5000);

        const match = /\/order\/([^/]+)\/status/.exec(new URL(statusUrl, window.location.href).pathname);
        const channelName = match ? `self-order.${match[1]}` : null;
        const channel = channelName ? echo?.channel(channelName) : null;
        channel?.listen('.status.changed', () => {
            void pollStatus();
        });

        return () => {
            window.clearInterval(timer);
            if (channelName) echo?.leaveChannel(channelName);
        };
    }, [hasBill, awaitingPayment, statusUrl]);

    const categories = useMemo(() => {
        const found = new Set<string>();
        for (const product of products) if (product.category) found.add(product.category);
        return [...found].sort();
    }, [products]);

    const filtered = useMemo(() => {
        const term = keyword.trim().toLowerCase();
        return products.filter((product) => {
            const inCategory = category === 'all' || product.category === category;
            const matches = term === '' || product.name.toLowerCase().includes(term);
            return inCategory && matches;
        });
    }, [products, keyword, category]);

    const total = cart.reduce((sum, line) => sum + line.price * line.qty, 0);
    const itemCount = cart.reduce((sum, line) => sum + line.qty, 0);

    function selectionExtra(product: Product): number {
        let extra = 0;
        for (const group of product.modifier_groups) {
            for (const id of selection[group.id] ?? []) {
                const option = group.options.find((candidate) => candidate.id === id);
                if (option) extra += option.price;
            }
        }
        return extra;
    }

    function selectionLabel(product: Product): string | null {
        const names: string[] = [];
        for (const group of product.modifier_groups) {
            for (const id of selection[group.id] ?? []) {
                const option = group.options.find((candidate) => candidate.id === id);
                if (option) names.push(option.price > 0 ? `${option.name} (+${rupiah(option.price)})` : option.name);
            }
        }
        return names.length > 0 ? names.join(', ') : null;
    }

    function toggleOption(group: Group, option: Option) {
        setSelection((current) => {
            const chosen = current[group.id] ?? [];
            if (group.is_multiple) {
                return {
                    ...current,
                    [group.id]: chosen.includes(option.id)
                        ? chosen.filter((id) => id !== option.id)
                        : [...chosen, option.id],
                };
            }
            return { ...current, [group.id]: chosen.includes(option.id) ? [] : [option.id] };
        });
    }

    function pickProduct(product: Product) {
        if (product.stock <= 0) return;
        if (product.modifier_groups.length > 0) {
            setPicking(product);
            setSelection({});
            setLineNote('');
            return;
        }
        addLine(product, [], null, '');
    }

    function addLine(product: Product, modifierIds: number[], label: string | null, itemNote: string) {
        const extra = label === null ? 0 : selectionExtra(product);
        const key = `${product.id}-${[...modifierIds].sort((a, b) => a - b).join('-')}-${itemNote.trim()}`;
        setErrors([]);
        setCart((current) => {
            const existing = current.find((line) => line.key === key);
            if (existing) {
                return current.map((line) => (line.key === key ? { ...line, qty: line.qty + 1 } : line));
            }
            return [
                ...current,
                {
                    key,
                    productId: product.id,
                    name: product.name,
                    price: product.price + extra,
                    qty: 1,
                    note: itemNote.trim(),
                    modifierIds,
                    modifierLabel: label,
                },
            ];
        });
    }

    function confirmPick() {
        if (!picking) return;
        for (const group of picking.modifier_groups) {
            if (group.is_required && (selection[group.id] ?? []).length === 0) {
                setErrors([`Pilih ${group.name} terlebih dahulu.`]);
                return;
            }
        }
        const ids = Object.values(selection).flat();
        addLine(picking, ids, selectionLabel(picking), lineNote);
        setPicking(null);
        setSelection({});
        setLineNote('');
    }

    function changeQty(key: string, delta: number) {
        setCart((current) =>
            current
                .map((line) => (line.key === key ? { ...line, qty: line.qty + delta } : line))
                .filter((line) => line.qty > 0),
        );
    }

    async function submitOrder() {
        if (cart.length === 0 || submitting) return;
        setSubmitting(true);
        setErrors([]);
        const result = await postJson<{ open_bill?: Bill; message?: string; errors?: Record<string, string[]> }>(
            storeUrl,
            {
                customer_name: customerName.trim() === '' ? null : customerName.trim(),
                note: note.trim() === '' ? null : note.trim(),
                items: cart.map((line) => ({
                    product_id: line.productId,
                    qty: line.qty,
                    note: line.note === '' ? null : line.note,
                    modifier_ids: line.modifierIds,
                })),
            },
        );
        setSubmitting(false);
        if (!result.ok || !result.data.open_bill) {
            setErrors([errorMessage(result.data, 'Pesanan gagal dikirim. Coba lagi.')]);
            return;
        }
        setBill(result.data.open_bill);
        setPaid(false);
        setCart([]);
        setCustomerName('');
        setNote('');
    }

    async function payOrder() {
        if (payUrl === null || paying) return;
        setPaying(true);
        setErrors([]);
        try {
            const result = await postJson<{ open_bill?: Bill }>(payUrl, {});
            if (result.ok && result.data.open_bill) setBill(result.data.open_bill);
            else setErrors([errorMessage(result.data, 'Kode QRIS gagal dibuat. Coba lagi atau bayar di kasir.')]);
        } catch {
            setErrors(['Tidak dapat terhubung ke server.']);
        } finally {
            setPaying(false);
        }
    }

    async function cancelOrder() {
        if (!window.confirm('Batalkan pesanan ini?')) return;
        const result = await postJson<{ message?: string; errors?: Record<string, string[]> }>(cancelUrl, {});
        if (!result.ok) {
            setErrors([errorMessage(result.data, 'Pesanan tidak bisa dibatalkan.')]);
            return;
        }
        setBill(null);
    }

    function startNewOrder() {
        setPaid(false);
        setBill(null);
        setErrors([]);
        window.location.reload();
    }

    return (
        <div className="min-h-screen bg-slate-50 pb-32 text-[13px] text-slate-900">
            <Head title={`Pesan ${table.label}`} />

            <header className="sticky top-0 z-20 border-b border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
                <div className="mx-auto flex max-w-3xl items-center justify-between gap-2">
                    <div>
                        <p className="text-[10px] font-semibold tracking-[0.18em] text-slate-400 uppercase">
                            Pesan Mandiri
                        </p>
                        <h1 className="text-base font-semibold text-slate-900">{table.label}</h1>
                    </div>
                    {bill && (
                        <span className="rounded-full bg-cyan-50 px-2.5 py-1 text-[11px] font-semibold text-cyan-700">
                            {bill.code}
                        </span>
                    )}
                </div>
            </header>

            <main className="mx-auto max-w-3xl px-4 py-4">
                {paid && !bill ? (
                    <div className="rounded-2xl border border-emerald-200 bg-white p-6 text-center">
                        <span className="mx-auto flex size-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                            <Icon name="check" className="size-6" />
                        </span>
                        <h2 className="mt-3 text-base font-semibold text-slate-900">Pesanan sudah dibayar</h2>
                        <p className="mt-1 text-xs text-slate-500">Terima kasih! Selamat menikmati pesanan Anda.</p>
                        <button
                            type="button"
                            onClick={startNewOrder}
                            className="mt-4 h-9 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white hover:bg-cyan-700"
                        >
                            Pesan lagi
                        </button>
                    </div>
                ) : bill ? (
                    <div className="space-y-3">
                        <div className="rounded-2xl border border-slate-200 bg-white p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-[11px] font-semibold tracking-wide text-cyan-600 uppercase">
                                        Status pesanan
                                    </p>
                                    <h2 className="mt-0.5 text-base font-semibold text-slate-900">
                                        {bill.status_label}
                                    </h2>
                                    <p className="page-subtitle">{bill.status_hint}</p>
                                </div>
                                <div className="text-right text-[11px] text-slate-400">
                                    <p>{bill.updated_at}</p>
                                    {bill.status_key === 'pending' && bill.queue_ahead > 0 && (
                                        <p className="mt-0.5 text-amber-600">{bill.queue_ahead} antrian di depan</p>
                                    )}
                                </div>
                            </div>

                            <ol className="mt-4 grid grid-cols-4 gap-2">
                                {bill.timeline.map((step) => (
                                    <li
                                        key={step.key}
                                        className={`rounded-xl border p-2 text-center ${
                                            step.done
                                                ? 'border-cyan-200 bg-cyan-50 text-cyan-800'
                                                : 'border-slate-200 bg-slate-50 text-slate-400'
                                        }`}
                                    >
                                        <span
                                            className={`mx-auto flex size-6 items-center justify-center rounded-full text-[10px] font-bold ${
                                                step.done ? 'bg-cyan-600 text-white' : 'bg-slate-200 text-slate-500'
                                            }`}
                                        >
                                            {step.done ? '✓' : '·'}
                                        </span>
                                        <p className="mt-1 text-[11px] font-semibold">{step.label}</p>
                                        <p className="text-[9px]">{step.at ?? step.description}</p>
                                    </li>
                                ))}
                            </ol>
                        </div>

                        <div className="rounded-2xl border border-slate-200 bg-white p-4">
                            <h3 className="text-xs font-semibold text-slate-700">Pesanan Anda</h3>
                            <ul className="mt-2 space-y-1.5">
                                {bill.items.map((item) => (
                                    <li key={item.id} className="flex justify-between gap-2 text-xs">
                                        <div className="min-w-0">
                                            <p className="font-medium text-slate-800">
                                                {item.qty}× {item.name}
                                            </p>
                                            {item.modifiers && (
                                                <p className="text-[10px] text-cyan-700">{item.modifiers}</p>
                                            )}
                                            {item.note && (
                                                <p className="text-[10px] text-slate-400">Catatan: {item.note}</p>
                                            )}
                                        </div>
                                        <span className="tabular-nums text-slate-600">
                                            {rupiah(item.price * item.qty)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <div className="mt-3 flex justify-between border-t border-slate-100 pt-2 text-sm font-semibold">
                                <span>Total</span>
                                <span className="tabular-nums">{rupiah(bill.total)}</span>
                            </div>
                            <p className="mt-1 text-[10px] text-slate-400">
                                {payUrl
                                    ? 'Bayar di sini dengan QRIS, atau di kasir. Pajak dan promo dihitung saat membayar.'
                                    : 'Bayar di kasir. Pesanan sudah masuk ke dapur.'}
                            </p>

                            {bill.payment?.status === 'pending' && (
                                <div className="mt-3 rounded-xl border border-slate-100 bg-slate-50 p-3 text-center">
                                    <p className="text-[11px] text-slate-500">
                                        Pindai dengan aplikasi bank atau e-wallet
                                    </p>
                                    <div
                                        role="img"
                                        aria-label="Kode QRIS"
                                        className="mx-auto mt-2 w-52 [&>svg]:h-auto [&>svg]:w-full"
                                        dangerouslySetInnerHTML={{ __html: bill.payment.qr_svg ?? '' }}
                                    />
                                    <p className="mt-2 text-lg font-bold text-slate-900 tabular-nums">
                                        {rupiah(bill.payment.amount)}
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                        Menunggu pembayaran. Halaman ini berubah sendiri setelah lunas.
                                    </p>
                                </div>
                            )}
                            {bill.payment?.status === 'paid' && (
                                <p className="mt-3 rounded-xl bg-emerald-50 px-3 py-2 text-[11px] leading-relaxed text-emerald-700">
                                    Pembayaran QRIS {rupiah(bill.payment.amount)} sudah kami terima. Total pesanan
                                    sempat berubah, jadi kasir akan menyelesaikannya.
                                </p>
                            )}
                            {payUrl && !bill.payment && (
                                <button
                                    type="button"
                                    onClick={payOrder}
                                    disabled={paying}
                                    className="mt-3 h-10 w-full rounded-lg bg-cyan-600 text-xs font-semibold text-white hover:bg-cyan-700 disabled:opacity-50"
                                >
                                    {paying ? 'Membuat kode...' : 'Bayar dengan QRIS'}
                                </button>
                            )}

                            {errors.length > 0 && (
                                <ul className="mt-3 space-y-0.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                                    {errors.map((message) => (
                                        <li key={message}>{message}</li>
                                    ))}
                                </ul>
                            )}

                            {bill.status_key === 'pending' && bill.payment?.status !== 'paid' && (
                                <button
                                    type="button"
                                    onClick={cancelOrder}
                                    className="mt-3 h-8 w-full rounded-lg border border-slate-200 text-xs font-semibold text-slate-500 hover:border-rose-300 hover:text-rose-600"
                                >
                                    Batalkan pesanan
                                </button>
                            )}
                        </div>

                        <p className="text-center text-[11px] text-slate-400">
                            Ingin menambah pesanan?{' '}
                            <button
                                type="button"
                                onClick={() => setBill(null)}
                                className="font-semibold text-cyan-700 underline"
                            >
                                Tambah menu lagi
                            </button>
                        </p>
                    </div>
                ) : (
                    <>
                        <div className="sticky top-[61px] z-10 -mx-4 bg-slate-50/90 px-4 py-2 backdrop-blur-md">
                            <div className="relative">
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    value={keyword}
                                    onChange={(event) => setKeyword(event.target.value)}
                                    placeholder="Cari menu..."
                                    className="h-10 w-full card pr-3 pl-9 text-sm outline-none focus:border-cyan-500"
                                />
                            </div>

                            <div className="snap-row -mx-4 mt-2 scroll-px-4 gap-1.5 px-4 pb-1">
                                <button
                                    type="button"
                                    onClick={() => setCategory('all')}
                                    className={`shrink-0 rounded-full border px-3 py-1 text-xs font-medium ${
                                        category === 'all'
                                            ? 'border-cyan-500 bg-cyan-50 text-cyan-700'
                                            : 'border-slate-200 bg-white text-slate-500'
                                    }`}
                                >
                                    Semua
                                </button>
                                {categories.map((option) => (
                                    <button
                                        key={option}
                                        type="button"
                                        onClick={() => setCategory(option)}
                                        className={`shrink-0 rounded-full border px-3 py-1 text-xs font-medium ${
                                            category === option
                                                ? 'border-cyan-500 bg-cyan-50 text-cyan-700'
                                                : 'border-slate-200 bg-white text-slate-500'
                                        }`}
                                    >
                                        {option}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {errors.length > 0 && (
                            <ul className="mt-3 space-y-0.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                                {errors.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        )}

                        <div className="mt-3 grid grid-cols-2 gap-3">
                            {filtered.map((product) => {
                                const soldOut = product.stock <= 0;
                                const inCart = cart
                                    .filter((line) => line.productId === product.id)
                                    .reduce((sum, line) => sum + line.qty, 0);
                                const art = fallbackArt[product.category ?? ''] ?? {
                                    tone: 'from-slate-400 to-slate-500',
                                    emoji: '🍴',
                                };

                                return (
                                    <button
                                        key={product.id}
                                        type="button"
                                        disabled={soldOut}
                                        onClick={() => pickProduct(product)}
                                        className={`flex flex-col overflow-hidden rounded-2xl border bg-white text-left transition ${
                                            soldOut
                                                ? 'cursor-not-allowed border-slate-200 opacity-60'
                                                : 'border-slate-200 hover:-translate-y-0.5 hover:border-cyan-300 hover:shadow-[0_14px_30px_-18px_rgba(8,145,178,0.45)]'
                                        }`}
                                    >
                                        <div className="relative aspect-[4/3] w-full overflow-hidden bg-slate-100">
                                            {product.image ? (
                                                <ProductImage src={product.image} alt={product.name} />
                                            ) : (
                                                <div
                                                    className={`flex size-full items-center justify-center bg-gradient-to-br ${art.tone} text-4xl`}
                                                >
                                                    {art.emoji}
                                                </div>
                                            )}
                                            {soldOut && (
                                                <span className="absolute inset-0 flex items-center justify-center bg-slate-900/55 text-xs font-bold tracking-wide text-white uppercase">
                                                    Habis
                                                </span>
                                            )}
                                            {inCart > 0 && !soldOut && (
                                                <span className="absolute top-2 right-2 flex h-6 min-w-6 items-center justify-center rounded-full bg-cyan-600 px-1.5 text-[11px] font-bold text-white shadow">
                                                    {inCart}
                                                </span>
                                            )}
                                        </div>
                                        <div className="p-2.5">
                                            <p className="line-clamp-2 text-sm leading-snug font-semibold text-slate-800">
                                                {product.name}
                                            </p>
                                            {product.category && (
                                                <p className="mt-0.5 text-[10px] text-slate-400">{product.category}</p>
                                            )}
                                            <div className="mt-1.5 flex items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-slate-900 tabular-nums">
                                                    {rupiah(product.price)}
                                                </span>
                                                <span
                                                    className={`flex size-6 items-center justify-center rounded-lg border text-sm leading-none ${
                                                        inCart > 0
                                                            ? 'border-cyan-600 bg-cyan-600 text-white'
                                                            : 'border-slate-200 text-slate-400'
                                                    }`}
                                                >
                                                    +
                                                </span>
                                            </div>
                                            {product.modifier_groups.length > 0 && (
                                                <p className="mt-1 text-[10px] font-medium text-cyan-600">
                                                    Ada pilihan varian
                                                </p>
                                            )}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </>
                )}
            </main>

            {!bill && cart.length > 0 && (
                <div className="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white p-3 shadow-[0_-8px_24px_rgba(15,23,42,0.08)]">
                    <div className="mx-auto max-w-3xl">
                        <div className="max-h-40 space-y-1.5 overflow-y-auto">
                            {cart.map((line) => (
                                <div key={line.key} className="flex items-center justify-between gap-2 text-xs">
                                    <div className="min-w-0">
                                        <p className="truncate font-medium text-slate-800">
                                            {line.name}
                                            {line.qty > 1 && ` ×${line.qty}`}
                                        </p>
                                        {line.modifierLabel && (
                                            <p className="truncate text-[10px] text-cyan-700">{line.modifierLabel}</p>
                                        )}
                                        {line.note && (
                                            <p className="truncate text-[10px] text-slate-400">Catatan: {line.note}</p>
                                        )}
                                    </div>
                                    <div className="flex shrink-0 items-center gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() => changeQty(line.key, -1)}
                                            className="flex size-6 items-center justify-center rounded-md border border-slate-200 text-slate-500"
                                        >
                                            −
                                        </button>
                                        <span className="w-5 text-center text-xs font-semibold tabular-nums">
                                            {line.qty}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => changeQty(line.key, 1)}
                                            className="flex size-6 items-center justify-center rounded-md border border-slate-200 text-slate-500"
                                        >
                                            +
                                        </button>
                                        <span className="ml-1 w-20 text-right font-semibold tabular-nums">
                                            {rupiah(line.price * line.qty)}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="mt-2 grid grid-cols-2 gap-1.5">
                            <label className="flex flex-col gap-1">
                                <span className="text-[10px] font-semibold tracking-wide text-slate-500 uppercase">
                                    Nama pemesan
                                </span>
                                <input
                                    value={customerName}
                                    onChange={(event) => setCustomerName(event.target.value)}
                                    placeholder="Mis. Budi (opsional)"
                                    maxLength={100}
                                    className="h-8 rounded-lg border border-slate-200 px-2 text-xs outline-none focus:border-cyan-500"
                                />
                            </label>
                            <label className="flex flex-col gap-1">
                                <span className="text-[10px] font-semibold tracking-wide text-slate-500 uppercase">
                                    Catatan pesanan
                                </span>
                                <input
                                    value={note}
                                    onChange={(event) => setNote(event.target.value)}
                                    placeholder="Mis. tanpa es (opsional)"
                                    maxLength={255}
                                    className="h-8 rounded-lg border border-slate-200 px-2 text-xs outline-none focus:border-cyan-500"
                                />
                            </label>
                        </div>

                        <button
                            type="button"
                            onClick={submitOrder}
                            disabled={submitting}
                            className="mt-2 flex h-11 w-full items-center justify-between rounded-xl bg-cyan-600 px-4 text-sm font-semibold text-white shadow-lg shadow-cyan-600/25 transition hover:bg-cyan-700 disabled:opacity-60"
                        >
                            <span>{submitting ? 'Mengirim...' : `Kirim Pesanan · ${number(itemCount)} item`}</span>
                            <span className="tabular-nums">{rupiah(total)}</span>
                        </button>
                    </div>
                </div>
            )}

            {picking && (
                <BottomSheet label={picking.name} onClose={() => setPicking(null)} className="lg:max-w-md">
                    {(close) => (
                        <div className="flex min-h-0 flex-col p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <h3 className="text-sm font-semibold text-slate-900">{picking.name}</h3>
                                    <p className="text-xs text-slate-500">{rupiah(picking.price)}</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={close}
                                    className="flex size-7 items-center justify-center rounded-md text-slate-400 hover:bg-slate-100"
                                >
                                    ×
                                </button>
                            </div>

                            <div className="mt-3 min-h-0 flex-1 space-y-3 overflow-y-auto">
                                {picking.modifier_groups.map((group) => (
                                    <div key={group.id}>
                                        <p className="text-xs font-semibold text-slate-700">
                                            {group.name}
                                            {group.is_required && <span className="text-rose-500"> *</span>}
                                        </p>
                                        <div className="mt-1 space-y-1">
                                            {group.options.map((option) => {
                                                const chosen = (selection[group.id] ?? []).includes(option.id);
                                                return (
                                                    <button
                                                        key={option.id}
                                                        type="button"
                                                        onClick={() => toggleOption(group, option)}
                                                        className={`flex w-full items-center justify-between rounded-lg border px-3 py-2 text-xs ${
                                                            chosen
                                                                ? 'border-cyan-500 bg-cyan-50 text-cyan-800'
                                                                : 'border-slate-200 bg-white text-slate-600'
                                                        }`}
                                                    >
                                                        <span>{option.name}</span>
                                                        {option.price > 0 && (
                                                            <span className="tabular-nums">
                                                                +{rupiah(option.price)}
                                                            </span>
                                                        )}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}

                                <div>
                                    <p className="text-xs font-semibold text-slate-700">Catatan item (opsional)</p>
                                    <input
                                        value={lineNote}
                                        onChange={(event) => setLineNote(event.target.value)}
                                        placeholder="Mis. tanpa es"
                                        maxLength={255}
                                        className="mt-1 h-8 w-full rounded-lg border border-slate-200 px-2 text-xs outline-none focus:border-cyan-500"
                                    />
                                </div>
                            </div>

                            <button
                                type="button"
                                onClick={confirmPick}
                                className="mt-3 h-10 w-full rounded-xl bg-cyan-600 text-sm font-semibold text-white hover:bg-cyan-700"
                            >
                                Tambah · {rupiah(picking.price + selectionExtra(picking))}
                            </button>
                        </div>
                    )}
                </BottomSheet>
            )}
        </div>
    );
}
