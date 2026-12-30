import type { InputHTMLAttributes } from 'react';

import { formatDigits, plainDigits, typeNumber } from '../lib/numberInput';

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'inputMode' | 'value' | 'onChange'> & {
    value: number | string | null | undefined;
    /** Gets the plain digits, like "15000", or an empty string. */
    onChange: (digits: string) => void;
    allowNegative?: boolean;
};

/**
 * A rupiah or quantity field that shows 15000 as "15.000" while it is typed. A number input would read a typed
 * "15.000" as 15.
 */
export default function NumberInput({ value, onChange, allowNegative = false, ...props }: Props) {
    return (
        <input
            {...props}
            type="text"
            inputMode={allowNegative ? undefined : 'numeric'}
            value={formatDigits(plainDigits(String(value ?? ''), allowNegative))}
            onChange={(event) => onChange(typeNumber(event.target, allowNegative))}
        />
    );
}
