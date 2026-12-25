import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
    interface Window {
        Pusher: typeof Pusher;
    }
}

/**
 * Connects Laravel Echo to Reverb only when the application key is configured.
 * Without a key, echo stays null and pages fall back to polling.
 */
const key = import.meta.env.VITE_REVERB_APP_KEY;

export let echo: Echo<'reverb'> | null = null;

if (key) {
    window.Pusher = Pusher;

    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';

    try {
        echo = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
            wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
            wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
            forceTLS: scheme === 'https',
            enabledTransports: ['ws', 'wss'],
        });
    } catch (error) {
        console.warn('Echo gagal diinisialisasi, memakai polling.', error);
        echo = null;
    }
}

/** Whether the WebSocket connection is currently established. */
export function echoConnected(): boolean {
    const connection = echo?.connector?.pusher?.connection as { state?: string } | undefined;

    return connection?.state === 'connected';
}
