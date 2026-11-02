import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

type Context = { params: Promise<{ id: string }> };

export async function GET(_request: NextRequest, { params }: Context) {
  try {
    await requireSession();
    await ensureSchema();
    const id = Number((await params).id);
    if (!Number.isInteger(id) || id < 1) throw new Error("INVALID:Transaksi tidak valid.");
    const [sales] = await pool.execute<RowDataPacket[]>(`SELECT s.*, c.name AS customer, c.phone AS customer_phone, w.name AS warehouse, u.name AS cashier
      FROM sales s LEFT JOIN customers c ON c.id = s.customer_id JOIN warehouses w ON w.id = s.warehouse_id
      LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?`, [id]);
    if (!sales[0]) throw new Error("INVALID:Transaksi tidak ditemukan.");
    const [items] = await pool.execute<RowDataPacket[]>(`SELECT si.*, p.sku, p.name AS product, p.unit FROM sale_items si JOIN products p ON p.id = si.product_id WHERE si.sale_id = ?`, [id]);
    const [payments] = await pool.execute<RowDataPacket[]>("SELECT amount, payment_method, note, paid_at FROM sale_payments WHERE sale_id = ? ORDER BY id", [id]);
    return NextResponse.json({ sale: sales[0], items, payments });
  } catch (error) { return errorResponse(error); }
}

export async function PATCH(request: NextRequest, { params }: Context) {
  try {
    const user = await requireSession();
    await ensureSchema();
    const id = Number((await params).id);
    const body = await request.json();
    if (!Number.isInteger(id) || id < 1) throw new Error("INVALID:Transaksi tidak valid.");
    if (body.action === "pay") {
      const result = await withTransaction(async (connection) => {
        const [rows] = await connection.execute<RowDataPacket[]>("SELECT id, status, total, paid_amount FROM sales WHERE id = ? FOR UPDATE", [id]);
        const sale = rows[0];
        if (!sale || sale.status !== "due") throw new Error("INVALID:Transaksi ini tidak memiliki piutang aktif.");
        const paymentAmount = Number(body.amount ?? (Number(sale.total) - Number(sale.paid_amount)));
        const paymentMethod = String(body.paymentMethod ?? "cash");
        if (!Number.isFinite(paymentAmount) || paymentAmount <= 0) throw new Error("INVALID:Nominal pelunasan tidak valid.");
        if (!["cash", "transfer", "qris"].includes(paymentMethod)) throw new Error("INVALID:Metode pelunasan tidak valid.");
        const nextPaid = Number(sale.paid_amount) + paymentAmount;
        if (nextPaid > Number(sale.total)) throw new Error("INVALID:Nominal pelunasan melebihi sisa piutang.");
        const nextStatus = nextPaid >= Number(sale.total) ? "paid" : "due";
        await connection.execute("UPDATE sales SET paid_amount = ?, status = ? WHERE id = ?", [nextPaid.toFixed(2), nextStatus, id]);
        await connection.execute("INSERT INTO sale_payments (sale_id, amount, payment_method, paid_by, note) VALUES (?, ?, ?, ?, ?)", [id, paymentAmount.toFixed(2), paymentMethod, user.id, "Pembayaran piutang"]);
        return { status: nextStatus, paidAmount: nextPaid, total: Number(sale.total) };
      });
      return NextResponse.json({ sale: result });
    }
    if (body.action === "cancel") {
      const result = await withTransaction(async (connection) => {
        const [rows] = await connection.execute<RowDataPacket[]>("SELECT id, invoice_no, warehouse_id, status FROM sales WHERE id = ? FOR UPDATE", [id]);
        const sale = rows[0];
        if (!sale || !["paid", "due"].includes(String(sale.status))) throw new Error("INVALID:Hanya transaksi aktif yang dapat dibatalkan.");
        const [items] = await connection.execute<RowDataPacket[]>("SELECT product_id, qty FROM sale_items WHERE sale_id = ?", [id]);
        for (const item of items) {
          await connection.execute("UPDATE stocks SET quantity = quantity + ? WHERE product_id = ? AND warehouse_id = ?", [item.qty, item.product_id, sale.warehouse_id]);
          await connection.execute("INSERT INTO stock_movements (product_id, warehouse_id, type, qty, reference, notes, created_by) VALUES (?, ?, 'in', ?, ?, 'Transaksi dibatalkan; stok dikembalikan', ?)", [item.product_id, sale.warehouse_id, item.qty, String(sale.invoice_no) + " CANCEL", user.id]);
        }
        await connection.execute("UPDATE sales SET status = 'cancelled' WHERE id = ?", [id]);
        return { status: "cancelled" };
      });
      return NextResponse.json({ sale: result });
    }
    throw new Error("INVALID:Aksi transaksi tidak dikenal.");
  } catch (error) { return errorResponse(error); }
}
