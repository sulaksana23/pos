import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";

export async function GET(request: NextRequest) {
  try {
    await requireSession();
    await ensureSchema();
    const requestedDays = Number(request.nextUrl.searchParams.get("days") ?? 30);
    const days = Number.isFinite(requestedDays) ? Math.min(90, Math.max(7, Math.trunc(requestedDays))) : 30;
    const { rows: summary } = await pool.query(`SELECT
      COALESCE(SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END), 0) AS revenue,
      COALESCE(SUM(CASE WHEN status = 'due' THEN total - paid_amount ELSE 0 END), 0) AS receivable,
      COUNT(CASE WHEN status = 'paid' THEN 1 END) AS orders,
      COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS cancelled
      FROM sales WHERE sold_at >= CURRENT_DATE - ($1 * INTERVAL '1 day')`, [days]);
    const { rows: daily } = await pool.query(`SELECT DATE(sold_at) AS day,
      COALESCE(SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END), 0) AS revenue,
      COUNT(CASE WHEN status IN ('paid','due') THEN 1 END) AS orders
      FROM sales WHERE sold_at >= CURRENT_DATE - ($1 * INTERVAL '1 day')
      GROUP BY DATE(sold_at) ORDER BY day`, [days]);
    const { rows: topProducts } = await pool.query(`SELECT p.name, SUM(si.qty) AS quantity, SUM(si.subtotal) AS revenue
      FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN products p ON p.id = si.product_id
      WHERE s.status IN ('paid','due') AND s.sold_at >= CURRENT_DATE - ($1 * INTERVAL '1 day')
      GROUP BY p.id, p.name ORDER BY quantity DESC LIMIT 8`, [days]);
    return NextResponse.json({ days, summary: summary[0], daily, topProducts });
  } catch (error) { return errorResponse(error); }
}
