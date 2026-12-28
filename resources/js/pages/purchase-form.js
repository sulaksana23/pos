const emptyItem = () => ({ product_id: '', unit_id: '', qty: 1, cost: 0, expires_at: '' });

export default function purchaseForm(config) {
    return {
        products: config.products,
        suppliers: config.suppliers,
        suggestions: config.suggestions,
        items: config.items.map(item => ({ ...emptyItem(), ...item, unit_id: item.unit_id ?? '', expires_at: item.expires_at ?? '' })),
        supplierId: String(config.supplierId ?? ''),
        orderedAt: config.orderedAt,
        dueDate: config.dueDate ?? '',

        init() {
            if (this.items.length === 0) this.addItem();
        },

        addItem() {
            this.items.push(emptyItem());
        },

        product(id) {
            return this.products.find(product => String(product.id) === String(id));
        },

        terms() {
            return Number(this.suppliers.find(supplier => String(supplier.id) === this.supplierId)?.payment_terms) || 0;
        },

        // Tempo supplier dihitung dari tanggal pesan; supplier tunai tidak punya jatuh tempo.
        fillDueDate() {
            if (this.terms() <= 0 || !this.orderedAt) {
                this.dueDate = '';
                return;
            }

            const date = new Date(this.orderedAt + 'T00:00:00Z');
            date.setUTCDate(date.getUTCDate() + this.terms());
            this.dueDate = date.toISOString().slice(0, 10);
        },

        changeOrderedAt() {
            if (this.terms() > 0) this.fillDueDate();
        },

        pickProduct(item) {
            item.unit_id = '';
            item.cost = this.product(item.product_id)?.cost ?? 0;
        },

        unitsOf(item) {
            return this.product(item.product_id)?.units ?? [];
        },

        sizeOf(item, unitId) {
            return this.unitsOf(item).find(unit => String(unit.id) === String(unitId))?.qty ?? 1;
        },

        // Harga per biji dipertahankan, jadi pindah ke dus mengalikannya.
        pickUnit(item, unitId) {
            const perPiece = (Number(item.cost) || 0) / this.sizeOf(item, item.unit_id);
            item.unit_id = unitId;
            item.cost = Math.round(perPiece * this.sizeOf(item, unitId));
        },

        fillSuggestions() {
            this.items = this.suggestions.map(suggestion => ({ ...emptyItem(), ...suggestion }));
        },

        lineTotal(item) {
            return (Number(item.qty) || 0) * (Number(item.cost) || 0);
        },

        total() {
            return this.items.reduce((sum, item) => sum + this.lineTotal(item), 0);
        },

        format(value) {
            return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
        },
    };
}
