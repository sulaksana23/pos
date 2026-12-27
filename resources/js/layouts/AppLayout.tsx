import { Link, usePage } from '@inertiajs/react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

import BranchSwitcher from '../components/BranchSwitcher';
import Flash from '../components/Flash';
import Icon, { type IconName } from '../components/Icon';
import type { SharedProps } from '../types';

type NavItem = {
    href: string;
    label: string;
    icon: IconName;
    admin?: boolean;
    /** Matches only this exact path, for pages whose path prefixes another one. */
    exact?: boolean;
};

type NavGroup = { label: string; items: NavItem[] };

const navigation: NavGroup[] = [
    {
        label: 'Penjualan',
        items: [
            { href: '/dashboard', label: 'Dashboard', icon: 'grid', exact: true },
            { href: '/kasir', label: 'Kasir', icon: 'calculator', exact: true },
            { href: '/transactions', label: 'Transaksi', icon: 'receipt' },
            { href: '/shifts', label: 'Shift Kasir', icon: 'clock' },
            { href: '/kitchen', label: 'Dapur', icon: 'fire' },
            { href: '/reservations', label: 'Reservasi', icon: 'calendar' },
            { href: '/tables', label: 'Meja', icon: 'qr', admin: true },
        ],
    },
    {
        label: 'Pelanggan & Promo',
        items: [
            { href: '/customers', label: 'Pelanggan', icon: 'user' },
            { href: '/debts', label: 'Kasbon', icon: 'wallet' },
            { href: '/vouchers', label: 'Voucher', icon: 'tag', admin: true },
            { href: '/promotions', label: 'Promo Otomatis', icon: 'tag', admin: true },
        ],
    },
    {
        label: 'Produk & Stok',
        items: [
            { href: '/products', label: 'Produk', icon: 'box' },
            { href: '/categories', label: 'Kategori', icon: 'tag', admin: true },
            { href: '/modifier-groups', label: 'Varian & Tambahan', icon: 'tag', admin: true },
            { href: '/stock-adjustments', label: 'Penyesuaian Stok', icon: 'refresh', admin: true },
            { href: '/stock-transfers', label: 'Kirim Stok', icon: 'arrows-right-left' },
            { href: '/expiry', label: 'Kedaluwarsa', icon: 'calendar-days', admin: true },
            { href: '/purchases', label: 'Pembelian', icon: 'inbox', admin: true },
            { href: '/suppliers', label: 'Supplier', icon: 'users', admin: true },
        ],
    },
    {
        label: 'Keuangan',
        items: [
            { href: '/reports', label: 'Laporan', icon: 'chart-bar', admin: true, exact: true },
            { href: '/reports/cash-flow', label: 'Arus Kas', icon: 'arrows-right-left', admin: true },
            { href: '/expenses', label: 'Beban', icon: 'banknotes', admin: true },
            { href: '/cash-closings', label: 'Tutup Kasir', icon: 'lock', admin: true },
        ],
    },
    {
        label: 'Sistem',
        items: [
            { href: '/branches', label: 'Cabang', icon: 'grid', admin: true },
            { href: '/users', label: 'Pengguna', icon: 'users', admin: true },
            { href: '/settings', label: 'Pengaturan', icon: 'lock', admin: true },
            { href: '/activity-logs', label: 'Catatan Aktivitas', icon: 'document-text', admin: true },
            { href: '/backups', label: 'Backup', icon: 'download', admin: true },
        ],
    },
];

/** What fits in the bottom bar on a phone; everything else is in the menu. */
const shortcuts = ['/dashboard', '/kasir', '/transactions', '/products', '/kitchen'];

function isActive(item: NavItem, path: string): boolean {
    return item.exact ? path === item.href : path === item.href || path.startsWith(`${item.href}/`);
}

