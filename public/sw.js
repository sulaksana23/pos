/**
 * Service worker POS.
 *
 * Strategi:
 * - Precache: halaman offline + ikon aplikasi.
 * - Cache-first: aset build Vite (/build/assets/*, nama file ber-hash) dan /icons/*.
 * - Network-first: navigasi halaman; jika jaringan gagal tampilkan offline.html.
 *   Hanya halaman kasir yang disimpan (oleh resources/js/lib/offlineSales.ts) supaya tetap bisa berjualan;
 *   salinannya dihapus di halaman login. Halaman lain TIDAK pernah disimpan.
 * - Request selain GET (POST transaksi, dll.), JSON/API, dan origin lain
 *   tidak disentuh sama sekali. Penjualan offline diantrekan oleh halaman kasir sendiri.
 *
 * Naikkan VERSION untuk membuang cache lama saat activate.
 */
const VERSION = 'v2';
const PRECACHE = `pos-precache-${VERSION}`;
const RUNTIME = `pos-runtime-${VERSION}`;
const KASIR = 'pos-kasir';
const KASIR_ASSETS = 'pos-kasir-assets';
const OFFLINE_URL = '/offline.html';

const PRECACHE_URLS = [
    OFFLINE_URL,
    '/icons/icon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon-maskable-512.png',
    '/apple-touch-icon.png',
];

// Install: simpan halaman offline & ikon, langsung aktif.
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(PRECACHE)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting()),
    );
});

// Activate: hapus cache versi lama, ambil alih semua tab.
self.addEventListener('activate', (event) => {
    const keep = [PRECACHE, RUNTIME, KASIR, KASIR_ASSETS];
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => !keep.includes(key)).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

/** Aset statis yang aman di-cache (nama file ber-hash / ikon). */
function isStaticAsset(url) {
    return url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/');
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // Hanya GET dari origin sendiri; POST/PUT/DELETE & origin lain langsung ke jaringan.
    if (request.method !== 'GET') {
        return;
    }
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Navigasi: network-first, tanpa menyimpan HTML; fallback ke halaman offline.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => {
                const kasir =
                    url.pathname === '/kasir'
                        ? await caches.match('/kasir', { cacheName: KASIR, ignoreVary: true })
                        : null;
                return kasir || caches.match(OFFLINE_URL);
            }),
        );
        return;
    }

    // Aset statis: cache-first, simpan respons sukses ke runtime cache.
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ||
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const copy = response.clone();
                            caches.open(RUNTIME).then((cache) => cache.put(request, copy));
                        }
                        return response;
                    }),
            ),
        );
    }

    // Selain itu (JSON/API, dll.): biarkan browser menangani tanpa cache.
});
