import { useState } from 'react';

/** A quantity in pieces that can also be typed in the pack the goods were ordered in. */
export default function PackQtyInput({
    value,
    max,
    unitName,
    unitQty,
    label,
    onChange,
}: {
    value: number;
    max: number;
    unitName: string | null;
    unitQty: number;
    label: string;
    onChange: (pieces: number) => void;
}) {
    const packed = unitName !== null && unitQty > 1;
    const [inPacks, setInPacks] = useState(packed && value % unitQty === 0);
    // A partial pack can only be shown in pieces.
    const asPacks = packed && inPacks && value % unitQty === 0;
    const size = asPacks ? unitQty : 1;

    return (
        <div className="flex items-center gap-1.5">
            <input
                type="number"
                aria-label={label}
                min={0}
                max={Math.floor(max / size)}
                value={value / size}
                onChange={(event) => onChange((Math.floor(Number(event.target.value)) || 0) * size)}
                className="field w-20 tabular-nums"
            />
            {packed && (
                <select
                    aria-label={`Satuan ${label}`}
                    value={asPacks ? 'pack' : 'piece'}
                    onChange={(event) => {
                        const next = event.target.value === 'pack';
                        if (next) onChange(Math.floor(value / unitQty) * unitQty);
                        setInPacks(next);
                    }}
                    className="field w-28"
                >
                    <option value="pack">
                        {unitName} ({unitQty})
                    </option>
                    <option value="piece">Satuan</option>
                </select>
            )}
        </div>
    );
}
