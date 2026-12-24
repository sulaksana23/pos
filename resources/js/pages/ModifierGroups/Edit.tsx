import { Head } from '@inertiajs/react';

import Icon from '../../components/Icon';
import ModifierGroupForm, { type GroupValues, type ProductOption } from '../../components/ModifierGroupForm';
import AppLayout from '../../layouts/AppLayout';

export default function Edit({
    group,
    products,
    selectedProductIds,
}: {
    group: GroupValues & { id: number };
    products: ProductOption[];
    selectedProductIds: number[];
}) {
    return (
        <AppLayout title={`Edit ${group.name}`}>
            <Head title={`Edit ${group.name}`} />

            <div className="mb-3">
                <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                        <Icon name="pencil" className="h-4 w-4" />
                    </span>
                    Edit Grup <span className="text-slate-900">{group.name}</span>
                </h2>
            </div>

            <ModifierGroupForm
                group={group}
                products={products}
                selectedProductIds={selectedProductIds}
                action={`/modifier-groups/${group.id}`}
                method="put"
            />
        </AppLayout>
    );
}
