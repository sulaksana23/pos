import { ensureSchema, pool } from "@/lib/db";
import type { RowDataPacket, ResultSetHeader } from "mysql2/promise";

export const resourceFields: Record<string, string[]> = {
  products: ["category_id", "sku", "barcode", "name", "description", "unit", "cost_price", "sell_price", "stock_alert", "is_active", "image"],
  categories: ["name", "slug", "description", "is_active"],
  warehouses: ["code", "name", "address", "phone", "is_active"],
  customers: ["code", "name", "phone", "email", "address", "type", "is_active"],
  suppliers: ["code", "name", "phone", "email", "address", "is_active"],
  users: ["name", "email", "password", "role"],
};

export async function listResource(resource: string) {
  await ensureSchema();
  const fields = resourceFields[resource];
  if (!fields) throw new Error("INVALID:Menu tidak ditemukan.");
  const columns = ["id", ...fields.filter((field) => field !== "password"), "created_at"];
  const [rows] = await pool.query<RowDataPacket[]>(`SELECT ${columns.join(", ")} FROM ${resource} ORDER BY id DESC LIMIT 200`);
  return rows;
}

export async function createResource(resource: string, values: Record<string, unknown>) {
  await ensureSchema();
  const fields = resourceFields[resource];
  if (!fields) throw new Error("INVALID:Menu tidak ditemukan.");
  const entries = fields.filter((field) => Object.hasOwn(values, field));
  if (!entries.length) throw new Error("INVALID:Isi data yang akan disimpan.");
  const placeholders = entries.map(() => "?").join(", ");
  const [result] = await pool.execute<ResultSetHeader>(`INSERT INTO ${resource} (${entries.join(", ")}) VALUES (${placeholders})`, entries.map((field) => values[field]));
  return result.insertId;
}

export async function updateResource(resource: string, id: number, values: Record<string, unknown>) {
  await ensureSchema();
  const fields = resourceFields[resource];
  if (!fields) throw new Error("INVALID:Menu tidak ditemukan.");
  const entries = fields.filter((field) => Object.hasOwn(values, field));
  if (!entries.length) throw new Error("INVALID:Tidak ada perubahan data.");
  const assignments = entries.map((field) => `${field} = ?`).join(", ");
  const [result] = await pool.execute<ResultSetHeader>(`UPDATE ${resource} SET ${assignments}, updated_at = CURRENT_TIMESTAMP WHERE id = ?`, [...entries.map((field) => values[field]), id]);
  if (!result.affectedRows) throw new Error("INVALID:Data tidak ditemukan.");
}
