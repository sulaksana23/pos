"use client";

import { useMemo, useState } from "react";
import { AlertTriangle, Archive, Download, PackageX, RefreshCw, ShoppingBag, Sparkles, type LucideIcon } from "lucide-react";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Row = Record<string, any>;

const money = (value: unknown) => new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value ?? 0));
const number = (value: unknown) => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 2 }).format(Number(value ?? 0));

const statusMeta: Record<string, { label: string; className: string }> = {
  stockout: { label: "Stok habis", className: "badge-red" },
  critical: { label: "Kritis", className: "badge-red" },
  reorder: { label: "Perlu pesan", className: "badge-amber" },
  overstock: { label: "Overstock", className: "badge-muted" },
  dead: { label: "Dead stock", className: "badge-muted" },
  no_data: { label: "Data kurang", className: "badge-muted" },
  ok: { label: "Aman", className: "badge-green" },
};
const filters = [
  { key: "action", label: "Perlu tindakan" },
  { key: "stockout", label: "Stok habis" },
  { key: "critical", label: "Kritis" },
  { key: "reorder", label: "Perlu pesan" },
  { key: "overstock", label: "Overstock" },
  { key: "dead", label: "Dead stock" },
  { key: "all", label: "Semua" },
];
const leadSource: Record<string, string> = { observed: "rata-rata PO aktual", supplier: "setelan pemasok", default: "default 7 hari" };

async function requestJson(url: string, options?: RequestInit): Promise<Row> {
  const response = await fetch(url, { ...options, headers: { "Content-Type": "application/json", ...(options?.headers ?? {}) } });
  const result = await response.json();
  if (!response.ok) throw new Error(result.error ?? "Permintaan tidak berhasil.");
  return result;
}

function Card({ label, value, hint, icon: Icon, tone }: { label: string; value: string; hint: string; icon: LucideIcon; tone: string }) {
  return <div className="panel p-4"><div className="flex items-start justify-between"><div><div className="text-xs font-medium text-slate-500">{label}</div><div className="mt-2 text-[22px] font-semibold tracking-tight text-[#18372e]">{value}</div></div><div className={`grid h-9 w-9 place-items-center rounded-xl ${tone}`}><Icon size={17} /></div></div><div className="mt-3 text-[11px] text-slate-500">{hint}</div></div>;
}

