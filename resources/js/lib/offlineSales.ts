/** Sales made while the server was out of reach, kept on this device until they can be sent. */
const PAGE_CACHE = 'pos-kasir';
const ASSET_CACHE = 'pos-kasir-assets';

export function newClientId(): string {
    // crypto.randomUUID needs HTTPS or localhost, while tills are often opened by the shop's local address.
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join(
        '',
    );
}

export type QueuedSale<Sale, Cart> = {
    sale: Sale;
    cart: Cart;
    receiptNo: string;
    date: string;
    /** Why the server refused it; such a sale waits for the cashier. */
    error: string | null;
};

export function readQueue<Sale, Cart>(key: string): QueuedSale<Sale, Cart>[] {
    try {
        return JSON.parse(localStorage.getItem(`pos-offline:${key}`) ?? '[]') as QueuedSale<Sale, Cart>[];
    } catch {
        return [];
    }
}

export function writeQueue<Sale, Cart>(key: string, sales: QueuedSale<Sale, Cart>[]): void {
    if (sales.length > 0) localStorage.setItem(`pos-offline:${key}`, JSON.stringify(sales));
    else localStorage.removeItem(`pos-offline:${key}`);
}

/** Keeps the cashier page and its assets, so it still opens without a network. */
export async function keepKasirPage(): Promise<void> {
    if (!('caches' in window) || !navigator.onLine) return;

    try {
        const response = await fetch('/kasir', { headers: { Accept: 'text/html' } });
        if (!response.ok || response.redirected) return;

        const html = await response.clone().text();
        const loaded = performance.getEntriesByType('resource').map((entry) => entry.name);
        const linked = [...html.matchAll(/(?:src|href)="([^"]*\/build\/assets\/[^"]+)"/g)].map(
            ([, url]) => new URL(url, window.location.href).href,
        );
        const assets = [...new Set([...loaded, ...linked])].filter((url) =>
            url.startsWith(`${window.location.origin}/build/assets/`),
        );
        const store = await caches.open(ASSET_CACHE);
        const kept = await store.keys();

        await Promise.all(
            kept.filter((request) => !assets.includes(request.url)).map((request) => store.delete(request)),
        );
        await Promise.all(assets.map(async (url) => (await store.match(url)) ?? store.add(url)));
        await (await caches.open(PAGE_CACHE)).put('/kasir', response);
    } catch {
        // Not kept this time; opening the cashier screen again retries.
    }
}

/** The kept page belongs to whoever was signed in. */
export function forgetKasirPage(): void {
    if ('caches' in window) void caches.delete(PAGE_CACHE);
}
