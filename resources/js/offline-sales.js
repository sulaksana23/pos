/**
 * Penjualan yang dibuat saat server tidak terjangkau, disimpan di perangkat ini sampai bisa dikirim.
 */
const PAGE_CACHE = 'pos-kasir';
const ASSET_CACHE = 'pos-kasir-assets';

export function newClientId() {
    // crypto.randomUUID hanya ada di HTTPS dan localhost, sedangkan kasir sering dibuka lewat IP jaringan toko.
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
}

// Token di cookie selalu yang terbaru, sedangkan token di halaman bisa berasal dari salinan offline.
export function csrfHeader() {
    const cookie = document.cookie.split('; ').find(part => part.startsWith('XSRF-TOKEN='));

    return cookie
        ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) }
        : { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content };
}

export function readQueue(key) {
    try {
        return JSON.parse(localStorage.getItem('pos-offline:' + key)) || [];
    } catch (error) {
        return [];
    }
}

export function writeQueue(key, sales) {
    if (sales.length > 0) localStorage.setItem('pos-offline:' + key, JSON.stringify(sales));
    else localStorage.removeItem('pos-offline:' + key);
}

/**
 * Simpan halaman kasir beserta asetnya supaya tetap bisa dibuka tanpa jaringan.
 */
export async function keepKasirPage() {
    if (!window.caches || !navigator.onLine) return;

    try {
        const assets = performance.getEntriesByType('resource')
            .map(entry => entry.name)
            .filter(url => url.startsWith(location.origin + '/build/assets/'));
        const store = await caches.open(ASSET_CACHE);
        const kept = await store.keys();

        await Promise.all(kept.filter(request => !assets.includes(request.url)).map(request => store.delete(request)));
        await Promise.all(assets.map(async url => (await store.match(url)) || store.add(url)));

        const response = await fetch('/kasir', { headers: { 'Accept': 'text/html' } });
        if (response.ok && !response.redirected) await (await caches.open(PAGE_CACHE)).put('/kasir', response);
    } catch (error) {
        // Belum bisa disimpan; dicoba lagi saat kasir dibuka berikutnya.
    }
}
