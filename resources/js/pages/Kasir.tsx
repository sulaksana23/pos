import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

import BottomSheet, { SheetHandle } from '../components/BottomSheet';
import Icon from '../components/Icon';
import OpenBillsPanel, { type OpenBill } from '../components/OpenBillsPanel';
import ProductImage from '../components/ProductImage';
import PullToRefresh from '../components/PullToRefresh';
import SwipeToRemove from '../components/SwipeToRemove';
import AppLayout from '../layouts/AppLayout';
import { DISPLAY_CHANNEL, type DisplayState } from '../lib/customerDisplay';
import { number, rupiah } from '../lib/format';
import { errorMessage, getJson, postJson } from '../lib/http';
import { keepKasirPage, newClientId, type QueuedSale, readQueue, writeQueue } from '../lib/offlineSales';
import { useSwipeDown } from '../lib/useSwipeDown';
import { receiptMessage, whatsappUrl } from '../lib/whatsapp';
import type { SharedProps } from '../types';

type ModifierOption = { id: number; name: string; price: number };
type ModifierGroup = {
    id: number;
    name: string;
    is_multiple: boolean;
    is_required: boolean;
    options: ModifierOption[];
};
type KasirProduct = {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    image: string | null;
    barcode: string | null;
    price: number;
    wholesale_min_qty: number | null;
    wholesale_price: number | null;
    stock: number;
    has_expired: boolean;
    modifier_groups: ModifierGroup[];
    units: ProductUnit[];
};
type ProductUnit = { id: number; name: string; qty: number; price: number; barcode: string | null };
type OrderTypeOption = { value: string; label: string };
type LoyaltyConfig = { earn_per: number; point_value: number };
type Customer = {
    id: number;
    name: string;
    phone: string | null;
    points: number;
    debt: number;
    credit_limit?: number | null;
};
type VoucherInfo = {
    code: string;
    name: string;
    type: 'nominal' | 'percent';
    value: number;
    min_spend: number;
    max_discount: number | null;
    discount: number;
};
type ReceiptItem = {
    name: string;
    price: number;
    qty: number;
    subtotal: number;
    discount: number;
    note: string | null;
    modifiers: string | null;
    net_subtotal: number;
};
type Receipt = {
    /** Printed from this device; the server hasn't numbered the sale yet. */
    offline?: boolean;
    id?: number;
    receipt_no: string;
    receipt_url: string;
    date: string;
    order_label: string;
    order_note: string | null;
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
    customer: Customer | null;
    points_earned: number;
    points_redeemed: number;
    points_discount: number;
    voucher_code: string | null;
    voucher_discount: number;
    adjustment?: number;
    payments: { method: string; method_label: string; amount: number }[];
};
type CartItem = {
    lineId: string;
    productId: number;
    name: string;
    price: number;
    /** What each unit costs less once the product reaches its wholesale quantity. */
    wholesaleOff: number;
    wholesaleMinQty: number | null;
    stock: number;
    qty: number;
    discountValue: number;
    discountMode: 'nominal' | 'percent';
    modifierIds: number[];
    modifierLabel: string | null;
    note: string;
    /** A pack size sold instead of single units, and how many base units it holds. */
    unitId: number | null;
    unitSize: number;
};
type Payment = {
    method: string;
    amount: number;
    /** QRIS the customer already paid from the table. */
    chargeId?: number;
};
type SalePayload = {
    client_id: string;
    session_key: string;
    expected_total: number;
    sold_at?: string;
    items: {
        product_id: number;
        qty: number;
        discount: number;
        note: string | null;
        modifier_ids: number[];
        unit_id: number | null;
    }[];
    payments: { method: string; amount: number; qris_charge_id: number | null }[];
    discount: number;
    tax_rate: number;
    order_type: string;
    table_number: string | null;
    customer_name: string | null;
    order_note: string | null;
    customer_id: number | null;
    redeem_points: number;
    voucher_code: string | null;
    open_bill_id: number | null;
};
type Queued = QueuedSale<SalePayload, { customer: Customer | null; items: CartItem[] }>;
type SaleAnswer = Receipt & { message?: string; errors?: Record<string, string[]> };
type QrisCharge = { id: number; amount: number; status: 'pending' | 'paid' | 'failed'; qr_svg: string };
type RunningPromotion = {
    name: string;
    kind: 'free_items' | 'percent';
    product_id: number | null;
    category: string | null;
    buy_qty: number;
    free_qty: number;
    percent: number;
};

const paymentMethods = [
    { value: 'cash', label: 'Tunai' },
    { value: 'qris', label: 'QRIS' },
    { value: 'transfer', label: 'Transfer' },
    { value: 'card', label: 'Kartu' },
    { value: 'credit', label: 'Kasbon' },
];
/** After this long without an answer the server counts as out of reach. */
const SALE_TIMEOUT = 20_000;
const quickCash = [5_000, 10_000, 20_000, 50_000];

function wholesaleTerms(product: KasirProduct | undefined): Pick<CartItem, 'wholesaleOff' | 'wholesaleMinQty'> {
    return {
        wholesaleOff: product?.wholesale_price != null ? product.price - product.wholesale_price : 0,
        wholesaleMinQty: product?.wholesale_min_qty ?? null,
    };
}

/** Reprices every line, since a product's lines count together towards its wholesale quantity. */
function withWholesale(cart: CartItem[]): CartItem[] {
    return cart.map((item) => {
        const qty = cart
            .filter((other) => other.productId === item.productId)
            .reduce((sum, other) => sum + other.qty * other.unitSize, 0);
        const applies = item.wholesaleMinQty !== null && qty >= item.wholesaleMinQty;

        return applies ? { ...item, price: item.price - item.wholesaleOff } : item;
    });
}

function lineTotal(item: CartItem): number {
    return item.price * item.qty;
}

/** The same pick checkout makes: the running promotion that takes the most off what is left. */
function promotionOn(
    item: CartItem,
    category: string | null,
    promotions: RunningPromotion[],
): { name: string; amount: number } | null {
    const left = lineTotal(item) - lineDiscount(item);
    let best: { name: string; amount: number } | null = null;

    for (const promotion of promotions) {
        const covers =
            promotion.product_id !== null
                ? promotion.product_id === item.productId
                : promotion.category === null || promotion.category === category;
        if (!covers) continue;

        const raw =
            promotion.kind === 'free_items'
                ? promotion.buy_qty > 0 && promotion.free_qty > 0
                    ? Math.floor(item.qty / (promotion.buy_qty + promotion.free_qty)) * promotion.free_qty * item.price
                    : 0
                : Math.floor((item.price * item.qty * promotion.percent) / 100);
        const amount = Math.min(raw, left);

        if (amount > 0 && (best === null || amount > best.amount)) best = { name: promotion.name, amount };
    }

    return best;
}

function lineDiscount(item: CartItem): number {
    const gross = lineTotal(item);
    return item.discountMode === 'percent'
        ? Math.min(Math.floor((gross * item.discountValue) / 100), gross)
        : Math.min(item.discountValue, gross);
}

function voucherDiscountOn(voucher: VoucherInfo | null, base: number): number {
    if (!voucher) return 0;
    let amount = voucher.type === 'percent' ? Math.round((base * Math.min(voucher.value, 100)) / 100) : voucher.value;
    if (voucher.type === 'percent' && voucher.max_discount) amount = Math.min(amount, voucher.max_discount);
    return Math.max(0, Math.min(base, amount));
}

/** What is left once the sales still waiting on this device are counted. */
function stockAfter(products: KasirProduct[], queue: Queued[]): KasirProduct[] {
    const taken = new Map<number, number>();
    for (const item of queue.flatMap((entry) => entry.cart.items)) {
        taken.set(item.productId, (taken.get(item.productId) ?? 0) + item.qty * item.unitSize);
    }

    return products.map((product) => ({ ...product, stock: product.stock - (taken.get(product.id) ?? 0) }));
}

