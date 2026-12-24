import { Head } from '@inertiajs/react';

import Icon from '../../components/Icon';
import ProductForm from '../../components/ProductForm';
import AppLayout from '../../layouts/AppLayout';

export default function Create({ categoryOptions }: { categoryOptions: string[] }) {
    return (
        <AppLayout title="Tambah Produk">
            <Head title="Tambah Produk" />

            <div className="mb-3">
                <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                        <Icon name="box" className="h-4 w-4" />
                    </span>
                    Tambah Produk
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">Produk aktif langsung tampil di layar kasir.</p>
            </div>

            <ProductForm categoryOptions={categoryOptions} action="/products" method="post" />
        </AppLayout>
    );
}
