export default function selfOrder(config) {
    return {
        products: config.products,
        existingBill: config.existingBill,
        statusUrl: config.statusUrl,
        cancelUrl: config.cancelUrl,
        payUrl: config.payUrl,
        paying: false,
        payError: null,
        keyword: '',
        activeCategory: 'all',
        cart: [],
        lineSeq: 0,
        modifierProduct: null,
        modifierSelection: {},
        customerName: '',
        note: '',
        cartOpen: false,
        submitting: false,
        success: null,
        error: null,
        polling: false,
        poller: null,
        orderClosed: false,
        closedPaid: false,
        closedCancelled: false,
        cancelling: false,
        cancelError: null,

        lastPolledAt: 0,
        channelName: null,

        init() {
            // Polling tetap jalan sebagai cadangan: tiap 5 detik, atau tiap 30 detik
            // bila WebSocket (Echo/Reverb) tersambung.
            this.poller = window.setInterval(() => {
                if (document.hidden) return;

                // Pembayaran tidak diumumkan lewat WebSocket, jadi selama kode tampil tetap ditanya cepat.
                const interval = window.echoConnected?.() && this.existingBill?.payment?.status !== 'pending' ? 30000 : 5000;

                if (Date.now() - this.lastPolledAt >= interval - 500) {
                    this.pollStatus();
                }
            }, 5000);

            this.listenRealtime();
        },

        listenRealtime() {
            const match = /\/order\/([^/]+)\/status/.exec(new URL(this.statusUrl, window.location.href).pathname);

            if (! window.Echo || ! match) return;

            this.channelName = 'self-order.' + match[1];
            window.Echo.channel(this.channelName).listen('.status.changed', () => this.pollStatus());
        },

        destroy() {
            if (this.poller) {
                window.clearInterval(this.poller);
            }

            if (this.channelName && window.Echo) {
                window.Echo.leaveChannel(this.channelName);
            }
        },

        format(value) {
            return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID');
        },

        statusKey() {
            return this.existingBill?.status_key || 'pending';
        },

        statusBarClass() {
            switch (this.statusKey()) {
                case 'cooking': return 'border-cyan-100 bg-cyan-50/90 text-cyan-800';
                case 'ready': return 'border-amber-100 bg-amber-50/90 text-amber-800';
                case 'completed': return 'border-emerald-100 bg-emerald-50/90 text-emerald-800';
                default: return 'border-slate-200 bg-white/90 text-slate-600';
            }
        },

        statusDotClass() {
            switch (this.statusKey()) {
                case 'cooking': return 'bg-cyan-500';
                case 'ready': return 'bg-amber-500';
                case 'completed': return 'bg-emerald-500';
                default: return 'bg-slate-400';
            }
        },

        statusBoxClass() {
            switch (this.statusKey()) {
                case 'cooking': return 'bg-cyan-50/70 ring-cyan-100';
                case 'ready': return 'bg-amber-50/70 ring-amber-100';
                case 'completed': return 'bg-emerald-50/70 ring-emerald-100';
                default: return 'bg-slate-50 ring-slate-100';
            }
        },

        statusIconClass() {
            switch (this.statusKey()) {
                case 'cooking': return 'bg-cyan-600 text-white';
                case 'ready': return 'bg-amber-500 text-white';
                case 'completed': return 'bg-emerald-500 text-white';
                default: return 'bg-slate-200 text-slate-600';
            }
        },

        statusTextClass() {
            switch (this.statusKey()) {
                case 'cooking': return 'text-cyan-800';
                case 'ready': return 'text-amber-800';
                case 'completed': return 'text-emerald-800';
                default: return 'text-slate-800';
            }
        },

        currentTimelineIndex() {
            const timeline = this.existingBill?.timeline || [];
            const index = timeline.findIndex(event => !event.done);

            return index === -1 ? timeline.length : index;
        },

        nextEventDone(index) {
            return Boolean(this.existingBill?.timeline?.[index + 1]?.done);
        },

        categories() {
            return [...new Set(this.products.map(p => (p.category || '').trim()).filter(Boolean))].sort();
        },

        filteredProducts() {
            const q = this.keyword.toLowerCase().trim();
            const category = this.activeCategory;

            return this.products.filter(p =>
                (category === 'all' || (p.category || '') === category) &&
                (!q ||
                    p.name.toLowerCase().includes(q) ||
                    (p.category || '').toLowerCase().includes(q))
            );
        },

        cartQty(productId) {
            return this.cart.filter(line => line.id === productId).reduce((sum, line) => sum + line.qty, 0);
        },

        addToCart(product) {
            if (product.stock <= 0 || this.cartQty(product.id) >= product.stock) return;

            this.success = null;

            if ((product.modifier_groups || []).length > 0) {
                this.modifierProduct = product;
                this.modifierSelection = {};
                return;
            }

            this.pushLine(product, [], '', 0);
        },

        pushLine(product, modifierIds, modifierLabel, extra) {
            const key = modifierIds.join(',');
            const line = this.cart.find(item => item.id === product.id && !item.note && (item.modifierIds || []).join(',') === key);
            if (line) {
                line.qty++;
                return;
            }

            this.cart.push({
                lineId: ++this.lineSeq,
                id: product.id,
                name: product.name,
                price: product.price + extra,
                stock: product.stock,
                qty: 1,
                note: '',
                modifierIds,
                modifierLabel,
            });
        },

        toggleModifier(group, option) {
            const current = this.modifierSelection[group.id] || [];
            let next;
            if (group.is_multiple) {
                next = current.includes(option.id) ? current.filter(id => id !== option.id) : [...current, option.id];
            } else {
                next = current.includes(option.id) && !group.is_required ? [] : [option.id];
            }
            this.modifierSelection = { ...this.modifierSelection, [group.id]: next };
        },

        selectedModifierOptions() {
            return (this.modifierProduct?.modifier_groups || []).flatMap(group =>
                group.options.filter(option => (this.modifierSelection[group.id] || []).includes(option.id))
            );
        },

        modifierSelectionExtra() {
            return this.selectedModifierOptions().reduce((sum, option) => sum + option.price, 0);
        },

        modifierSelectionValid() {
            return (this.modifierProduct?.modifier_groups || []).every(group =>
                !group.is_required || (this.modifierSelection[group.id] || []).length > 0
            );
        },

        confirmModifiers() {
            if (!this.modifierProduct || !this.modifierSelectionValid()) return;
            const options = this.selectedModifierOptions();
            this.pushLine(
                this.modifierProduct,
                options.map(option => option.id).sort((a, b) => a - b),
                options.map(option => option.name).join(', '),
                this.modifierSelectionExtra(),
            );
            this.modifierProduct = null;
        },

        changeQty(line, delta) {
            const others = this.cart.filter(item => item.id === line.id && item !== line).reduce((sum, item) => sum + item.qty, 0);
            const max = Math.max(0, line.stock - others);
            line.qty = Math.min(max, line.qty + delta);

            if (line.qty <= 0) {
                this.removeLine(line);
            }
        },

        removeLine(line) {
            this.cart = this.cart.filter(item => item !== line);
        },

        itemsCount() {
            return this.cart.reduce((sum, line) => sum + line.qty, 0);
        },

        subtotal() {
            return this.cart.reduce((sum, line) => sum + line.price * line.qty, 0);
        },

        async pollStatus() {
            if (! this.existingBill || this.polling) return;

            this.polling = true;
            this.lastPolledAt = Date.now();

            try {
                const response = await fetch(this.statusUrl, { headers: { 'Accept': 'application/json' } });

                if (! response.ok) return;

                const data = await response.json();

                if (data.open_bill) {
                    this.existingBill = data.open_bill;
                    return;
                }

                // Pesanan sudah dilunasi (atau dihapus) di kasir.
                this.existingBill = null;
                this.cartOpen = false;
                this.closedPaid = Boolean(data.paid);
                this.closedCancelled = false;
                this.orderClosed = true;
            } catch (error) {
                // Koneksi terputus sementara: coba lagi di putaran berikutnya.
            } finally {
                this.polling = false;
            }
        },

        async submit() {
            if (this.submitting || this.cart.length === 0) return;

            this.submitting = true;
            this.error = null;

            try {
                const response = await fetch(config.storeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        customer_name: this.customerName || null,
                        note: this.note || null,
                        items: this.cart.map(line => ({
                            product_id: line.id,
                            qty: line.qty,
                            note: line.note || null,
                            modifier_ids: line.modifierIds || [],
                        })),
                    }),
                });

                const data = await response.json();

                if (!response.ok) {
                    this.error = data.message || 'Pesanan gagal dikirim. Coba lagi.';
                    return;
                }

                this.existingBill = data.open_bill;
                this.success = data.message;
                this.orderClosed = false;
                this.closedPaid = false;
                this.closedCancelled = false;
                this.cart = [];
                this.cartOpen = false;

                window.setTimeout(() => { this.success = null; }, 8000);
            } catch (error) {
                this.error = 'Tidak dapat terhubung ke server.';
            } finally {
                this.submitting = false;
            }
        },

        async payOrder() {
            if (! this.existingBill || this.paying) return;

            this.paying = true;
            this.payError = null;

            try {
                const response = await fetch(this.payUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });
                const data = await response.json();

                if (! response.ok) {
                    this.payError = data.message || 'Kode QRIS gagal dibuat. Coba lagi atau bayar di kasir.';
                    return;
                }

                this.existingBill = data.open_bill;
            } catch (error) {
                this.payError = 'Tidak dapat terhubung ke server.';
            } finally {
                this.paying = false;
            }
        },

        async cancelOrder() {
            if (! this.existingBill || this.cancelling) return;

            if (! window.confirm('Batalkan pesanan meja ini? Pesanan akan dihapus dari dapur.')) return;

            this.cancelling = true;
            this.cancelError = null;

            try {
                const response = await fetch(this.cancelUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });

                const data = await response.json();

                if (! response.ok) {
                    this.cancelError = data.message || 'Pesanan gagal dibatalkan.';
                    return;
                }

                this.existingBill = null;
                this.orderClosed = true;
                this.closedPaid = false;
                this.closedCancelled = true;
                this.success = data.message;
                window.setTimeout(() => { this.success = null; }, 8000);
            } catch (error) {
                this.cancelError = 'Tidak dapat terhubung ke server.';
            } finally {
                this.cancelling = false;
            }
        },
    };
}