export default function Kasir({
    products: serverProducts,
    defaultTaxRate,
    orderTypes,
    openBills,
    tables,
    prefill,
    loyalty,
    needsShift,
    promotions,
    qrisEnabled,
    sessionKey,
    popularIds,
    cashRounding,
    maxDiscount,
}: {
    products: KasirProduct[];
    defaultTaxRate: number;
    orderTypes: OrderTypeOption[];
    openBills: OpenBill[];
    tables: { number: string; capacity: number | null }[];
    prefill: { table_number: string | null; customer_name: string | null };
    loyalty: LoyaltyConfig;
    needsShift: boolean;
    promotions: RunningPromotion[];
    qrisEnabled: boolean;
    sessionKey: string;
    /** What this branch sold most lately, best seller first. */
    popularIds: number[];
    cashRounding: number;
    maxDiscount: number;
}) {
    const [queued, setQueued] = useState<Queued[]>(() => readQueue(sessionKey));
    const [queueOpen, setQueueOpen] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const syncingRef = useRef(false);
    const [online, setOnline] = useState(() => navigator.onLine);
    const [notice, setNotice] = useState('');
    /** Kept while the same sale is tried again, so it is never recorded twice. */
    const clientId = useRef<string | null>(null);
    const receiptRef = useRef<HTMLDivElement>(null);
    const products = useMemo(() => stockAfter(serverProducts, queued), [serverProducts, queued]);
    const [keyword, setKeyword] = useState('');
    const [activeCategory, setActiveCategory] = useState('all');
    const { storeName, servesTables } = usePage<SharedProps>().props;
    const [retailCart, setCart] = useState<CartItem[]>([]);
    const cart = useMemo(() => withWholesale(retailCart), [retailCart]);
    const [scanError, setScanError] = useState('');
    const [discountValue, setDiscountValue] = useState(0);
    const [discountMode, setDiscountMode] = useState<'nominal' | 'percent'>('nominal');
    const [taxRate, setTaxRate] = useState(defaultTaxRate);
    const [payments, setPayments] = useState<Payment[]>([{ method: 'cash', amount: 0 }]);
    const [orderType, setOrderType] = useState(servesTables ? 'dine_in' : 'takeaway');
    const [tableNumber, setTableNumber] = useState('');
    const [customerName, setCustomerName] = useState('');
    const [orderNote, setOrderNote] = useState('');
    const [customer, setCustomer] = useState<Customer | null>(null);
    const [customerQuery, setCustomerQuery] = useState('');
    const [customerResults, setCustomerResults] = useState<Customer[]>([]);
    const [customerError, setCustomerError] = useState('');
    const [voucher, setVoucher] = useState<VoucherInfo | null>(null);
    const [voucherCode, setVoucherCode] = useState('');
    const [voucherError, setVoucherError] = useState('');
    const [redeemPoints, setRedeemPoints] = useState(0);
    const [modifierTarget, setModifierTarget] = useState<KasirProduct | null>(null);
    const [modifierSelection, setModifierSelection] = useState<Record<number, number[]>>({});
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);
    const [receipt, setReceipt] = useState<Receipt | null>(null);
    const [mobileCartOpen, setMobileCartOpen] = useState(false);
    const cartSheet = useRef<HTMLDivElement>(null);
    const closeCart = useSwipeDown(cartSheet, () => setMobileCartOpen(false));
    const [removed, setRemoved] = useState<{ item: CartItem; index: number } | null>(null);
    const [openBillId, setOpenBillId] = useState<number | null>(null);
    const [billsOpen, setBillsOpen] = useState(false);
    const [savingBill, setSavingBill] = useState(false);
    const searchRef = useRef<HTMLInputElement>(null);
    const activeBill = openBills.find((bill) => bill.id === openBillId) ?? null;

    useEffect(() => {
        if (prefill.table_number) setTableNumber(prefill.table_number);
        if (prefill.customer_name) setCustomerName(prefill.customer_name);
    }, [prefill.table_number, prefill.customer_name]);

    useEffect(() => {
        function onKeydown(event: KeyboardEvent) {
            const target = event.target as HTMLElement | null;
            const typing =
                target instanceof HTMLInputElement ||
                target instanceof HTMLTextAreaElement ||
                target instanceof HTMLSelectElement;
            const shortcut = event.ctrlKey || event.metaKey || event.altKey;
            if (event.key === '/' && !typing) {
                event.preventDefault();
                searchRef.current?.focus();
            } else if (/^[\w-]$/.test(event.key) && !typing && !shortcut) {
                // Scanners type like a keyboard, so the search box catches a scan from anywhere...
                searchRef.current?.focus();
            }
            if (event.key === 'Escape') {
                setMobileCartOpen(false);
                setModifierTarget(null);
            }
        }
        window.addEventListener('keydown', onKeydown);
        return () => window.removeEventListener('keydown', onKeydown);
    }, []);

    useEffect(() => {
        const term = customerQuery.trim();
        if (term === '' || customer) {
            setCustomerResults([]);
            return;
        }
        const timer = window.setTimeout(async () => {
            const result = await getJson<{ customers: Customer[] }>(`/customers/search?q=${encodeURIComponent(term)}`);
            setCustomerResults(result.ok ? result.data.customers : []);
        }, 300);
        return () => window.clearTimeout(timer);
    }, [customerQuery, customer]);

    const categories = useMemo(() => {
        const found = new Set<string>();
        for (const product of products) if (product.category) found.add(product.category);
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
                (product.barcode ?? '').toLowerCase().includes(term) ||
                (product.category ?? '').toLowerCase().includes(term);
            return inCategory && matches;
        });
    }, [products, keyword, activeCategory]);

    // The page kept for offline use may predate this prop.
    const popular = (popularIds ?? [])
        .map((id) => products.find((product) => product.id === id))
        .filter((product) => product !== undefined && product.stock > 0) as KasirProduct[];
    const showPopular = keyword.trim() === '' && activeCategory === 'all' && popular.length > 1;

    useEffect(() => {
        if (!removed) return;
        const timer = window.setTimeout(() => setRemoved(null), 5000);
        return () => window.clearTimeout(timer);
    }, [removed]);

    const subtotal = cart.reduce((sum, item) => sum + lineTotal(item), 0);
    const categoryOf = (productId: number) => products.find((product) => product.id === productId)?.category ?? null;
    const promotionFor = (item: CartItem) => promotionOn(item, categoryOf(item.productId), promotions);
    const itemDiscountTotal = cart.reduce(
        (sum, item) => sum + lineDiscount(item) + (promotionFor(item)?.amount ?? 0),
        0,
    );
    const netSubtotal = subtotal - itemDiscountTotal;
    const transactionDiscount =
        discountMode === 'percent'
            ? Math.min(Math.floor((netSubtotal * discountValue) / 100), netSubtotal)
            : Math.min(discountValue, netSubtotal);
    const afterTransactionDiscount = netSubtotal - transactionDiscount;
    const voucherShortfall = voucher !== null && afterTransactionDiscount < voucher.min_spend;
    const appliedVoucher = voucherShortfall ? null : voucher;
    const voucherDiscount = voucherDiscountOn(appliedVoucher, afterTransactionDiscount);
    const afterVoucher = afterTransactionDiscount - voucherDiscount;
    const pointValue = loyalty.point_value;
    const maxRedeemablePoints =
        customer && pointValue > 0 ? Math.min(customer.points, Math.floor(afterVoucher / pointValue)) : 0;
    const effectiveRedeemPoints = Math.min(redeemPoints, maxRedeemablePoints);
    const pointsDiscount = effectiveRedeemPoints * pointValue;
    const taxable = afterVoucher - pointsDiscount;
    const tax = Math.round((taxable * taxRate) / 100);
    const cashOnly = payments.every((payment) => payment.method === 'cash');
    const rounding = cashOnly && cashRounding > 0 && taxable + tax > 0 ? (taxable + tax) % cashRounding : 0;
    const total = taxable + tax - rounding;
    const manualDiscount = cart.reduce((sum, item) => sum + lineDiscount(item), 0) + transactionDiscount;
    const discountOverLimit = manualDiscount > 0 && manualDiscount * 100 > subtotal * maxDiscount;
    const itemCount = cart.reduce((sum, item) => sum + item.qty, 0);

    function paymentAmount(payment: Payment): number {
        const exact = payments.length === 1 && payment.method !== 'cash' && payment.chargeId === undefined;
        return exact ? total : payment.amount;
    }

    const paidTotal = payments.reduce((sum, payment) => sum + paymentAmount(payment), 0);
    const nonCashTotal = payments.reduce(
        (sum, payment) => (payment.method === 'cash' ? sum : sum + paymentAmount(payment)),
        0,
    );
    const change = paidTotal - total;

    const [qris, setQris] = useState<QrisCharge | null>(null);
    const [qrisError, setQrisError] = useState('');
    const usesQrisCode =
        qrisEnabled && payments.length === 1 && payments[0].method === 'qris' && payments[0].chargeId === undefined;
    const qrisReady = qris !== null && qris.status === 'paid' && qris.amount === total;

    async function startQris() {
        setQrisError('');
        const result = await postJson<QrisCharge & { message?: string }>('/qris-charges', { amount: total });
        if (result.ok) setQris(result.data);
        else setQrisError(errorMessage(result.data, 'QRIS gagal dibuat. Coba lagi atau pakai metode lain.'));
    }

    useEffect(() => {
        if (qris === null || qris.status !== 'pending') return;
        const timer = window.setInterval(async () => {
            const result = await getJson<QrisCharge>(`/qris-charges/${qris.id}`);
            if (result.ok && result.data.status !== 'pending') setQris(result.data);
        }, 3000);
        return () => window.clearInterval(timer);
    }, [qris]);

    useEffect(() => {
        if (qrisReady && usesQrisCode) void submit();
    }, [qrisReady]);

    const displayChannel = useRef<BroadcastChannel | null>(null);
    useEffect(() => {
        if (typeof BroadcastChannel === 'undefined') return;
        displayChannel.current = new BroadcastChannel(DISPLAY_CHANNEL);
        return () => displayChannel.current?.close();
    }, []);
    useEffect(() => {
        const state: DisplayState = receipt
            ? {
                  kind: 'paid',
                  receiptNo: receipt.receipt_no,
                  total: receipt.total,
                  paid: receipt.cash,
                  change: receipt.change,
              }
            : {
                  kind: 'cart',
                  items: cart.map((item) => {
                      const promotion = promotionFor(item);
                      return {
                          name: item.name,
                          qty: item.qty,
                          total: lineTotal(item) - lineDiscount(item) - (promotion?.amount ?? 0),
                          promotion: promotion?.name ?? null,
                      };
                  }),
                  subtotal,
                  discount: subtotal - taxable + rounding,
                  tax,
                  total,
              };
        displayChannel.current?.postMessage(state);
    });
    const usesCredit = payments.some((payment) => payment.method === 'credit');
    const creditTotal = payments.reduce(
        (sum, payment) => (payment.method === 'credit' ? sum + paymentAmount(payment) : sum),
        0,
    );
    const needsCustomer = usesCredit && customer === null;
    const creditLimit = customer?.credit_limit ?? null;
    const creditOverLimit =
        usesCredit && customer !== null && creditLimit !== null && customer.debt + creditTotal > creditLimit;
    const canSubmit =
        cart.length > 0 &&
        paidTotal >= total &&
        nonCashTotal <= total &&
        !needsCustomer &&
        !discountOverLimit &&
        !creditOverLimit;

    function cartQty(productId: number): number {
        return cart
            .filter((item) => item.productId === productId)
            .reduce((sum, item) => sum + item.qty * item.unitSize, 0);
    }

    function addLine(product: KasirProduct, modifierIds: number[], modifierLabel: string | null, extra: number) {
        const normalized = [...modifierIds].sort((a, b) => a - b);
        const lineId = `${product.id}|${normalized.join(',')}`;
        setErrors([]);
        setScanError('');
        setCart((current) => {
            const existing = current.find((item) => item.lineId === lineId);
            if (existing) {
                const totalQty = current
                    .filter((item) => item.productId === product.id)
                    .reduce((sum, item) => sum + item.qty * item.unitSize, 0);
                if (totalQty >= product.stock) return current;
                return current.map((item) => (item.lineId === lineId ? { ...item, qty: item.qty + 1 } : item));
            }
            return [
                ...current,
                {
                    lineId,
                    productId: product.id,
                    name: product.name,
                    price: product.price + extra,
                    ...wholesaleTerms(product),
                    stock: product.stock,
                    qty: 1,
                    discountValue: 0,
                    discountMode: 'nominal',
                    modifierIds: normalized,
                    modifierLabel,
                    note: '',
                    unitId: null,
                    unitSize: 1,
                },
            ];
        });
    }

    function addUnit(product: KasirProduct, unit: ProductUnit) {
        const lineId = `${product.id}|u${unit.id}`;
        setErrors([]);
        setScanError('');
        setCart((current) => {
            const used = current
                .filter((item) => item.productId === product.id)
                .reduce((sum, item) => sum + item.qty * item.unitSize, 0);
            if (used + unit.qty > product.stock) return current;
            if (current.some((item) => item.lineId === lineId)) {
                return current.map((item) => (item.lineId === lineId ? { ...item, qty: item.qty + 1 } : item));
            }
            return [
                ...current,
                {
                    lineId,
                    productId: product.id,
                    name: `${product.name} (${unit.name})`,
                    price: unit.price,
                    wholesaleOff: 0,
                    wholesaleMinQty: null,
                    stock: product.stock,
                    qty: 1,
                    discountValue: 0,
                    discountMode: 'nominal',
                    modifierIds: [],
                    modifierLabel: null,
                    note: '',
                    unitId: unit.id,
                    unitSize: unit.qty,
                },
            ];
        });
    }

    function pickProduct(product: KasirProduct) {
        if (product.stock <= 0) return;
        if (product.modifier_groups.length > 0) {
            setModifierTarget(product);
            setModifierSelection({});
            return;
        }
        addLine(product, [], null, 0);
    }

    function submitSearch() {
        const code = keyword.trim().toLowerCase();
        if (code === '') return;
        const unitOwner = products.find((product) =>
            product.units.some((unit) => unit.barcode?.toLowerCase() === code),
        );
        const scannedUnit = unitOwner?.units.find((unit) => unit.barcode?.toLowerCase() === code);
        if (unitOwner && scannedUnit) {
            addUnit(unitOwner, scannedUnit);
            setKeyword('');
            return;
        }
        const scanned =
            products.find((product) => product.barcode?.toLowerCase() === code) ??
            products.find((product) => product.sku.toLowerCase() === code);
        const product = scanned ?? (filtered.length === 1 ? filtered[0] : undefined);

        if (!product) {
            setScanError(filtered.length === 0 ? `Barang dengan kode "${keyword.trim()}" tidak ditemukan.` : '');
            if (filtered.length === 0) setKeyword('');
            return;
        }
        if (cartQty(product.id) >= product.stock) {
            setScanError(`Stok ${product.name} tidak cukup (tersisa ${product.stock}).`);
        } else {
            setScanError('');
            pickProduct(product);
        }
        setKeyword('');
    }

    function toggleModifier(group: ModifierGroup, option: ModifierOption) {
        setModifierSelection((current) => {
            const selected = current[group.id] ?? [];
            if (group.is_multiple) {
                return {
                    ...current,
                    [group.id]: selected.includes(option.id)
                        ? selected.filter((id) => id !== option.id)
                        : [...selected, option.id],
                };
            }
            return { ...current, [group.id]: selected.includes(option.id) ? [] : [option.id] };
        });
    }

    function modifierExtra(product: KasirProduct): number {
        let extra = 0;
        for (const group of product.modifier_groups) {
            for (const id of modifierSelection[group.id] ?? []) {
                extra += group.options.find((option) => option.id === id)?.price ?? 0;
            }
        }
        return extra;
    }

    function modifierSelectionValid(product: KasirProduct): boolean {
        return product.modifier_groups.every(
            (group) =>
                !group.is_required || group.options.length === 0 || (modifierSelection[group.id] ?? []).length > 0,
        );
    }

    function confirmModifiers() {
        if (!modifierTarget || !modifierSelectionValid(modifierTarget)) return;
        const ids: number[] = [];
        const names: string[] = [];
        for (const group of modifierTarget.modifier_groups) {
            for (const id of modifierSelection[group.id] ?? []) {
                const option = group.options.find((candidate) => candidate.id === id);
                if (option) {
                    ids.push(option.id);
                    names.push(option.name);
                }
            }
        }
        addLine(modifierTarget, ids, names.length > 0 ? names.join(', ') : null, modifierExtra(modifierTarget));
        setModifierTarget(null);
        setModifierSelection({});
    }

    function changeQty(item: CartItem, delta: number) {
        setCart((current) =>
            current
                .map((line) => {
                    if (line.lineId !== item.lineId) return line;
                    const otherQty = current
                        .filter((other) => other.productId === line.productId && other.lineId !== line.lineId)
                        .reduce((sum, other) => sum + other.qty * other.unitSize, 0);
                    const cap = Math.max(Math.floor((line.stock - otherQty) / line.unitSize), 0);
                    return { ...line, qty: Math.min(Math.max(line.qty + delta, 0), cap) };
                })
                .filter((line) => line.qty > 0),
        );
    }

    function removeItem(item: CartItem) {
        const index = retailCart.findIndex((line) => line.lineId === item.lineId);
        if (index < 0) return;
        setRemoved({ item: retailCart[index], index });
        setCart((current) => current.filter((line) => line.lineId !== item.lineId));
    }

    function undoRemove() {
        if (!removed) return;
        const { item, index } = removed;
        setRemoved(null);
        setCart((current) => {
            const taken = current
                .filter((line) => line.productId === item.productId)
                .reduce((sum, line) => sum + line.qty * line.unitSize, 0);
            const qty = Math.min(item.qty, Math.floor((item.stock - taken) / item.unitSize));
            if (qty < 1 || current.some((line) => line.lineId === item.lineId)) return current;
            return [...current.slice(0, index), { ...item, qty }, ...current.slice(index)];
        });
    }

    function updateItem(lineId: string, patch: Partial<CartItem>) {
        setCart((current) => current.map((item) => (item.lineId === lineId ? { ...item, ...patch } : item)));
    }

    function clearCart() {
        setCart([]);
        setRemoved(null);
        setDiscountValue(0);
        setPayments([{ method: 'cash', amount: 0 }]);
        setErrors([]);
        clientId.current = null;
    }

    function resetSale() {
        clearCart();
        setQris(null);
        setQrisError('');
        setCustomer(null);
        setCustomerQuery('');
        setCustomerResults([]);
        setVoucher(null);
        setVoucherCode('');
        setVoucherError('');
        setRedeemPoints(0);
        setOrderNote('');
        setTableNumber('');
        setCustomerName('');
        setOpenBillId(null);
    }

    function updatePayment(index: number, patch: Partial<Payment>) {
        setPayments((current) =>
            current.map((payment, position) => (position === index ? { ...payment, ...patch } : payment)),
        );
    }

    function addPayment() {
        const paidAtTable = payments.some((payment) => payment.chargeId !== undefined);
        setPayments((current) => [
            ...current,
            paidAtTable ? { method: 'cash', amount: Math.max(total - paidTotal, 0) } : { method: 'qris', amount: 0 },
        ]);
    }

    function removePayment(index: number) {
        setPayments((current) => current.filter((_, position) => position !== index));
    }

    function selectCustomer(next: Customer) {
        setCustomer(next);
        setCustomerQuery('');
        setCustomerResults([]);
        setCustomerError('');
        setRedeemPoints(0);
    }

    async function quickAddCustomer() {
        const name = customerQuery.trim();
        if (name === '') return;
        const result = await postJson<{ customer: Customer; errors?: Record<string, string[]>; message?: string }>(
            '/customers',
            { name },
        );
        if (result.ok) selectCustomer(result.data.customer);
        else setCustomerError(errorMessage(result.data, 'Gagal menambah pelanggan.'));
    }

    async function applyVoucher() {
        const code = voucherCode.trim();
        if (code === '' || cart.length === 0) return;
        const result = await getJson<VoucherInfo & { message?: string }>(
            `/vouchers/check?code=${encodeURIComponent(code)}&spend=${afterTransactionDiscount}`,
        );
        if (result.ok) {
            setVoucher({
                code: result.data.code,
                name: result.data.name,
                type: result.data.type,
                value: result.data.value,
                min_spend: result.data.min_spend,
                max_discount: result.data.max_discount,
                discount: result.data.discount,
            });
            setVoucherCode('');
            setVoucherError('');
        } else {
            setVoucher(null);
            setVoucherError(result.data.message ?? 'Voucher tidak dapat dipakai.');
        }
    }

    function salePayload(): SalePayload {
        clientId.current ??= newClientId();

        return {
            client_id: clientId.current,
            session_key: sessionKey,
            expected_total: total,
            items: cart.map((item) => ({
                product_id: item.productId,
                qty: item.qty,
                discount: lineDiscount(item),
                note: item.note.trim() === '' ? null : item.note.trim(),
                modifier_ids: item.modifierIds,
                unit_id: item.unitId,
            })),
            payments: payments.map((payment) => ({
                method: payment.method,
                amount: paymentAmount(payment),
                qris_charge_id: payment.chargeId ?? (usesQrisCode && qrisReady && qris ? qris.id : null),
            })),
            discount: transactionDiscount,
            tax_rate: taxRate,
            order_type: orderType,
            table_number: tableNumber.trim() === '' ? null : tableNumber.trim(),
            customer_name: customerName.trim() === '' ? null : customerName.trim(),
            order_note: orderNote.trim() === '' ? null : orderNote.trim(),
            customer_id: customer?.id ?? null,
            redeem_points: effectiveRedeemPoints,
            voucher_code: appliedVoucher?.code ?? null,
            open_bill_id: openBillId,
        };
    }

    /** Whatever depends on the server's latest data can't be promised to the customer while offline. */
    const canQueue =
        openBillId === null &&
        appliedVoucher === null &&
        effectiveRedeemPoints === 0 &&
        payments.every(
            (payment) =>
                payment.method !== 'credit' &&
                payment.chargeId === undefined &&
                !(qrisEnabled && payment.method === 'qris'),
        );

    function offlineReceipt(sale: SalePayload, now: Date): Receipt {
        const methods = payments.map((payment) => ({
            method: payment.method,
            method_label: paymentMethods.find((method) => method.value === payment.method)?.label ?? payment.method,
            amount: paymentAmount(payment),
        }));
        const type = orderTypes.find((option) => option.value === orderType)?.label ?? '';

        return {
            offline: true,
            receipt_no: `OFF-${sale.client_id.slice(0, 8).toUpperCase()}`,
            receipt_url: '',
            date: now.toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' }),
            order_label: servesTables
                ? [type, sale.table_number ? `Meja ${sale.table_number}` : '', sale.customer_name ?? '']
                      .filter(Boolean)
                      .join(' · ')
                : (sale.customer_name ?? ''),
            order_note: sale.order_note,
            items: cart.map((item) => {
                const discount = lineDiscount(item) + (promotionFor(item)?.amount ?? 0);
                return {
                    name: item.name,
                    price: item.price,
                    qty: item.qty,
                    subtotal: lineTotal(item),
                    discount,
                    note: item.note.trim() || null,
                    modifiers: item.modifierLabel,
                    net_subtotal: lineTotal(item) - discount,
                };
            }),
            subtotal,
            discount: subtotal - taxable + rounding,
            tax_rate: taxRate,
            tax,
            total,
            cash: paidTotal,
            change,
            payment_method: methods[0].method,
            payment_method_label: methods[0].method_label,
            customer: null,
            points_earned: 0,
            points_redeemed: 0,
            points_discount: 0,
            voucher_code: null,
            voucher_discount: 0,
            adjustment: rounding,
            payments: methods,
        };
    }

    function queueSale(sale: SalePayload) {
        const now = new Date();
        const offline = offlineReceipt(sale, now);

        try {
            writeQueue<SalePayload, Queued['cart']>(sessionKey, [
                ...readQueue<SalePayload, Queued['cart']>(sessionKey),
                {
                    sale: { ...sale, sold_at: now.toISOString() },
                    cart: { customer, items: retailCart },
                    receiptNo: offline.receipt_no,
                    date: offline.date,
                    error: null,
                },
            ]);
        } catch {
            setErrors([
                'Penjualan tidak bisa disimpan di perangkat ini. Jangan tutup halaman; coba lagi setelah tersambung.',
            ]);
            return;
        }

        setQueued(readQueue(sessionKey));
        setReceipt(offline);
        resetSale();
        setMobileCartOpen(false);
    }

    /** Sends the waiting sales one by one. Those the server refuses stay here with its reason. */
    async function syncQueue(retryRefused = false) {
        if (syncingRef.current) return;
        const waiting = readQueue<SalePayload, Queued['cart']>(sessionKey).filter(
            (entry) => retryRefused || entry.error === null,
        );
        if (waiting.length === 0) return;

        syncingRef.current = true;
        setSyncing(true);
        let sent = 0;

        for (const entry of waiting) {
            let result;
            try {
                result = await postJson<SaleAnswer>('/kasir', entry.sale, SALE_TIMEOUT);
            } catch {
                break;
            }
            if (result.status >= 500 || result.status === 429) break;

            const signedOut = result.status === 401 || result.status === 419;
            const error = result.ok
                ? null
                : signedOut
                  ? 'Sesi sudah habis. Masuk lagi lalu buka kasir untuk mengirimnya.'
                  : errorMessage(result.data, 'Ditolak server.');
            if (result.ok) sent++;

            writeQueue(
                sessionKey,
                readQueue<SalePayload, Queued['cart']>(sessionKey).flatMap((row) => {
                    if (row.sale.client_id !== entry.sale.client_id) return [row];
                    return error === null ? [] : [{ ...row, error }];
                }),
            );
            if (signedOut) break;
        }

        syncingRef.current = false;
        setSyncing(false);

        if (sent === 0) {
            setQueued(readQueue(sessionKey));
            return;
        }

        setNotice(`${sent} penjualan offline sudah terkirim.`);
        window.setTimeout(() => setNotice(''), 4000);
        // The queue empties together with the new stock, so counts never jump back up in between.
        router.reload({ only: ['products', 'openBills'], onFinish: () => setQueued(readQueue(sessionKey)) });
    }

    useEffect(() => {
        const goOnline = () => {
            setOnline(true);
            void syncQueue();
            // The network is often only ready a moment after the browser says so.
            window.setTimeout(() => void syncQueue(), 3000);
        };
        const goOffline = () => setOnline(false);
        const keep = () => void keepKasirPage();

        void syncQueue();
        const timer = window.setInterval(() => void syncQueue(), 30_000);
        window.addEventListener('online', goOnline);
        window.addEventListener('offline', goOffline);
        if (document.readyState === 'complete') keep();
        else window.addEventListener('load', keep);

        return () => {
            window.clearInterval(timer);
            window.removeEventListener('online', goOnline);
            window.removeEventListener('offline', goOffline);
            window.removeEventListener('load', keep);
        };
    }, [sessionKey]);

    function dropQueued(entry: Queued): Queued[] {
        const rest = readQueue<SalePayload, Queued['cart']>(sessionKey).filter(
            (row) => row.sale.client_id !== entry.sale.client_id,
        );
        writeQueue(sessionKey, rest);
        setQueued(rest);

        return rest;
    }

    function deleteQueued(entry: Queued) {
        const question = `Hapus penjualan ${entry.receiptNo} senilai ${rupiah(entry.sale.expected_total)}? Penjualan ini tidak akan pernah tercatat.`;
        if (window.confirm(question)) dropQueued(entry);
    }

    /** Puts a waiting sale back in the cart, at today's prices, so it can be corrected and saved again. */
    function reopenQueued(entry: Queued) {
        if (cart.length > 0) {
            window.alert('Selesaikan atau kosongkan keranjang dulu.');
            return;
        }

        const available = stockAfter(serverProducts, dropQueued(entry));
        resetSale();
        setCart(
            entry.cart.items.map((item) => {
                const product = available.find((candidate) => candidate.id === item.productId);
                return {
                    ...item,
                    price: retailPrice({
                        product_id: item.productId,
                        price: item.price,
                        unit_id: item.unitId,
                        modifier_ids: item.modifierIds,
                    }),
                    ...wholesaleTerms(item.unitId === null ? product : undefined),
                    stock: product?.stock ?? item.stock,
                };
            }),
        );
        setPayments(entry.sale.payments.map(({ method, amount }) => ({ method, amount })));
        setCustomer(entry.cart.customer);
        setDiscountMode('nominal');
        setDiscountValue(entry.sale.discount);
        setTaxRate(entry.sale.tax_rate);
        setOrderType(entry.sale.order_type);
        setTableNumber(entry.sale.table_number ?? '');
        setCustomerName(entry.sale.customer_name ?? '');
        setOrderNote(entry.sale.order_note ?? '');
        setQueueOpen(false);
        setMobileCartOpen(true);
    }

    function printOfflineReceipt() {
        const page = window.open('', '_blank', 'width=360,height=640');
        if (!page || !receiptRef.current) return;
        page.document.title = receipt?.receipt_no ?? 'Struk';
        page.document.body.innerHTML =
            '<style>body{font:12px monospace;max-width:72mm;margin:0 auto}svg{display:none}.flex{display:flex;justify-content:space-between}table{width:100%}td:last-child{text-align:right}</style>';
        page.document.body.append(page.document.importNode(receiptRef.current, true));
        page.print();
    }

    async function submit() {
        if (!canSubmit || submitting) return;
        setSubmitting(true);
        setErrors([]);
        const sale = salePayload();
        try {
            const result = await postJson<SaleAnswer>('/kasir', sale, SALE_TIMEOUT);
            if (result.status === 422) {
                const messages = result.data.errors ? Object.values(result.data.errors).flat() : [];
                setErrors(messages.length > 0 ? messages : [result.data.message ?? 'Transaksi tidak valid.']);
                return;
            }
            if (!result.ok) {
                setErrors([`Transaksi gagal disimpan (${result.status}). Coba lagi.`]);
                return;
            }
            setReceipt(result.data);
            resetSale();
            setMobileCartOpen(false);
            router.reload({ only: ['products', 'openBills'] });
        } catch {
            if (canQueue) queueSale(sale);
            else
                setErrors([
                    'Tidak dapat terhubung ke server. Selama offline, penjualan hanya bisa dibayar tunai, transfer, kartu, atau QRIS statis, tanpa pesanan terbuka, voucher, dan poin.',
                ]);
        } finally {
            setSubmitting(false);
        }
    }

    async function saveBill() {
        if (cart.length === 0 || savingBill) return;
        setSavingBill(true);
        setErrors([]);
        const body = {
            open_bill_id: openBillId,
            order_type: orderType,
            table_number: orderType === 'dine_in' && tableNumber.trim() === '' ? null : tableNumber.trim() || null,
            customer_name: customerName.trim() === '' ? null : customerName.trim(),
            customer_id: customer?.id ?? null,
            note: orderNote.trim() === '' ? null : orderNote.trim(),
            items: cart.map((item) => ({
                product_id: item.productId,
                qty: item.qty,
                discount: lineDiscount(item),
                note: item.note.trim() === '' ? null : item.note.trim(),
                modifier_ids: item.modifierIds,
                unit_id: item.unitId,
            })),
        };
        try {
            const result = await postJson<{
                open_bill?: OpenBill;
                message?: string;
                errors?: Record<string, string[]>;
            }>('/open-bills', body);
            if (!result.ok) {
                const messages = result.data.errors ? Object.values(result.data.errors).flat() : [];
                setErrors(messages.length > 0 ? messages : [result.data.message ?? 'Pesanan terbuka gagal disimpan.']);
                return;
            }
            resetSale();
            router.reload({ only: ['openBills'] });
        } catch {
            setErrors(['Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.']);
        } finally {
            setSavingBill(false);
        }
    }

    /** The price now, before wholesale, because checkout charges current prices rather than saved ones. */
    function retailPrice(
        item: Pick<OpenBill['items'][number], 'product_id' | 'price' | 'unit_id' | 'modifier_ids'>,
    ): number {
        const product = products.find((candidate) => candidate.id === item.product_id);
        if (!product) return item.price;
        if (item.unit_id !== null) {
            return product.units.find((unit) => unit.id === item.unit_id)?.price ?? item.price;
        }
        const options = product.modifier_groups.flatMap((group) => group.options);
        return (
            product.price +
            options
                .filter((option) => item.modifier_ids.includes(option.id))
                .reduce((sum, option) => sum + option.price, 0)
        );
    }

    function loadBill(bill: OpenBill) {
        setRemoved(null);
        setCart(
            bill.items.map((item) => ({
                lineId: `bill-${bill.id}-${item.id}`,
                productId: item.product_id,
                name: item.name,
                price: retailPrice(item),
                ...wholesaleTerms(
                    item.unit_id === null ? products.find((product) => product.id === item.product_id) : undefined,
                ),
                stock: products.find((product) => product.id === item.product_id)?.stock ?? item.qty * item.unit_qty,
                qty: item.qty,
                discountValue: item.discount,
                discountMode: 'nominal' as const,
                modifierIds: item.modifier_ids,
                modifierLabel: item.modifiers,
                note: item.note ?? '',
                unitId: item.unit_id,
                unitSize: item.unit_qty,
            })),
        );
        setOrderType(bill.order_type);
        setTableNumber(bill.table_number ?? '');
        setCustomerName(bill.customer_name ?? '');
        setCustomer(bill.customer);
        clientId.current = null;
        // Money the customer paid from the table counts; the rest is collected here.
        setPayments([
            bill.qris_paid
                ? { method: 'qris', amount: bill.qris_paid.amount, chargeId: bill.qris_paid.id }
                : { method: 'cash', amount: 0 },
        ]);
        setOrderNote(bill.note ?? '');
        setDiscountValue(0);
        setVoucher(null);
        setVoucherCode('');
        setVoucherError('');
        setRedeemPoints(0);
        setErrors([]);
        setOpenBillId(bill.id);
        setBillsOpen(false);
        setMobileCartOpen(true);
    }

    const currencyInput =
        'h-6 w-14 rounded-md border border-slate-200 bg-white px-1 text-right text-[10px] font-medium text-slate-700 tabular-nums outline-none focus:border-cyan-500';
    const smallInput =
        'h-7 w-full rounded-md border border-slate-200 bg-white px-2 text-[11px] text-slate-700 outline-none focus:border-cyan-500';

    return (
        <AppLayout title="Kasir" padded={false}>
            <Head title="Kasir" />

            <div className="grid min-h-0 flex-1 gap-3 lg:grid-cols-[minmax(0,1fr)_352px]">
                <div
                    data-page-scroll
                    className="flex min-h-0 flex-col max-lg:-mx-3 max-lg:-mt-3 max-lg:block max-lg:overflow-y-auto max-lg:overscroll-y-contain max-lg:px-3 max-lg:pt-3 max-lg:pb-40 md:max-lg:-mx-5 md:max-lg:-mt-5 md:max-lg:px-5 md:max-lg:pb-24"
                >
                    <PullToRefresh />
                    {needsShift && (
                        <Link
                            href="/shifts"
                            className="mb-2 block rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 transition hover:bg-amber-100"
                        >
                            Shift Anda belum dibuka. <span className="font-semibold underline">Buka shift</span> dulu
                            agar bisa mencatat penjualan.
                        </Link>
                    )}
                    {notice && (
                        <p
                            role="status"
                            className="mb-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800"
                        >
                            {notice}
                        </p>
                    )}
                    {(!online || queued.length > 0) && (
                        <div
                            role="status"
                            className="mb-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-medium">
                                    {!online && 'Tidak ada jaringan. '}
                                    {queued.length > 0
                                        ? `${queued.length} penjualan menunggu dikirim.`
                                        : 'Penjualan akan disimpan di perangkat ini dulu.'}
                                </p>
                                {queued.length > 0 && (
                                    <div className="flex gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() => setQueueOpen(!queueOpen)}
                                            className="h-7 rounded-md border border-amber-300 bg-white px-2.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100"
                                        >
                                            {queueOpen ? 'Tutup' : 'Lihat'}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => void syncQueue(true)}
                                            disabled={syncing}
                                            className="h-7 rounded-md bg-cyan-600 px-2.5 text-[11px] font-semibold text-white hover:bg-cyan-700 disabled:opacity-50"
                                        >
                                            {syncing ? 'Mengirim...' : 'Kirim sekarang'}
                                        </button>
                                    </div>
                                )}
                            </div>
                            {queueOpen && queued.length > 0 && (
                                <ul className="mt-2 max-h-48 divide-y divide-amber-200/70 overflow-y-auto border-t border-amber-200/70">
                                    {queued.map((entry) => (
                                        <li
                                            key={entry.sale.client_id}
                                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                                        >
                                            <div className="min-w-0">
                                                <p>
                                                    <span className="font-mono">{entry.receiptNo}</span> · {entry.date}{' '}
                                                    ·{' '}
                                                    <span className="font-semibold tabular-nums">
                                                        {rupiah(entry.sale.expected_total)}
                                                    </span>
                                                </p>
                                                {entry.error && (
                                                    <p className="text-[11px] text-rose-700">{entry.error}</p>
                                                )}
                                            </div>
                                            <div className="flex gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => reopenQueued(entry)}
                                                    disabled={syncing}
                                                    className="h-7 rounded-md border border-amber-300 bg-white px-2.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50"
                                                >
                                                    Perbaiki
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => deleteQueued(entry)}
                                                    disabled={syncing}
                                                    className="h-7 rounded-md border border-rose-200 bg-white px-2.5 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}
                    <div className="mb-2 hidden justify-end lg:flex">
                        <button
                            type="button"
                            onClick={() => window.open('/customer-display', 'customer-display', 'popup')}
                            className="inline-flex h-7 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-medium text-slate-600 transition hover:bg-slate-50"
                        >
                            Buka layar pelanggan
                        </button>
                    </div>
                    <div className="max-lg:sticky max-lg:-top-3 max-lg:z-10 max-lg:-mx-3 max-lg:bg-slate-50/90 max-lg:px-3 max-lg:py-2 max-lg:backdrop-blur-md md:max-lg:-mx-5 md:max-lg:px-5">
                        <div className="relative">
                            <Icon
                                name="search"
                                className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-slate-400 max-lg:left-3.5 max-lg:size-4"
                            />
                            <input
                                ref={searchRef}
                                type="text"
                                value={keyword}
                                onChange={(event) => setKeyword(event.target.value)}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        submitSearch();
                                    }
                                }}
                                placeholder="Pindai barcode atau cari produk..."
                                className="h-9 w-full rounded-lg border border-slate-200 bg-white pr-10 pl-8 text-xs text-slate-800 outline-none max-lg:h-11 max-lg:rounded-full max-lg:pl-10 focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                            />
                            <kbd className="pointer-events-none absolute top-1/2 right-2 hidden -translate-y-1/2 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-400 sm:block">
                                /
                            </kbd>
                        </div>

                        {scanError && (
                            <p role="alert" className="mt-1.5 text-[11px] font-medium text-rose-600">
                                {scanError}
                            </p>
                        )}

                        <div className="snap-row mt-2 items-center gap-1.5 pb-0.5 max-lg:-mx-3 max-lg:scroll-px-3 max-lg:px-3 md:max-lg:-mx-5 md:max-lg:scroll-px-5 md:max-lg:px-5">
                            <button
                                type="button"
                                onClick={() => setActiveCategory('all')}
                                className={`shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition max-lg:px-3.5 max-lg:py-2 max-lg:text-xs ${activeCategory === 'all' ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'}`}
                            >
                                Semua
                            </button>
                            {categories.map((category) => (
                                <button
                                    key={category}
                                    type="button"
                                    onClick={() => setActiveCategory(category)}
                                    className={`shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition max-lg:px-3.5 max-lg:py-2 max-lg:text-xs ${activeCategory === category ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'}`}
                                >
                                    {category}
                                </button>
                            ))}
                        </div>
                    </div>

                    {showPopular && (
                        <section aria-label="Paling laku" className="mt-2 lg:hidden">
                            <h2 className="text-[15px] font-semibold tracking-tight text-slate-900">Paling laku</h2>
                            <div className="snap-row -mx-3 mt-2 scroll-px-3 gap-3 px-3 pb-3 md:-mx-5 md:scroll-px-5 md:px-5">
                                {popular.map((product) => (
                                    <button
                                        key={product.id}
                                        type="button"
                                        onClick={() => pickProduct(product)}
                                        className="relative flex h-36 w-[72%] max-w-72 items-stretch overflow-hidden rounded-3xl bg-white text-left shadow-md ring-1 shadow-slate-900/5 ring-slate-200/70 transition-transform active:scale-[0.98]"
                                    >
                                        <span className="flex min-w-0 flex-1 flex-col p-4">
                                            <span className="line-clamp-2 text-sm leading-snug font-semibold text-slate-900">
                                                {product.name}
                                            </span>
                                            <span className="mt-0.5 truncate text-[11px] text-slate-500">
                                                {product.category ?? product.sku}
                                            </span>
                                            <span className="mt-auto text-sm font-semibold text-cyan-700 tabular-nums">
                                                {rupiah(product.price)}
                                            </span>
                                        </span>
                                        <span className="flex w-[44%] shrink-0 items-center justify-center overflow-hidden bg-cyan-50 text-3xl font-semibold text-cyan-700">
                                            {product.image ? (
                                                <ProductImage src={product.image} alt="" />
                                            ) : (
                                                product.name.slice(0, 1).toUpperCase()
                                            )}
                                        </span>
                                        <span
                                            className={`absolute right-3 bottom-3 flex h-8 min-w-8 items-center justify-center rounded-full px-2 text-xs font-bold shadow-md ${cartQty(product.id) > 0 ? 'bg-cyan-600 text-white' : 'bg-white text-cyan-700'}`}
                                        >
                                            {cartQty(product.id) > 0 ? cartQty(product.id) : '+'}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </section>
                    )}

                    <div className="mt-2.5 min-h-0 flex-1 pr-0.5 max-lg:mt-1 max-lg:pr-0 lg:overflow-y-auto">
                        {products.length === 0 ? (
                            <div className="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
                                <div className="text-center">
                                    <Icon name="box" className="mx-auto block size-7 text-slate-300" />
                                    <p className="mt-2 text-xs font-medium text-slate-600">Belum ada produk aktif</p>
                                </div>
                            </div>
                        ) : filtered.length === 0 ? (
                            <div className="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
                                <div className="text-center">
                                    <Icon name="search" className="mx-auto block size-7 text-slate-300" />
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
                                        <div key={product.id} className="flex flex-col gap-1">
                                            <button
                                                type="button"
                                                disabled={soldOut}
                                                onClick={() => pickProduct(product)}
                                                className={`group relative flex flex-col rounded-xl border p-3 text-left transition duration-150 active:scale-[0.98] max-lg:rounded-2xl ${soldOut ? 'cursor-not-allowed border-dashed border-slate-200 bg-slate-50/70 opacity-70' : 'border-slate-200 bg-white hover:-translate-y-0.5 hover:border-cyan-300 hover:shadow-[0_2px_4px_rgba(15,23,42,0.04),0_16px_30px_-18px_rgba(8,145,178,0.35)]'}`}
                                            >
                                                <span
                                                    className={`absolute top-2.5 right-2.5 rounded-full px-1.5 py-0.5 text-[10px] leading-none font-semibold ${soldOut ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' : product.stock <= 5 ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200' : 'bg-slate-100 text-slate-500'}`}
                                                >
                                                    {soldOut ? 'Habis' : `Stok ${product.stock}`}
                                                </span>
                                                {product.image ? (
                                                    <div className="aspect-[4/3] w-full overflow-hidden rounded-xl bg-slate-100">
                                                        <ProductImage src={product.image} alt={product.name} />
                                                    </div>
                                                ) : (
                                                    <div className="flex size-9 items-center justify-center rounded-xl bg-cyan-50 text-sm font-semibold text-cyan-700">
                                                        {product.name.slice(0, 1).toUpperCase()}
                                                    </div>
                                                )}
                                                <p
                                                    className="mt-2.5 truncate text-[13px] font-medium text-slate-800"
                                                    title={product.name}
                                                >
                                                    {product.name}
                                                </p>
                                                <p className="truncate text-[10px] text-slate-400">
                                                    {product.category ?? product.sku}
                                                </p>
                                                {product.has_expired && (
                                                    <p className="truncate text-[10px] font-semibold text-rose-700">
                                                        Cek tanggal: ada yang lewat
                                                    </p>
                                                )}
                                                <div className="mt-1.5 flex items-center justify-between gap-2">
                                                    <p className="text-sm font-semibold text-slate-900 tabular-nums">
                                                        {rupiah(product.price)}
                                                    </p>
                                                    <span
                                                        className={`flex h-6 min-w-6 items-center justify-center rounded-lg px-1 text-[11px] font-bold transition ${qty > 0 ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.8)]' : soldOut ? 'border border-slate-200 bg-white text-slate-300' : 'border border-slate-200 bg-white text-slate-400 group-hover:border-cyan-400 group-hover:text-cyan-600'}`}
                                                    >
                                                        {qty > 0 ? qty : '+'}
                                                    </span>
                                                </div>
                                                {product.modifier_groups.length > 0 && (
                                                    <p className="mt-1 text-[10px] font-medium text-cyan-600">
                                                        Punya varian/tambahan
                                                    </p>
                                                )}
                                            </button>
                                            {product.units.length > 0 && (
                                                <div className="flex flex-wrap gap-1">
                                                    {product.units.map((unit) => (
                                                        <button
                                                            key={unit.id}
                                                            type="button"
                                                            disabled={product.stock - qty < unit.qty}
                                                            onClick={() => addUnit(product, unit)}
                                                            className="rounded-md border border-cyan-200 bg-cyan-50 px-1.5 py-0.5 text-[10px] font-medium text-cyan-700 transition hover:bg-cyan-100 disabled:opacity-40"
                                                        >
                                                            + {unit.name} ({unit.qty}) {rupiah(unit.price)}
                                                        </button>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </div>

                {mobileCartOpen && (
                    <div
                        className="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-sm lg:hidden"
                        onClick={closeCart}
                    />
                )}

                <div
                    ref={cartSheet}
                    className={`max-lg:fixed max-lg:inset-x-0 max-lg:bottom-0 max-lg:z-40 max-lg:mx-auto max-lg:flex max-lg:h-[92dvh] max-lg:max-w-xl max-lg:flex-col max-lg:overflow-hidden max-lg:rounded-t-3xl max-lg:bg-white max-lg:pb-[env(safe-area-inset-bottom)] max-lg:shadow-2xl max-lg:transition-[transform,visibility] max-lg:duration-300 lg:min-h-0 ${mobileCartOpen ? 'max-lg:translate-y-0' : 'max-lg:invisible max-lg:translate-y-full'}`}
                >
                    <SheetHandle />
                    <div className="flex min-h-0 w-full flex-1 flex-col max-lg:overflow-y-auto max-lg:overscroll-contain lg:card lg:h-full lg:overflow-hidden">
                        <div className="sticky top-0 z-10 flex shrink-0 items-center justify-between border-b border-slate-100 bg-white px-3.5 py-2.5">
                            <div className="flex items-center gap-3">
                                <span className="relative text-slate-600">
                                    <Icon name="cart" className="size-4" />
                                    {itemCount > 0 && (
                                        <span className="absolute -top-1.5 -right-2 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-cyan-600 px-1 text-[9px] leading-none font-bold text-white">
                                            {itemCount}
                                        </span>
                                    )}
                                </span>
                                <span className="text-[13px] font-semibold text-slate-800">Keranjang</span>
                                {activeBill && (
                                    <span className="truncate rounded-full bg-cyan-50 px-1.5 py-0.5 text-[9px] font-semibold text-cyan-700">
                                        {activeBill.code}
                                    </span>
                                )}
                            </div>
                            <div className="flex items-center gap-1">
                                {servesTables && (
                                    <button
                                        type="button"
                                        onClick={() => setBillsOpen(true)}
                                        title="Pesanan terbuka"
                                        className="inline-flex h-7 items-center gap-1 rounded-md border border-slate-200 px-2 text-[10px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                    >
                                        <Icon name="receipt" className="size-3" /> {openBills.length}
                                    </button>
                                )}
                                {cart.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={clearCart}
                                        title="Kosongkan keranjang"
                                        className="flex size-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-rose-600"
                                    >
                                        <Icon name="trash" className="size-3.5" />
                                    </button>
                                )}
                                <button
                                    type="button"
                                    title="Tutup"
                                    onClick={closeCart}
                                    className="flex size-7 items-center justify-center rounded-md text-xs text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 lg:hidden"
                                >
                                    <Icon name="close" className="size-4" />
                                </button>
                            </div>
                        </div>

                        <div className="grow lg:min-h-0 lg:flex-1 lg:overflow-y-auto">
                            <div className="space-y-1.5 border-b border-slate-100 px-3.5 py-2.5">
                                {servesTables && (
                                    <div className="grid grid-cols-3 gap-1 rounded-lg bg-slate-100 p-1">
                                        {orderTypes.map((type) => (
                                            <button
                                                key={type.value}
                                                type="button"
                                                onClick={() => setOrderType(type.value)}
                                                className={`rounded-md px-1 py-1 text-[10px] font-semibold transition ${orderType === type.value ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}
                                            >
                                                {type.label}
                                            </button>
                                        ))}
                                    </div>
                                )}
                                <div
                                    className={`grid gap-1.5 ${orderType === 'dine_in' ? 'grid-cols-2' : 'grid-cols-1'}`}
                                >
                                    {orderType === 'dine_in' &&
                                        (tables.length > 0 ? (
                                            <select
                                                value={tableNumber}
                                                onChange={(event) => setTableNumber(event.target.value)}
                                                className={smallInput}
                                            >
                                                <option value="">Pilih meja</option>
                                                {tables.map((table) => (
                                                    <option key={table.number} value={table.number}>
                                                        Meja {table.number}
                                                        {table.capacity ? ` (${table.capacity})` : ''}
                                                    </option>
                                                ))}
                                            </select>
                                        ) : (
                                            <input
                                                type="text"
                                                value={tableNumber}
                                                onChange={(event) => setTableNumber(event.target.value)}
                                                maxLength={20}
                                                placeholder="No. meja"
                                                className={smallInput}
                                            />
                                        ))}
                                    <input
                                        type="text"
                                        value={customerName}
                                        onChange={(event) => setCustomerName(event.target.value)}
                                        maxLength={100}
                                        placeholder={orderType === 'delivery' ? 'Nama penerima' : 'Nama pelanggan'}
                                        className={smallInput}
                                    />
                                </div>
                                <input
                                    type="text"
                                    value={orderNote}
                                    onChange={(event) => setOrderNote(event.target.value)}
                                    maxLength={255}
                                    placeholder="Catatan pesanan (mis. tanpa sambal)"
                                    className={smallInput}
                                />

                                {customer ? (
                                    <div className="flex items-center justify-between gap-2 rounded-md border border-cyan-200 bg-cyan-50/70 px-2 py-1">
                                        <div className="min-w-0 text-[11px] leading-tight">
                                            <p className="truncate font-semibold text-cyan-800">{customer.name}</p>
                                            <p className="text-[10px] text-cyan-700">
                                                {(customer.phone || 'Tanpa no. HP') + ' · ' + customer.points + ' poin'}
                                                {customer.debt > 0 && ` · kasbon ${rupiah(customer.debt)}`}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            title="Lepas pelanggan"
                                            onClick={() => {
                                                setCustomer(null);
                                                setRedeemPoints(0);
                                            }}
                                            className="flex size-6 shrink-0 items-center justify-center rounded text-cyan-700 hover:bg-cyan-100"
                                        >
                                            ×
                                        </button>
                                    </div>
                                ) : (
                                    <div className="relative">
                                        <input
                                            type="text"
                                            value={customerQuery}
                                            onChange={(event) => setCustomerQuery(event.target.value)}
                                            placeholder="Cari member (nama / no. HP)"
                                            className={smallInput}
                                        />
                                        {customerQuery.trim() !== '' && (
                                            <div className="absolute inset-x-0 top-full z-20 mt-1 max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white shadow-lg">
                                                {customerResults.map((result) => (
                                                    <button
                                                        key={result.id}
                                                        type="button"
                                                        onClick={() => selectCustomer(result)}
                                                        className="flex w-full items-center justify-between gap-2 px-2 py-1.5 text-left text-[11px] hover:bg-slate-50"
                                                    >
                                                        <span className="min-w-0">
                                                            <span className="block truncate font-medium text-slate-800">
                                                                {result.name}
                                                            </span>
                                                            <span className="block text-[10px] text-slate-400">
                                                                {result.phone || 'Tanpa no. HP'}
                                                            </span>
                                                        </span>
                                                        <span className="shrink-0 text-[10px] font-semibold text-cyan-700">
                                                            {result.points} poin
                                                        </span>
                                                    </button>
                                                ))}
                                                <button
                                                    type="button"
                                                    onClick={quickAddCustomer}
                                                    className="flex w-full items-center gap-1 border-t border-slate-100 px-2 py-1.5 text-left text-[11px] font-semibold text-cyan-700 hover:bg-cyan-50"
                                                >
                                                    <Icon name="plus" className="size-3" /> Tambah pelanggan baru:{' '}
                                                    {customerQuery.trim()}
                                                </button>
                                            </div>
                                        )}
                                        {customerError && (
                                            <p className="mt-1 text-[10px] text-rose-600">{customerError}</p>
                                        )}
                                    </div>
                                )}
                            </div>

                            {cart.length === 0 ? (
                                <div className="flex flex-col items-center justify-center gap-1.5 p-8 text-center">
                                    <Icon name="cart" className="size-8 text-slate-300" />
                                    <p className="text-xs font-medium text-slate-400">
                                        Pilih produk untuk mulai transaksi
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-1.5 px-2.5 py-2">
                                    {cart.map((item) => (
                                        <SwipeToRemove key={item.lineId} onRemove={() => removeItem(item)}>
                                            <div className="rounded-xl border border-slate-100 bg-slate-50 p-1.5 lg:rounded-lg">
                                                <div className="flex items-center gap-2">
                                                    <div className="flex size-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-[11px] font-semibold text-slate-600">
                                                        {item.name.slice(0, 1).toUpperCase()}
                                                    </div>
                                                    <div className="min-w-0 flex-1 leading-tight">
                                                        <p className="truncate text-xs font-medium text-slate-800">
                                                            {item.name}
                                                        </p>
                                                        {item.modifierLabel && (
                                                            <p className="truncate text-[10px] text-cyan-700">
                                                                {item.modifierLabel}
                                                            </p>
                                                        )}
                                                        <p className="text-[10px] text-slate-400 tabular-nums">
                                                            {rupiah(item.price)}
                                                            {item.wholesaleMinQty !== null &&
                                                                cartQty(item.productId) >= item.wholesaleMinQty && (
                                                                    <span className="font-semibold text-emerald-700">
                                                                        {' '}
                                                                        harga grosir
                                                                    </span>
                                                                )}
                                                        </p>
                                                    </div>
                                                    <div className="flex shrink-0 items-center gap-1">
                                                        <button
                                                            type="button"
                                                            onClick={() => changeQty(item, -1)}
                                                            className="flex size-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
                                                        >
                                                            <Icon name="minus" className="size-3" />
                                                        </button>
                                                        <span className="w-5 text-center text-xs font-semibold text-slate-800 tabular-nums">
                                                            {item.qty}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={() => changeQty(item, 1)}
                                                            className="flex size-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
                                                        >
                                                            <Icon name="plus" className="size-3" />
                                                        </button>
                                                    </div>
                                                </div>
                                                <div className="mt-1 flex items-center justify-between gap-1.5 pl-9">
                                                    <span className="text-[10px] text-slate-400 tabular-nums">
                                                        Netto{' '}
                                                        <span className="font-medium text-slate-600">
                                                            {rupiah(
                                                                lineTotal(item) -
                                                                    lineDiscount(item) -
                                                                    (promotionFor(item)?.amount ?? 0),
                                                            )}
                                                        </span>
                                                        {promotionFor(item) && (
                                                            <span className="ml-1 rounded bg-emerald-50 px-1 py-0.5 font-medium text-emerald-700">
                                                                {promotionFor(item)?.name}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <div className="flex items-center gap-1">
                                                        <span className="text-[10px] text-slate-400">Diskon</span>
                                                        <input
                                                            type="text"
                                                            inputMode="numeric"
                                                            placeholder="0"
                                                            value={item.discountValue || ''}
                                                            onChange={(event) =>
                                                                updateItem(item.lineId, {
                                                                    discountValue: Math.max(
                                                                        Number(
                                                                            event.target.value.replace(/[^0-9]/g, ''),
                                                                        ) || 0,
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
                                                                updateItem(item.lineId, {
                                                                    discountMode:
                                                                        item.discountMode === 'nominal'
                                                                            ? 'percent'
                                                                            : 'nominal',
                                                                })
                                                            }
                                                            className="h-6 min-w-6 rounded-md border border-slate-200 bg-slate-50 px-1 text-[9px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                                        >
                                                            {item.discountMode === 'nominal' ? 'Rp' : '%'}
                                                        </button>
                                                    </div>
                                                </div>
                                                <div className="mt-1 pl-9">
                                                    <input
                                                        type="text"
                                                        value={item.note}
                                                        onChange={(event) =>
                                                            updateItem(item.lineId, { note: event.target.value })
                                                        }
                                                        maxLength={255}
                                                        placeholder="Catatan item (mis. tanpa es)"
                                                        className="h-6 w-full rounded-md border border-slate-200 bg-white px-1.5 text-[10px] text-slate-600 outline-none focus:border-cyan-500"
                                                    />
                                                </div>
                                            </div>
                                        </SwipeToRemove>
                                    ))}
                                </div>
                            )}
                        </div>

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

                                <div className="pt-1">
                                    {voucher ? (
                                        <div className="space-y-0.5">
                                            <div className="flex items-center justify-between gap-2 text-[11px] font-medium text-violet-700">
                                                <span className="flex min-w-0 items-center gap-1">
                                                    <span className="truncate font-mono">{voucher.code}</span>
                                                    <button
                                                        type="button"
                                                        title="Lepas voucher"
                                                        onClick={() => {
                                                            setVoucher(null);
                                                            setVoucherError('');
                                                        }}
                                                        className="text-slate-400 hover:text-rose-600"
                                                    >
                                                        ×
                                                    </button>
                                                </span>
                                                <span className="tabular-nums">
                                                    {voucherShortfall
                                                        ? `min. ${rupiah(voucher.min_spend)}`
                                                        : voucherDiscount > 0
                                                          ? `- ${rupiah(voucherDiscount)}`
                                                          : '—'}
                                                </span>
                                            </div>
                                            {voucherShortfall && (
                                                <p className="text-[10px] text-rose-600">
                                                    Belanja belum mencapai minimal voucher.
                                                </p>
                                            )}
                                        </div>
                                    ) : (
                                        <div className="flex gap-1">
                                            <input
                                                type="text"
                                                value={voucherCode}
                                                onChange={(event) => setVoucherCode(event.target.value.toUpperCase())}
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        void applyVoucher();
                                                    }
                                                }}
                                                maxLength={32}
                                                placeholder="Kode voucher"
                                                className="h-7 min-w-0 flex-1 rounded-md border border-slate-200 bg-white px-2 font-mono text-[11px] text-slate-700 uppercase outline-none focus:border-cyan-500"
                                            />
                                            <button
                                                type="button"
                                                onClick={applyVoucher}
                                                disabled={voucherCode.trim() === '' || cart.length === 0}
                                                className="h-7 rounded-md border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-400 hover:text-cyan-700 disabled:opacity-40"
                                            >
                                                Pakai
                                            </button>
                                        </div>
                                    )}
                                    {voucherError && <p className="mt-0.5 text-[10px] text-rose-600">{voucherError}</p>}
                                </div>

                                {customer && pointValue > 0 && customer.points > 0 && (
                                    <div className="flex items-center justify-between gap-2 text-[11px] font-medium text-cyan-700">
                                        <span className="flex items-center gap-1">
                                            Tukar poin
                                            <input
                                                type="text"
                                                inputMode="numeric"
                                                placeholder="0"
                                                value={redeemPoints || ''}
                                                onChange={(event) =>
                                                    setRedeemPoints(
                                                        Math.min(
                                                            Number(event.target.value.replace(/[^0-9]/g, '')) || 0,
                                                            maxRedeemablePoints,
                                                        ),
                                                    )
                                                }
                                                className="h-6 w-14 rounded-md border border-cyan-200 bg-white px-1 text-right text-[10px] text-slate-700 tabular-nums outline-none focus:border-cyan-500"
                                            />
                                            <span className="text-[10px] text-slate-400">
                                                maks {maxRedeemablePoints}
                                            </span>
                                        </span>
                                        {pointsDiscount > 0 && (
                                            <span className="tabular-nums">- {rupiah(pointsDiscount)}</span>
                                        )}
                                    </div>
                                )}

                                {tax > 0 && (
                                    <div className="flex justify-between text-[11px] font-medium text-slate-500">
                                        <span>PPN {taxRate}%</span>
                                        <span className="tabular-nums">{rupiah(tax)}</span>
                                    </div>
                                )}

                                {rounding > 0 && (
                                    <div className="flex justify-between text-[11px] font-medium text-slate-500">
                                        <span>Pembulatan</span>
                                        <span className="tabular-nums">- {rupiah(rounding)}</span>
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
                                                disabled={payment.chargeId !== undefined}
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
                                                    disabled={
                                                        payment.chargeId !== undefined ||
                                                        (payments.length === 1 && payment.method !== 'cash')
                                                    }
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
                                            {payments.length > 1 && payment.chargeId === undefined && (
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

                                        {payment.chargeId !== undefined && (
                                            <p className="mt-1.5 text-[10px] font-medium text-emerald-700">
                                                Sudah dibayar pelanggan dari meja.
                                            </p>
                                        )}
                                        {payments.length === 1 &&
                                            payment.method !== 'cash' &&
                                            payment.chargeId === undefined && (
                                                <p className="mt-1.5 text-[10px] text-slate-500">
                                                    {payment.method === 'credit'
                                                        ? 'Dicatat sebagai utang pelanggan sebesar total.'
                                                        : 'Non-tunai: uang pas sebesar total.'}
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

                            {cart.length > 0 && needsCustomer && (
                                <div className="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-2 text-center text-[11px] font-semibold text-amber-800">
                                    Pilih pelanggan di atas dulu untuk mencatat kasbon.
                                </div>
                            )}
                            {cart.length > 0 && discountOverLimit && (
                                <div className="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700">
                                    Diskon manual paling banyak {maxDiscount}% dari subtotal (
                                    {rupiah(Math.floor((subtotal * maxDiscount) / 100))}). Minta admin untuk diskon
                                    lebih besar.
                                </div>
                            )}
                            {creditOverLimit && creditLimit !== null && customer !== null && (
                                <div className="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700">
                                    Kasbon {customer.name} melewati batas {rupiah(creditLimit)} (utang sekarang{' '}
                                    {rupiah(customer.debt)}).
                                </div>
                            )}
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
                                        {change > 0 ? 'Kembalian' : usesCredit ? 'Jadi kasbon' : 'Uang pas'}
                                    </span>
                                    <span className="text-[13px] font-semibold text-emerald-700 tabular-nums">
                                        {rupiah(usesCredit && change === 0 ? creditTotal : change)}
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

                            {servesTables && cart.length > 0 && (
                                <button
                                    type="button"
                                    onClick={saveBill}
                                    disabled={savingBill}
                                    className="mt-2.5 flex h-9 w-full items-center justify-center gap-1.5 rounded-xl border border-cyan-300 bg-white text-xs font-semibold text-cyan-700 transition hover:bg-cyan-50 disabled:opacity-50"
                                >
                                    {savingBill
                                        ? 'Menyimpan...'
                                        : activeBill
                                          ? `Perbarui Pesanan ${activeBill.code}`
                                          : 'Simpan Pesanan (belum bayar)'}
                                </button>
                            )}

                            {usesQrisCode && (
                                <div className="mt-2.5 rounded-xl border border-slate-200 p-2.5 text-center">
                                    {qris && qris.amount === total ? (
                                        <>
                                            <div
                                                className="mx-auto w-44 [&>svg]:h-auto [&>svg]:w-full"
                                                dangerouslySetInnerHTML={{ __html: qris.qr_svg }}
                                            />
                                            <p className="mt-1 text-[11px] font-medium text-slate-600">
                                                {qris.status === 'pending' && 'Menunggu pelanggan membayar…'}
                                                {qris.status === 'paid' && 'Lunas. Menyimpan transaksi…'}
                                                {qris.status === 'failed' && 'QRIS kedaluwarsa atau dibatalkan.'}
                                            </p>
                                        </>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={startQris}
                                            disabled={cart.length === 0 || total <= 0}
                                            className="h-9 w-full rounded-lg bg-slate-900 text-xs font-semibold text-white transition hover:bg-slate-800 disabled:opacity-40"
                                        >
                                            Tampilkan QRIS {rupiah(total)}
                                        </button>
                                    )}
                                    {qris?.status === 'failed' && (
                                        <button
                                            type="button"
                                            onClick={startQris}
                                            className="mt-1 text-[11px] font-semibold text-cyan-700 hover:underline"
                                        >
                                            Buat QRIS baru
                                        </button>
                                    )}
                                    {qrisError && <p className="field-error">{qrisError}</p>}
                                </div>
                            )}

                            <button
                                type="button"
                                onClick={submit}
                                disabled={!canSubmit || submitting || (usesQrisCode && !qrisReady)}
                                className={`mt-2.5 flex h-10 w-full items-center justify-center gap-2 rounded-xl text-[13px] font-semibold transition ${canSubmit && !submitting ? 'bg-cyan-600 text-white shadow-[0_2px_4px_rgba(8,145,178,0.25),0_12px_20px_-12px_rgba(8,145,178,0.6)] hover:bg-cyan-700' : 'cursor-not-allowed bg-slate-200 text-slate-400'}`}
                            >
                                {submitting ? 'Memproses...' : activeBill ? 'Bayar Pesanan' : 'Bayar'}
                            </button>

                            {activeBill && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        resetSale();
                                        router.reload({ only: ['openBills'] });
                                    }}
                                    className="mt-1.5 w-full text-center text-[10px] font-semibold text-slate-400 hover:text-slate-600"
                                >
                                    Batalkan edit {activeBill.code}
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    onClick={() => setMobileCartOpen(true)}
                    aria-label={itemCount > 0 ? `Buka keranjang, ${itemCount} barang` : 'Buka keranjang'}
                    className={`fixed right-4 bottom-[calc(5.25rem+env(safe-area-inset-bottom))] z-20 flex h-14 items-center justify-center gap-3 rounded-full bg-gradient-to-br from-cyan-500 to-cyan-700 text-sm font-semibold text-white shadow-lg shadow-cyan-900/30 transition-[width,transform] duration-300 active:scale-95 md:bottom-5 lg:hidden ${itemCount > 0 ? 'w-[calc(100%-2rem)] max-w-md px-5' : 'w-14'}`}
                >
                    <Icon name="cart" className="size-6 shrink-0" />
                    {itemCount > 0 && (
                        <>
                            <span className="whitespace-nowrap">{itemCount} barang</span>
                            <span className="ml-auto whitespace-nowrap tabular-nums">{rupiah(total)}</span>
                        </>
                    )}
                </button>
            </div>

            {removed && (
                <div
                    role="status"
                    className="fixed inset-x-4 top-[calc(0.75rem+env(safe-area-inset-top))] z-[45] mx-auto flex max-w-sm animate-slide-down items-center justify-between gap-3 rounded-2xl bg-slate-900 py-2 pr-2 pl-4 text-xs text-white shadow-xl"
                >
                    <span className="truncate">{removed.item.name} dihapus</span>
                    <button
                        type="button"
                        onClick={undoRemove}
                        className="h-9 shrink-0 rounded-xl px-3 font-semibold text-cyan-300 active:bg-white/10"
                    >
                        Urungkan
                    </button>
                </div>
            )}

            {modifierTarget && (
                <BottomSheet label={modifierTarget.name} onClose={() => setModifierTarget(null)}>
                    {(close) => (
                        <>
                            <div className="border-b border-slate-100 px-4 py-3">
                                <h2 className="text-[13px] font-semibold tracking-tight text-slate-900">
                                    {modifierTarget.name}
                                </h2>
                                <p className="text-[11px] text-slate-400">Harga dasar {rupiah(modifierTarget.price)}</p>
                            </div>
                            <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3">
                                {modifierTarget.modifier_groups.map((group) => {
                                    const selected = modifierSelection[group.id] ?? [];
                                    return (
                                        <div key={group.id}>
                                            <div className="mb-1 flex items-center justify-between">
                                                <p className="text-xs font-semibold text-slate-700">{group.name}</p>
                                                <span
                                                    className={`text-[10px] font-medium ${group.is_required && selected.length === 0 ? 'text-rose-600' : 'text-slate-400'}`}
                                                >
                                                    {(group.is_multiple ? 'Pilih beberapa' : 'Pilih satu') +
                                                        (group.is_required ? ' · wajib' : ' · opsional')}
                                                </span>
                                            </div>
                                            <div className="space-y-1">
                                                {group.options.map((option) => (
                                                    <button
                                                        key={option.id}
                                                        type="button"
                                                        onClick={() => toggleModifier(group, option)}
                                                        className={`flex w-full items-center justify-between rounded-lg border px-2.5 py-2 text-left text-xs transition ${selected.includes(option.id) ? 'border-cyan-500 bg-cyan-50 text-cyan-800' : 'border-slate-200 text-slate-700 hover:border-cyan-300'}`}
                                                    >
                                                        <span className="font-medium">{option.name}</span>
                                                        <span className="text-slate-500 tabular-nums">
                                                            {option.price > 0 ? `+${rupiah(option.price)}` : 'Gratis'}
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                            <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                                <button
                                    type="button"
                                    onClick={close}
                                    className="inline-flex h-9 flex-1 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    disabled={!modifierSelectionValid(modifierTarget)}
                                    onClick={confirmModifiers}
                                    className="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    Tambah · {rupiah(modifierTarget.price + modifierExtra(modifierTarget))}
                                </button>
                            </div>
                        </>
                    )}
                </BottomSheet>
            )}

            {receipt && (
                <BottomSheet
                    label="Transaksi berhasil"
                    onClose={() => {
                        setReceipt(null);
                        setMobileCartOpen(false);
                    }}
                    className="lg:max-w-[340px]"
                    closeOnBackdrop={false}
                >
                    {(close) => (
                        <div className="overflow-y-auto">
                            <div ref={receiptRef} className="p-4">
                                <div className="text-center">
                                    <span className="mx-auto flex size-9 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                        <Icon name="check" className="size-4" />
                                    </span>
                                    <h2 className="mt-2 text-[13px] font-semibold tracking-tight text-slate-900">
                                        Transaksi Berhasil
                                    </h2>
                                    <p className="mt-0.5 text-[11px] text-slate-400">Struk pembayaran</p>
                                    {receipt.offline && (
                                        <p className="mt-1 rounded-md bg-amber-50 px-2 py-1 text-[10px] text-amber-800">
                                            Tersimpan di perangkat ini. Nomor resminya keluar setelah terkirim ke
                                            server.
                                        </p>
                                    )}
                                </div>
                                <div className="mt-3 flex justify-between font-mono text-[10px] text-slate-400">
                                    <span>No: {receipt.receipt_no}</span>
                                    <span>{receipt.date}</span>
                                </div>
                                <div className="mt-1 font-mono text-[10px] text-slate-500">{receipt.order_label}</div>
                                {receipt.order_note && (
                                    <div className="mt-0.5 font-mono text-[10px] text-slate-400">
                                        Catatan: {receipt.order_note}
                                    </div>
                                )}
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
                                                    {item.modifiers && (
                                                        <div>
                                                            <small className="text-cyan-700">+ {item.modifiers}</small>
                                                        </div>
                                                    )}
                                                    {item.note && (
                                                        <div>
                                                            <small className="text-slate-400">
                                                                Catatan: {item.note}
                                                            </small>
                                                        </div>
                                                    )}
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
                                    {receipt.voucher_discount > 0 && (
                                        <div className="flex justify-between text-[10px] text-violet-700">
                                            <span>termasuk voucher {receipt.voucher_code}</span>
                                            <span className="tabular-nums">{rupiah(receipt.voucher_discount)}</span>
                                        </div>
                                    )}
                                    {receipt.points_discount > 0 && (
                                        <div className="flex justify-between text-[10px] text-cyan-700">
                                            <span>termasuk tukar {receipt.points_redeemed} poin</span>
                                            <span className="tabular-nums">{rupiah(receipt.points_discount)}</span>
                                        </div>
                                    )}
                                    {(receipt.adjustment ?? 0) > 0 && (
                                        <div className="flex justify-between text-[10px] text-slate-500">
                                            <span>termasuk pembulatan</span>
                                            <span className="tabular-nums">{rupiah(receipt.adjustment ?? 0)}</span>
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
                                    {receipt.customer && (
                                        <div className="mt-1 rounded-md bg-cyan-50 px-2 py-1 text-[10px] text-cyan-800">
                                            <span>
                                                {receipt.customer.name}
                                                {receipt.points_earned > 0 && ` · +${receipt.points_earned} poin`}
                                            </span>
                                            <span className="block">Saldo poin: {receipt.customer.points}</span>
                                            {receipt.customer.debt > 0 && (
                                                <span className="block font-semibold">
                                                    Sisa kasbon: {rupiah(receipt.customer.debt)}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>
                            {!receipt.offline && (
                                <a
                                    href={whatsappUrl(
                                        receipt.customer?.phone ?? null,
                                        receiptMessage({
                                            storeName,
                                            receiptNo: receipt.receipt_no,
                                            date: receipt.date,
                                            items: receipt.items.map((item) => ({
                                                name: item.name,
                                                qty: item.qty,
                                                total: item.subtotal,
                                            })),
                                            discount: receipt.discount,
                                            tax: receipt.tax,
                                            total: receipt.total,
                                            payments: receipt.payments.map((payment) => ({
                                                label: payment.method_label,
                                                amount: payment.amount,
                                            })),
                                            change: receipt.change,
                                        }),
                                    )}
                                    target="_blank"
                                    rel="noopener"
                                    className="mx-4 mb-2 flex h-9 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                >
                                    Kirim struk lewat WhatsApp
                                </a>
                            )}
                            {!receipt.offline && receipt.id !== undefined && (
                                <a
                                    href={`/transactions/${receipt.id}/labels`}
                                    target="_blank"
                                    rel="noopener"
                                    className="mx-4 mb-2 flex h-9 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                >
                                    <Icon name="tag" className="size-3.5" /> Cetak label gelas
                                </a>
                            )}
                            <div className="flex gap-2 p-4 pt-0">
                                {receipt.offline ? (
                                    <button
                                        type="button"
                                        onClick={printOfflineReceipt}
                                        className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                    >
                                        <Icon name="printer" className="size-3.5" /> Cetak Struk
                                    </button>
                                ) : (
                                    <a
                                        href={receipt.receipt_url}
                                        target="_blank"
                                        rel="noopener"
                                        className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                    >
                                        <Icon name="printer" className="size-3.5" /> Cetak Struk
                                    </a>
                                )}
                                <button
                                    type="button"
                                    onClick={close}
                                    className="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700"
                                >
                                    Transaksi Baru
                                </button>
                            </div>
                        </div>
                    )}
                </BottomSheet>
            )}

            {billsOpen && (
                <OpenBillsPanel
                    bills={openBills}
                    activeBillId={openBillId}
                    onClose={() => setBillsOpen(false)}
                    onLoad={loadBill}
                    onChanged={() => router.reload({ only: ['openBills'] })}
                />
            )}
        </AppLayout>
    );
}
