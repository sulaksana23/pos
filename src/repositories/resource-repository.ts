import { ensureSchema, pool } from "@/lib/db";

export const resourceFields: Record<string, string[]> = {
  products: ["category_id", "sku", "barcode", "name", "description", "unit", "cost_price", "sell_price", "stock_alert", "moq", "supplier_id", "is_active", "image"],
  categories: ["name", "slug", "description", "is_active"],
  warehouses: ["code", "name", "address", "phone", "is_active"],
  customers: ["code", "name", "phone", "email", "address", "type", "is_active"],
  suppliers: ["code", "name", "phone", "email", "address", "lead_time_days", "is_active"],
  users: ["name", "email", "password", "role"],
};

export async function listResource(resource: string) {
  await ensureSchema();
  const fields = resourceFields[resource];
  if (!fields) throw new Error("INVALID:Menu tidak ditemukan.");
  const columns = ["id", ...fields.filter((field) => field !== "password"), "created_at"];
  const { rows } = await pool.query(`SELECT ${columns.join(", ")} FROM ${resource} ORDER BY id DESC LIMIT 200`);
  return rows;
}

export async function createResource(resource: string, values: Record<string, unknown>) {
  await ensureSchema();
  const fields = resourceFields[resource];
  if (!fields) throw new Error("INVALID:Menu tidak ditemukan.");
  const entries = fields.filter((field) => Object.hasOwn(values, field));
  if (!entries.length) throw new Error("INVALID:Isi data yang akan disimpan.");
  const placeholders = entries.map((_, index) => `$${index + 1}`).join(", ");
  const { rows } = await pool.query<{ id: number }>(
    `INSERT INTO ${resource} (${entries.join(", ")}) VALUES (${placeholders}) RETURNING id`,
    entries.map((field) => values[field]),
  );
  return rows[0].id;
}

export async function updateResource(resource: string, id: number, values: Record<string, unknown>) {
  await ensureSchema();
  const fields = resourceFields[resource];
  if (!fields) throw new Error("INVALID:Menu tidak ditemukan.");
  const entries = fields.filter((field) => Object.hasOwn(values, field));
  if (!entries.length) throw new Error("INVALID:Tidak ada perubahan data.");
  const assignments = entries.map((field, index) => `${field} = $${index + 1}`).join(", ");
  const result = await pool.query(`UPDATE ${resource} SET ${assignments}, updated_at = CURRENT_TIMESTAMP WHERE id = $${entries.length + 1}`, [...entries.map((field) => values[field]), id]);
  if (!result.rowCount) throw new Error("INVALID:Data tidak ditemukan.");
}
