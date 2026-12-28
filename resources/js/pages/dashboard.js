const REFRESH_MS = 30_000;

// Angka naik dari nol hanya saat halaman dibuka; pembaruan berikutnya langsung diganti.
function countUp(element) {
    const match = element.textContent.match(/\d[\d.]*/);
    const target = match ? Number(match[0].replaceAll('.', '')) : 0;

    if (target === 0 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const text = element.textContent;
    const start = performance.now();

    const step = now => {
        const progress = Math.min(1, (now - start) / 700);
        const value = Math.round(target * (1 - (1 - progress) ** 3));
        element.textContent = progress === 1 ? text : text.replace(match[0], value.toLocaleString('id-ID'));
        if (progress < 1 && element.isConnected) requestAnimationFrame(step);
    };

    requestAnimationFrame(step);
}

export default function dashboard() {
    return {
        rankBy: 'qty',
        refreshing: false,
        updatedAt: '',

        init() {
            this.stamp();
            this.$root.querySelectorAll('[data-count-up]').forEach(countUp);
            this.timer = setInterval(() => document.hidden || this.refresh(), REFRESH_MS);
        },

        destroy() {
            clearInterval(this.timer);
        },

        stamp() {
            this.updatedAt = new Date().toLocaleTimeString('id-ID');
        },

        choosePeriod(url) {
            history.replaceState(history.state, '', url);
            this.refresh();
        },

        // Ambil halaman yang sama dan ganti hanya bagian angkanya, supaya gulir dan pilihan tetap di tempat.
        async refresh() {
            const url = location.href;
            this.refreshing = true;

            try {
                const response = await fetch(url, { headers: { 'Accept': 'text/html' } });
                if (!response.ok || response.redirected) return;

                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const live = page.querySelector('[x-ref="live"]');
                if (!live || url !== location.href) return;

                live.querySelectorAll('.animate-rise-in').forEach(element => element.classList.remove('animate-rise-in'));
                this.$refs.live.innerHTML = live.innerHTML;
                this.stamp();
            } catch (error) {
                // Jaringan putus sebentar: angka lama tetap tampil sampai pembaruan berikutnya.
            } finally {
                this.refreshing = false;
            }
        },
    };
}
