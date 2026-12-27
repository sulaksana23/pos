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
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="pencil" className="size-4" />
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
