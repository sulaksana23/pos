import { NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const [[today]] = await pool.query<RowDataPacket[]>(`SELECT COUNT(*) AS orders, COALESCE(SUM(total), 0) AS revenue
      FROM sales WHERE status = 'paid' AND DATE(sold_at) = CURRENT_DATE()`);
    const [[products]] = await pool.query<RowDataPacket[]>("SELECT COUNT(*) AS total FROM products WHERE is_active = 1");
    const [[stock]] = await pool.query<RowDataPacket[]>(`SELECT COUNT(*) AS low FROM (
      SELECT p.id FROM products p LEFT JOIN stocks s ON s.product_id = p.id
      WHERE p.is_active = 1 GROUP BY p.id, p.stock_alert
      HAVING COALESCE(SUM(s.quantity - s.reserved_qty), 0) <= p.stock_alert
    ) low_stock`);
    const [recent] = await pool.query<RowDataPacket[]>(`SELECT s.id, s.invoice_no, s.total, s.status, s.sold_at, c.name AS customer
      FROM sales s LEFT JOIN customers c ON c.id = s.customer_id ORDER BY s.id DESC LIMIT 6`);
    const [daily] = await pool.query<RowDataPacket[]>(`SELECT DATE(sold_at) AS day, COALESCE(SUM(total),0) AS revenue
      FROM sales WHERE status = 'paid' AND sold_at >= DATE_SUB(CURRENT_DATE(), INTERVAL 6 DAY)
      GROUP BY DATE(sold_at) ORDER BY day`);
    return NextResponse.json({ metrics: { revenue: Number(today.revenue ?? 0), orders: Number(today.orders ?? 0), products: Number(products.total ?? 0), lowStock: Number(stock.low ?? 0) }, recent, daily });
  } catch (error) { return errorResponse(error); }
}
