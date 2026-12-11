"use client";

import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { AiStock } from "@/components/ai-stock";
import { AlertTriangle, ArrowDownLeft, ArrowRightLeft, ArrowUpRight, Banknote, CalendarDays, Check, CirclePlus, CreditCard, Download, Package, Plus, Printer, RefreshCw, Search, ShoppingCart, TrendingUp, X, type LucideIcon } from "lucide-react";

// API records have different columns for each workspace section.
// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Row = Record<string, any>;
type Field = { key: string; label: string; type?: "text" | "email" | "number" | "textarea" | "select" | "checkbox" | "password"; options?: Array<{ value: string; label: string }>; required?: boolean; placeholder?: string };
const labels: Record<string, string> = {
  dashboard: "Ringkasan", pos: "Kasir", sales: "Penjualan", products: "Produk", categories: "Kategori", inventory: "Inventori", purchases: "Pembelian", customers: "Pelanggan", suppliers: "Pemasok", warehouses: "Gudang", reports: "Laporan", "ai-stock": "AI Stok", users: "Pengguna", settings: "Pengaturan toko",
};
const fields: Record<string, Field[]> = {
  products: [
    { key: "sku", label: "SKU", required: true }, { key: "name", label: "Nama produk", required: true },
    { key: "barcode", label: "Barcode" }, { key: "category_id", label: "ID kategori", type: "number" },
    { key: "unit", label: "Satuan", placeholder: "pcs" }, { key: "cost_price", label: "Harga modal", type: "number" },
    { key: "sell_price", label: "Harga jual", type: "number" }, { key: "stock_alert", label: "Batas stok rendah", type: "number" },
    { key: "supplier_id", label: "ID pemasok utama", type: "number" }, { key: "moq", label: "Minimal order (MOQ)", type: "number", placeholder: "1" },
    { key: "description", label: "Deskripsi", type: "textarea" }, { key: "is_active", label: "Produk aktif", type: "checkbox" },
  ],
  categories: [{ key: "name", label: "Nama kategori", required: true }, { key: "slug", label: "Slug (otomatis bila kosong)" }, { key: "description", label: "Deskripsi", type: "textarea" }, { key: "is_active", label: "Kategori aktif", type: "checkbox" }],
  warehouses: [{ key: "code", label: "Kode gudang", required: true }, { key: "name", label: "Nama gudang", required: true }, { key: "phone", label: "Telepon" }, { key: "address", label: "Alamat", type: "textarea" }, { key: "is_active", label: "Gudang aktif", type: "checkbox" }],
  customers: [{ key: "code", label: "Kode pelanggan", required: true }, { key: "name", label: "Nama pelanggan", required: true }, { key: "phone", label: "Telepon" }, { key: "email", label: "Email", type: "email" }, { key: "type", label: "Tipe", type: "select", options: [{ value: "retail", label: "Retail" }, { value: "wholesale", label: "Grosir" }, { value: "member", label: "Member" }] }, { key: "address", label: "Alamat", type: "textarea" }, { key: "is_active", label: "Pelanggan aktif", type: "checkbox" }],
  suppliers: [{ key: "code", label: "Kode pemasok", required: true }, { key: "name", label: "Nama pemasok", required: true }, { key: "lead_time_days", label: "Lead time (hari)", type: "number", placeholder: "7" }, { key: "phone", label: "Telepon" }, { key: "email", label: "Email", type: "email" }, { key: "address", label: "Alamat", type: "textarea" }, { key: "is_active", label: "Pemasok aktif", type: "checkbox" }],
  users: [{ key: "name", label: "Nama lengkap", required: true }, { key: "email", label: "Email", type: "email", required: true }, { key: "password", label: "Password (min. 8 karakter)", type: "password", required: true }, { key: "role", label: "Hak akses", type: "select", options: [{ value: "cashier", label: "Kasir" }, { value: "admin", label: "Administrator" }] }],
};
const columns: Record<string, Array<[string, string]>> = {
  products: [["sku", "SKU"], ["name", "Produk"], ["sell_price", "Harga jual"], ["unit", "Satuan"], ["is_active", "Status"]],
  categories: [["name", "Kategori"], ["slug", "Slug"], ["description", "Deskripsi"], ["is_active", "Status"]],
  warehouses: [["code", "Kode"], ["name", "Gudang"], ["phone", "Telepon"], ["is_active", "Status"]],
  customers: [["code", "Kode"], ["name", "Pelanggan"], ["phone", "Telepon"], ["type", "Tipe"], ["is_active", "Status"]],
  suppliers: [["code", "Kode"], ["name", "Pemasok"], ["phone", "Telepon"], ["email", "Email"], ["is_active", "Status"]],
  users: [["name", "Pengguna"], ["email", "Email"], ["role", "Hak akses"], ["created_at", "Dibuat"]],
};

async function requestJson(url: string, options?: RequestInit): Promise<Row> {
  const response = await fetch(url, { ...options, headers: { "Content-Type": "application/json", ...(options?.headers ?? {}) } });
  const result = await response.json();
  if (!response.ok) throw new Error(result.error ?? "Permintaan tidak berhasil.");
  return result;
}
const money = (value: unknown) => new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value ?? 0));
const shortDate = (value: unknown) => value ? new Date(String(value)).toLocaleDateString("id-ID", { day: "2-digit", month: "short", year: "numeric" }) : "—";
const statusLabel: Record<string, string> = { paid: "Lunas", due: "Piutang", draft: "Draft", ordered: "Dipesan", received: "Diterima", cancelled: "Dibatalkan", cash: "Tunai", transfer: "Transfer", qris: "QRIS", credit: "Kredit" };

