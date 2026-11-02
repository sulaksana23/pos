import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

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
      const [rows] = await connection.execute<RowDataPacket[]>("SELECT id, invoice_no, warehouse_id, status FROM purchases WHERE id = ? FOR UPDATE", [id]);
      const current = rows[0];
      if (!current) throw new Error("INVALID:Pembelian tidak ditemukan.");
      const transitions: Record<string, string[]> = { draft: ["ordered", "cancelled"], ordered: ["received", "cancelled"] };
      if (!(transitions[String(current.status)] ?? []).includes(target)) throw new Error("INVALID:Perubahan status pembelian tidak diizinkan.");
      if (target === "received") {
        const [items] = await connection.execute<RowDataPacket[]>("SELECT product_id, qty FROM purchase_items WHERE purchase_id = ?", [id]);
        for (const item of items) {
          await connection.execute("INSERT INTO stocks (warehouse_id, product_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)", [current.warehouse_id, item.product_id, item.qty]);
          await connection.execute("INSERT INTO stock_movements (product_id, warehouse_id, type, qty, reference, notes, created_by) VALUES (?, ?, 'in', ?, ?, 'Pembelian diterima', ?)", [item.product_id, current.warehouse_id, item.qty, current.invoice_no, user.id]);
        }
      }
      await connection.execute("UPDATE purchases SET status = ? WHERE id = ?", [target, id]);
      return { id, invoice: current.invoice_no, status: target };
    });
    return NextResponse.json({ purchase });
  } catch (error) { return errorResponse(error); }
}
