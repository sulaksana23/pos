import { Head, Link, router } from '@inertiajs/react';

import Icon from '../../components/Icon';
import Pagination from '../../components/Pagination';
import VoucherForm, { type VoucherValues } from '../../components/VoucherForm';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';
import type { Paginator } from '../../types';

export default function Index({ vouchers }: { vouchers: Paginator<VoucherValues> }) {
    function remove(voucher: VoucherValues) {
        if (window.confirm(`Hapus voucher ${voucher.code}?`)) {
            router.delete(`/vouchers/${voucher.id}`, { preserveScroll: true });
        }
    }

    return (
        <AppLayout title="Voucher">
            <Head title="Voucher" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="tag" className="h-4 w-4" />
                        </span>
                        Voucher Promo
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Kode promo yang bisa dipakai kasir di layar pembayaran.
                    </p>
                </div>
            </div>

            <div className="mt-3">
                <VoucherForm action="/vouchers" method="post" />
            </div>

            <div className="mt-2.5 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Kode</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Nama</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Potongan</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">
                                    Min. Belanja
                                </th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Periode</th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">
                                    Kuota
                                </th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">
                                    Status
                                </th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {vouchers.data.map((voucher) => (
                                <tr key={voucher.id} className="transition hover:bg-slate-50/70">
                                    <td className="px-3 py-2 font-mono text-[11px] font-semibold text-slate-700">
                                        {voucher.code}
                                    </td>
                                    <td className="px-3 py-2 font-medium text-slate-800">{voucher.name}</td>
                                    <td className="px-3 py-2">{voucher.value_label}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{rupiah(voucher.min_spend)}</td>
                                    <td className="px-3 py-2 text-[11px] text-slate-500 tabular-nums">
                                        {voucher.starts_at ?? '…'} — {voucher.ends_at ?? '…'}
                                    </td>
                                    <td className="px-3 py-2 text-center tabular-nums">
                                        {voucher.used_count}/{voucher.usage_limit ?? '∞'}
                                    </td>
                                    <td className="px-3 py-2 text-center">
                                        {voucher.is_active ? (
                                            <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                Aktif
                                            </span>
                                        ) : (
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">
                                                Nonaktif
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                        <Link
                                            href={`/vouchers/${voucher.id}/edit`}
                                            className="inline-flex items-center gap-1 text-xs font-medium text-cyan-600 hover:text-cyan-700"
                                        >
                                            <Icon name="pencil" className="h-3.5 w-3.5" /> Edit
                                        </Link>
                                        <button
                                            type="button"
                                            onClick={() => remove(voucher)}
                                            className="ml-3 inline-flex items-center gap-1 text-xs font-medium text-rose-600 hover:text-rose-700"
                                        >
                                            <Icon name="trash" className="h-3.5 w-3.5" /> Hapus
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {vouchers.data.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="px-4 py-10 text-center text-xs text-slate-400">
                                        Belum ada voucher. Tambahkan kode promo di atas.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <Pagination links={vouchers.links} />
        </AppLayout>
    );
}
