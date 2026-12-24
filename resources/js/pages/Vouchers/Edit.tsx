import { Head } from '@inertiajs/react';

import Icon from '../../components/Icon';
import VoucherForm, { type VoucherValues } from '../../components/VoucherForm';
import AppLayout from '../../layouts/AppLayout';

export default function Edit({ voucher }: { voucher: VoucherValues }) {
    return (
        <AppLayout title={`Edit Voucher ${voucher.code}`}>
            <Head title={`Edit Voucher ${voucher.code}`} />

            <div className="mb-3">
                <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                        <Icon name="pencil" className="h-4 w-4" />
                    </span>
                    Edit Voucher <span className="font-mono">{voucher.code}</span>
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">Sudah dipakai {voucher.used_count} kali.</p>
            </div>

            <VoucherForm voucher={voucher} action={`/vouchers/${voucher.id}`} method="put" />
        </AppLayout>
    );
}
