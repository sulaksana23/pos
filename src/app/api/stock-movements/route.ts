import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const { rows: data } = await pool.query(`SELECT m.id, m.type, m.qty, m.reference, m.notes, m.created_at,
      p.name AS product, p.sku, w.name AS warehouse, fw.name AS from_warehouse, tw.name AS to_warehouse, u.name AS user
      FROM stock_movements m JOIN products p ON p.id = m.product_id JOIN warehouses w ON w.id = m.warehouse_id
      LEFT JOIN warehouses fw ON fw.id = m.from_warehouse_id LEFT JOIN warehouses tw ON tw.id = m.to_warehouse_id
      LEFT JOIN users u ON u.id = m.created_by ORDER BY m.id DESC LIMIT 300`);
    return NextResponse.json({ data });
  } catch (error) { return errorResponse(error); }
}

export async function POST(request: NextRequest) {
  try {
    const user = await requireSession();
    const body = await request.json();
    const productId = Number(body.productId);
    const type = String(body.type);
    await ensureSchema();
    const result = await withTransaction(async (connection) => {
      const { rows: product } = await connection.query("SELECT id FROM products WHERE id = $1 AND is_active = TRUE FOR UPDATE", [productId]);
      if (!product.length) throw new Error("INVALID:Produk tidak ditemukan atau nonaktif.");
      if (type === "adjustment") {
        const warehouseId = Number(body.warehouseId);
        const counted = Number(body.countedQuantity);
        const notes = String(body.notes ?? "").trim();
        if (!Number.isInteger(counted) || counted < 0 || !notes || notes.length > 1000) throw new Error("INVALID:Jumlah fisik harus positif dan alasan wajib diisi.");
        const { rows: warehouse } = await connection.query("SELECT id FROM warehouses WHERE id = $1 AND is_active = TRUE", [warehouseId]);
        if (!warehouse.length) throw new Error("INVALID:Gudang tidak aktif.");
        await connection.query("INSERT INTO stocks (warehouse_id, product_id, quantity) VALUES ($1, $2, 0) ON CONFLICT (warehouse_id, product_id) DO NOTHING", [warehouseId, productId]);
        const { rows } = await connection.query("SELECT id, quantity, reserved_qty FROM stocks WHERE warehouse_id = $1 AND product_id = $2 FOR UPDATE", [warehouseId, productId]);
        const stock = rows[0];
        if (!stock || counted < Number(stock.reserved_qty)) throw new Error("INVALID:Stok fisik tidak boleh di bawah stok tercadangkan.");
        const delta = counted - Number(stock.quantity);
        if (!delta) throw new Error("INVALID:Stok fisik sama dengan catatan. Tidak ada perubahan.");
        await connection.query("UPDATE stocks SET quantity = $1, updated_at = CURRENT_TIMESTAMP WHERE id = $2", [counted, stock.id]);
        const reference = "ADJ-" + Date.now();
        const { rows: movement } = await connection.query<{ id: number }>("INSERT INTO stock_movements (product_id, warehouse_id, type, qty, reference, notes, created_by) VALUES ($1, $2, 'adjustment', $3, $4, $5, $6) RETURNING id", [productId, warehouseId, delta, reference, notes, user.id]);
        return { id: movement[0].id, type, qty: delta, reference };
      }
      if (type === "transfer") {
        const fromId = Number(body.fromWarehouseId);
        const toId = Number(body.toWarehouseId);
        const qty = Number(body.qty);
        const notes = String(body.notes ?? "").trim();
        if (!Number.isInteger(fromId) || !Number.isInteger(toId) || fromId === toId || !Number.isInteger(qty) || qty < 1) throw new Error("INVALID:Gudang asal, tujuan, dan jumlah transfer tidak valid.");
        const { rows: warehouses } = await connection.query("SELECT id FROM warehouses WHERE id IN ($1, $2) AND is_active = TRUE", [fromId, toId]);
        if (warehouses.length !== 2) throw new Error("INVALID:Pilih dua gudang aktif.");
        for (const warehouseId of [fromId, toId]) await connection.query("INSERT INTO stocks (warehouse_id, product_id, quantity) VALUES ($1, $2, 0) ON CONFLICT (warehouse_id, product_id) DO NOTHING", [warehouseId, productId]);
        const { rows: stocks } = await connection.query("SELECT id, warehouse_id, quantity, reserved_qty FROM stocks WHERE product_id = $1 AND warehouse_id IN ($2, $3) ORDER BY warehouse_id FOR UPDATE", [productId, fromId, toId]);
        const source = stocks.find((row) => Number(row.warehouse_id) === fromId);
        const destination = stocks.find((row) => Number(row.warehouse_id) === toId);
        const available = Number(source?.quantity ?? 0) - Number(source?.reserved_qty ?? 0);
        if (!source || !destination || available < qty) throw new Error("INVALID:Stok tersedia tidak mencukupi untuk transfer.");
        await connection.query("UPDATE stocks SET quantity = quantity - $1, updated_at = CURRENT_TIMESTAMP WHERE id = $2", [qty, source.id]);
        await connection.query("UPDATE stocks SET quantity = quantity + $1, updated_at = CURRENT_TIMESTAMP WHERE id = $2", [qty, destination.id]);
        const reference = "TRF-" + Date.now();
        const { rows: movement } = await connection.query<{ id: number }>(`INSERT INTO stock_movements (product_id, warehouse_id, from_warehouse_id, to_warehouse_id, type, qty, reference, notes, created_by)
          VALUES ($1, $2, $3, $4, 'transfer', $5, $6, $7, $8) RETURNING id`, [productId, fromId, fromId, toId, qty, reference, notes || null, user.id]);
        return { id: movement[0].id, type, qty, reference };
      }
      throw new Error("INVALID:Tipe pergerakan stok tidak dikenal.");
    });
    return NextResponse.json({ movement: result }, { status: 201 });
  } catch (error) { return errorResponse(error); }
}