export function WorkspaceClient({ section }: { section: string }) {
  const [data, setData] = useState<Row>({});
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [search, setSearch] = useState("");
  const [editor, setEditor] = useState<Row | null>(null);
  const [form, setForm] = useState<Row>({});
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    try {
      if (section === "dashboard") setData(await requestJson("/api/dashboard"));
      else if (section === "pos") setData(await requestJson("/api/pos"));
      else if (section === "products") {
        const [products, categories] = await Promise.all([requestJson("/api/products"), requestJson("/api/categories")]);
        setData({ ...products, categories: categories.data });
      }
      else if (section === "sales") setData(await requestJson("/api/sales"));
      else if (section === "purchases") {
        const [purchases, suppliers, warehouses, products] = await Promise.all([requestJson("/api/purchases"), requestJson("/api/suppliers"), requestJson("/api/warehouses"), requestJson("/api/products")]);
        setData({ ...purchases, suppliers: suppliers.data, warehouses: warehouses.data, products: products.data });
      } else if (section === "inventory") {
        const [stock, movements] = await Promise.all([requestJson("/api/stock"), requestJson("/api/stock-movements")]);
        setData({ ...stock, movements: movements.data });
      } else if (section === "reports") setData(await requestJson("/api/reports"));
      else if (section === "ai-stock") setData(await requestJson("/api/ai/minmax"));
      else if (section === "settings") setData(await requestJson("/api/settings"));
      else setData(await requestJson("/api/" + section));
    } catch (caught) { setError(caught instanceof Error ? caught.message : "Gagal memuat data."); }
    finally { setLoading(false); }
  }, [section]);

  useEffect(() => {
    const timer = window.setTimeout(() => { void load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  async function saveResource(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setSaving(true); setError("");
    try {
      const payload = { ...form };
      if (section === "users" && !editor) payload.role = payload.role || "cashier";
      await requestJson(editor ? "/api/" + section + "/" + editor.id : "/api/" + section, { method: editor ? "PATCH" : "POST", body: JSON.stringify(payload) });
      setEditor(null); setForm({}); setNotice((labels[section] ?? "Data") + " berhasil disimpan."); await load();
    } catch (caught) { setError(caught instanceof Error ? caught.message : "Gagal menyimpan data."); }
    finally { setSaving(false); }
  }

  const title = labels[section] ?? "POS";
  return <div className="space-y-5">
    <div className="flex flex-wrap items-end justify-between gap-3"><div><div className="mb-1 text-xs text-slate-500">Ruang kerja / {title}</div><h1 className="text-[22px] font-semibold tracking-tight text-[#18372e]">{title}</h1><p className="mt-1 text-xs text-slate-500">{description(section)}</p></div><button className="btn-secondary flex items-center gap-2" onClick={() => { setNotice(""); setError(""); setLoading(true); void load(); }}><RefreshCw size={14} /> Segarkan</button></div>
    {notice && <div className="flex items-center gap-2 rounded-lg border border-emerald-100 bg-emerald-50 px-3 py-2 text-sm text-emerald-800"><Check size={15} />{notice}<button className="ml-auto" onClick={() => setNotice("")}><X size={14} /></button></div>}
    {error && <div role="alert" className="flex items-center gap-2 rounded-lg border border-red-100 bg-red-50 px-3 py-2 text-sm text-red-700"><AlertTriangle size={15} />{error}</div>}
    {loading ? <div className="panel flex min-h-48 items-center justify-center text-sm text-slate-500"><RefreshCw className="mr-2 animate-spin" size={16} /> Memuat data…</div> : null}
    {!loading && section === "dashboard" && <Dashboard data={data} />}
    {!loading && section === "pos" && <Pos data={data} onDone={(message) => { setNotice(message); void load(); }} />}
    {!loading && ["products", "categories", "warehouses", "customers", "suppliers", "users"].includes(section) && <ResourceManager section={section} data={data.data ?? []} categories={data.categories ?? []} search={search} setSearch={setSearch} editor={editor} setEditor={setEditor} form={form} setForm={setForm} save={saveResource} saving={saving} />}
    {!loading && section === "sales" && <Sales data={data.data ?? []} onChange={load} onNotice={setNotice} onError={setError} />}
    {!loading && section === "purchases" && <Purchases data={data} onChange={load} onNotice={setNotice} onError={setError} />}
    {!loading && section === "inventory" && <Inventory data={data} onChange={load} onNotice={setNotice} onError={setError} />}
    {!loading && section === "reports" && <Reports data={data} />}
    {!loading && section === "ai-stock" && <AiStock initial={data} onNotice={setNotice} onError={setError} />}
    {!loading && section === "settings" && <StoreSettings data={data.settings ?? {}} onNotice={setNotice} onError={setError} />}
  </div>;
}

function description(section: string) {
  const map: Record<string, string> = {
    dashboard: "Pantau performa toko dan aktivitas terbaru.", pos: "Pindai produk, kelola keranjang, lalu selesaikan transaksi.", sales: "Riwayat transaksi, pembayaran piutang, dan struk.", settings: "Atur identitas struk dan pajak checkout.",
    products: "Atur SKU, harga, satuan, barcode, dan batas stok.", categories: "Kelompokkan produk agar katalog lebih tertata.", inventory: "Saldo per gudang, stok opname, transfer, dan mutasi.",
    purchases: "Buat pesanan pemasok dan terima barang ke stok.", customers: "Simpan informasi pelanggan retail, grosir, dan member.", suppliers: "Kelola kontak dan informasi pemasok.", warehouses: "Atur lokasi penyimpanan dan gudang toko.", reports: "Ringkasan omzet, piutang, transaksi, dan produk terlaris.", "ai-stock": "Rekomendasi Min/Max, safety stock, risiko stockout/overstock, dan saran PO otomatis.", users: "Kelola akun administrator dan kasir.",
  };
  return map[section] ?? "Kelola data toko.";
}

function Metric({ label, value, hint, icon: Icon, tone = "green" }: { label: string; value: string; hint: string; icon: LucideIcon; tone?: string }) {
  const colors: Record<string, string> = { green: "bg-emerald-50 text-emerald-700", blue: "bg-blue-50 text-blue-700", amber: "bg-amber-50 text-amber-700", purple: "bg-violet-50 text-violet-700" };
  return <div className="panel p-4"><div className="flex items-start justify-between"><div><div className="text-xs font-medium text-slate-500">{label}</div><div className="mt-2 text-[22px] font-semibold tracking-tight text-[#18372e]">{value}</div></div><div className={`grid h-9 w-9 place-items-center rounded-xl ${colors[tone]}`}><Icon size={17} /></div></div><div className="mt-3 text-[11px] text-slate-500">{hint}</div></div>;
}

function Dashboard({ data }: { data: Row }) {
  const metrics = data.metrics ?? {};
  const daily = data.daily ?? [];
  const peak = Math.max(...daily.map((row: Row) => Number(row.revenue)), 1);
  return <>
    <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#173e32] px-5 py-4 text-white"><div><div className="text-xs text-emerald-100/70">{new Date().toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" })}</div><div className="mt-1 text-lg font-semibold">Ringkasan operasional toko</div><div className="mt-1 text-xs text-emerald-50/70">Angka penjualan dihitung dari transaksi yang sudah lunas.</div></div><Link className="rounded-lg bg-emerald-300 px-3 py-2 text-xs font-bold text-emerald-950 hover:bg-emerald-200" href="/pos">Buka kasir <span aria-hidden="true">→</span></Link></div>
    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><Metric label="Omzet hari ini" value={money(metrics.revenue)} hint="Transaksi lunas hari ini" icon={Banknote} /><Metric label="Transaksi hari ini" value={String(metrics.orders ?? 0)} hint="Jumlah struk terbayar" icon={ShoppingCart} tone="blue" /><Metric label="Produk aktif" value={String(metrics.products ?? 0)} hint="Produk yang tampil di kasir" icon={Package} tone="purple" /><Metric label="Stok perlu dicek" value={String(metrics.lowStock ?? 0)} hint="Di bawah batas peringatan" icon={AlertTriangle} tone="amber" /></div>
    <div className="mt-4 grid gap-4 xl:grid-cols-[1.4fr_1fr]">
      <section className="panel p-4"><div className="mb-4 flex items-center justify-between"><div><h2 className="text-sm font-semibold">Penjualan 7 hari</h2><p className="mt-1 text-[11px] text-slate-500">Tren omzet harian</p></div><span className="rounded-lg bg-slate-50 p-2 text-slate-500"><TrendingUp size={16} /></span></div><div className="flex h-44 items-end gap-2 border-b border-l border-slate-100 px-2 pb-2">{Array.from({ length: 7 }, (_, index) => { const row = daily[index]; const height = row ? Math.max(5, Number(row.revenue) / peak * 100) : 4; return <div key={index} className="flex h-full flex-1 flex-col items-center justify-end gap-2"><div title={money(row?.revenue)} className={`w-full max-w-12 rounded-t-md ${row ? "bg-emerald-500" : "bg-slate-100"}`} style={{ height: `${height}%` }} /><span className="text-[10px] text-slate-400">{row ? new Date(row.day).toLocaleDateString("id-ID", { weekday: "short" }) : "—"}</span></div>; })}</div></section>
      <section className="panel"><div className="flex items-center justify-between border-b border-slate-100 px-4 py-3"><div><h2 className="text-sm font-semibold">Transaksi terbaru</h2><p className="mt-1 text-[11px] text-slate-500">6 transaksi terakhir</p></div><Link href="/sales" className="text-xs font-semibold text-emerald-700">Semua</Link></div><div className="divide-y divide-slate-100">{(data.recent ?? []).length ? data.recent.map((row: Row) => <div key={row.id} className="flex items-center justify-between gap-3 px-4 py-3"><div className="min-w-0"><div className="truncate text-xs font-semibold">{row.invoice_no}</div><div className="mt-1 truncate text-[11px] text-slate-500">{row.customer || "Pelanggan umum"} · {shortDate(row.sold_at)}</div></div><div className="text-right"><div className="text-xs font-semibold">{money(row.total)}</div><Status value={row.status} /></div></div>) : <Empty text="Belum ada transaksi." />}</div></section>
    </div>
  </>;
}

function StoreSettings({ data, onNotice, onError }: { data: Row; onNotice: (value: string) => void; onError: (value: string) => void }) {
  const [settings, setSettings] = useState<Row>(() => ({
    store_name: "RuangKasir POS",
    address: "",
    phone: "",
    receipt_footer: "Terima kasih telah berbelanja",
    tax_enabled: false,
    tax_rate: 0,
    ...data,
  }));
  const [saving, setSaving] = useState(false);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onError("");
    setSaving(true);
    try {
      const result = await requestJson("/api/settings", { method: "PATCH", body: JSON.stringify({ ...settings, tax_rate: Number(settings.tax_rate) }) });
      setSettings(result.settings);
      onNotice("Pengaturan toko berhasil disimpan.");
    } catch (caught) {
      onError(caught instanceof Error ? caught.message : "Pengaturan toko gagal disimpan.");
    } finally {
      setSaving(false);
    }
  }

  return <section className="panel max-w-3xl p-5">
    <div className="mb-5"><h2 className="text-sm font-semibold">Identitas toko dan pajak</h2><p className="mt-1 text-xs text-slate-500">Informasi ini tampil pada struk. Pajak dihitung server saat checkout.</p></div>
    <form onSubmit={save} className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-2">
        <div><label className="label" htmlFor="store_name">Nama toko</label><input className="field" id="store_name" maxLength={120} required value={settings.store_name ?? ""} onChange={(event) => setSettings({ ...settings, store_name: event.target.value })} /></div>
        <div><label className="label" htmlFor="store_phone">Telepon</label><input className="field" id="store_phone" maxLength={50} value={settings.phone ?? ""} onChange={(event) => setSettings({ ...settings, phone: event.target.value })} /></div>
      </div>
      <div><label className="label" htmlFor="store_address">Alamat</label><textarea className="field min-h-16 resize-y" id="store_address" maxLength={500} value={settings.address ?? ""} onChange={(event) => setSettings({ ...settings, address: event.target.value })} /></div>
      <div><label className="label" htmlFor="receipt_footer">Catatan bawah struk</label><input className="field" id="receipt_footer" maxLength={255} value={settings.receipt_footer ?? ""} onChange={(event) => setSettings({ ...settings, receipt_footer: event.target.value })} /></div>
      <div className="rounded-xl border border-slate-100 bg-slate-50 p-4">
        <label className="flex items-center gap-2 text-sm font-medium text-slate-700"><input type="checkbox" checked={Boolean(settings.tax_enabled)} onChange={(event) => setSettings({ ...settings, tax_enabled: event.target.checked })} /> Aktifkan pajak pada checkout</label>
        <div className="mt-3 max-w-56"><label className="label" htmlFor="tax_rate">Tarif pajak (%)</label><input className="field" id="tax_rate" type="number" min="0" max="100" step="0.01" value={settings.tax_rate ?? 0} onChange={(event) => setSettings({ ...settings, tax_rate: event.target.value })} /><p className="mt-1 text-[10px] text-slate-500">Dihitung dari subtotal setelah diskon.</p></div>
      </div>
      <button disabled={saving} className="btn-primary disabled:opacity-50">{saving ? "Menyimpan…" : "Simpan pengaturan"}</button>
    </form>
  </section>;
}

function Pos({ data, onDone }: { data: Row; onDone: (message: string) => void }) {
  const products = useMemo(() => data.products ?? [], [data.products]) as Row[];
  const [query, setQuery] = useState("");
  const [warehouseId, setWarehouseId] = useState(String(data.warehouses?.[0]?.id ?? ""));
  const [customerId, setCustomerId] = useState("");
  const [paymentMethod, setPaymentMethod] = useState("cash");
  const [discount, setDiscount] = useState("0");
  const [paidAmount, setPaidAmount] = useState("");
  const [cart, setCart] = useState<Row[]>([]);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const searchRef = useRef<HTMLInputElement>(null);
  useEffect(() => {
    const onShortcut = (event: KeyboardEvent) => { if (event.key === "F2") { event.preventDefault(); searchRef.current?.focus(); } };
    window.addEventListener("keydown", onShortcut);
    return () => window.removeEventListener("keydown", onShortcut);
  }, []);
  const filtered = useMemo(() => products.filter((p) => String(p.name).toLowerCase().includes(query.toLowerCase()) || String(p.sku).toLowerCase().includes(query.toLowerCase()) || String(p.barcode ?? "").includes(query)), [products, query]);
  const subtotal = cart.reduce((sum, item) => sum + Number(item.sell_price) * item.qty, 0);
  const subtotalCents = Math.round(subtotal * 100);
  const discountCents = Math.round(Number(discount || 0) * 100);
  const taxableCents = Math.max(0, subtotalCents - discountCents);
  const taxRate = data.settings?.tax_enabled ? Number(data.settings.tax_rate ?? 0) : 0;
  const tax = Math.round(taxableCents * taxRate / 100) / 100;
  const total = (taxableCents + Math.round(taxableCents * taxRate / 100)) / 100;
  function add(product: Row) { setCart((items) => { const found = items.find((item) => item.id === product.id); if (found) return items.map((item) => item.id === product.id ? { ...item, qty: item.qty + 1 } : item); return [...items, { ...product, qty: 1 }]; }); }
  function changeQty(id: number, qty: number) { setCart((items) => qty <= 0 ? items.filter((item) => item.id !== id) : items.map((item) => item.id === id ? { ...item, qty } : item)); }
  async function checkout() {
    setError(""); setSubmitting(true);
    try {
      const result = await requestJson("/api/sales", { method: "POST", body: JSON.stringify({ warehouseId, customerId: customerId || null, paymentMethod, discount, paidAmount: paidAmount || (paymentMethod === "credit" ? "0" : String(total)), items: cart.map((item) => ({ productId: item.id, qty: item.qty })) }) });
      setCart([]); setDiscount("0"); setPaidAmount(""); setCustomerId("");
      onDone("Transaksi " + result.sale.invoice + " berhasil disimpan.");
    } catch (caught) { setError(caught instanceof Error ? caught.message : "Gagal menyimpan transaksi."); }
    finally { setSubmitting(false); }
  }
  return <div className="grid items-start gap-4 xl:grid-cols-[1fr_340px]">
    <section className="space-y-3"><div className="panel flex flex-wrap items-center gap-2 p-3"><div className="relative min-w-48 flex-1"><Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" /><input ref={searchRef} autoFocus className="field pl-9" placeholder="Cari nama, SKU, atau scan barcode…" value={query} onChange={(event) => setQuery(event.target.value)} onKeyDown={(event) => { if (event.key !== "Enter") return; const exact = products.find((item) => String(item.barcode ?? "") === query || String(item.sku).toLowerCase() === query.toLowerCase()); if (exact && Number(exact.available) > 0) { add(exact); setQuery(""); } }} /></div><select className="field w-auto min-w-44" value={warehouseId} onChange={(event) => setWarehouseId(event.target.value)}>{data.warehouses?.map((row: Row) => <option key={row.id} value={row.id}>{row.name}</option>)}</select></div>
      <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">{filtered.map((product) => <button disabled={Number(product.available) <= 0} key={product.id} onClick={() => add(product)} className="panel p-3 text-left transition hover:border-emerald-300 hover:shadow-sm disabled:cursor-not-allowed disabled:opacity-50"><div className="flex items-start justify-between gap-2"><span className="grid h-8 w-8 place-items-center rounded-lg bg-[#eef8f3] text-emerald-700"><Package size={16} /></span><span className="rounded-md bg-slate-50 px-2 py-1 text-[10px] text-slate-500">Stok {product.available}</span></div><div className="mt-3 line-clamp-1 text-xs font-semibold text-slate-800">{product.name}</div><div className="mt-1 text-[10px] text-slate-400">{product.sku} · {product.unit}</div><div className="mt-3 flex items-center justify-between"><span className="text-xs font-bold text-emerald-800">{money(product.sell_price)}</span><CirclePlus size={16} className="text-emerald-700" /></div></button>)}</div>
      {!filtered.length && <Empty text="Produk tidak ditemukan. Coba kata kunci lain." />}
    </section>
    <aside className="panel sticky top-[74px] overflow-hidden"><div className="flex items-center justify-between border-b border-slate-100 px-4 py-3"><div><h2 className="text-sm font-semibold">Keranjang</h2><div className="mt-0.5 text-[11px] text-slate-500">{cart.length} item</div></div><ShoppingCart size={18} className="text-emerald-700" /></div>
      <div className="max-h-[34vh] divide-y divide-slate-100 overflow-y-auto px-4">{cart.map((item) => <div key={item.id} className="py-3"><div className="flex justify-between gap-2"><div className="text-xs font-semibold">{item.name}</div><button aria-label="Hapus produk" onClick={() => changeQty(item.id, 0)} className="text-slate-400 hover:text-rose-600"><X size={14} /></button></div><div className="mt-2 flex items-center justify-between"><div className="flex items-center gap-2"><button className="grid h-6 w-6 place-items-center rounded border border-slate-200" onClick={() => changeQty(item.id, item.qty - 1)}>−</button><span className="w-5 text-center text-xs">{item.qty}</span><button className="grid h-6 w-6 place-items-center rounded border border-slate-200" onClick={() => changeQty(item.id, item.qty + 1)}>+</button></div><span className="text-xs font-semibold">{money(Number(item.sell_price) * item.qty)}</span></div></div>)}{!cart.length && <div className="py-9 text-center text-xs text-slate-400"><ShoppingCart size={22} className="mx-auto mb-2 opacity-40" />Pilih produk untuk memulai</div>}</div>
      <div className="space-y-3 border-t border-slate-100 bg-slate-50/70 p-4"><div className="grid grid-cols-2 gap-2"><div><label className="label">Pelanggan</label><select className="field" value={customerId} onChange={(event) => setCustomerId(event.target.value)}><option value="">Umum</option>{data.customers?.map((row: Row) => <option key={row.id} value={row.id}>{row.name}</option>)}</select></div><div><label className="label">Pembayaran</label><select className="field" value={paymentMethod} onChange={(event) => { setPaymentMethod(event.target.value); setPaidAmount(event.target.value === "credit" ? "0" : ""); }}><option value="cash">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option><option value="credit">Piutang</option></select></div></div>
        <div className="flex items-center justify-between text-xs text-slate-500"><span>Subtotal</span><span>{money(subtotal)}</span></div><div className="flex items-center justify-between gap-4"><label className="text-xs text-slate-500" htmlFor="discount">Diskon</label><input id="discount" className="field w-32 py-1.5 text-right" type="number" min="0" value={discount} onChange={(event) => setDiscount(event.target.value)} /></div><div className="flex items-center justify-between text-xs text-slate-500"><span>Dasar pajak</span><span>{money(taxableCents / 100)}</span></div>{data.settings?.tax_enabled && <div className="flex items-center justify-between text-xs text-slate-500"><span>Pajak ({taxRate}%)</span><span>{money(tax)}</span></div>}<div className="flex items-center justify-between border-t border-dashed border-slate-200 pt-2 text-sm font-bold"><span>Total</span><span>{money(total)}</span></div><div><label className="label">Dibayar</label><input className="field" type="number" min="0" value={paidAmount} onChange={(event) => setPaidAmount(event.target.value)} placeholder={paymentMethod === "credit" ? "0" : String(total)} /></div>
        {error && <div className="rounded-lg bg-red-50 px-2.5 py-2 text-xs text-red-700">{error}</div>}<button disabled={!cart.length || !warehouseId || submitting} onClick={checkout} className="btn-primary flex w-full items-center justify-center gap-2 py-2.5 disabled:opacity-50"><CreditCard size={16} />{submitting ? "Menyimpan…" : "Selesaikan transaksi"}</button>
      </div>
    </aside>
  </div>;
}

function ResourceManager({ section, data, categories, search, setSearch, editor, setEditor, form, setForm, save, saving }: { section: string; data: Row[]; categories: Row[]; search: string; setSearch: (value: string) => void; editor: Row | null; setEditor: (value: Row | null) => void; form: Row; setForm: (value: Row) => void; save: (event: FormEvent<HTMLFormElement>) => void; saving: boolean }) {
  const filtered = data.filter((row) => JSON.stringify(row).toLowerCase().includes(search.toLowerCase()));
  const defs = fields[section] ?? [];
  return <div className="grid items-start gap-4 xl:grid-cols-[1fr_360px]">
    <section className="panel overflow-hidden"><div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3"><div className="text-sm font-semibold">Daftar {labels[section]?.toLowerCase()} <span className="ml-1 text-xs font-normal text-slate-400">{data.length}</span></div><div className="relative w-full sm:w-56"><Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" /><input className="field py-2 pl-8" placeholder="Cari data…" value={search} onChange={(event) => setSearch(event.target.value)} /></div></div>
      <div className="table-wrap"><table><thead><tr>{(columns[section] ?? []).map(([, label]) => <th key={label}>{label}</th>)}<th>Aksi</th></tr></thead><tbody>{filtered.map((row) => <tr key={row.id}>{(columns[section] ?? []).map(([key]) => <td key={key}>{key === "is_active" ? <Status value={row[key] ? "active" : "inactive"} /> : key === "sell_price" ? money(row[key]) : key === "created_at" ? shortDate(row[key]) : key === "role" ? (row[key] === "admin" ? "Administrator" : "Kasir") : <span className={key === "name" ? "font-medium text-slate-800" : ""}>{String(row[key] ?? "—")}</span>}</td>)}<td><button className="btn-secondary px-2.5 py-1.5 text-xs" onClick={() => { setEditor(row); setForm({ ...row }); }}>Ubah</button></td></tr>)}</tbody></table>{!filtered.length && <Empty text="Belum ada data yang cocok." />}</div>
    </section>
    <section className="panel p-4"><div className="mb-4 flex items-center justify-between"><div><h2 className="text-sm font-semibold">{editor ? "Ubah data" : "Tambah data"}</h2><p className="mt-1 text-[11px] text-slate-500">Form ringkas · {labels[section]}</p></div>{editor ? <button onClick={() => { setEditor(null); setForm({}); }} className="text-slate-400 hover:text-slate-700"><X size={16} /></button> : <Plus size={17} className="text-emerald-700" />}</div>
      <form onSubmit={save} className="space-y-3">{defs.map((field) => field.type === "checkbox" ? <label key={field.key} className="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs font-medium text-slate-700"><input type="checkbox" checked={Boolean(form[field.key] ?? (field.key === "is_active"))} onChange={(event) => setForm({ ...form, [field.key]: event.target.checked })} />{field.label}</label> : <div key={field.key}><label className="label" htmlFor={field.key}>{field.key === "password" && editor ? "Password baru (kosongkan bila tidak diubah)" : field.label}</label>{field.key === "category_id" ? <select className="field" id={field.key} value={form[field.key] ?? ""} onChange={(event) => setForm({ ...form, [field.key]: event.target.value })}><option value="">Tanpa kategori</option>{categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}</select> : field.type === "textarea" ? <textarea className="field min-h-16 resize-y" id={field.key} value={form[field.key] ?? ""} onChange={(event) => setForm({ ...form, [field.key]: event.target.value })} placeholder={field.placeholder} /> : field.type === "select" ? <select className="field" id={field.key} value={form[field.key] ?? field.options?.[0]?.value ?? ""} onChange={(event) => setForm({ ...form, [field.key]: event.target.value })}>{field.options?.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select> : <input className="field" id={field.key} type={field.type ?? "text"} value={form[field.key] ?? ""} onChange={(event) => setForm({ ...form, [field.key]: event.target.value })} placeholder={field.placeholder} required={Boolean(field.required && !(editor && field.key === "password"))} minLength={field.type === "password" ? 8 : undefined} />}</div>)}
        <div className="flex gap-2 pt-1"><button disabled={saving} className="btn-primary flex-1">{saving ? "Menyimpan…" : editor ? "Simpan perubahan" : "Tambah " + labels[section].toLowerCase()}</button>{editor && <button type="button" className="btn-secondary" onClick={() => { setEditor(null); setForm({}); }}>Batal</button>}</div>
      </form>
    </section>
  </div>;
}

function Sales({ data, onChange, onNotice, onError }: { data: Row[]; onChange: () => void; onNotice: (value: string) => void; onError: (value: string) => void }) {
  const [receipt, setReceipt] = useState<Row | null>(null);
  const [payAmounts, setPayAmounts] = useState<Record<number, string>>({});
  async function action(id: number, actionName: string, amount?: string) { onError(""); try { if (actionName === "cancel" && !window.confirm("Batalkan transaksi dan kembalikan stok?")) return; const result = await requestJson("/api/sales/" + id, { method: "PATCH", body: JSON.stringify({ action: actionName, ...(amount ? { amount } : {}) }) }); onNotice(actionName === "cancel" ? "Transaksi dibatalkan dan stok dikembalikan." : "Pembayaran piutang berhasil dicatat."); if (receipt?.sale?.id === id && actionName === "pay") setReceipt({ ...receipt, sale: { ...receipt.sale, ...result.sale } }); setPayAmounts({ ...payAmounts, [id]: "" }); await onChange(); } catch (error) { onError(error instanceof Error ? error.message : "Aksi tidak berhasil."); } }
  async function view(id: number) { onError(""); try { setReceipt(await requestJson("/api/sales/" + id)); } catch (error) { onError(error instanceof Error ? error.message : "Struk tidak tersedia."); } }
  return <><section className="panel overflow-hidden"><div className="flex items-center justify-between border-b border-slate-100 px-4 py-3"><div className="text-sm font-semibold">Riwayat penjualan <span className="ml-1 text-xs font-normal text-slate-400">{data.length}</span></div><div className="flex items-center gap-2 text-xs text-slate-500"><CalendarDays size={14} /> 300 terakhir</div></div><div className="table-wrap"><table><thead><tr><th>Invoice</th><th>Tanggal</th><th>Pelanggan</th><th>Metode</th><th>Total</th><th>Dibayar</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{data.map((row) => <tr key={row.id}><td className="font-semibold">{row.invoice_no}</td><td>{shortDate(row.sold_at)}</td><td>{row.customer ?? "Umum"}</td><td>{statusLabel[row.payment_method] ?? row.payment_method}</td><td className="font-semibold">{money(row.total)}</td><td>{money(row.paid_amount)}</td><td><Status value={row.status} /></td><td><div className="flex min-w-max items-center gap-1.5"><button className="btn-secondary px-2 py-1 text-[11px]" onClick={() => view(row.id)}>Struk</button>{row.status === "due" && <><input className="field w-24 px-2 py-1 text-[11px]" aria-label="Nominal pelunasan" type="number" min="1" placeholder={String(Number(row.total) - Number(row.paid_amount))} value={payAmounts[row.id] ?? ""} onChange={(event) => setPayAmounts({ ...payAmounts, [row.id]: event.target.value })} /><button className="btn-secondary px-2 py-1 text-[11px] text-emerald-700" onClick={() => action(row.id, "pay", payAmounts[row.id])}>Bayar</button></>}{["paid", "due"].includes(row.status) && <button className="btn-secondary px-2 py-1 text-[11px] text-rose-600" onClick={() => action(row.id, "cancel")}>Batal</button>}</div></td></tr>)}</tbody></table>{!data.length && <Empty text="Belum ada transaksi penjualan." />}</div></section>
    {receipt && <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4"><div className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-xl"><div className="no-print mb-4 flex items-center justify-between"><div className="text-sm font-semibold">Detail struk</div><div className="flex gap-2"><button className="btn-secondary flex items-center gap-1.5 px-2.5 py-1.5 text-xs" onClick={() => window.print()}><Printer size={14} /> Cetak</button><button className="text-slate-400" onClick={() => setReceipt(null)}><X size={18} /></button></div></div><div className="text-center"><div className="font-bold tracking-tight">{receipt.settings?.store_name || "RuangKasir POS"}</div>{receipt.settings?.address && <p className="mt-1 text-xs text-slate-500">{receipt.settings.address}</p>}{receipt.settings?.phone && <p className="text-xs text-slate-500">{receipt.settings.phone}</p>}<p className="mt-1 text-xs text-slate-500">Outlet: {receipt.sale?.warehouse}</p><div className="my-3 border-t border-dashed border-slate-300" /><div className="text-sm font-bold">{receipt.sale?.invoice_no}</div><div className="mt-1 text-[11px] text-slate-500">{shortDate(receipt.sale?.sold_at)} · {receipt.sale?.cashier}</div></div><div className="my-4 space-y-2">{receipt.items?.map((item: Row) => <div key={item.id} className="flex justify-between gap-3 text-xs"><span>{item.product} × {item.qty}</span><span>{money(item.subtotal)}</span></div>)}</div><div className="space-y-1 border-t border-slate-200 pt-3 text-xs"><div className="flex justify-between"><span>Subtotal</span><span>{money(receipt.sale?.subtotal)}</span></div><div className="flex justify-between"><span>Diskon</span><span>− {money(receipt.sale?.discount)}</span></div><div className="flex justify-between"><span>Pajak</span><span>{money(receipt.sale?.tax)}</span></div><div className="flex justify-between pt-2 text-sm font-bold"><span>Total</span><span>{money(receipt.sale?.total)}</span></div><div className="flex justify-between text-slate-500"><span>Dibayar</span><span>{money(receipt.sale?.paid_amount)}</span></div><div className="flex justify-between text-slate-500"><span>Sisa</span><span>{money(Number(receipt.sale?.total) - Number(receipt.sale?.paid_amount))}</span></div></div>{receipt.payments?.length > 0 && <div className="mt-4 border-t border-dashed pt-3"><div className="mb-2 text-[11px] font-semibold text-slate-500">Riwayat pembayaran</div>{receipt.payments.map((payment: Row, index: number) => <div key={index} className="flex justify-between py-1 text-[11px]"><span>{shortDate(payment.paid_at)} · {statusLabel[payment.payment_method]}</span><span>{money(payment.amount)}</span></div>)}</div>}<div className="mt-5 text-center text-[10px] text-slate-400">{receipt.settings?.receipt_footer || "Terima kasih telah berbelanja"}</div></div></div>}
  </>;
}

function Purchases({ data, onChange, onNotice, onError }: { data: Row; onChange: () => void; onNotice: (value: string) => void; onError: (value: string) => void }) {
  const [supplierId, setSupplierId] = useState(""); const [warehouseId, setWarehouseId] = useState(""); const [productId, setProductId] = useState(""); const [qty, setQty] = useState("1"); const [price, setPrice] = useState(""); const [items, setItems] = useState<Row[]>([]); const [busy, setBusy] = useState(false);
  function addItem() { const product = (data.products ?? []).find((row: Row) => String(row.id) === productId); const quantity = Number(qty); const unitPrice = Number(price); if (!product || !Number.isInteger(quantity) || quantity < 1 || !Number.isFinite(unitPrice) || unitPrice < 0) { onError("Pilih produk dan isi jumlah serta harga yang valid."); return; } setItems((current) => { const existing = current.find((row) => row.productId === product.id); return existing ? current.map((row) => row.productId === product.id ? { ...row, qty: row.qty + quantity, price: unitPrice } : row) : [...current, { productId: product.id, name: product.name, qty: quantity, price: unitPrice }]; }); setProductId(""); setQty("1"); setPrice(""); onError(""); }
  async function create(event: FormEvent) { event.preventDefault(); onError(""); setBusy(true); try { const result = await requestJson("/api/purchases", { method: "POST", body: JSON.stringify({ supplierId, warehouseId, items: items.map(({ productId, qty, price }) => ({ productId, qty, price })) }) }); onNotice("Draft " + result.purchase.invoice + " berhasil dibuat."); setItems([]); await onChange(); } catch (error) { onError(error instanceof Error ? error.message : "Pembelian gagal dibuat."); } finally { setBusy(false); } }
  async function transition(id: number, status: string) { onError(""); try { await requestJson("/api/purchases/" + id, { method: "PATCH", body: JSON.stringify({ status }) }); onNotice("Status pembelian diperbarui."); await onChange(); } catch (error) { onError(error instanceof Error ? error.message : "Status tidak berubah."); } }
  return <div className="grid items-start gap-4 xl:grid-cols-[1fr_340px]"><section className="panel overflow-hidden"><div className="border-b border-slate-100 px-4 py-3"><h2 className="text-sm font-semibold">Daftar pembelian</h2></div><div className="table-wrap"><table><thead><tr><th>Invoice</th><th>Tanggal</th><th>Pemasok</th><th>Gudang</th><th>Item</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{(data.data ?? []).map((row: Row) => <tr key={row.id}><td className="font-semibold">{row.invoice_no}</td><td>{shortDate(row.purchased_at)}</td><td>{row.supplier}</td><td>{row.warehouse}</td><td>{row.item_count}</td><td className="font-semibold">{money(row.total)}</td><td><Status value={row.status} /></td><td><div className="flex gap-1">{row.status === "draft" && <button className="btn-secondary px-2 py-1 text-[11px]" onClick={() => transition(row.id, "ordered")}>Pesan</button>}{row.status === "ordered" && <button className="btn-secondary px-2 py-1 text-[11px] text-emerald-700" onClick={() => transition(row.id, "received")}>Terima stok</button>}{["draft", "ordered"].includes(row.status) && <button className="btn-secondary px-2 py-1 text-[11px] text-rose-600" onClick={() => transition(row.id, "cancelled")}>Batal</button>}</div></td></tr>)}</tbody></table>{!(data.data ?? []).length && <Empty text="Belum ada pembelian." />}</div></section>
    <section className="panel p-4"><h2 className="text-sm font-semibold">Buat pembelian</h2><p className="mt-1 text-[11px] text-slate-500">Pembelian dibuat sebagai draft. Stok bertambah setelah diterima.</p><form onSubmit={create} className="mt-4 space-y-3"><SelectField label="Pemasok" value={supplierId} onChange={setSupplierId} options={data.suppliers ?? []} display="name" /><SelectField label="Gudang tujuan" value={warehouseId} onChange={setWarehouseId} options={data.warehouses ?? []} display="name" /><SelectField label="Produk" value={productId} onChange={(value) => { setProductId(value); const product = (data.products ?? []).find((item: Row) => String(item.id) === value); if (product) setPrice(String(product.cost_price ?? 0)); }} options={data.products ?? []} display="name" /><div className="grid grid-cols-2 gap-2"><div><label className="label">Jumlah</label><input className="field" type="number" min="1" value={qty} onChange={(event) => setQty(event.target.value)} /></div><div><label className="label">Harga satuan</label><input className="field" type="number" min="0" value={price} onChange={(event) => setPrice(event.target.value)} /></div></div><button type="button" className="btn-secondary flex w-full items-center justify-center gap-2" onClick={addItem}><Plus size={14} /> Tambahkan item</button>{items.length > 0 && <div className="space-y-1 rounded-lg bg-slate-50 p-2">{items.map((item) => <div key={item.productId} className="flex items-center justify-between gap-2 rounded-md bg-white px-2 py-1.5 text-[11px]"><span className="min-w-0 flex-1 truncate">{item.name} × {item.qty}</span><span className="font-semibold">{money(item.qty * item.price)}</span><button type="button" aria-label="Hapus item" className="text-slate-400 hover:text-rose-600" onClick={() => setItems(items.filter((row) => row.productId !== item.productId))}><X size={13} /></button></div>)}<div className="flex justify-between px-2 pt-1 text-xs font-bold"><span>Total</span><span>{money(items.reduce((sum, item) => sum + item.qty * item.price, 0))}</span></div></div>}<button disabled={busy || !items.length || !supplierId || !warehouseId} className="btn-primary w-full disabled:opacity-50">{busy ? "Menyimpan…" : "Buat draft pembelian"}</button></form></section>
  </div>;
}

function Inventory({ data, onChange, onNotice, onError }: { data: Row; onChange: () => void; onNotice: (value: string) => void; onError: (value: string) => void }) {
  const [type, setType] = useState("adjustment"); const [productId, setProductId] = useState(""); const [warehouseId, setWarehouseId] = useState(""); const [toWarehouseId, setToWarehouseId] = useState(""); const [countedQuantity, setCountedQuantity] = useState(""); const [qty, setQty] = useState("1"); const [notes, setNotes] = useState(""); const [busy, setBusy] = useState(false);
  const lowCount = (data.data ?? []).filter((row: Row) => Number(row.available) <= Number(row.stock_alert)).length;
  async function submit(event: FormEvent) { event.preventDefault(); onError(""); setBusy(true); try { const payload = type === "adjustment" ? { type, productId, warehouseId, countedQuantity, notes } : { type: "transfer", productId, fromWarehouseId: warehouseId, toWarehouseId, qty, notes }; await requestJson("/api/stock-movements", { method: "POST", body: JSON.stringify(payload) }); onNotice(type === "adjustment" ? "Stok opname berhasil disimpan." : "Transfer stok berhasil dicatat."); setNotes(""); await onChange(); } catch (error) { onError(error instanceof Error ? error.message : "Perubahan stok gagal."); } finally { setBusy(false); } }
  return <div className="space-y-4"><div className="grid gap-3 sm:grid-cols-3"><Metric label="Saldo item gudang" value={String((data.data ?? []).length)} hint="Item dengan saldo tercatat" icon={Package} /><Metric label="Stok perlu dicek" value={String(lowCount)} hint="Saldo di bawah batas produk" icon={AlertTriangle} tone="amber" /><Metric label="Mutasi terbaru" value={String((data.movements ?? []).length)} hint="Maksimal 300 catatan terakhir" icon={ArrowRightLeft} tone="blue" /></div><div className="grid items-start gap-4 xl:grid-cols-[1fr_340px]"><section className="panel overflow-hidden"><div className="border-b border-slate-100 px-4 py-3 text-sm font-semibold">Saldo persediaan</div><div className="table-wrap"><table><thead><tr><th>Produk</th><th>Gudang</th><th>Jumlah fisik</th><th>Dicadangkan</th><th>Tersedia</th><th>Status</th></tr></thead><tbody>{(data.data ?? []).map((row: Row) => <tr key={row.id}><td><div className="font-medium">{row.product}</div><div className="text-[10px] text-slate-400">{row.sku}</div></td><td>{row.warehouse}</td><td>{row.quantity} {row.unit}</td><td>{row.reserved_qty}</td><td className="font-semibold">{row.available}</td><td><Status value={Number(row.available) <= Number(row.stock_alert) ? "low" : "active"} /></td></tr>)}</tbody></table>{!(data.data ?? []).length && <Empty text="Belum ada saldo stok. Terima pembelian untuk menambah stok." />}</div></section>
      <section className="panel p-4"><div className="mb-3 flex gap-1 rounded-lg bg-slate-100 p-1"><button className={`flex-1 rounded-md px-2 py-1.5 text-xs ${type === "adjustment" ? "bg-white font-semibold shadow-sm" : "text-slate-500"}`} onClick={() => setType("adjustment")}>Stok opname</button><button className={`flex-1 rounded-md px-2 py-1.5 text-xs ${type === "transfer" ? "bg-white font-semibold shadow-sm" : "text-slate-500"}`} onClick={() => setType("transfer")}>Transfer</button></div><form onSubmit={submit} className="space-y-3"><SelectField label="Produk" value={productId} onChange={setProductId} options={data.products ?? []} display="name" /><SelectField label={type === "adjustment" ? "Gudang" : "Gudang asal"} value={warehouseId} onChange={setWarehouseId} options={data.warehouses ?? []} display="name" />{type === "transfer" ? <><SelectField label="Gudang tujuan" value={toWarehouseId} onChange={setToWarehouseId} options={data.warehouses ?? []} display="name" /><div><label className="label">Jumlah transfer</label><input className="field" type="number" min="1" value={qty} onChange={(event) => setQty(event.target.value)} required /></div></> : <div><label className="label">Jumlah fisik hasil opname</label><input className="field" type="number" min="0" value={countedQuantity} onChange={(event) => setCountedQuantity(event.target.value)} required /></div>}<div><label className="label">Alasan / catatan</label><textarea className="field min-h-16" value={notes} onChange={(event) => setNotes(event.target.value)} required placeholder="Tuliskan alasan perubahan stok" /></div><button disabled={busy} className="btn-primary w-full">{busy ? "Menyimpan…" : type === "adjustment" ? "Simpan stok opname" : "Transfer stok"}</button></form></section></div>
    <section className="panel overflow-hidden"><div className="border-b border-slate-100 px-4 py-3 text-sm font-semibold">Mutasi stok terbaru</div><div className="table-wrap"><table><thead><tr><th>Tanggal</th><th>Produk</th><th>Tipe</th><th>Gudang</th><th>Jumlah</th><th>Referensi</th><th>Oleh</th></tr></thead><tbody>{(data.movements ?? []).map((row: Row) => <tr key={row.id}><td>{shortDate(row.created_at)}</td><td className="font-medium">{row.product}</td><td><MovementType value={row.type} /></td><td>{row.type === "transfer" ? `${row.from_warehouse} → ${row.to_warehouse}` : row.warehouse}</td><td className="font-semibold">{row.qty}</td><td>{row.reference ?? "—"}</td><td>{row.user ?? "—"}</td></tr>)}</tbody></table>{!(data.movements ?? []).length && <Empty text="Belum ada pergerakan stok." />}</div></section>
  </div>;
}

function Reports({ data }: { data: Row }) {
  const summary = data.summary ?? {};
  const daily: Row[] = data.daily ?? [];
  const peak = Math.max(...daily.map((row) => Number(row.revenue)), 1);
  function exportCsv() { const lines = [["Tanggal", "Omzet Lunas", "Transaksi"], ...daily.map((row) => [new Date(row.day).toISOString().slice(0, 10), String(row.revenue), String(row.orders)])]; const csv = lines.map((line) => line.map((value) => '"' + value.replaceAll('"', '""') + '"').join(",")).join("\n"); const link = document.createElement("a"); link.href = URL.createObjectURL(new Blob(["\uFEFF" + csv], { type: "text/csv;charset=utf-8" })); link.download = "laporan-penjualan.csv"; link.click(); URL.revokeObjectURL(link.href); }
  return <><div className="mb-4 flex justify-end"><button className="btn-secondary flex items-center gap-2" onClick={exportCsv}><Download size={14} /> Ekspor CSV</button></div><div className="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><Metric label="Omzet lunas" value={money(summary.revenue)} hint={`Dalam ${data.days ?? 30} hari terakhir`} icon={Banknote} /><Metric label="Piutang berjalan" value={money(summary.receivable)} hint="Sisa transaksi kredit" icon={CreditCard} tone="amber" /><Metric label="Transaksi lunas" value={String(summary.orders ?? 0)} hint="Struk berhasil dibayar" icon={ShoppingCart} tone="blue" /><Metric label="Dibatalkan" value={String(summary.cancelled ?? 0)} hint="Transaksi batal di periode ini" icon={X} tone="purple" /></div><div className="grid gap-4 xl:grid-cols-[1.4fr_1fr]"><section className="panel p-4"><div className="mb-4 flex items-center justify-between"><div><h2 className="text-sm font-semibold">Grafik omzet</h2><p className="mt-1 text-[11px] text-slate-500">Omzet per hari dari transaksi lunas</p></div><span className="rounded-lg bg-slate-50 p-2 text-slate-500"><TrendingUp size={16} /></span></div><div className="flex min-h-56 items-end gap-2 overflow-x-auto border-b border-l border-slate-100 px-2 pb-2">{daily.map((row, index) => <div key={index} className="flex h-52 min-w-6 flex-1 flex-col items-center justify-end gap-2"><div title={money(row.revenue)} className="w-full rounded-t bg-emerald-500" style={{ height: `${Math.max(4, Number(row.revenue) / peak * 100)}%` }} /><span className="text-[9px] text-slate-400">{new Date(row.day).toLocaleDateString("id-ID", { day: "numeric", month: "short" })}</span></div>)}</div></section><section className="panel overflow-hidden"><div className="border-b border-slate-100 px-4 py-3"><h2 className="text-sm font-semibold">Produk terlaris</h2><p className="mt-1 text-[11px] text-slate-500">Berdasarkan jumlah terjual</p></div>{(data.topProducts ?? []).map((row: Row, index: number) => <div key={row.name} className="flex items-center gap-3 border-b border-slate-100 px-4 py-3 last:border-0"><div className="grid h-7 w-7 place-items-center rounded-lg bg-slate-50 text-[11px] font-semibold text-slate-500">{index + 1}</div><div className="min-w-0 flex-1"><div className="truncate text-xs font-semibold">{row.name}</div><div className="text-[10px] text-slate-400">{row.quantity} unit</div></div><div className="text-xs font-semibold">{money(row.revenue)}</div></div>)}{!(data.topProducts ?? []).length && <Empty text="Belum ada penjualan pada periode ini." />}</section></div></>;
}

function SelectField({ label, value, onChange, options, display }: { label: string; value: string; onChange: (value: string) => void; options: Row[]; display: string }) {
  return <div><label className="label">{label}</label><select className="field" value={value} onChange={(event) => onChange(event.target.value)} required><option value="">Pilih {label.toLowerCase()}</option>{options.map((row) => <option key={row.id} value={row.id}>{row[display]}{row.code ? " · " + row.code : ""}</option>)}</select></div>;
}
function Status({ value }: { value: unknown }) {
  const text = String(value ?? ""); const className = ["paid", "received", "active", "admin"].includes(text) ? "badge-green" : ["due", "draft", "ordered", "low"].includes(text) ? "badge-amber" : ["cancelled", "inactive"].includes(text) ? "badge-red" : "badge-muted";
  return <span className={`badge ${className}`}>{text === "active" ? "Aktif" : text === "inactive" ? "Nonaktif" : text === "low" ? "Stok rendah" : statusLabel[text] ?? text}</span>;
}
function MovementType({ value }: { value: string }) {
  const icon = value === "in" ? ArrowDownLeft : value === "out" ? ArrowUpRight : ArrowRightLeft;
  const Icon = icon;
  const label = value === "in" ? "Masuk" : value === "out" ? "Keluar" : value === "transfer" ? "Transfer" : "Opname";
  return <span className="inline-flex items-center gap-1 text-xs text-slate-600"><Icon size={13} />{label}</span>;
}
function Empty({ text }: { text: string }) { return <div className="px-4 py-9 text-center text-xs text-slate-400">{text}</div>; }
