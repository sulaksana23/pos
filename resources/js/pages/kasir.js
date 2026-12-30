import { csrfHeader, keepKasirPage, newClientId, readQueue, writeQueue } from '../offline-sales';
import { DISPLAY_CHANNEL } from './customer-display';

export default function kasir(config) {
    const display = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel(DISPLAY_CHANNEL);

    return {
        products: config.products,
        promotions: config.promotions,
        qrisEnabled: config.qrisEnabled,
        servesTables: config.servesTables,
        qris: null,
        qrisError: '',
        qrisBusy: false,
        defaultTaxRate: config.defaultTaxRate,
        keyword: '',
        scanError: '',
        activeCategory: 'all',
        cart: [],
        lineSeq: 0,
        discountValue: null,
        discountMode: 'nominal',
        taxRate: config.defaultTaxRate,
        payments: [{ method: 'cash', amount: null }],
        paymentMethods: [
            { value: 'cash', label: 'Tunai' },
            { value: 'qris', label: 'QRIS' },
            { value: 'transfer', label: 'Transfer' },
            { value: 'card', label: 'Kartu' },
            { value: 'credit', label: 'Kasbon' },
        ],
        orderType: config.servesTables ? 'dine_in' : 'takeaway',
        orderTypeList: config.orderTypeList,
        tableNumber: '',
        customerName: '',
        orderNote: '',
        tables: config.tables,
        prefill: config.prefill,
        openBills: config.openBills,
        activeBill: null,
        movingBillId: null,
        mergingBillId: null,
        splittingBillId: null,
        splitSelection: {},
        splittingBusy: false,
        billModalOpen: false,
        savingBill: false,
        flash: null,
        submitting: false,
        receipt: null,
        mobileCartOpen: false,
        modifierProduct: null,
        modifierSelection: {},
        loyalty: config.loyalty,
        customer: null,
        customerQuery: '',
        customerResults: [],
        customerSearching: false,
        customerSaving: false,
        redeemPoints: null,
        queued: readQueue(config.sessionKey),
        queueOpen: false,
        syncing: false,
        online: navigator.onLine,
        clientId: null,
        voucher: null,
        voucherCode: '',
        voucherChecking: false,
        voucherError: null,

        init() {
            this.$watch('qris', () => this.waitForQris());
            Alpine.effect(() => display?.postMessage(this.displayState()));
            // Layar yang baru dibuka meminta isi terakhir.
            display?.addEventListener('message', event => {
                if (event.data?.kind === 'hello') display.postMessage(this.displayState());
            });

            // Stok dari server belum tahu tentang penjualan yang masih mengantre di sini.
            this.queued.forEach(entry => this.takeStock(entry.cart));
            this.syncQueue();
            setInterval(() => this.syncQueue(), 30000);
            window.addEventListener('online', () => {
                this.online = true;
                this.syncQueue();
                // Jaringan sering baru benar-benar siap beberapa saat setelah browser mengabarkannya.
                setTimeout(() => this.syncQueue(), 3000);
            });
            window.addEventListener('offline', () => { this.online = false; });
            window.addEventListener('load', keepKasirPage);

            if (this.prefill?.table_number) {
                this.orderType = 'dine_in';
                this.tableNumber = this.prefill.table_number;
            }

            if (this.prefill?.customer_name) {
                this.customerName = this.prefill.customer_name;
            }
        },

        filteredProducts() {
            const q = this.keyword.toLowerCase().trim();
            const category = this.activeCategory;
            return this.products.filter(p =>
                (category === 'all' || (p.category || '') === category) &&
                (!q ||
                    p.name.toLowerCase().includes(q) ||
                    (p.category || '').toLowerCase().includes(q) ||
                    (p.barcode || '').toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q))
            );
        },

        // Alat pemindai mengetik seperti keyboard, jadi kotak pencarian menangkapnya dari mana saja.
        focusSearch(event) {
            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
            const modalOpen = this.receipt || this.modifierProduct || this.billModalOpen;
            if (typing || modalOpen || event.ctrlKey || event.metaKey || event.altKey) return;

            if (event.key === '/') {
                event.preventDefault();
                this.$refs.search.focus();
            } else if (/^[\w-]$/.test(event.key)) {
                this.$refs.search.focus();
            }
        },

        // Enter di kotak pencarian: kode yang sama persis didahulukan, lalu hasil cari tunggal.
        submitSearch() {
            const code = this.keyword.trim().toLowerCase();
            if (!code) return;

            const packed = this.products.find(p => p.units.some(unit => (unit.barcode || '').toLowerCase() === code));

            if (packed) {
                this.addUnit(packed, packed.units.find(unit => (unit.barcode || '').toLowerCase() === code));
                this.keyword = '';
                return;
            }

            const matches = this.filteredProducts();
            const product = this.products.find(p => (p.barcode || '').toLowerCase() === code)
                || this.products.find(p => p.sku.toLowerCase() === code)
                || (matches.length === 1 ? matches[0] : null);

            if (!product) {
                if (matches.length > 0) return;
                this.scanError = 'Barang dengan kode "' + this.keyword.trim() + '" tidak ditemukan.';
            } else if (this.cartQty(product.id) >= product.stock) {
                this.scanError = 'Stok ' + product.name + ' tidak cukup (tersisa ' + this.numberFormat(product.stock) + ').';
            } else {
                this.addToCart(product);
            }

            this.keyword = '';
        },

        categories() {
            return [...new Set(this.products.map(p => (p.category || '').trim()).filter(Boolean))].sort();
        },

        // Dihitung per biji, karena stok dan harga grosir memakai biji walau barangnya dijual per dus.
        cartQty(productId) {
            return this.cart.filter(i => i.id === productId).reduce((sum, i) => sum + i.qty * i.unitSize, 0);
        },

        addUnit(product, unit) {
            if (this.cartQty(product.id) + unit.qty > product.stock) {
                this.scanError = 'Stok ' + product.name + ' tidak cukup untuk satu ' + unit.name + ' (tersisa ' + this.numberFormat(product.stock) + ').';
                return;
            }

            this.scanError = '';

            const item = this.cart.find(i => i.unitId === unit.id && !i.note);
            if (item) {
                item.qty++;
                return;
            }

            this.cart.push({
                lineId: ++this.lineSeq, id: product.id, name: product.name + ' (' + unit.name + ')', price: unit.price,
                stock: product.stock, qty: 1, discountValue: null, discountMode: 'nominal', note: '',
                modifierIds: [], modifierLabel: '', ...this.wholesaleTerms(null), unitId: unit.id, unitSize: unit.qty,
            });
        },

        addToCart(product) {
            if (this.cartQty(product.id) >= product.stock) return;

            this.scanError = '';

            if ((product.modifier_groups || []).length > 0) {
                this.modifierProduct = product;
                this.modifierSelection = {};
                return;
            }

            this.pushCartLine(product, [], '', 0);
        },

        pushCartLine(product, modifierIds, modifierLabel, extra) {
            const key = modifierIds.join(',');
            // Produk sama dengan pilihan sama & tanpa catatan digabung ke baris yang ada.
            const item = this.cart.find(i => i.id === product.id && !i.unitId && !i.note && (i.modifierIds || []).join(',') === key);
            if (item) {
                item.qty++;
                return;
            }
            this.cart.push({
                lineId: ++this.lineSeq, id: product.id, name: product.name, price: product.price + extra,
                stock: product.stock, qty: 1, discountValue: null, discountMode: 'nominal', note: '',
                modifierIds, modifierLabel, ...this.wholesaleTerms(product), unitId: null, unitSize: 1,
            });
        },

        wholesaleTerms(product) {
            const hasTerms = product?.wholesale_min_qty && product.wholesale_price !== null;

            return {
                wholesaleMinQty: hasTerms ? product.wholesale_min_qty : null,
                wholesaleOff: hasTerms ? product.price - product.wholesale_price : 0,
            };
        },

        // Semua baris produk yang sama dihitung bersama untuk mencapai jumlah grosir.
        isWholesale(item) {
            return Boolean(item.wholesaleMinQty) && this.cartQty(item.id) >= item.wholesaleMinQty;
        },

        unitPrice(item) {
            return this.isWholesale(item) ? item.price - item.wholesaleOff : item.price;
        },

        // Harga sekarang sebelum grosir, karena kasir menagih harga terbaru, bukan harga saat disimpan.
        retailPrice(product, item) {
            if (!product) return item.price;

            if (item.unit_id) return product.units.find(unit => unit.id === item.unit_id)?.price ?? item.price;

            return (product.modifier_groups || [])
                .flatMap(group => group.options)
                .filter(option => (item.modifier_ids || []).includes(option.id))
                .reduce((sum, option) => sum + option.price, product.price);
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
            const ids = options.map(option => option.id).sort((a, b) => a - b);
            const label = options.map(option => option.name).join(', ');
            this.pushCartLine(this.modifierProduct, ids, label, this.modifierSelectionExtra());
            this.modifierProduct = null;
        },

        changeQty(item, delta) {
            const others = this.cart.filter(i => i.id === item.id && i !== item).reduce((sum, i) => sum + i.qty * i.unitSize, 0);
            const max = Math.max(0, Math.floor((item.stock - others) / item.unitSize));
            item.qty = Math.min(max, item.qty + delta);
            if (item.qty <= 0) this.cart = this.cart.filter(i => i !== item);
        },

        clearCart() {
            this.cart = [];
            this.payments = [{ method: 'cash', amount: null }];
            this.discountValue = null;
            this.clientId = null;
            this.qris = null;
            this.qrisError = '';
        },

        resetOrderFields() {
            this.orderType = this.servesTables ? 'dine_in' : 'takeaway';
            this.tableNumber = '';
            this.customerName = '';
            this.orderNote = '';
        },

        orderPayload() {
            return {
                order_type: this.orderType,
                table_number: this.orderType === 'dine_in' ? (this.tableNumber || null) : null,
                customer_name: this.customerName || null,
                order_note: this.orderNote || null,
            };
        },

        async saveBill() {
            if (this.cart.length === 0 || this.savingBill) return;

            if (this.needsTable()) {
                alert('Pilih meja dulu untuk pesanan dine-in.');
                return;
            }

            this.savingBill = true;

            try {
                const response = await fetch(config.routes.openBillsStore, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        open_bill_id: this.activeBill?.id || null,
                        ...this.orderPayload(),
                        customer_id: this.customer?.id || null,
                        note: this.orderNote || null,
                        items: this.cart.map(i => ({
                            product_id: i.id,
                            qty: i.qty,
                            discount: this.itemDiscountAmount(i),
                            note: i.note || null,
                            modifier_ids: i.modifierIds || [],
                            unit_id: i.unitId,
                        })),
                    }),
                });

                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || 'Terjadi kesalahan.');
                    return;
                }

                const bill = data.open_bill;
                const index = this.openBills.findIndex(b => b.id === bill.id);
                if (index >= 0) this.openBills.splice(index, 1, bill);
                else this.openBills.unshift(bill);

                this.activeBill = null;
                this.resetOrderFields();
                this.clearCart();
                this.clearCustomer();
                this.flash = 'Pesanan ' + bill.code + ' disimpan (belum dibayar).';
                setTimeout(() => { this.flash = null; }, 4000);
            } catch (error) {
                alert('Tidak dapat terhubung ke server.');
            } finally {
                this.savingBill = false;
            }
        },

        openBill(bill) {
            this.cart = bill.items.map(item => {
                const product = this.products.find(p => p.id === item.product_id);

                return {
                    lineId: ++this.lineSeq,
                    id: item.product_id,
                    name: item.unit_id ? item.name : product?.name || item.name,
                    price: this.retailPrice(product, item),
                    ...this.wholesaleTerms(item.unit_id ? null : product),
                    unitId: item.unit_id,
                    unitSize: item.unit_qty,
                    stock: product?.stock ?? item.qty * item.unit_qty,
                    qty: item.qty,
                    discountValue: item.discount || null,
                    discountMode: 'nominal',
                    note: item.note || '',
                    modifierIds: item.modifier_ids || [],
                    modifierLabel: item.modifiers || '',
                };
            });
            this.orderType = bill.order_type || 'dine_in';
            this.tableNumber = bill.table_number || '';
            this.customerName = bill.customer_name || '';
            this.orderNote = bill.note || '';
            this.customer = bill.customer;
            this.redeemPoints = null;
            this.activeBill = { id: bill.id, code: bill.code };
            this.billModalOpen = false;
            // Uang yang sudah dibayar pelanggan dari mejanya ikut dihitung; sisanya ditagih di sini.
            this.payments = bill.qris_paid
                ? [{ method: 'qris', amount: bill.qris_paid.amount, chargeId: bill.qris_paid.id }]
                : [{ method: 'cash', amount: null }];
            this.discountValue = null;
        },

        releaseBill() {
            this.activeBill = null;
        },

        isTableOccupied(number) {
            return this.openBills.some(b => b.table_number === number);
        },

        needsTable() {
            return this.servesTables && this.orderType === 'dine_in' && this.tables.length > 0 && !this.tableNumber;
        },

        async moveBill(bill, tableNumber) {
            try {
                const response = await fetch(config.routes.openBillsMove.replace('ID', bill.id), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ table_number: tableNumber }),
                });

                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || 'Gagal memindahkan meja.');
                    return;
                }

                const index = this.openBills.findIndex(b => b.id === bill.id);
                if (index >= 0) this.openBills.splice(index, 1, data.open_bill);
                if (this.activeBill?.id === bill.id) this.tableNumber = data.open_bill.table_number || '';
                this.movingBillId = null;
            } catch (error) {
                alert('Tidak dapat terhubung ke server.');
            }
        },

        replaceBill(bill) {
            const index = this.openBills.findIndex(b => b.id === bill.id);
            if (index >= 0) this.openBills.splice(index, 1, bill);
            else this.openBills.unshift(bill);
        },

        toggleMerge(bill) {
            this.splittingBillId = null;
            this.movingBillId = null;
            this.mergingBillId = this.mergingBillId === bill.id ? null : bill.id;
        },

        toggleSplit(bill) {
            this.mergingBillId = null;
            this.movingBillId = null;

            if (this.splittingBillId === bill.id) {
                this.splittingBillId = null;
                return;
            }

            this.splittingBillId = bill.id;
            this.splitSelection = {};
        },

        splitQty(item) {
            return this.splitSelection[item.id] || 0;
        },

        changeSplitQty(item, delta) {
            const current = this.splitSelection[item.id] || 0;
            const next = Math.min(item.qty, Math.max(0, current + delta));
            this.splitSelection = { ...this.splitSelection, [item.id]: next };
        },

        splitSelectedCount() {
            return Object.values(this.splitSelection).reduce((sum, qty) => sum + (Number(qty) || 0), 0);
        },

        async mergeBill(target, source) {
            if (!confirm('Gabungkan ' + source.code + ' ke ' + target.code + '? Pesanan ' + source.code + ' akan dihapus.')) return;

            try {
                const response = await fetch(config.routes.openBillsMerge.replace('ID', target.id), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ source_bill_id: source.id }),
                });

                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || 'Gagal menggabungkan pesanan.');
                    return;
                }

                this.replaceBill(data.open_bill);
                this.openBills = this.openBills.filter(b => b.id !== source.id);
                this.mergingBillId = null;

                if (this.activeBill?.id === target.id || this.activeBill?.id === source.id) {
                    this.openBill(data.open_bill);
                }

                this.flash = 'Pesanan ' + source.code + ' digabung ke ' + data.open_bill.code + '.';
                setTimeout(() => { this.flash = null; }, 4000);
            } catch (error) {
                alert('Tidak dapat terhubung ke server.');
            }
        },

        async splitBill(bill) {
            const items = Object.entries(this.splitSelection)
                .map(([itemId, qty]) => ({ open_bill_item_id: Number(itemId), qty: Number(qty) || 0 }))
                .filter(row => row.qty > 0);

            if (items.length === 0 || this.splittingBusy) return;

            this.splittingBusy = true;

            try {
                const response = await fetch(config.routes.openBillsSplit.replace('ID', bill.id), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ items }),
                });

                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || 'Gagal memisah pesanan.');
                    return;
                }

                this.replaceBill(data.open_bill);
                this.openBills.unshift(data.split_bill);
                this.splittingBillId = null;
                this.splitSelection = {};

                if (this.activeBill?.id === bill.id) {
                    this.openBill(data.open_bill);
                }

                this.flash = 'Pesanan dipisah ke ' + data.split_bill.code + '.';
                setTimeout(() => { this.flash = null; }, 4000);
            } catch (error) {
                alert('Tidak dapat terhubung ke server.');
            } finally {
                this.splittingBusy = false;
            }
        },

        async deleteBill(bill) {
            const warning = bill.qris_paid
                ? ' Pelanggan sudah membayar ' + this.priceFormat(bill.qris_paid.amount) + ' lewat QRIS; uangnya harus kamu kembalikan.'
                : '';
            if (!confirm('Hapus pesanan ' + bill.code + '?' + warning)) return;

            try {
                const response = await fetch(config.routes.openBillsDestroy.replace('ID', bill.id), {
                    method: 'DELETE',
                    headers: {
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                });

                if (!response.ok) {
                    alert((await response.json()).message || 'Gagal menghapus pesanan.');
                    return;
                }

                this.openBills = this.openBills.filter(b => b.id !== bill.id);
                if (this.activeBill?.id === bill.id) this.activeBill = null;
            } catch (error) {
                alert('Tidak dapat terhubung ke server.');
            }
        },

        itemsCount() {
            return this.cart.reduce((sum, i) => sum + i.qty, 0);
        },

        subtotalPrice() {
            return this.cart.reduce((sum, i) => sum + this.unitPrice(i) * i.qty, 0);
        },

        // Diskon nominal satu baris keranjang (mode Rp atau %).
        itemDiscountAmount(item) {
            const gross = this.unitPrice(item) * item.qty;
            const value = Number(item.discountValue) || 0;
            if (value <= 0 || gross <= 0) return 0;
            const amount = item.discountMode === 'percent'
                ? Math.round(gross * Math.min(value, 100) / 100)
                : Math.round(value);
            return Math.min(gross, Math.max(0, amount));
        },

        // Promo dengan potongan terbesar untuk baris ini, dihitung sama seperti di server.
        promotionFor(item) {
            const price = this.unitPrice(item);
            const left = price * item.qty - this.itemDiscountAmount(item);
            const category = this.products.find(p => p.id === item.id)?.category ?? null;
            let best = null;

            for (const promotion of this.promotions) {
                const covered = promotion.product_id !== null
                    ? promotion.product_id === item.id
                    : promotion.category === null || promotion.category === category;
                if (!covered) continue;

                const amount = Math.min(left, promotion.kind === 'percent'
                    ? Math.floor(price * item.qty * promotion.percent / 100)
                    : Math.floor(item.qty / (promotion.buy_qty + promotion.free_qty)) * promotion.free_qty * price);

                if (amount > (best?.amount ?? 0)) best = { name: promotion.name, amount };
            }

            return best;
        },

        itemDiscountTotal() {
            return this.cart.reduce((sum, item) => sum + this.itemDiscountAmount(item), 0);
        },

        promotionTotal() {
            return this.cart.reduce((sum, item) => sum + (this.promotionFor(item)?.amount ?? 0), 0);
        },

        itemNet(item) {
            return this.unitPrice(item) * item.qty - this.itemDiscountAmount(item) - (this.promotionFor(item)?.amount ?? 0);
        },

        netSubtotalPrice() {
            return this.cart.reduce((sum, item) => sum + this.itemNet(item), 0);
        },

        discountAmount() {
            const subtotal = this.netSubtotalPrice();
            const value = Number(this.discountValue) || 0;
            if (value <= 0 || subtotal <= 0) return 0;
            const amount = this.discountMode === 'percent'
                ? Math.round(subtotal * Math.min(value, 100) / 100)
                : Math.round(value);
            return Math.min(subtotal, Math.max(0, amount));
        },

        voucherDiscount() {
            if (!this.voucher) return 0;
            const base = Math.max(0, this.netSubtotalPrice() - this.discountAmount());
            if (base < (this.voucher.min_spend || 0)) return 0;
            let amount = this.voucher.type === 'percent'
                ? Math.round(base * Math.min(this.voucher.value, 100) / 100)
                : this.voucher.value;
            if (this.voucher.type === 'percent' && this.voucher.max_discount) amount = Math.min(amount, this.voucher.max_discount);
            return Math.max(0, Math.min(base, amount));
        },

        async applyVoucher() {
            const code = this.voucherCode.trim();
            if (!code || this.voucherChecking) return;
            this.voucherChecking = true;
            this.voucherError = null;
            try {
                const spend = Math.max(0, this.netSubtotalPrice() - this.discountAmount());
                const response = await fetch(config.routes.vouchersCheck + '?code=' + encodeURIComponent(code) + '&spend=' + spend, {
                    headers: { 'Accept': 'application/json' },
                });
                const data = await response.json();
                if (!response.ok) {
                    this.voucherError = data.message || 'Voucher tidak bisa dipakai.';
                    return;
                }
                this.voucher = data;
                this.voucherCode = '';
            } catch (error) {
                this.voucherError = 'Tidak dapat terhubung ke server.';
            } finally {
                this.voucherChecking = false;
            }
        },

        removeVoucher() {
            this.voucher = null;
            this.voucherCode = '';
            this.voucherError = null;
        },

        maxRedeemablePoints() {
            if (!this.customer || this.loyalty.point_value <= 0) return 0;
            const remaining = Math.max(0, this.netSubtotalPrice() - this.discountAmount() - this.voucherDiscount());
            return Math.min(this.customer.points, Math.floor(remaining / this.loyalty.point_value));
        },

        pointsDiscount() {
            const points = Math.min(Number(this.redeemPoints) || 0, this.maxRedeemablePoints());
            return points * this.loyalty.point_value;
        },

        taxAmount() {
            const rate = Math.max(0, Math.min(100, Number(this.taxRate) || 0));
            return Math.round((this.netSubtotalPrice() - this.discountAmount() - this.voucherDiscount() - this.pointsDiscount()) * rate / 100);
        },

        totalBeforeRounding() {
            return this.netSubtotalPrice() - this.discountAmount() - this.voucherDiscount() - this.pointsDiscount() + this.taxAmount();
        },

        // Total yang seluruhnya dibayar tunai dibulatkan ke bawah, sama seperti di server.
        rounding() {
            const total = this.totalBeforeRounding();
            return config.cashRounding > 0 && total > 0 && this.payments.every(p => p.method === 'cash') ? total % config.cashRounding : 0;
        },

        grandTotal() {
            return this.totalBeforeRounding() - this.rounding();
        },

        discountOverLimit() {
            return (this.itemDiscountTotal() + this.discountAmount()) * 100 > this.subtotalPrice() * config.maxDiscount;
        },

        creditOverLimit() {
            const limit = this.customer?.credit_limit ?? null;
            return limit !== null && this.creditTotal() > 0 && this.customer.debt + this.creditTotal() > limit;
        },

        async searchCustomers() {
            const query = this.customerQuery.trim();
            if (query === '') {
                this.customerResults = [];
                return;
            }
            this.customerSearching = true;
            try {
                const response = await fetch(config.routes.customersSearch + '?q=' + encodeURIComponent(query), {
                    headers: { 'Accept': 'application/json' },
                });
                const data = await response.json();
                if (query === this.customerQuery.trim()) this.customerResults = data.customers || [];
            } catch (error) {
                this.customerResults = [];
            } finally {
                this.customerSearching = false;
            }
        },

        selectCustomer(customer) {
            this.customer = customer;
            this.customerQuery = '';
            this.customerResults = [];
            this.redeemPoints = null;
            if (!this.customerName) this.customerName = customer.name;
        },

        clearCustomer() {
            this.customer = null;
            this.redeemPoints = null;
        },

        async quickAddCustomer() {
            const query = this.customerQuery.trim();
            if (query === '' || this.customerSaving) return;
            // Input berupa angka dianggap no. HP, selain itu nama.
            const isPhone = /^[0-9+\s-]{6,}$/.test(query);
            const name = isPhone ? (this.customerName || 'Pelanggan') : query;
            this.customerSaving = true;
            try {
                const response = await fetch(config.routes.customersStore, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ name, phone: isPhone ? query : null }),
                });
                const data = await response.json();
                if (!response.ok) {
                    alert(data.message || 'Gagal menambah pelanggan.');
                    return;
                }
                this.selectCustomer(data.customer);
            } catch (error) {
                alert('Tidak dapat terhubung ke server.');
            } finally {
                this.customerSaving = false;
            }
        },

        toggleDiscountMode() {
            this.discountMode = this.discountMode === 'nominal' ? 'percent' : 'nominal';
            this.discountValue = null;
        },

        toggleItemDiscount(item) {
            item.discountMode = item.discountMode === 'nominal' ? 'percent' : 'nominal';
            item.discountValue = null;
        },

        paidTotal() {
            return this.payments.reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
        },

        nonCashTotal() {
            return this.payments.reduce((sum, p) => sum + (p.method !== 'cash' ? (Number(p.amount) || 0) : 0), 0);
        },

        creditTotal() {
            return this.payments.reduce((sum, p) => sum + (p.method === 'credit' ? (Number(p.amount) || 0) : 0), 0);
        },

        needsCustomer() {
            return !this.customer && this.payments.some(p => p.method === 'credit');
        },

        change() {
            return Math.max(0, this.paidTotal() - this.grandTotal());
        },

        addPayment() {
            const remaining = Math.max(0, this.grandTotal() - this.paidTotal());
            this.payments.push({ method: this.payments.some(p => p.chargeId) ? 'cash' : 'qris', amount: remaining > 0 ? remaining : null });
        },

        removePayment(index) {
            if (this.payments.length > 1) this.payments.splice(index, 1);
        },

        canSubmit() {
            return this.cart.length > 0
                && (!this.usesQrisCode() || this.qrisReady())
                && this.payments.length > 0
                && !this.needsCustomer()
                && !this.discountOverLimit()
                && !this.creditOverLimit()
                && this.payments.every(p => Number(p.amount) > 0)
                && this.paidTotal() >= this.grandTotal()
                && this.nonCashTotal() <= this.grandTotal();
        },

        priceFormat(value) {
            return 'Rp ' + this.numberFormat(value);
        },

        numberFormat(value) {
            return Number(value || 0).toLocaleString('id-ID');
        },

        parseNumber(value) {
            const digits = String(value).replace(/\D/g, '');
            return digits ? parseInt(digits, 10) : null;
        },

        // Satu pembayaran QRIS dengan kode dari Midtrans; tanpa server key, QRIS dicatat manual seperti biasa.
        usesQrisCode() {
            return this.qrisEnabled && this.payments.length === 1 && this.payments[0].method === 'qris' && !this.payments[0].chargeId;
        },

        qrisReady() {
            return this.qris?.status === 'paid' && this.qris.amount === this.grandTotal();
        },

        async startQris() {
            if (this.qrisBusy) return;

            // Ditanyakan sebelum kode dibuat, supaya transaksinya langsung tersimpan begitu dibayar.
            if (this.needsTable()) {
                alert('Pilih meja dulu untuk pesanan dine-in.');
                return;
            }

            const amount = this.grandTotal();
            this.qrisBusy = true;
            this.qrisError = '';

            try {
                const response = await fetch(config.routes.qrisCharges, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        ...csrfHeader(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ amount }),
                });
                const data = await response.json();

                if (!response.ok) {
                    this.qrisError = data.message || 'QRIS gagal dibuat. Coba lagi atau pakai metode lain.';
                    return;
                }

                this.qris = data;
            } catch (error) {
                this.qrisError = 'Tidak dapat terhubung ke server.';
            } finally {
                this.qrisBusy = false;
            }
        },

        // Tanyakan status tiap 3 detik selama kodenya belum dibayar, lalu simpan transaksinya sendiri.
        waitForQris() {
            clearTimeout(this.qrisTimer);

            if (this.qris?.status === 'paid') {
                if (this.usesQrisCode() && this.qrisReady()) {
                    this.payments[0].amount = this.qris.amount;
                    this.submit();
                }
                return;
            }

            if (this.qris?.status !== 'pending') return;

            this.qrisTimer = setTimeout(async () => {
                const waiting = this.qris;
                let latest = waiting;

                try {
                    const response = await fetch(config.routes.qrisCharges + '/' + waiting.id, { headers: { 'Accept': 'application/json' } });
                    if (response.ok) latest = await response.json();
                } catch (error) {
                    // Jaringan putus sebentar: coba lagi di putaran berikutnya.
                }

                if (this.qris !== waiting) return;
                if (latest.status === 'pending') this.waitForQris();
                else this.qris = latest;
            }, 3000);
        },

        openCustomerDisplay() {
            window.open(config.routes.customerDisplay, 'customer-display', 'popup');
        },

        displayState() {
            if (this.receipt) {
                return { kind: 'paid', receiptNo: this.receipt.receipt_no, total: this.receipt.total, change: this.receipt.change };
            }

            const subtotal = this.subtotalPrice();
            const tax = this.taxAmount();
            const total = this.grandTotal();
            const showQr = this.usesQrisCode() && this.qris?.status === 'pending' && this.qris.amount === total;

            return {
                kind: this.cart.length > 0 ? 'cart' : 'idle',
                items: this.cart.map(item => ({
                    name: item.name,
                    qty: item.qty,
                    total: this.itemNet(item),
                    promotion: this.promotionFor(item)?.name ?? null,
                })),
                subtotal,
                discount: subtotal + tax - total,
                tax,
                total,
                qr: showQr ? this.qris.qr_svg : null,
            };
        },

        async submit() {
            if (!this.canSubmit() || this.submitting) return;

            if (this.needsTable()) {
                alert('Pilih meja dulu untuk pesanan dine-in.');
                return;
            }

            this.submitting = true;
            // Nomor yang sama dipakai saat mencoba lagi, supaya penjualannya tidak tercatat dua kali.
            this.clientId ||= newClientId();

            const sale = this.salePayload();
            let response;

            try {
                response = await this.postSale(sale);
            } catch (error) {
                this.submitting = false;
                if (this.canQueue()) this.queueSale(sale);
                else alert('Tidak dapat terhubung ke server. Selama offline, penjualan hanya bisa dibayar tunai, transfer, kartu, atau QRIS statis, tanpa pesanan terbuka, voucher, dan poin.');
                return;
            }

            try {
                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || 'Terjadi kesalahan.');
                    return;
                }

                this.finishSale(data);
            } catch (error) {
                alert('Server sedang bermasalah. Coba lagi; penjualan ini tidak akan tercatat dua kali.');
            } finally {
                this.submitting = false;
            }
        },

        salePayload() {
            return {
                client_id: this.clientId,
                session_key: config.sessionKey,
                expected_total: this.grandTotal(),
                items: this.cart.map(i => ({
                    product_id: i.id,
                    qty: i.qty,
                    discount: this.itemDiscountAmount(i),
                    note: i.note || null,
                    modifier_ids: i.modifierIds || [],
                    unit_id: i.unitId,
                })),
                payments: this.payments.map(p => ({
                    method: p.method,
                    amount: Number(p.amount) || 0,
                    qris_charge_id: p.chargeId ?? (this.usesQrisCode() && this.qrisReady() ? this.qris.id : null),
                })),
                discount: this.discountAmount(),
                tax_rate: Number(this.taxRate) || 0,
                ...this.orderPayload(),
                open_bill_id: this.activeBill?.id || null,
                customer_id: this.customer?.id || null,
                voucher_code: this.voucher && this.voucherDiscount() > 0 ? this.voucher.code : null,
                redeem_points: this.pointsDiscount() > 0 ? Math.min(Number(this.redeemPoints) || 0, this.maxRedeemablePoints()) : 0,
            };
        },

        // Gagal (melempar) hanya bila server tidak menjawab.
        postSale(sale) {
            return fetch(config.routes.store, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...csrfHeader(), 'Accept': 'application/json' },
                body: JSON.stringify(sale),
                signal: AbortSignal.timeout?.(20000),
            });
        },

        finishSale(receipt) {
            this.takeStock(this.cart);

            if (this.activeBill) {
                this.openBills = this.openBills.filter(b => b.id !== this.activeBill.id);
                this.activeBill = null;
            }

            this.clientId = null;
            this.receipt = receipt;
        },

        // Kurangi stok lokal agar tampilan ikut berkurang; -1 mengembalikannya.
        takeStock(items, direction = 1) {
            items.forEach(item => {
                const product = this.products.find(p => p.id === item.id);
                if (product) product.stock -= direction * item.qty * item.unitSize;
            });
        },

        // Yang bergantung pada data terbaru di server tidak bisa dipastikan saat offline.
        canQueue() {
            return !this.activeBill && !this.voucher && this.pointsDiscount() === 0
                && this.payments.every(p => p.method !== 'credit' && !p.chargeId && !(this.qrisEnabled && p.method === 'qris'));
        },

        queueSale(sale) {
            const now = new Date();
            const receipt = this.offlineReceipt(now);

            try {
                writeQueue(config.sessionKey, [...readQueue(config.sessionKey), {
                    sale: { ...sale, sold_at: now.toISOString() },
                    cart: this.cart,
                    receiptNo: receipt.receipt_no,
                    date: receipt.date,
                    error: null,
                }]);
            } catch (error) {
                alert('Penjualan tidak bisa disimpan di perangkat ini. Jangan tutup halaman; coba lagi setelah tersambung.');
                return;
            }

            this.queued = readQueue(config.sessionKey);
            this.finishSale(receipt);
        },

        offlineReceipt(now) {
            const methods = this.payments.map(p => ({ method: p.method, method_label: this.paymentMethods.find(m => m.value === p.method).label, amount: Number(p.amount) }));
            const subtotal = this.subtotalPrice();
            const tax = this.taxAmount();
            const total = this.grandTotal();
            const rounding = this.rounding();
            const type = this.orderTypeList.find(option => option.value === this.orderType)?.label || '';

            return {
                offline: true,
                receipt_no: 'OFF-' + this.clientId.slice(0, 8).toUpperCase(),
                date: now.toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' }),
                order_label: this.servesTables ? [type, this.tableNumber ? 'Meja ' + this.tableNumber : ''].filter(Boolean).join(' · ') : '',
                order_note: this.orderNote,
                items: this.cart.map(item => {
                    const promotion = this.promotionFor(item);
                    return {
                        name: item.name,
                        price: this.unitPrice(item),
                        qty: item.qty,
                        subtotal: this.unitPrice(item) * item.qty,
                        discount: this.itemDiscountAmount(item) + (promotion?.amount ?? 0),
                        promotion: promotion?.name ?? null,
                        note: item.note,
                        modifiers: item.modifierLabel,
                        net_subtotal: this.itemNet(item),
                    };
                }),
                subtotal,
                discount: subtotal + tax - total - rounding,
                adjustment: rounding,
                tax_rate: Number(this.taxRate) || 0,
                tax,
                total,
                cash: this.paidTotal(),
                change: this.change(),
                payment_method_label: methods[0].method_label,
                payments: methods,
            };
        },

        printOfflineReceipt() {
            const page = window.open('', '_blank', 'width=360,height=640');
            if (!page) return;
            page.document.title = this.receipt.receipt_no;
            page.document.body.innerHTML = '<style>body{font:12px monospace;max-width:72mm;margin:0 auto}svg{display:none}.flex{display:flex;justify-content:space-between}table{width:100%}td:last-child{text-align:right}[style*="display: none"]{display:none}</style>';
            page.document.body.append(page.document.importNode(this.$refs.receiptBody, true));
            page.print();
        },

        // Kirim antrean satu per satu. Yang ditolak server tetap disimpan beserta alasannya.
        async syncQueue(retryRejected = false) {
            if (this.syncing || this.queued.length === 0) return;

            this.syncing = true;
            let sent = 0;

            for (const entry of readQueue(config.sessionKey)) {
                if (entry.error && !retryRejected) continue;

                let response;
                let message = null;

                try {
                    response = await this.postSale(entry.sale);
                } catch (error) {
                    break;
                }

                if (!response.ok) {
                    if (response.status >= 500 || response.status === 429) break;
                    message = [401, 419].includes(response.status)
                        ? 'Sesi sudah habis. Masuk lagi lalu buka kasir untuk mengirimnya.'
                        : (await response.json().catch(() => ({}))).message || 'Ditolak server.';
                } else {
                    sent++;
                }

                writeQueue(config.sessionKey, readQueue(config.sessionKey).flatMap(row => {
                    if (row.sale.client_id !== entry.sale.client_id) return [row];
                    return message ? [{ ...row, error: message }] : [];
                }));

                if (message && [401, 419].includes(response.status)) break;
            }

            this.queued = readQueue(config.sessionKey);
            this.syncing = false;

            if (sent > 0) {
                this.flash = sent + ' penjualan offline sudah terkirim.';
                setTimeout(() => { this.flash = null; }, 4000);
            }
        },

        dropQueued(entry) {
            writeQueue(config.sessionKey, readQueue(config.sessionKey).filter(row => row.sale.client_id !== entry.sale.client_id));
            this.queued = readQueue(config.sessionKey);
            this.takeStock(entry.cart, -1);
        },

        deleteQueued(entry) {
            if (confirm('Hapus penjualan ' + entry.receiptNo + ' senilai ' + this.priceFormat(entry.sale.expected_total) + '? Penjualan ini tidak akan pernah tercatat.')) this.dropQueued(entry);
        },

        // Kembalikan ke keranjang supaya bisa diperbaiki dan disimpan ulang.
        reopenQueued(entry) {
            if (this.cart.length > 0) {
                alert('Selesaikan atau kosongkan keranjang dulu.');
                return;
            }

            this.dropQueued(entry);
            // Harganya mengikuti yang berlaku sekarang, sama seperti yang akan dihitung server.
            this.cart = entry.cart.map(item => {
                const product = this.products.find(p => p.id === item.id);
                return {
                    ...item,
                    lineId: ++this.lineSeq,
                    price: this.retailPrice(product, { price: item.price, unit_id: item.unitId, modifier_ids: item.modifierIds }),
                    ...this.wholesaleTerms(item.unitId ? null : product),
                };
            });
            this.payments = entry.sale.payments.map(({ method, amount }) => ({ method, amount }));
            this.discountMode = 'nominal';
            this.discountValue = entry.sale.discount || null;
            this.taxRate = entry.sale.tax_rate;
            this.orderType = entry.sale.order_type;
            this.tableNumber = entry.sale.table_number || '';
            this.customerName = entry.sale.customer_name || '';
            this.orderNote = entry.sale.order_note || '';
            this.queueOpen = false;
        },

        newSale() {
            this.receipt = null;
            this.taxRate = this.defaultTaxRate;
            this.discountMode = 'nominal';
            this.activeBill = null;
            this.flash = null;
            this.resetOrderFields();
            this.clearCart();
            this.clearCustomer();
            this.removeVoucher();
        },
    };
}
