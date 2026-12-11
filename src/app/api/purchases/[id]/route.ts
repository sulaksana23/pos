import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";

type Context = { params: Promise<{ id: string }> };

export async function PATCH(request: NextRequest, { params }: Context) {
  try {
    const user = await requireSession();
    const id = Number((await params).id);
    const { status: target } = await request.json();
    if (!Number.isInteger(id) || id < 1) throw new Error("INVALID:Pembelian tidak valid.");
    if (!["ordered", "received", "cancelled"].includes(target)) throw new Error("INVALID:Status pembelian tidak valid.");
    await ensureSchema();
    const purchase = await withTransaction(async (connection) => {
      const { rows } = await connection.query("SELECT id, invoice_no, warehouse_id, status FROM purchases WHERE id = $1 FOR UPDATE", [id]);
      const current = rows[0];
      if (!current) throw new Error("INVALID:Pembelian tidak ditemukan.");
      const transitions: Record<string, string[]> = { draft: ["ordered", "cancelled"], ordered: ["received", "cancelled"] };
      if (!(transitions[String(current.status)] ?? []).includes(target)) throw new Error("INVALID:Perubahan status pembelian tidak diizinkan.");
      if (target === "received") {
        const { rows: items } = await connection.query("SELECT product_id, qty FROM purchase_items WHERE purchase_id = $1", [id]);
        for (const item of items) {
          await connection.query(`INSERT INTO stocks (warehouse_id, product_id, quantity) VALUES ($1, $2, $3)
            ON CONFLICT (warehouse_id, product_id) DO UPDATE SET quantity = stocks.quantity + EXCLUDED.quantity`, [current.warehouse_id, item.product_id, item.qty]);
          await connection.query("INSERT INTO stock_movements (product_id, warehouse_id, type, qty, reference, notes, created_by) VALUES ($1, $2, 'in', $3, $4, 'Pembelian diterima', $5)", [item.product_id, current.warehouse_id, item.qty, current.invoice_no, user.id]);
        }
      }
      await connection.query(`UPDATE purchases SET status = $1::varchar,
        ordered_at = CASE WHEN $1::varchar = 'ordered' THEN CURRENT_TIMESTAMP ELSE ordered_at END,
        received_at = CASE WHEN $1::varchar = 'received' THEN CURRENT_TIMESTAMP ELSE received_at END,
        updated_at = CURRENT_TIMESTAMP WHERE id = $2`, [target, id]);
      return { id, invoice: current.invoice_no, status: target };
    });
    return NextResponse.json({ purchase });
  } catch (error) { return errorResponse(error); }
}
