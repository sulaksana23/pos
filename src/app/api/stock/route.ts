import { NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const [rows] = await pool.query<RowDataPacket[]>(`SELECT st.id, st.product_id, st.warehouse_id, st.quantity, st.reserved_qty,
      (st.quantity - st.reserved_qty) AS available, p.sku, p.name AS product, p.unit, p.stock_alert, w.name AS warehouse
      FROM stocks st JOIN products p ON p.id = st.product_id JOIN warehouses w ON w.id = st.warehouse_id
      ORDER BY w.name, p.name LIMIT 1000`);
    const [warehouses] = await pool.query<RowDataPacket[]>("SELECT id, name FROM warehouses WHERE is_active = 1 ORDER BY name");
    const [products] = await pool.query<RowDataPacket[]>("SELECT id, sku, name FROM products WHERE is_active = 1 ORDER BY name");
    return NextResponse.json({ data: rows, warehouses, products });
  } catch (error) { return errorResponse(error); }
}
