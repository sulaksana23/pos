const numberFormat = new Intl.NumberFormat('id-ID');

export function number(value: number): string {
    return numberFormat.format(Math.round(value) || 0);
}

export function rupiah(value: number): string {
    return Math.round(value) < 0 ? `- Rp ${number(-value)}` : `Rp ${number(value)}`;
}

/** Reads a number typed in an Indonesian money input, like "15.000" or "15000". */
export function parseNumber(text: string): number {
    const digits = text.replace(/[^0-9-]/g, '');

    return digits === '' || digits === '-' ? 0 : Math.max(Number(digits), 0);
}
