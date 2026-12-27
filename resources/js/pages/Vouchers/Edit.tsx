import { Head } from '@inertiajs/react';

import Icon from '../../components/Icon';
import VoucherForm, { type VoucherValues } from '../../components/VoucherForm';
import AppLayout from '../../layouts/AppLayout';

export default function Edit({ voucher }: { voucher: VoucherValues }) {
    return (
        <AppLayout title={`Edit Voucher ${voucher.code}`}>
            <Head title={`Edit Voucher ${voucher.code}`} />

            <div className="mb-3">
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="pencil" className="size-4" />
                    </span>
                    Edit Voucher <span className="font-mono">{voucher.code}</span>
                </h2>
                <p className="page-subtitle">Sudah dipakai {voucher.used_count} kali.</p>
            </div>

            <VoucherForm voucher={voucher} action={`/vouchers/${voucher.id}`} method="put" />
        </AppLayout>
    );
}
