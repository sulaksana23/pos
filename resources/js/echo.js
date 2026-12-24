import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Hubungkan Laravel Echo ke Reverb hanya bila kunci aplikasi dikonfigurasi.
 * Tanpa kunci, window.Echo tetap null dan halaman memakai polling biasa.
 */
const key = import.meta.env.VITE_REVERB_APP_KEY;

window.Echo = null;

if (key) {
    window.Pusher = Pusher;

    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';

    try {
        window.Echo = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
            wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
            wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
            forceTLS: scheme === 'https',
            enabledTransports: ['ws', 'wss'],
        });
    } catch (error) {
        console.warn('Echo gagal diinisialisasi, memakai polling.', error);
        window.Echo = null;
    }
}

/**
 * Apakah koneksi WebSocket sedang tersambung.
 */
export function echoConnected() {
    return window.Echo?.connector?.pusher?.connection?.state === 'connected';
}

window.echoConnected = echoConnected;
