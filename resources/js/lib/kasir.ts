import type { QueuedSale } from './offlineSales';

export type ModifierOption = { id: number; name: string; price: number };
export type ModifierGroup = {
    id: number;
    name: string;
    is_multiple: boolean;
    is_required: boolean;
    options: ModifierOption[];
};
export type KasirProduct = {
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
export type ProductUnit = { id: number; name: string; qty: number; price: number; barcode: string | null };
export type OrderTypeOption = { value: string; label: string };
export type LoyaltyConfig = { earn_per: number; point_value: number };
export type Customer = {
    id: number;
    name: string;
    phone: string | null;
    points: number;
    debt: number;
    credit_limit?: number | null;
};
export type VoucherInfo = {
    code: string;
    name: string;
    type: 'nominal' | 'percent';
    value: number;
    min_spend: number;
    max_discount: number | null;
    discount: number;
};
export type ReceiptItem = {
    name: string;
    price: number;
    qty: number;
    subtotal: number;
    discount: number;
    note: string | null;
    modifiers: string | null;
    net_subtotal: number;
};
export type Receipt = {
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
export type CartItem = {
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
export type Payment = {
    method: string;
    amount: number;
    /** QRIS the customer already paid from the table. */
    chargeId?: number;
};
export type SalePayload = {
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
export type Queued = QueuedSale<SalePayload, { customer: Customer | null; items: CartItem[] }>;
export type SaleAnswer = Receipt & { message?: string; errors?: Record<string, string[]> };
export type QrisCharge = { id: number; amount: number; status: 'pending' | 'paid' | 'failed'; qr_svg: string };
export type RunningPromotion = {
    name: string;
    kind: 'free_items' | 'percent';
    product_id: number | null;
    category: string | null;
    buy_qty: number;
    free_qty: number;
    percent: number;
};

export const paymentMethods = [
    { value: 'cash', label: 'Tunai' },
    { value: 'qris', label: 'QRIS' },
    { value: 'transfer', label: 'Transfer' },
    { value: 'card', label: 'Kartu' },
    { value: 'credit', label: 'Kasbon' },
];
/** After this long without an answer the server counts as out of reach. */
export const SALE_TIMEOUT = 20_000;
export const quickCash = [5_000, 10_000, 20_000, 50_000];

export function wholesaleTerms(product: KasirProduct | undefined): Pick<CartItem, 'wholesaleOff' | 'wholesaleMinQty'> {
    return {
        wholesaleOff: product?.wholesale_price != null ? product.price - product.wholesale_price : 0,
        wholesaleMinQty: product?.wholesale_min_qty ?? null,
    };
}

/** Reprices every line, since a product's lines count together towards its wholesale quantity. */
export function withWholesale(cart: CartItem[]): CartItem[] {
    return cart.map((item) => {
        const qty = cart
            .filter((other) => other.productId === item.productId)
            .reduce((sum, other) => sum + other.qty * other.unitSize, 0);
        const applies = item.wholesaleMinQty !== null && qty >= item.wholesaleMinQty;

        return applies ? { ...item, price: item.price - item.wholesaleOff } : item;
    });
}

export function lineTotal(item: CartItem): number {
    return item.price * item.qty;
}

/** The same pick checkout makes: the running promotion that takes the most off what is left. */
export function promotionOn(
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

export function lineDiscount(item: CartItem): number {
    const gross = lineTotal(item);
    return item.discountMode === 'percent'
        ? Math.min(Math.floor((gross * item.discountValue) / 100), gross)
        : Math.min(item.discountValue, gross);
}

export function voucherDiscountOn(voucher: VoucherInfo | null, base: number): number {
    if (!voucher) return 0;
    let amount = voucher.type === 'percent' ? Math.round((base * Math.min(voucher.value, 100)) / 100) : voucher.value;
    if (voucher.type === 'percent' && voucher.max_discount) amount = Math.min(amount, voucher.max_discount);
    return Math.max(0, Math.min(base, amount));
}

/** What is left once the sales still waiting on this device are counted. */
export function stockAfter(products: KasirProduct[], queue: Queued[]): KasirProduct[] {
    const taken = new Map<number, number>();
    for (const item of queue.flatMap((entry) => entry.cart.items)) {
        taken.set(item.productId, (taken.get(item.productId) ?? 0) + item.qty * item.unitSize);
    }

    return products.map((product) => ({ ...product, stock: product.stock - (taken.get(product.id) ?? 0) }));
}
