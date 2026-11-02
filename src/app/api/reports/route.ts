import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

export async function GET(request: NextRequest) {
  try {
    await requireSession();
    await ensureSchema();
    const days = Math.min(90, Math.max(7, Number(request.nextUrl.searchParams.get("days") ?? 30)));
    const [summary] = await pool.query<RowDataPacket[]>(`SELECT
      COALESCE(SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END), 0) AS revenue,
      COALESCE(SUM(CASE WHEN status = 'due' THEN total - paid_amount ELSE 0 END), 0) AS receivable,
      COUNT(CASE WHEN status = 'paid' THEN 1 END) AS orders,
      COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS cancelled
      FROM sales WHERE sold_at >= DATE_SUB(CURRENT_DATE(), INTERVAL ${days} DAY)`);
    const [daily] = await pool.query<RowDataPacket[]>(`SELECT DATE(sold_at) AS day,
      COALESCE(SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END), 0) AS revenue,
      COUNT(CASE WHEN status IN ('paid','due') THEN 1 END) AS orders
      FROM sales WHERE sold_at >= DATE_SUB(CURRENT_DATE(), INTERVAL ${days} DAY)
      GROUP BY DATE(sold_at) ORDER BY day`);
    const [topProducts] = await pool.query<RowDataPacket[]>(`SELECT p.name, SUM(si.qty) AS quantity, SUM(si.subtotal) AS revenue
      FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN products p ON p.id = si.product_id
      WHERE s.status IN ('paid','due') AND s.sold_at >= DATE_SUB(CURRENT_DATE(), INTERVAL ${days} DAY)
      GROUP BY p.id, p.name ORDER BY quantity DESC LIMIT 8`);
    return NextResponse.json({ days, summary: summary[0], daily, topProducts });
  } catch (error) { return errorResponse(error); }
}
