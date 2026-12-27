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
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="tag" className="size-4" />
                    </span>
                    Tambah Grup Varian/Tambahan
                </h2>
                <p className="page-subtitle">Pilih produk yang akan menampilkan pilihan ini di layar kasir.</p>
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
