import { NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const { rows: products } = await pool.query(`SELECT p.id, p.sku, p.barcode, p.name, p.unit, p.sell_price,
      COALESCE(SUM(s.quantity - s.reserved_qty), 0) AS available
      FROM products p LEFT JOIN stocks s ON s.product_id = p.id
      WHERE p.is_active = TRUE GROUP BY p.id ORDER BY p.name LIMIT 500`);
    const { rows: warehouses } = await pool.query("SELECT id, code, name FROM warehouses WHERE is_active = TRUE ORDER BY name");
    const { rows: customers } = await pool.query("SELECT id, code, name FROM customers WHERE is_active = TRUE ORDER BY name LIMIT 300");
    const { rows: settings } = await pool.query("SELECT store_name, tax_enabled, tax_rate FROM store_settings WHERE id = 1");
    return NextResponse.json({ products, warehouses, customers, settings: settings[0] ?? null });
  } catch (error) { return errorResponse(error); }
}
