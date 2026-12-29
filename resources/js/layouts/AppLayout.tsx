import { Link, usePage } from '@inertiajs/react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

import BranchSwitcher from '../components/BranchSwitcher';
import Flash from '../components/Flash';
import Icon, { type IconName } from '../components/Icon';
import PageSkeleton, { useOpeningPath } from '../components/PageSkeleton';
import PullToRefresh from '../components/PullToRefresh';
import type { SharedProps } from '../types';

type NavItem = {
    href: string;
    label: string;
    icon: IconName;
    admin?: boolean;
    /** Only for shops that serve tables. */
    tables?: boolean;
    superadmin?: boolean;
    /** Matches only this exact path, for pages whose path prefixes another one. */
    exact?: boolean;
};

type NavGroup = { label: string; items: NavItem[] };

const navigation: NavGroup[] = [
    {
        label: 'Penjualan',
        items: [
            { href: '/dashboard', label: 'Dashboard', icon: 'grid', exact: true, admin: true },
            { href: '/kasir', label: 'Kasir', icon: 'calculator', exact: true },
            { href: '/transactions', label: 'Transaksi', icon: 'receipt' },
            { href: '/shifts', label: 'Shift Kasir', icon: 'clock' },
            { href: '/attendances', label: 'Absensi', icon: 'user' },
            { href: '/kitchen', label: 'Dapur', icon: 'fire', tables: true },
            { href: '/reservations', label: 'Reservasi', icon: 'calendar', tables: true },
            { href: '/tables', label: 'Meja', icon: 'qr', admin: true, tables: true },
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
            { href: '/stock-counts', label: 'Stok Opname', icon: 'document-text' },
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
            { href: '/reports/balance-sheet', label: 'Neraca', icon: 'calculator', admin: true },
            { href: '/expenses', label: 'Beban', icon: 'banknotes', admin: true },
            { href: '/cash-closings', label: 'Tutup Kasir', icon: 'lock', admin: true },
        ],
    },
    {
        label: 'Sistem',
        items: [
            { href: '/branches', label: 'Cabang', icon: 'grid', admin: true, superadmin: true },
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
    fab,
}: {
    title: string;
    children: ReactNode;
    /** Off for pages that lay out and scroll their own content. */
    padded?: boolean;
    /** The page's floating main action on phones and tablets. */
    fab?: ReactNode;
}) {
    const { url, props } = usePage<SharedProps>();
    const user = props.auth.user;
    const path = url.split('?')[0];
    const visible = (item: NavItem) =>
        (props.servesTables || !item.tables) &&
        (!item.superadmin || Boolean(user?.is_superadmin)) &&
        (user?.is_admin || (!item.admin && (item.href !== '/stock-transfers' || props.branches.length > 1)));
    const groups = navigation
        .map((group) => ({ ...group, items: group.items.filter(visible) }))
        .filter((group) => group.items.length > 0);
    const items = groups.flatMap((group) => group.items);
    const [menuOpen, setMenuOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const opening = useOpeningPath();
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
        <div className="flex h-dvh overflow-hidden bg-gradient-to-br from-slate-50 via-slate-50 to-cyan-50/40 text-[13px] text-slate-900 print:block print:h-auto print:overflow-visible print:bg-white">
            {menuOpen && (
                <div
                    className="fixed inset-0 z-40 bg-slate-900/40 backdrop-blur-[2px] lg:hidden print:hidden"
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
                <Link href="/kasir" className="group flex h-12 items-center gap-2.5 px-4 pr-12 lg:pr-4">
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-cyan-500 to-sky-600 text-white shadow-sm shadow-cyan-600/30 transition-transform duration-300 group-hover:rotate-[-8deg] group-hover:scale-105">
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
                                            className={`group/item relative flex items-center gap-3 rounded-md px-2 py-2.5 text-sm font-medium transition duration-150 lg:gap-2 lg:py-1 lg:text-xs ${
                                                active
                                                    ? 'bg-gradient-to-r from-cyan-50 to-transparent text-cyan-700'
                                                    : 'text-slate-600 hover:translate-x-0.5 hover:bg-slate-100 hover:text-slate-900'
                                            }`}
                                        >
                                            <Icon
                                                name={item.icon}
                                                className={`size-[18px] shrink-0 transition-colors lg:size-3.5 ${active ? 'text-cyan-600' : 'text-slate-400 group-hover/item:text-slate-600'}`}
                                            />
                                            {active && (
                                                <span className="absolute inset-y-1 left-0 w-0.5 animate-fade-in rounded-full bg-cyan-500" />
                                            )}
                                            {item.label}
                                            {item.href === '/stock-transfers' && props.incomingTransfers > 0 && (
                                                <span
                                                    className="ml-auto rounded-full bg-amber-500 px-1.5 text-[10px] leading-4 font-semibold text-white"
                                                    title="Kiriman stok menunggu diterima"
                                                >
                                                    {props.incomingTransfers}
                                                </span>
                                            )}
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                {user && (
                    <div className="flex items-center gap-2 border-t border-slate-200 p-3">
                        <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-cyan-100 to-sky-200 text-[11px] font-semibold text-cyan-800">
                            {user.name.slice(0, 1).toUpperCase()}
                        </span>
                        <div className="min-w-0 flex-1 leading-tight">
                            <p className="truncate text-xs font-medium">{user.name}</p>
                            <p className="truncate text-[10px] text-slate-400">
                                {user.is_superadmin ? 'Superadmin' : user.is_admin ? 'Admin' : 'Kasir'}
                            </p>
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
                <header
                    className={`sticky top-0 z-20 flex h-12 items-center justify-between gap-3 border-b bg-white/80 px-3 backdrop-blur-md transition-[border-color,box-shadow] duration-200 md:px-5 lg:border-slate-200/80 lg:shadow-none print:hidden ${
                        scrolled ? 'border-slate-200/80 shadow-md shadow-slate-900/5' : 'border-transparent'
                    }`}
                >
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
                        <h1
                            key={title}
                            className="animate-slide-down truncate text-sm font-semibold tracking-tight lg:text-[13px]"
                        >
                            {title}
                        </h1>
                    </div>
                    {user && <BranchSwitcher />}
                </header>

                <main
                    onScrollCapture={(event) => {
                        const scroller = event.target as HTMLElement;
                        if (scroller === event.currentTarget || scroller.dataset.pageScroll !== undefined) {
                            setScrolled(scroller.scrollTop > 4);
                        }
                    }}
                    className={`flex-1 overscroll-y-contain p-3 md:p-5 print:overflow-visible print:p-0 ${
                        padded
                            ? `overflow-y-auto md:pb-5 ${fab ? 'pb-40 md:max-lg:pb-24' : 'pb-24'}`
                            : 'flex min-h-0 flex-col overflow-hidden max-lg:pb-0'
                    }`}
                >
                    {padded && <PullToRefresh />}
                    {opening && <PageSkeleton path={opening} />}
                    <div
                        key={path}
                        className={`${opening ? 'max-lg:hidden' : ''} mx-auto w-full max-w-[1500px] animate-fade-up ${padded ? '' : 'flex min-h-0 flex-1 flex-col'}`}
                    >
                        <Flash />
                        {children}
                    </div>
                </main>
            </div>

            {!opening && fab}

            <nav
                aria-label="Jalan pintas"
                className="fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-30 mx-auto flex max-w-md items-center justify-between gap-1 rounded-full border border-white/80 bg-white/90 p-1.5 shadow-xl ring-1 shadow-slate-900/15 ring-slate-900/5 backdrop-blur-md md:hidden print:hidden"
            >
                {shortcuts.map((href) => {
                    const item = items.find((candidate) => candidate.href === href);

                    if (!item) return null;

                    const active = isActive(item, opening ?? path);

                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            aria-label={item.label}
                            aria-current={active ? 'page' : undefined}
                            className={`flex h-12 min-w-12 items-center justify-center rounded-full text-xs font-semibold transition-all duration-200 active:scale-90 ${
                                active
                                    ? 'gap-2 bg-gradient-to-r from-cyan-600 to-cyan-700 px-4 text-white shadow-md shadow-cyan-900/25'
                                    : 'flex-1 text-slate-500'
                            }`}
                        >
                            <Icon name={item.icon} className="size-5 shrink-0" />
                            {active && <span className="animate-fade-in whitespace-nowrap">{item.label}</span>}
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}
