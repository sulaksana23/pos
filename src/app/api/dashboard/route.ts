import { NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const { rows: todayRows } = await pool.query(`SELECT COUNT(*) AS orders, COALESCE(SUM(total), 0) AS revenue
      FROM sales WHERE status = 'paid' AND DATE(sold_at) = CURRENT_DATE`);
    const { rows: productRows } = await pool.query("SELECT COUNT(*) AS total FROM products WHERE is_active = TRUE");
    const { rows: stockRows } = await pool.query(`SELECT COUNT(*) AS low FROM (
      SELECT p.id FROM products p LEFT JOIN stocks s ON s.product_id = p.id
      WHERE p.is_active = TRUE GROUP BY p.id, p.stock_alert
      HAVING COALESCE(SUM(s.quantity - s.reserved_qty), 0) <= p.stock_alert
    ) low_stock`);
    const { rows: recent } = await pool.query(`SELECT s.id, s.invoice_no, s.total, s.status, s.sold_at, c.name AS customer
      FROM sales s LEFT JOIN customers c ON c.id = s.customer_id ORDER BY s.id DESC LIMIT 6`);
    const { rows: daily } = await pool.query(`SELECT DATE(sold_at) AS day, COALESCE(SUM(total),0) AS revenue
      FROM sales WHERE status = 'paid' AND sold_at >= CURRENT_DATE - INTERVAL '6 days'
      GROUP BY DATE(sold_at) ORDER BY day`);
    const today = todayRows[0] ?? {};
    return NextResponse.json({ metrics: { revenue: Number(today.revenue ?? 0), orders: Number(today.orders ?? 0), products: Number(productRows[0]?.total ?? 0), lowStock: Number(stockRows[0]?.low ?? 0) }, recent, daily });
  } catch (error) { return errorResponse(error); }
}
