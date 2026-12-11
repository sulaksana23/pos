import { loadMinMaxData, MINMAX_WINDOW_DAYS } from "@/repositories/minmax-repository";

// AI Min-Max: rekomendasi stok minimum, maksimum, safety stock, dan saran PO
// per produk per gudang. Perhitungannya statistik dan bisa dijelaskan:
// rata-rata permintaan harian berbobot + variabilitas permintaan + lead time.

export type MinMaxStatus = "stockout" | "critical" | "reorder" | "overstock" | "dead" | "no_data" | "ok";

export type MinMaxInput = {
  productId: number;
  warehouseId: number;
  /** Penjualan per hari, indeks 0 = hari paling lama, terakhir = kemarin/hari ini. */
  dailySales: number[];
  onHand: number;
  onOrder: number;
  leadTimeDays: number;
  moq: number;
  costPrice: number;
  /** Hari sejak penjualan terakhir (null bila belum pernah terjual). */
  daysSinceLastSale: number | null;
  /** Hari sejak penjualan pertama (null bila belum pernah terjual). */
  daysSinceFirstSale: number | null;
  /** Umur produk dalam hari sejak dibuat. */
  productAgeDays: number;
};

export type MinMaxOptions = { serviceLevel: number; reviewDays: number };

export type MinMaxResult = {
  productId: number;
  warehouseId: number;
  avgDailyDemand: number;
  demandStdDev: number;
  leadTimeDays: number;
  safetyStock: number;
  minQty: number;
  maxQty: number;
  onHand: number;
  onOrder: number;
  daysOfCover: number | null;
  suggestedQty: number;
  suggestedValue: number;
  overstockQty: number;
  overstockValue: number;
  status: MinMaxStatus;
  reason: string;
};

const zScores: Array<[number, number]> = [[99, 2.33], [98, 2.05], [97, 1.88], [95, 1.65], [90, 1.28], [85, 1.04], [80, 0.84]];

export function zForServiceLevel(level: number) {
  for (const [threshold, z] of zScores) if (level >= threshold) return z;
  return 0.84;
}

const round2 = (value: number) => Math.round(value * 100) / 100;
const roundUpTo = (value: number, multiple: number) => (multiple > 1 ? Math.ceil(value / multiple) * multiple : Math.ceil(value));

/**
 * Rata-rata harian berbobot: separuh jendela terbaru diberi bobot 2, separuh lama bobot 1,
 * sehingga perubahan tren cepat terbaca tetapi lonjakan sesaat tidak terlalu dominan.
 */
export function weightedAverage(series: number[]) {
  if (!series.length) return 0;
  const split = Math.floor(series.length / 2);
  let total = 0;
  let weights = 0;
  series.forEach((value, index) => {
    const weight = index >= split ? 2 : 1;
    total += value * weight;
    weights += weight;
  });
  return total / weights;
}

export function standardDeviation(series: number[]) {
  if (series.length < 2) return 0;
  const mean = series.reduce((sum, value) => sum + value, 0) / series.length;
  const variance = series.reduce((sum, value) => sum + (value - mean) ** 2, 0) / (series.length - 1);
  return Math.sqrt(variance);
}

export function computeMinMax(input: MinMaxInput, options: MinMaxOptions): MinMaxResult {
  const leadTime = Math.max(1, input.leadTimeDays || 1);
  const moq = Math.max(1, input.moq || 1);
  // Hanya pakai hari sejak produk mulai terjual, agar produk baru tidak dianggap punya permintaan nol.
  const activeDays = input.daysSinceFirstSale === null ? 0 : Math.min(input.dailySales.length, input.daysSinceFirstSale + 1);
  const series = activeDays > 0 ? input.dailySales.slice(-activeDays) : [];
  const avg = weightedAverage(series);
  const sigma = standardDeviation(series);
  const z = zForServiceLevel(options.serviceLevel);

  const safetyStock = Math.ceil(z * sigma * Math.sqrt(leadTime));
  const minQty = avg > 0 ? Math.ceil(avg * leadTime + safetyStock) : 0;
  const maxQty = avg > 0 ? roundUpTo(minQty + avg * Math.max(1, options.reviewDays), moq) : 0;
  const position = input.onHand + input.onOrder;
  const daysOfCover = avg > 0 ? round2(Math.max(0, input.onHand) / avg) : null;

  let suggestedQty = 0;
  if (avg > 0 && position <= minQty) suggestedQty = roundUpTo(Math.max(maxQty - position, moq), moq);

  const overstockLimit = Math.max(maxQty * 1.5, avg * 60);
  const overstockQty = avg > 0 && input.onHand > overstockLimit ? Math.ceil(input.onHand - maxQty) : 0;

  let status: MinMaxStatus = "ok";
  let reason = "Stok berada di antara Min dan Max.";
  const neverSoldAndOld = input.daysSinceLastSale === null && input.productAgeDays >= 60;
  if (input.onHand > 0 && (neverSoldAndOld || (input.daysSinceLastSale !== null && input.daysSinceLastSale >= 60))) {
    status = "dead";
    reason = input.daysSinceLastSale === null ? "Ada stok tetapi belum pernah terjual." : `Tidak terjual ${input.daysSinceLastSale} hari.`;
  } else if (activeDays < 14) {
    status = "no_data";
    reason = "Riwayat penjualan kurang dari 14 hari; rekomendasi belum andal.";
  } else if (avg > 0 && input.onHand <= 0) {
    status = "stockout";
    reason = "Stok habis padahal produk masih laku.";
  } else if (daysOfCover !== null && daysOfCover < leadTime) {
    status = "critical";
    reason = `Stok cukup ${daysOfCover} hari, lebih pendek dari lead time ${leadTime} hari.` + (input.onOrder > 0 && suggestedQty === 0 ? " PO sudah berjalan; pertimbangkan percepat pengiriman atau transfer antar gudang." : "");
  } else if (avg > 0 && position <= minQty) {
    status = "reorder";
    reason = `Stok + pesanan (${position}) sudah di bawah titik pesan ulang (${minQty}).`;
  } else if (overstockQty > 0) {
    status = "overstock";
    reason = `Stok setara ${daysOfCover} hari penjualan, jauh di atas Max (${maxQty}).`;
  }

  return {
    productId: input.productId,
    warehouseId: input.warehouseId,
    avgDailyDemand: round2(avg),
    demandStdDev: round2(sigma),
    leadTimeDays: leadTime,
    safetyStock,
    minQty,
    maxQty,
    onHand: input.onHand,
    onOrder: input.onOrder,
    daysOfCover,
    suggestedQty,
    suggestedValue: round2(suggestedQty * input.costPrice),
    overstockQty,
    overstockValue: round2(overstockQty * input.costPrice),
    status,
    reason,
  };
}

