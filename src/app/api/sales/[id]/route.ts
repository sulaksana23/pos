import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";

type Context = { params: Promise<{ id: string }> };

export async function GET(_request: NextRequest, { params }: Context) {
  try {
    await requireSession();
    await ensureSchema();
    const id = Number((await params).id);
    if (!Number.isInteger(id) || id < 1) throw new Error("INVALID:Transaksi tidak valid.");
    const { rows: sales } = await pool.query(`SELECT s.*, c.name AS customer, c.phone AS customer_phone, w.name AS warehouse, u.name AS cashier
      FROM sales s LEFT JOIN customers c ON c.id = s.customer_id JOIN warehouses w ON w.id = s.warehouse_id
      LEFT JOIN users u ON u.id = s.user_id WHERE s.id = $1`, [id]);
    if (!sales[0]) throw new Error("INVALID:Transaksi tidak ditemukan.");
    const { rows: items } = await pool.query(`SELECT si.*, p.sku, p.name AS product, p.unit FROM sale_items si JOIN products p ON p.id = si.product_id WHERE si.sale_id = $1`, [id]);
    const { rows: payments } = await pool.query("SELECT amount, payment_method, note, paid_at FROM sale_payments WHERE sale_id = $1 ORDER BY id", [id]);
    const { rows: settings } = await pool.query("SELECT store_name, address, phone, receipt_footer FROM store_settings WHERE id = 1");
    return NextResponse.json({ sale: sales[0], items, payments, settings: settings[0] ?? null });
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
        const { rows } = await connection.query("SELECT id, status, total, paid_amount FROM sales WHERE id = $1 FOR UPDATE", [id]);
        const sale = rows[0];
        if (!sale || sale.status !== "due") throw new Error("INVALID:Transaksi ini tidak memiliki piutang aktif.");
        const paymentAmount = Number(body.amount ?? (Number(sale.total) - Number(sale.paid_amount)));
        const paymentMethod = String(body.paymentMethod ?? "cash");
        if (!Number.isFinite(paymentAmount) || paymentAmount <= 0) throw new Error("INVALID:Nominal pelunasan tidak valid.");
        if (!["cash", "transfer", "qris"].includes(paymentMethod)) throw new Error("INVALID:Metode pelunasan tidak valid.");
        const nextPaid = Number(sale.paid_amount) + paymentAmount;
        if (nextPaid > Number(sale.total)) throw new Error("INVALID:Nominal pelunasan melebihi sisa piutang.");
        const nextStatus = nextPaid >= Number(sale.total) ? "paid" : "due";
        await connection.query("UPDATE sales SET paid_amount = $1, status = $2, updated_at = CURRENT_TIMESTAMP WHERE id = $3", [nextPaid.toFixed(2), nextStatus, id]);
        await connection.query("INSERT INTO sale_payments (sale_id, amount, payment_method, paid_by, note) VALUES ($1, $2, $3, $4, $5)", [id, paymentAmount.toFixed(2), paymentMethod, user.id, "Pembayaran piutang"]);
        return { status: nextStatus, paidAmount: nextPaid, total: Number(sale.total) };
      });
      return NextResponse.json({ sale: result });
    }
    if (body.action === "cancel") {
      const result = await withTransaction(async (connection) => {
        const { rows } = await connection.query("SELECT id, invoice_no, warehouse_id, status FROM sales WHERE id = $1 FOR UPDATE", [id]);
        const sale = rows[0];
        if (!sale || !["paid", "due"].includes(String(sale.status))) throw new Error("INVALID:Hanya transaksi aktif yang dapat dibatalkan.");
        const { rows: items } = await connection.query("SELECT product_id, qty FROM sale_items WHERE sale_id = $1", [id]);
        for (const item of items) {
          await connection.query("UPDATE stocks SET quantity = quantity + $1, updated_at = CURRENT_TIMESTAMP WHERE product_id = $2 AND warehouse_id = $3", [item.qty, item.product_id, sale.warehouse_id]);
          await connection.query("INSERT INTO stock_movements (product_id, warehouse_id, type, qty, reference, notes, created_by) VALUES ($1, $2, 'in', $3, $4, 'Transaksi dibatalkan; stok dikembalikan', $5)", [item.product_id, sale.warehouse_id, item.qty, String(sale.invoice_no) + " CANCEL", user.id]);
        }
        await connection.query("UPDATE sales SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = $1", [id]);
        return { status: "cancelled" };
      });
      return NextResponse.json({ sale: result });
    }
    throw new Error("INVALID:Aksi transaksi tidak dikenal.");
  } catch (error) { return errorResponse(error); }
}
