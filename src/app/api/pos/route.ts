import { NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const [products] = await pool.query<RowDataPacket[]>(`SELECT p.id, p.sku, p.barcode, p.name, p.unit, p.sell_price,
      COALESCE(SUM(s.quantity - s.reserved_qty), 0) AS available
      FROM products p LEFT JOIN stocks s ON s.product_id = p.id
      WHERE p.is_active = 1 GROUP BY p.id ORDER BY p.name LIMIT 500`);
    const [warehouses] = await pool.query<RowDataPacket[]>("SELECT id, code, name FROM warehouses WHERE is_active = 1 ORDER BY name");
    const [customers] = await pool.query<RowDataPacket[]>("SELECT id, code, name FROM customers WHERE is_active = 1 ORDER BY name LIMIT 300");
    return NextResponse.json({ products, warehouses, customers });
  } catch (error) { return errorResponse(error); }
}
