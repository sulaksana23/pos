import { Head, Link } from '@inertiajs/react';

import ExpenseForm, { type ExpenseValues, type Option } from '../../components/ExpenseForm';
import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

export default function Edit({
    expense,
    categories,
    methods,
}: {
    expense: ExpenseValues;
    categories: Option[];
    methods: Option[];
}) {
    return (
        <AppLayout title="Edit Beban">
            <Head title="Edit Beban" />

            <div className="mx-auto max-w-xl">
                <Link
                    href="/expenses"
                    className="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800"
                >
                    <Icon name="arrow-left" className="h-3.5 w-3.5" /> Kembali ke daftar beban
                </Link>

                <div className="mt-2.5">
                    <div className="mb-3">
                        <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                            <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                                <Icon name="pencil" className="h-4 w-4" />
                            </span>
                            Edit Beban Operasional
                        </h2>
                        <p className="mt-0.5 text-xs text-slate-500">{expense.description}</p>
                    </div>

                    <ExpenseForm
                        expense={expense}
                        categories={categories}
                        methods={methods}
                        action={`/expenses/${expense.id}`}
                        method="put"
                    />
                </div>
            </div>
        </AppLayout>
    );
}
