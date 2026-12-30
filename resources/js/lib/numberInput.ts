/** The plain digits of a typed or pasted amount: "Rp 15.000,00" gives "15000". */
export function plainDigits(text: string, allowNegative = false): string {
    const digits = text
        .trim()
        .replace(/,\d{1,2}$/, '')
        .replace(/\D/g, '')
        .replace(/^0+(?=\d)/, '');

    return allowNegative && text.trim().startsWith('-') ? `-${digits}` : digits;
}

/** Groups plain digits in thousands, like "15.000". */
export function formatDigits(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+$)/g, '.');
}

/** Groups what was just typed, keeps the cursor beside the same digit, and returns the plain digits. */
export function typeNumber(input: HTMLInputElement, allowNegative = false): string {
    const after = input.value.slice(input.selectionEnd ?? input.value.length).replace(/\D/g, '').length;
    const digits = plainDigits(input.value, allowNegative);
    const text = formatDigits(digits);

    let cursor = text.length;
    for (let left = after; left > 0 && cursor > 0; cursor--) {
        if (/\d/.test(text[cursor - 1])) left--;
    }
    if (text[cursor - 1] === '.') cursor--;

    input.value = text;
    input.setSelectionRange(cursor, cursor);

    return digits;
}