export function AiStock({ initial, onNotice, onError }: { initial: Row; onNotice: (value: string) => void; onError: (value: string) => void }) {
  const [report, setReport] = useState<Row>(initial);
  const [warehouseId, setWarehouseId] = useState("");
  const [serviceLevel, setServiceLevel] = useState("95");
  const [reviewDays, setReviewDays] = useState("7");
  const [filter, setFilter] = useState("action");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const [fallbackSupplier, setFallbackSupplier] = useState("");
  const [busy, setBusy] = useState(false);

  const rows: Row[] = useMemo(() => report.rows ?? [], [report.rows]);
  const summary = report.summary ?? {};
  const keyOf = (row: Row) => row.productId + ":" + row.warehouseId;
  const visible = rows.filter((row) => {
    const matchesFilter = filter === "all" || (filter === "action" ? ["stockout", "critical", "reorder"].includes(row.status) : row.status === filter);
    const text = (row.product + " " + row.sku + " " + (row.category ?? "")).toLowerCase();
    return matchesFilter && text.includes(query.toLowerCase());
  });
  const orderable = visible.filter((row) => row.suggestedQty > 0);
  const chosen = rows.filter((row) => selected.has(keyOf(row)) && row.suggestedQty > 0);

  async function reload() {
    onError(""); setBusy(true);
    try {
      const params = new URLSearchParams({ serviceLevel, reviewDays });
      if (warehouseId) params.set("warehouseId", warehouseId);
      setReport(await requestJson("/api/ai/minmax?" + params.toString()));
      setSelected(new Set());
    } catch (error) { onError(error instanceof Error ? error.message : "Rekomendasi gagal dihitung."); }
    finally { setBusy(false); }
  }

  function toggle(row: Row) {
    setSelected((current) => { const next = new Set(current); const key = keyOf(row); if (next.has(key)) next.delete(key); else next.add(key); return next; });
  }

  async function createDrafts() {
    onError("");
    const missing = chosen.filter((row) => !row.supplierId);
    if (missing.length && !fallbackSupplier) { onError("Pilih pemasok untuk " + missing.length + " produk yang belum punya pemasok utama."); return; }
    const groups = new Map<string, { supplierId: number; warehouseId: number; items: Row[] }>();
    for (const row of chosen) {
      const supplierId = Number(row.supplierId ?? fallbackSupplier);
      const key = supplierId + ":" + row.warehouseId;
      const group = groups.get(key) ?? { supplierId, warehouseId: Number(row.warehouseId), items: [] as Row[] };
      group.items.push({ productId: row.productId, qty: row.suggestedQty, price: row.costPrice });
      groups.set(key, group);
    }
    setBusy(true);
    const invoices: string[] = [];
    try {
      for (const group of groups.values()) {
        const result = await requestJson("/api/purchases", { method: "POST", body: JSON.stringify({ ...group, notes: "Draft otomatis dari AI Stok (Min-Max)" }) });
        invoices.push(result.purchase.invoice);
      }
      onNotice("Draft PO dibuat: " + invoices.join(", ") + ". Periksa dan kirim dari menu Pembelian.");
      await reload();
    } catch (error) {
      onError((invoices.length ? "Sebagian draft sudah dibuat (" + invoices.join(", ") + "). " : "") + (error instanceof Error ? error.message : "Draft PO gagal dibuat."));
    } finally { setBusy(false); }
  }

  function exportCsv() {
    const header = ["SKU", "Produk", "Gudang", "Status", "Rata-rata/hari", "Lead time (hari)", "Safety stock", "Min (ROP)", "Max", "Stok", "Dalam PO", "Cukup (hari)", "Saran PO", "Nilai saran", "Kelebihan stok", "Nilai kelebihan", "Pemasok", "Alasan"];
    const lines = [header, ...visible.map((row) => [row.sku, row.product, row.warehouse, statusMeta[row.status]?.label ?? row.status, row.avgDailyDemand, row.leadTimeDays, row.safetyStock, row.minQty, row.maxQty, row.onHand, row.onOrder, row.daysOfCover ?? "", row.suggestedQty, row.suggestedValue, row.overstockQty, row.overstockValue, row.supplier ?? "", row.reason].map(String))];
    const csv = lines.map((line) => line.map((value) => '"' + value.replaceAll('"', '""') + '"').join(",")).join("\n");
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob(["﻿" + csv], { type: "text/csv;charset=utf-8" }));
    link.download = "ai-min-max.csv"; link.click(); URL.revokeObjectURL(link.href);
  }

  return <div className="space-y-4">
    <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#173e32] px-5 py-4 text-white"><Sparkles size={20} className="text-emerald-300" /><div className="min-w-0 flex-1"><div className="text-sm font-semibold">AI Min-Max Calculation</div><div className="mt-1 text-xs text-emerald-50/70">Dihitung dari penjualan {report.windowDays ?? 56} hari terakhir, variabilitas permintaan, lead time pemasok, dan MOQ. Diperbarui {report.generatedAt ? new Date(report.generatedAt).toLocaleString("id-ID") : "—"}.</div></div></div>

    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <Card label="Stok habis / kritis" value={String(Number(summary.stockout ?? 0) + Number(summary.critical ?? 0))} hint="Berisiko kehilangan penjualan sebelum barang datang" icon={AlertTriangle} tone="bg-red-50 text-red-700" />
      <Card label="Saran PO" value={money(summary.suggestedValue)} hint={`${Number(summary.stockout ?? 0) + Number(summary.critical ?? 0) + Number(summary.reorder ?? 0)} item di bawah titik pesan ulang`} icon={ShoppingBag} tone="bg-emerald-50 text-emerald-700" />
      <Card label="Nilai overstock" value={money(summary.overstockValue)} hint={`${summary.overstock ?? 0} item jauh di atas stok maksimum`} icon={Archive} tone="bg-amber-50 text-amber-700" />
      <Card label="Dead stock" value={String(summary.dead ?? 0)} hint="Tidak terjual 60 hari atau lebih" icon={PackageX} tone="bg-violet-50 text-violet-700" />
    </div>

    <section className="panel flex flex-wrap items-end gap-3 p-3">
      <div><label className="label">Gudang</label><select className="field" value={warehouseId} onChange={(event) => setWarehouseId(event.target.value)}><option value="">Semua gudang</option>{(report.warehouses ?? []).map((row: Row) => <option key={row.id} value={row.id}>{row.name}</option>)}</select></div>
      <div><label className="label">Service level</label><select className="field" value={serviceLevel} onChange={(event) => setServiceLevel(event.target.value)}>{["90", "95", "98", "99"].map((value) => <option key={value} value={value}>{value}%</option>)}</select></div>
      <div><label className="label">Siklus pesan (hari)</label><input className="field w-28" type="number" min="1" max="60" value={reviewDays} onChange={(event) => setReviewDays(event.target.value)} /></div>
      <button disabled={busy} onClick={reload} className="btn-secondary flex items-center gap-2 disabled:opacity-50"><RefreshCw size={14} className={busy ? "animate-spin" : ""} /> Hitung ulang</button>
      <button onClick={exportCsv} className="btn-secondary ml-auto flex items-center gap-2"><Download size={14} /> Ekspor CSV</button>
    </section>

    <section className="panel overflow-hidden">
      <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-3">
        <div className="flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1">{filters.map((item) => <button key={item.key} onClick={() => setFilter(item.key)} className={`rounded-md px-2.5 py-1.5 text-xs ${filter === item.key ? "bg-white font-semibold shadow-sm" : "text-slate-500"}`}>{item.label}</button>)}</div>
        <input className="field ml-auto w-full py-2 sm:w-56" placeholder="Cari produk, SKU, kategori…" value={query} onChange={(event) => setQuery(event.target.value)} />
      </div>
      <div className="table-wrap"><table><thead><tr>
        <th><input type="checkbox" aria-label="Pilih semua saran PO" checked={orderable.length > 0 && orderable.every((row) => selected.has(keyOf(row)))} onChange={(event) => setSelected(event.target.checked ? new Set(orderable.map(keyOf)) : new Set())} /></th>
        <th>Produk</th><th>Gudang</th><th>Status</th><th>Rata-rata/hari</th><th>Lead time</th><th>Safety</th><th>Min</th><th>Max</th><th>Stok</th><th>Dalam PO</th><th>Cukup</th><th>Saran PO</th>
      </tr></thead><tbody>{visible.map((row) => <tr key={keyOf(row)} title={row.reason}>
        <td><input type="checkbox" aria-label={"Pilih " + row.product} disabled={row.suggestedQty <= 0} checked={selected.has(keyOf(row))} onChange={() => toggle(row)} /></td>
        <td><div className="font-medium text-slate-800">{row.product}</div><div className="text-[10px] text-slate-400">{row.sku}{row.supplier ? " · " + row.supplier : " · tanpa pemasok utama"}</div><div className="mt-0.5 text-[10px] text-slate-500">{row.reason}</div></td>
        <td>{row.warehouse}</td>
        <td><span className={`badge ${statusMeta[row.status]?.className ?? "badge-muted"}`}>{statusMeta[row.status]?.label ?? row.status}</span></td>
        <td>{number(row.avgDailyDemand)} {row.unit}</td>
        <td title={leadSource[row.leadTimeSource]}>{row.leadTimeDays} hr</td>
        <td>{row.safetyStock}</td><td>{row.minQty}</td><td>{row.maxQty}</td><td>{row.onHand}</td><td>{row.onOrder}</td>
        <td>{row.daysOfCover === null ? "—" : number(row.daysOfCover) + " hr"}</td>
        <td className="font-semibold">{row.suggestedQty > 0 ? <>{row.suggestedQty}<div className="text-[10px] font-normal text-slate-500">{money(row.suggestedValue)}</div></> : "—"}</td>
      </tr>)}</tbody></table>{!visible.length && <div className="px-4 py-9 text-center text-xs text-slate-400">Tidak ada produk di filter ini.</div>}</div>
      <div className="flex flex-wrap items-end gap-3 border-t border-slate-100 bg-slate-50/70 p-4">
        <div className="text-xs text-slate-600"><span className="font-semibold">{chosen.length}</span> item dipilih · {money(chosen.reduce((sum, row) => sum + Number(row.suggestedValue), 0))}</div>
        {chosen.some((row) => !row.supplierId) && <div><label className="label">Pemasok untuk produk tanpa pemasok utama</label><select className="field" value={fallbackSupplier} onChange={(event) => setFallbackSupplier(event.target.value)}><option value="">Pilih pemasok</option>{(report.suppliers ?? []).map((row: Row) => <option key={row.id} value={row.id}>{row.name}</option>)}</select></div>}
        <button disabled={busy || !chosen.length} onClick={createDrafts} className="btn-primary ml-auto flex items-center gap-2 disabled:opacity-50"><ShoppingBag size={15} /> Buat draft PO</button>
      </div>
    </section>
    <p className="text-[11px] text-slate-500">Rumus: Safety stock = Z(service level) × deviasi permintaan harian × √lead time. Min (titik pesan ulang) = rata-rata harian × lead time + safety stock. Max = Min + rata-rata harian × siklus pesan, dibulatkan ke MOQ. Lead time memakai rata-rata PO aktual (dipesan → diterima) bila ada, lalu setelan pemasok.</p>
  </div>;
}
