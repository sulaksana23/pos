const native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

// Angka polos dari teks yang diketik atau ditempel: "Rp 15.000,00" menjadi "15000".
export function plainDigits(text, allowNegative = false) {
    const value = String(text ?? '').trim();
    const digits = value
        .replace(/,\d{1,2}$/, '')
        .replace(/\D/g, '')
        .replace(/^0+(?=\d)/, '');

    return allowNegative && value.startsWith('-') ? `-${digits}` : digits;
}

const group = (digits) => digits.replace(/\B(?=(\d{3})+$)/g, '.');

/**
 * x-number: kolom rupiah atau jumlah yang menampilkan 15000 sebagai "15.000" saat diketik. Kode lain (x-model,
 * $el.value) dan form yang dikirim tetap mendapat angka polosnya. Kolom type="number" membaca
 * ketikan "15.000" sebagai 15. Pakai x-number.negative bila boleh minus.
 */
export default function number(el, { modifiers }) {
    const allowNegative = modifiers.includes('negative');
    const show = (text) => {
        if (native.get.call(el) !== text) native.set.call(el, text);
    };

    Object.defineProperty(el, 'value', {
        configurable: true,
        get: () => plainDigits(native.get.call(el), allowNegative),
        set: (value) => show(group(plainDigits(value, allowNegative))),
    });
    el.dataset.number = '';
    show(group(el.value));

    el.addEventListener(
        'input',
        () => {
            const typed = native.get.call(el);
            const after = typed.slice(el.selectionEnd ?? typed.length).replace(/\D/g, '').length;
            const text = group(el.value);

            // Kursor tetap di samping angka yang sama setelah titiknya bergeser.
            let cursor = text.length;
            for (let left = after; left > 0 && cursor > 0; cursor--) {
                if (/\d/.test(text[cursor - 1])) left--;
            }
            if (text[cursor - 1] === '.') cursor--;

            show(text);
            el.setSelectionRange(cursor, cursor);
        },
        { capture: true },
    );
}

document.addEventListener('formdata', (event) => {
    for (const field of event.target.elements) {
        if (field.dataset.number !== undefined && field.name && !field.disabled) {
            event.formData.set(field.name, field.value);
        }
    }
});
