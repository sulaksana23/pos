import { useState } from 'react';

import { rupiah } from '../../lib/format';
import type { KasirProduct, ModifierGroup, ModifierOption } from '../../lib/kasir';
import BottomSheet from '../BottomSheet';

/** Picks a product's variants and extras before it goes into the cart. */
export default function ModifierSheet({
    product,
    onClose,
    onConfirm,
}: {
    product: KasirProduct;
    onClose: () => void;
    onConfirm: (modifierIds: number[], label: string | null, extra: number) => void;
}) {
    const [selection, setSelection] = useState<Record<number, number[]>>({});

    function toggleModifier(group: ModifierGroup, option: ModifierOption) {
        setSelection((current) => {
            const selected = current[group.id] ?? [];
            if (group.is_multiple) {
                return {
                    ...current,
                    [group.id]: selected.includes(option.id)
                        ? selected.filter((id) => id !== option.id)
                        : [...selected, option.id],
                };
            }
            return { ...current, [group.id]: selected.includes(option.id) ? [] : [option.id] };
        });
    }

    let extra = 0;
    for (const group of product.modifier_groups) {
        for (const id of selection[group.id] ?? []) {
            extra += group.options.find((option) => option.id === id)?.price ?? 0;
        }
    }

    const selectionValid = product.modifier_groups.every(
        (group) => !group.is_required || group.options.length === 0 || (selection[group.id] ?? []).length > 0,
    );

    function confirmModifiers() {
        if (!selectionValid) return;
        const ids: number[] = [];
        const names: string[] = [];
        for (const group of product.modifier_groups) {
            for (const id of selection[group.id] ?? []) {
                const option = group.options.find((candidate) => candidate.id === id);
                if (option) {
                    ids.push(option.id);
                    names.push(option.name);
                }
            }
        }
        onConfirm(ids, names.length > 0 ? names.join(', ') : null, extra);
    }

    return (
        <BottomSheet label={product.name} onClose={onClose}>
            {(close) => (
                <>
                    <div className="border-b border-slate-100 px-4 py-3">
                        <h2 className="text-[13px] font-semibold tracking-tight text-slate-900">{product.name}</h2>
                        <p className="text-[11px] text-slate-400">Harga dasar {rupiah(product.price)}</p>
                    </div>
                    <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3">
                        {product.modifier_groups.map((group) => {
                            const selected = selection[group.id] ?? [];
                            return (
                                <div key={group.id}>
                                    <div className="mb-1 flex items-center justify-between">
                                        <p className="text-xs font-semibold text-slate-700">{group.name}</p>
                                        <span
                                            className={`text-[10px] font-medium ${group.is_required && selected.length === 0 ? 'text-rose-600' : 'text-slate-400'}`}
                                        >
                                            {(group.is_multiple ? 'Pilih beberapa' : 'Pilih satu') +
                                                (group.is_required ? ' · wajib' : ' · opsional')}
                                        </span>
                                    </div>
                                    <div className="space-y-1">
                                        {group.options.map((option) => (
                                            <button
                                                key={option.id}
                                                type="button"
                                                onClick={() => toggleModifier(group, option)}
                                                className={`flex w-full items-center justify-between rounded-lg border px-2.5 py-2 text-left text-xs transition ${selected.includes(option.id) ? 'border-cyan-500 bg-cyan-50 text-cyan-800' : 'border-slate-200 text-slate-700 hover:border-cyan-300'}`}
                                            >
                                                <span className="font-medium">{option.name}</span>
                                                <span className="text-slate-500 tabular-nums">
                                                    {option.price > 0 ? `+${rupiah(option.price)}` : 'Gratis'}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                    <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                        <button
                            type="button"
                            onClick={close}
                            className="inline-flex h-9 flex-1 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            disabled={!selectionValid}
                            onClick={confirmModifiers}
                            className="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Tambah · {rupiah(product.price + extra)}
                        </button>
                    </div>
                </>
            )}
        </BottomSheet>
    );
}
