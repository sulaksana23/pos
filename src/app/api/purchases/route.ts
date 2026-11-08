import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const { rows: data } = await pool.query(`SELECT p.id, p.invoice_no, p.total, p.status, p.purchased_at, p.notes,
      s.name AS supplier, w.name AS warehouse, (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = p.id) AS item_count
      FROM purchases p JOIN suppliers s ON s.id = p.supplier_id JOIN warehouses w ON w.id = p.warehouse_id
      ORDER BY p.id DESC LIMIT 300`);
    return NextResponse.json({ data });
  } catch (error) { return errorResponse(error); }
}

export async function POST(request: NextRequest) {
  try {
    const user = await requireSession();
    const body = await request.json();
    const supplierId = Number(body.supplierId);
    const warehouseId = Number(body.warehouseId);
    const items = body.items;
    if (!Number.isInteger(supplierId) || !Number.isInteger(warehouseId)) throw new Error("INVALID:Pilih pemasok dan gudang.");
    if (!Array.isArray(items) || !items.length) throw new Error("INVALID:Tambahkan minimal satu item pembelian.");
    const invoice = "PO-" + new Date().toISOString().slice(0, 10).replaceAll("-", "") + "-" + crypto.randomUUID().slice(0, 8).toUpperCase();
    await ensureSchema();
    const created = await withTransaction(async (connection) => {
      const { rows: supplier } = await connection.query("SELECT id FROM suppliers WHERE id = $1 AND is_active = TRUE", [supplierId]);
      const { rows: warehouse } = await connection.query("SELECT id FROM warehouses WHERE id = $1 AND is_active = TRUE", [warehouseId]);
      if (!supplier.length || !warehouse.length) throw new Error("INVALID:Pemasok atau gudang tidak aktif.");
      const lineItems: Array<{ productId: number; qty: number; price: number; subtotal: number }> = [];
      let total = 0;
      for (const item of items) {
        const productId = Number(item.productId);
        const qty = Number(item.qty);
        const price = Number(item.price);
        if (!Number.isInteger(productId) || productId < 1 || !Number.isInteger(qty) || qty < 1 || !Number.isFinite(price) || price < 0) throw new Error("INVALID:Detail item pembelian tidak valid.");
        const { rows: product } = await connection.query("SELECT id FROM products WHERE id = $1 AND is_active = TRUE", [productId]);
        if (!product.length) throw new Error("INVALID:Produk tidak ditemukan atau nonaktif.");
        const subtotal = Math.round(price * 100) * qty;
        total += subtotal;
        lineItems.push({ productId, qty, price: Math.round(price * 100), subtotal });
      }
      const { rows: purchase } = await connection.query<{ id: number }>("INSERT INTO purchases (invoice_no, supplier_id, warehouse_id, total, status, purchased_at, notes) VALUES ($1, $2, $3, $4, 'draft', CURRENT_DATE, $5) RETURNING id", [invoice, supplierId, warehouseId, (total / 100).toFixed(2), String(body.notes ?? "").trim() || null]);
      for (const item of lineItems) {
        await connection.query("INSERT INTO purchase_items (purchase_id, product_id, qty, price, subtotal) VALUES ($1, $2, $3, $4, $5)", [purchase[0].id, item.productId, item.qty, (item.price / 100).toFixed(2), (item.subtotal / 100).toFixed(2)]);
      }
      return { id: purchase[0].id, invoice, total: (total / 100).toFixed(2), status: "draft" };
    });
    return NextResponse.json({ purchase: created, createdBy: user.name }, { status: 201 });
  } catch (error) { return errorResponse(error); }
}
