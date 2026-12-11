"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useState, type ReactNode } from "react";
import { Barcode, Boxes, ChartNoAxesCombined, ClipboardList, Contact, LayoutDashboard, LogOut, Menu, Package, ReceiptText, Settings, ShoppingBag, Sparkles, Truck, Users, Warehouse, X } from "lucide-react";
import type { SessionUser } from "@/lib/auth";

const navigation = [
  { label: "Ringkasan", href: "/dashboard", icon: LayoutDashboard, section: "main" },
  { label: "Kasir", href: "/pos", icon: Barcode, section: "main" },
  { label: "Penjualan", href: "/sales", icon: ReceiptText, section: "transaksi" },
  { label: "Pembelian", href: "/purchases", icon: ShoppingBag, section: "transaksi" },
  { label: "Inventori", href: "/inventory", icon: Boxes, section: "transaksi" },
  { label: "Produk", href: "/products", icon: Package, section: "master" },
  { label: "Kategori", href: "/categories", icon: ClipboardList, section: "master" },
  { label: "Pelanggan", href: "/customers", icon: Contact, section: "master" },
  { label: "Pemasok", href: "/suppliers", icon: Truck, section: "master" },
  { label: "Gudang", href: "/warehouses", icon: Warehouse, section: "master" },
  { label: "AI Stok", href: "/ai-stock", icon: Sparkles, section: "transaksi" },
  { label: "Laporan", href: "/reports", icon: ChartNoAxesCombined, section: "lainnya" },
  { label: "Pengaturan toko", href: "/settings", icon: Settings, section: "lainnya", admin: true },
  { label: "Pengguna", href: "/users", icon: Users, section: "lainnya", admin: true },
];

export function WorkspaceShell({ user, children }: { user: SessionUser; children: ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  async function signOut() { await fetch("/api/auth/logout", { method: "POST" }); router.replace("/login"); router.refresh(); }
  const groups = ["main", "transaksi", "master", "lainnya"];

  return <div className="min-h-screen bg-[#f5f7f6]">
    {open && <button aria-label="Tutup menu" onClick={() => setOpen(false)} className="fixed inset-0 z-30 bg-slate-950/35 lg:hidden" />}
    <aside className={`fixed inset-y-0 left-0 z-40 flex w-[238px] flex-col border-r border-[#e6ece8] bg-white transition-transform lg:translate-x-0 ${open ? "translate-x-0" : "-translate-x-full"}`}>
      <div className="flex h-[68px] items-center gap-3 border-b border-[#edf1ef] px-5"><div className="grid h-9 w-9 place-items-center rounded-xl bg-[#e6f6ee] text-[#16805e]"><Barcode size={19} /></div><div><div className="text-[15px] font-bold tracking-tight text-[#153b30]">ruangkasir</div><div className="text-[10px] tracking-wide text-slate-400">POS MANAGEMENT</div></div><button className="ml-auto rounded-lg p-1 text-slate-500 lg:hidden" onClick={() => setOpen(false)}><X size={18} /></button></div>
      <nav className="flex-1 overflow-y-auto px-3 py-4">{groups.map((group) => <div key={group} className="mb-4">{group !== "main" && <div className="mb-1.5 px-3 text-[10px] font-bold uppercase tracking-[.12em] text-slate-400">{group === "transaksi" ? "Operasional" : group === "master" ? "Data utama" : "Lainnya"}</div>}{navigation.filter((item) => item.section === group && (!item.admin || user.role === "admin")).map((item) => { const Icon = item.icon; const active = pathname === item.href || (item.href !== "/dashboard" && pathname.startsWith(item.href + "/")); return <Link key={item.href} href={item.href} onClick={() => setOpen(false)} className={`mb-0.5 flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13px] font-medium transition ${active ? "bg-[#e9f7f0] text-[#14724f]" : "text-[#5e7069] hover:bg-[#f5f8f6] hover:text-[#1d3d32]"}`}><Icon size={17} strokeWidth={active ? 2.2 : 1.8} />{item.label}{item.href === "/pos" && <span className="ml-auto rounded bg-white px-1.5 py-0.5 text-[9px] font-bold tracking-wide text-emerald-700">F2</span>}</Link>; })}</div>)}</nav>
      <div className="border-t border-[#edf1ef] p-3"><div className="flex items-center gap-2 rounded-xl bg-[#f7f9f8] px-2.5 py-2"><div className="grid h-8 w-8 place-items-center rounded-full bg-[#d7efe4] text-xs font-bold text-[#28664e]">{user.name.slice(0, 1).toUpperCase()}</div><div className="min-w-0 flex-1"><div className="truncate text-xs font-semibold text-[#26443a]">{user.name}</div><div className="truncate text-[10px] text-slate-500">{user.role === "admin" ? "Administrator" : "Kasir"}</div></div><button onClick={signOut} className="rounded-lg p-2 text-slate-400 hover:bg-white hover:text-rose-600" title="Keluar"><LogOut size={15} /></button></div></div>
    </aside>
    <div className="lg:pl-[238px]">
      <header className="no-print sticky top-0 z-20 flex h-[58px] items-center justify-between border-b border-[#e7ece9] bg-white/90 px-4 backdrop-blur md:px-7"><div className="flex items-center gap-3"><button className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" onClick={() => setOpen(true)}><Menu size={18} /></button><div className="text-xs text-slate-500">Toko / <span className="font-semibold capitalize text-slate-700">{pathname.split("/")[1] || "dashboard"}</span></div></div><div className="hidden items-center gap-2 text-xs text-slate-500 sm:flex"><span className="grid h-7 w-7 place-items-center rounded-full bg-emerald-50 font-semibold text-emerald-700">{user.name.slice(0, 1).toUpperCase()}</span><span className="max-w-40 truncate">{user.name}</span><span className="rounded-full bg-slate-100 px-2 py-1 text-[10px]">{user.role === "admin" ? "Admin" : "Kasir"}</span></div></header>
      <main className="mx-auto w-full max-w-[1440px] p-4 md:p-7">{children}</main>
    </div>
  </div>;
}
