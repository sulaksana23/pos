// Isi keranjang dikirim dari tab kasir ke layar pelanggan lewat browser yang sama.
export const DISPLAY_CHANNEL = 'pos-customer-display';

export default function customerDisplay() {
    return {
        kind: 'idle',
        state: {},

        init() {
            if (typeof BroadcastChannel === 'undefined') return;

            const channel = new BroadcastChannel(DISPLAY_CHANNEL);
            channel.onmessage = event => {
                if (event.data.kind === 'hello') return;
                this.state = event.data;
                this.kind = event.data.kind;
            };
            channel.postMessage({ kind: 'hello' });
        },

        rupiah(value) {
            return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
        },
    };
}
