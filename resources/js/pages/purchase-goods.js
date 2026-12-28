// Jumlah barang yang datang atau diretur, dicatat per biji tetapi bisa diketik per dus.
export default function purchaseGoods(config) {
    return {
        panel: config.panel,
        lines: config.lines.map(line => {
            const packed = line.unit_qty > 1;

            return {
                ...line,
                arriving: line.outstanding,
                returning: 0,
                arrivingInPacks: packed && line.outstanding % line.unit_qty === 0,
                returningInPacks: packed,
            };
        }),

        toggle(panel) {
            this.panel = this.panel === panel ? null : panel;
        },

        // Pecahan dus hanya bisa ditulis per biji.
        inPacks(line, field) {
            return line.unit_qty > 1 && line[field + 'InPacks'] && line[field] % line.unit_qty === 0;
        },

        sizeOf(line, field) {
            return this.inPacks(line, field) ? line.unit_qty : 1;
        },

        setQty(line, field, value) {
            line[field] = Math.max(0, Math.floor(Number(value)) || 0) * this.sizeOf(line, field);
        },

        setUnit(line, field, packs) {
            if (packs) line[field] = Math.floor(line[field] / line.unit_qty) * line.unit_qty;
            line[field + 'InPacks'] = packs;
        },

        // Dibulatkan sama seperti server supaya jumlah retur bertahap tetap pas dengan tagihannya.
        returnValue(line) {
            const worth = pieces => (line.qty === 0 ? 0 : Math.floor((line.subtotal * pieces) / line.qty + 0.5));

            return worth(line.returned + line.returning) - worth(line.returned);
        },

        returnTotal() {
            return this.lines.reduce((sum, line) => sum + this.returnValue(line), 0);
        },

        format(value) {
            return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
        },
    };
}
