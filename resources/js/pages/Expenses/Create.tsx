import { Head, Link } from '@inertiajs/react';

import ExpenseForm, { type Option } from '../../components/ExpenseForm';
import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

export default function Create({ categories, methods }: { categories: Option[]; methods: Option[] }) {
    return (
        <AppLayout title="Catat Beban">
            <Head title="Catat Beban" />

            <div className="mx-auto max-w-xl">
                <Link
                    href="/expenses"
                    className="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800"
                >
                    <Icon name="arrow-left" className="size-3.5" /> Kembali ke daftar beban
                </Link>

                <div className="mt-2.5">
                    <div className="mb-3">
                        <h2 className="page-title">
                            <span className="page-icon">
                                <Icon name="plus" className="size-4" />
                            </span>
                            Catat Beban Operasional
                        </h2>
                        <p className="page-subtitle">
                            Listrik, sewa, gaji, bahan baku, dan pengeluaran operasional lain.
                        </p>
                    </div>

                    <ExpenseForm categories={categories} methods={methods} action="/expenses" method="post" />
                </div>
            </div>
        </AppLayout>
    );
}
