import { Head } from '@inertiajs/react';

import Icon from '../../components/Icon';
import ProductForm from '../../components/ProductForm';
import AppLayout from '../../layouts/AppLayout';

export default function Create({ categoryOptions }: { categoryOptions: string[] }) {
    return (
        <AppLayout title="Tambah Produk">
            <Head title="Tambah Produk" />

            <div className="mb-3">
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="box" className="size-4" />
                    </span>
                    Tambah Produk
                </h2>
                <p className="page-subtitle">Produk aktif langsung tampil di layar kasir.</p>
            </div>

            <ProductForm categoryOptions={categoryOptions} action="/products" method="post" />
        </AppLayout>
    );
}
