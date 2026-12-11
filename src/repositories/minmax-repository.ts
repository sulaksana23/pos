import { ensureSchema, pool } from "@/lib/db";

export const MINMAX_WINDOW_DAYS = 56;

export type MinMaxBaseRow = {
  product_id: number;
  warehouse_id: number;
  sku: string;
  product: string;
  unit: string;
  category: string | null;
  cost_price: string;
  moq: number;
  supplier_id: number | null;
  supplier: string | null;
  supplier_lead_time: number | null;
  observed_lead_time: string | null;
  warehouse: string;
  on_hand: number;
  on_order: number;
  days_since_first_sale: number | null;
  days_since_last_sale: number | null;
  product_age_days: number;
};

export type DailySalesRow = { product_id: number; warehouse_id: number; days_ago: number; qty: number };

export async function loadMinMaxData(warehouseId: number | null) {
  await ensureSchema();
  const filter = warehouseId ? "AND pairs.warehouse_id = $2" : "";
  const params: unknown[] = [MINMAX_WINDOW_DAYS];
  if (warehouseId) params.push(warehouseId);

  const { rows: base } = await pool.query<MinMaxBaseRow>(`
    WITH pairs AS (
      SELECT product_id, warehouse_id FROM stocks
      UNION
      SELECT si.product_id, s.warehouse_id FROM sale_items si JOIN sales s ON s.id = si.sale_id
      WHERE s.status IN ('paid', 'due') AND s.sold_at >= CURRENT_DATE - ($1 * INTERVAL '1 day')
    ),
    sale_span AS (
      SELECT si.product_id, s.warehouse_id, MIN(s.sold_at) AS first_sale, MAX(s.sold_at) AS last_sale
      FROM sale_items si JOIN sales s ON s.id = si.sale_id
      WHERE s.status IN ('paid', 'due') GROUP BY si.product_id, s.warehouse_id
    ),
    open_po AS (
      SELECT pi.product_id, pu.warehouse_id, SUM(pi.qty) AS qty
      FROM purchase_items pi JOIN purchases pu ON pu.id = pi.purchase_id
      WHERE pu.status IN ('draft', 'ordered') GROUP BY pi.product_id, pu.warehouse_id
    ),
    lead AS (
      SELECT supplier_id, AVG(EXTRACT(EPOCH FROM (received_at - ordered_at)) / 86400) AS days
      FROM purchases WHERE status = 'received' AND ordered_at IS NOT NULL AND received_at IS NOT NULL
      GROUP BY supplier_id
    )
    SELECT pairs.product_id, pairs.warehouse_id, p.sku, p.name AS product, p.unit, c.name AS category,
      p.cost_price, p.moq, p.supplier_id, sup.name AS supplier, sup.lead_time_days AS supplier_lead_time,
      lead.days AS observed_lead_time, w.name AS warehouse,
      COALESCE(st.quantity - st.reserved_qty, 0)::int AS on_hand,
      COALESCE(open_po.qty, 0)::int AS on_order,
      (CURRENT_DATE - DATE(ss.first_sale))::int AS days_since_first_sale,
      (CURRENT_DATE - DATE(ss.last_sale))::int AS days_since_last_sale,
      (CURRENT_DATE - DATE(p.created_at))::int AS product_age_days
    FROM pairs
    JOIN products p ON p.id = pairs.product_id AND p.is_active = TRUE
    JOIN warehouses w ON w.id = pairs.warehouse_id AND w.is_active = TRUE
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN suppliers sup ON sup.id = p.supplier_id
    LEFT JOIN lead ON lead.supplier_id = p.supplier_id
    LEFT JOIN stocks st ON st.product_id = pairs.product_id AND st.warehouse_id = pairs.warehouse_id
    LEFT JOIN sale_span ss ON ss.product_id = pairs.product_id AND ss.warehouse_id = pairs.warehouse_id
    LEFT JOIN open_po ON open_po.product_id = pairs.product_id AND open_po.warehouse_id = pairs.warehouse_id
    WHERE TRUE ${filter}
    ORDER BY w.name, p.name
    LIMIT 2000`, params);

  const { rows: daily } = await pool.query<DailySalesRow>(`
    SELECT si.product_id, s.warehouse_id, (CURRENT_DATE - DATE(s.sold_at))::int AS days_ago, SUM(si.qty)::int AS qty
    FROM sale_items si JOIN sales s ON s.id = si.sale_id
    WHERE s.status IN ('paid', 'due') AND s.sold_at >= CURRENT_DATE - (($1 - 1) * INTERVAL '1 day')
      ${warehouseId ? "AND s.warehouse_id = $2" : ""}
    GROUP BY si.product_id, s.warehouse_id, DATE(s.sold_at)`, params);

  const { rows: warehouses } = await pool.query("SELECT id, name FROM warehouses WHERE is_active = TRUE ORDER BY name");
  const { rows: suppliers } = await pool.query("SELECT id, name, lead_time_days FROM suppliers WHERE is_active = TRUE ORDER BY name");
  return { base, daily, warehouses, suppliers };
}