export default function AppLayout({
    title,
    children,
    padded = true,
}: {
    title: string;
    children: ReactNode;
    padded?: boolean;
}) {
    const { url, props } = usePage<SharedProps>();
    const user = props.auth.user;
    const path = url.split('?')[0];
    const visible = (item: NavItem) =>
        user?.is_admin || (!item.admin && (item.href !== '/stock-transfers' || props.branches.length > 1));
    const groups = navigation
        .map((group) => ({ ...group, items: group.items.filter(visible) }))
        .filter((group) => group.items.length > 0);
    const items = groups.flatMap((group) => group.items);
    const [menuOpen, setMenuOpen] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const closeButton = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (!menuOpen) return;

        const opener = menuButton.current;
        const closeOnEscape = (event: KeyboardEvent) => event.key === 'Escape' && setMenuOpen(false);

        closeButton.current?.focus();
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('keydown', closeOnEscape);
            opener?.focus();
        };
    }, [menuOpen]);

    return (
        <div className="flex h-dvh overflow-hidden bg-slate-50 text-[13px] text-slate-900 print:block print:h-auto print:overflow-visible print:bg-white">
            {menuOpen && (
                <div
                    className="fixed inset-0 z-40 bg-slate-900/40 lg:hidden print:hidden"
                    onClick={() => setMenuOpen(false)}
                />
            )}

            <aside
                id="main-menu"
                aria-label="Menu utama"
                className={`fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] shrink-0 flex-col border-r border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] duration-200 motion-reduce:transition-none lg:visible lg:static lg:w-52 lg:translate-x-0 print:hidden ${
                    menuOpen
                        ? 'translate-x-0 transition-transform'
                        : 'invisible -translate-x-full transition-[transform,visibility]'
                }`}
            >
                <button
                    ref={closeButton}
                    type="button"
                    aria-label="Tutup menu"
                    onClick={() => setMenuOpen(false)}
                    className="absolute top-1 right-1 flex size-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 lg:hidden"
                >
                    <Icon name="close" className="size-5" />
                </button>
                <Link href="/kasir" className="flex h-12 items-center gap-2.5 px-4 pr-12 lg:pr-4">
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-cyan-600 text-white">
                        <Icon name="cart" className="size-3.5" />
                    </span>
                    <span className="min-w-0 leading-tight">
                        <span className="block truncate font-semibold tracking-tight">{props.name}</span>
                        <span className="block text-[10px] text-slate-400">POS v{props.version}</span>
                    </span>
                </Link>

                <nav className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-2 py-2">
                    {groups.map((group) => (
                        <div key={group.label}>
                            <p className="px-2 pb-0.5 text-[10px] font-semibold tracking-wider text-slate-400 uppercase">
                                {group.label}
                            </p>
                            <div className="flex flex-col gap-px">
                                {group.items.map((item) => {
                                    const active = isActive(item, path);

                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            aria-current={active ? 'page' : undefined}
                                            onClick={() => setMenuOpen(false)}
                                            className={`flex items-center gap-3 rounded-md px-2 py-2.5 text-sm font-medium transition lg:gap-2 lg:py-1 lg:text-xs ${
                                                active
                                                    ? 'bg-cyan-50 text-cyan-700'
                                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                            }`}
                                        >
                                            <Icon
                                                name={item.icon}
                                                className={`size-[18px] shrink-0 lg:size-3.5 ${active ? 'text-cyan-600' : 'text-slate-400'}`}
                                            />
                                            {item.label}
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                {user && (
                    <div className="flex items-center gap-2 border-t border-slate-200 p-3">
                        <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-[11px] font-semibold text-slate-600">
                            {user.name.slice(0, 1).toUpperCase()}
                        </span>
                        <div className="min-w-0 flex-1 leading-tight">
                            <p className="truncate text-xs font-medium">{user.name}</p>
                            <p className="truncate text-[10px] text-slate-400">{user.is_admin ? 'Admin' : 'Kasir'}</p>
                        </div>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            title="Keluar"
                            className="flex size-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                        >
                            <Icon name="logout" className="size-3.5" />
                        </Link>
                    </div>
                )}
            </aside>

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-20 flex h-12 items-center justify-between gap-3 border-b border-slate-200 bg-white px-3 md:px-5 print:hidden">
                    <div className="flex min-w-0 items-center gap-2">
                        <button
                            ref={menuButton}
                            type="button"
                            aria-label="Buka menu"
                            aria-controls="main-menu"
                            aria-expanded={menuOpen}
                            onClick={() => setMenuOpen(true)}
                            className="-ml-1.5 flex size-10 shrink-0 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 lg:hidden"
                        >
                            <Icon name="menu" className="size-5" />
                        </button>
                        <h1 className="truncate text-sm font-semibold tracking-tight lg:text-[13px]">{title}</h1>
                    </div>
                    {user && <BranchSwitcher />}
                </header>

                <main
                    className={`flex-1 overflow-y-auto p-3 pb-20 md:p-5 md:pb-5 print:overflow-visible print:p-0 ${padded ? '' : 'flex min-h-0 flex-col max-lg:pb-32 md:max-lg:pb-20'}`}
                >
                    <div className={`mx-auto w-full max-w-[1500px] ${padded ? '' : 'flex min-h-0 flex-1 flex-col'}`}>
                        <Flash />
                        {children}
                    </div>
                </main>
            </div>

            <nav
                aria-label="Jalan pintas"
                className="fixed inset-x-0 bottom-0 z-30 flex border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden print:hidden"
            >
                {shortcuts.map((href) => {
                    const item = items.find((candidate) => candidate.href === href);

                    if (!item) return null;

                    const active = isActive(item, path);

                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            aria-current={active ? 'page' : undefined}
                            className={`flex h-14 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] font-medium ${
                                active ? 'text-cyan-700' : 'text-slate-500'
                            }`}
                        >
                            <Icon name={item.icon} className="size-5" />
                            {item.label}
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}