export type MinMaxReportRow = MinMaxResult & {
  sku: string;
  product: string;
  unit: string;
  category: string | null;
  warehouse: string;
  supplierId: number | null;
  supplier: string | null;
  costPrice: number;
  moq: number;
  leadTimeSource: "observed" | "supplier" | "default";
};

const statusOrder: Record<MinMaxStatus, number> = { stockout: 0, critical: 1, reorder: 2, overstock: 3, dead: 4, no_data: 5, ok: 6 };

export async function buildMinMaxReport(options: MinMaxOptions & { warehouseId: number | null }) {
  const { base, daily, warehouses, suppliers } = await loadMinMaxData(options.warehouseId);
  const series = new Map<string, number[]>();
  for (const row of daily) {
    const key = row.product_id + ":" + row.warehouse_id;
    const values = series.get(key) ?? Array<number>(MINMAX_WINDOW_DAYS).fill(0);
    const index = MINMAX_WINDOW_DAYS - 1 - Number(row.days_ago);
    if (index >= 0 && index < MINMAX_WINDOW_DAYS) values[index] += Number(row.qty);
    series.set(key, values);
  }

  const rows: MinMaxReportRow[] = base.map((row) => {
    const observed = row.observed_lead_time === null ? null : Number(row.observed_lead_time);
    const leadTimeSource: MinMaxReportRow["leadTimeSource"] = observed !== null && observed > 0 ? "observed" : row.supplier_lead_time ? "supplier" : "default";
    const leadTimeDays = leadTimeSource === "observed" ? Math.ceil(observed as number) : leadTimeSource === "supplier" ? Number(row.supplier_lead_time) : 7;
    const costPrice = Number(row.cost_price);
    const result = computeMinMax({
      productId: row.product_id,
      warehouseId: row.warehouse_id,
      dailySales: series.get(row.product_id + ":" + row.warehouse_id) ?? Array<number>(MINMAX_WINDOW_DAYS).fill(0),
      onHand: Number(row.on_hand),
      onOrder: Number(row.on_order),
      leadTimeDays,
      moq: Number(row.moq),
      costPrice,
      daysSinceLastSale: row.days_since_last_sale === null ? null : Number(row.days_since_last_sale),
      daysSinceFirstSale: row.days_since_first_sale === null ? null : Number(row.days_since_first_sale),
      productAgeDays: Number(row.product_age_days),
    }, options);
    return { ...result, sku: row.sku, product: row.product, unit: row.unit, category: row.category, warehouse: row.warehouse, supplierId: row.supplier_id, supplier: row.supplier, costPrice, moq: Number(row.moq), leadTimeSource };
  }).sort((a, b) => statusOrder[a.status] - statusOrder[b.status] || b.suggestedValue - a.suggestedValue || a.product.localeCompare(b.product));

  const count = (status: MinMaxStatus) => rows.filter((row) => row.status === status).length;
  const summary = {
    stockout: count("stockout"),
    critical: count("critical"),
    reorder: count("reorder"),
    overstock: count("overstock"),
    dead: count("dead"),
    noData: count("no_data"),
    ok: count("ok"),
    suggestedValue: round2(rows.reduce((sum, row) => sum + row.suggestedValue, 0)),
    overstockValue: round2(rows.reduce((sum, row) => sum + row.overstockValue, 0)),
  };
  return { generatedAt: new Date().toISOString(), windowDays: MINMAX_WINDOW_DAYS, options, summary, rows, warehouses, suppliers };
}
