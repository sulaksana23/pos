import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { ResultSetHeader, RowDataPacket } from "mysql2/promise";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const [data] = await pool.query<RowDataPacket[]>(`SELECT p.id, p.invoice_no, p.total, p.status, p.purchased_at, p.notes,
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
      const [supplier] = await connection.execute<RowDataPacket[]>("SELECT id FROM suppliers WHERE id = ? AND is_active = 1", [supplierId]);
      const [warehouse] = await connection.execute<RowDataPacket[]>("SELECT id FROM warehouses WHERE id = ? AND is_active = 1", [warehouseId]);
      if (!supplier.length || !warehouse.length) throw new Error("INVALID:Pemasok atau gudang tidak aktif.");
      const lineItems: Array<{ productId: number; qty: number; price: number; subtotal: number }> = [];
      let total = 0;
      for (const item of items) {
        const productId = Number(item.productId);
        const qty = Number(item.qty);
        const price = Number(item.price);
        if (!Number.isInteger(productId) || productId < 1 || !Number.isInteger(qty) || qty < 1 || !Number.isFinite(price) || price < 0) throw new Error("INVALID:Detail item pembelian tidak valid.");
        const [product] = await connection.execute<RowDataPacket[]>("SELECT id FROM products WHERE id = ? AND is_active = 1", [productId]);
        if (!product.length) throw new Error("INVALID:Produk tidak ditemukan atau nonaktif.");
        const subtotal = Math.round(price * 100) * qty;
        total += subtotal;
        lineItems.push({ productId, qty, price: Math.round(price * 100), subtotal });
      }
      const [purchase] = await connection.execute<ResultSetHeader>("INSERT INTO purchases (invoice_no, supplier_id, warehouse_id, total, status, purchased_at, notes) VALUES (?, ?, ?, ?, 'draft', CURRENT_DATE(), ?)", [invoice, supplierId, warehouseId, (total / 100).toFixed(2), String(body.notes ?? "").trim() || null]);
      for (const item of lineItems) {
        await connection.execute("INSERT INTO purchase_items (purchase_id, product_id, qty, price, subtotal) VALUES (?, ?, ?, ?, ?)", [purchase.insertId, item.productId, item.qty, (item.price / 100).toFixed(2), (item.subtotal / 100).toFixed(2)]);
      }
      return { id: purchase.insertId, invoice, total: (total / 100).toFixed(2), status: "draft" };
    });
    return NextResponse.json({ purchase: created, createdBy: user.name }, { status: 201 });
  } catch (error) { return errorResponse(error); }
}
