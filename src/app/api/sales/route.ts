import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { ensureSchema, pool, withTransaction } from "@/lib/db";
import { errorResponse } from "@/lib/http";

function cents(value: unknown, label: string) {
  const text = String(value ?? "0").trim();
  if (!/^\d+(\.\d{1,2})?$/.test(text)) throw new Error("INVALID:" + label + " harus berupa nominal positif.");
  const [whole, fraction = ""] = text.split(".");
  return Number(whole) * 100 + Number((fraction + "00").slice(0, 2));
}
function amount(value: number) { return (value / 100).toFixed(2); }

export async function GET() {
  try {
    await requireSession();
    await ensureSchema();
    const { rows } = await pool.query(`SELECT s.id, s.invoice_no, s.total, s.paid_amount, s.status, s.payment_method, s.sold_at,
      c.name AS customer, w.name AS warehouse, u.name AS cashier
      FROM sales s LEFT JOIN customers c ON c.id = s.customer_id JOIN warehouses w ON w.id = s.warehouse_id
      LEFT JOIN users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 300`);
    return NextResponse.json({ data: rows });
  } catch (error) { return errorResponse(error); }
}

export async function POST(request: NextRequest) {
  try {
    const user = await requireSession();
    const body = await request.json();
    const warehouseId = Number(body.warehouseId);
    const customerId = body.customerId ? Number(body.customerId) : null;
    const paymentMethod = String(body.paymentMethod ?? "cash");
    const discountCents = cents(body.discount ?? 0, "Diskon");
    const paidCents = cents(body.paidAmount ?? 0, "Pembayaran");
    const notes = String(body.notes ?? "").trim();
    const items = body.items;
    if (!Number.isInteger(warehouseId) || warehouseId < 1) throw new Error("INVALID:Pilih gudang.");
    if (customerId !== null && (!Number.isInteger(customerId) || customerId < 1)) throw new Error("INVALID:Pelanggan tidak valid.");
    if (!["cash", "transfer", "qris", "credit"].includes(paymentMethod)) throw new Error("INVALID:Metode pembayaran tidak valid.");
    if (!Array.isArray(items) || !items.length || items.length > 100) throw new Error("INVALID:Keranjang masih kosong atau terlalu besar.");
    if (new Set(items.map((item) => Number(item.productId))).size !== items.length) throw new Error("INVALID:Produk yang sama tidak boleh ganda di keranjang.");
    if (notes.length > 1000) throw new Error("INVALID:Catatan maksimal 1.000 karakter.");

    await ensureSchema();
    const result = await withTransaction(async (connection) => {
      const { rows: warehouseRows } = await connection.query("SELECT id FROM warehouses WHERE id = $1 AND is_active = TRUE FOR UPDATE", [warehouseId]);
      if (!warehouseRows.length) throw new Error("INVALID:Gudang tidak ditemukan atau nonaktif.");
      if (customerId) {
        const { rows: customerRows } = await connection.query("SELECT id FROM customers WHERE id = $1 AND is_active = TRUE", [customerId]);
        if (!customerRows.length) throw new Error("INVALID:Pelanggan tidak ditemukan atau nonaktif.");
      }
      const { rows: settingsRows } = await connection.query("SELECT tax_enabled, tax_rate FROM store_settings WHERE id = 1");
      const settings = settingsRows[0];

      const lineItems: Array<{ productId: number; qty: number; price: number; lineDiscount: number; subtotal: number }> = [];
      let subtotalCents = 0;
      for (const item of items) {
        const productId = Number(item.productId);
        const qty = Number(item.qty);
        if (!Number.isInteger(productId) || productId < 1 || !Number.isInteger(qty) || qty < 1) throw new Error("INVALID:Produk atau jumlah tidak valid.");
        const { rows: productRows } = await connection.query("SELECT id, name, sell_price FROM products WHERE id = $1 AND is_active = TRUE FOR UPDATE", [productId]);
        const product = productRows[0];
        if (!product) throw new Error("INVALID:Produk tidak ditemukan atau nonaktif.");
        const { rows: stockRows } = await connection.query("SELECT id, quantity, reserved_qty FROM stocks WHERE product_id = $1 AND warehouse_id = $2 FOR UPDATE", [productId, warehouseId]);
        const stock = stockRows[0];
        const available = Number(stock?.quantity ?? 0) - Number(stock?.reserved_qty ?? 0);
        if (!stock || available < qty) throw new Error("INVALID:Stok " + product.name + " tidak mencukupi (tersedia " + Math.max(available, 0) + ").");
        const price = cents(product.sell_price, "Harga produk");
        const lineDiscount = cents(item.discount ?? 0, "Diskon produk");
        if (lineDiscount > price) throw new Error("INVALID:Diskon per unit melebihi harga produk.");
        const line = (price - lineDiscount) * qty;
        subtotalCents += line;
        lineItems.push({ productId, qty, price, lineDiscount, subtotal: line });
      }
      if (discountCents > subtotalCents) throw new Error("INVALID:Diskon transaksi melebihi subtotal.");
      const taxableCents = Math.max(0, subtotalCents - discountCents);
      const taxRate = settings?.tax_enabled ? Number(settings.tax_rate ?? 0) : 0;
      const taxCents = Math.round(taxableCents * taxRate / 100);
      const totalCents = taxableCents + taxCents;
      if (paymentMethod !== "credit" && paidCents < totalCents) throw new Error("INVALID:Nominal pembayaran kurang dari total.");
      if (paymentMethod === "credit" && paidCents > totalCents) throw new Error("INVALID:Pembayaran piutang melebihi total.");
      const invoice = "POS-" + new Date().toISOString().slice(0, 10).replaceAll("-", "") + "-" + crypto.randomUUID().slice(0, 8).toUpperCase();
      const status = paidCents >= totalCents ? "paid" : "due";
      const { rows: sale } = await connection.query<{ id: number }>(`INSERT INTO sales
        (invoice_no, barcode, warehouse_id, customer_id, user_id, subtotal, discount, tax, total, paid_amount, change_amount, payment_method, status, sold_at, notes)
        VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, CURRENT_TIMESTAMP, $14) RETURNING id`,
      [invoice, invoice, warehouseId, customerId, user.id, amount(subtotalCents), amount(discountCents), amount(taxCents), amount(totalCents), amount(paidCents), amount(Math.max(0, paidCents - totalCents)), paymentMethod, status, notes || null]);

      if (paidCents > 0) await connection.query("INSERT INTO sale_payments (sale_id, amount, payment_method, paid_by, note) VALUES ($1, $2, $3, $4, $5)", [sale[0].id, amount(paidCents), paymentMethod, user.id, "Pembayaran saat checkout"]);

      for (const item of lineItems) {
        await connection.query("INSERT INTO sale_items (sale_id, product_id, qty, price, discount, subtotal) VALUES ($1, $2, $3, $4, $5, $6)", [sale[0].id, item.productId, item.qty, amount(item.price), amount(item.lineDiscount), amount(item.subtotal)]);
        await connection.query("UPDATE stocks SET quantity = quantity - $1, updated_at = CURRENT_TIMESTAMP WHERE product_id = $2 AND warehouse_id = $3", [item.qty, item.productId, warehouseId]);
        await connection.query(`INSERT INTO stock_movements (product_id, warehouse_id, type, qty, reference, notes, created_by)
          VALUES ($1, $2, 'out', $3, $4, $5, $6)`, [item.productId, warehouseId, item.qty, invoice, "Penjualan POS", user.id]);
      }
      return { id: sale[0].id, invoice, total: amount(totalCents), status };
    });
    return NextResponse.json({ sale: result }, { status: 201 });
  } catch (error) { return errorResponse(error); }
}
