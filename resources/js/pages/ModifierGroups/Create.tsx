import { Head } from '@inertiajs/react';

import Icon from '../../components/Icon';
import ModifierGroupForm, { type ProductOption } from '../../components/ModifierGroupForm';
import AppLayout from '../../layouts/AppLayout';

export default function Create({
    products,
    selectedProductIds,
}: {
    products: ProductOption[];
    selectedProductIds: number[];
}) {
    return (
        <AppLayout title="Tambah Varian & Tambahan">
            <Head title="Tambah Varian & Tambahan" />

            <div className="mb-3">
                <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                        <Icon name="tag" className="h-4 w-4" />
                    </span>
                    Tambah Grup Varian/Tambahan
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">
                    Pilih produk yang akan menampilkan pilihan ini di layar kasir.
                </p>
            </div>

            <ModifierGroupForm
                products={products}
                selectedProductIds={selectedProductIds}
                action="/modifier-groups"
                method="post"
            />
        </AppLayout>
    );
}
