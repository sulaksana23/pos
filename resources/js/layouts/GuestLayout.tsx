import type { ReactNode } from 'react';

import Icon from '../components/Icon';

export default function GuestLayout({
    title,
    subtitle,
    children,
}: {
    title: string;
    subtitle: string;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-slate-100 via-white to-cyan-100 px-4 py-10 text-[13px] text-slate-900">
            <div className="w-full max-w-sm animate-fade-up">
                <div className="mb-5 text-center">
                    <span className="mx-auto flex size-10 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-500 to-sky-600 text-white shadow-lg shadow-cyan-600/30">
                        <Icon name="cart" className="size-5" />
                    </span>
                    <p className="mt-2 text-[15px] font-semibold tracking-tight text-slate-900">POS</p>
                    <p className="text-[11px] font-medium tracking-[0.16em] text-slate-400 uppercase">Point of Sale</p>
                </div>

                <div className="rounded-2xl border border-slate-200/80 bg-white/90 p-5 shadow-xl shadow-slate-900/5 backdrop-blur">
                    <div className="mb-4">
                        <h1 className="text-[15px] font-semibold tracking-tight text-slate-900">{title}</h1>
                        <p className="page-subtitle">{subtitle}</p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
