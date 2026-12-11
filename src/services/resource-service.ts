import bcrypt from "bcryptjs";
import { createResource, listResource, resourceFields, updateResource } from "@/repositories/resource-repository";

const numeric = new Set(["category_id", "supplier_id", "cost_price", "sell_price", "stock_alert", "moq", "lead_time_days"]);
const nullableNumeric = new Set(["category_id", "supplier_id"]);
const required: Record<string, string[]> = {
  products: ["sku", "name"], categories: ["name"], warehouses: ["code", "name"],
  customers: ["code", "name"], suppliers: ["code", "name"], users: ["name", "email"],
};

export async function getResources(resource: string) { return listResource(resource); }

export async function saveResource(resource: string, body: Record<string, unknown>, id?: number) {
  const allowed = resourceFields[resource];
  if (!allowed) throw new Error("INVALID:Menu tidak ditemukan.");
  const values: Record<string, unknown> = {};
  for (const key of allowed) {
    if (!Object.hasOwn(body, key)) continue;
    const raw = body[key];
    if (resource === "users" && key === "password") continue;
    if (key === "is_active") { values[key] = raw === true || raw === "true" || raw === 1 || raw === "1"; continue; }
    if (key === "role") { if (raw !== "admin" && raw !== "cashier") throw new Error("INVALID:Role tidak valid."); values[key] = raw; continue; }
    if (numeric.has(key)) {
      if (raw === "" || raw === null) { values[key] = nullableNumeric.has(key) ? null : key === "moq" ? 1 : key === "lead_time_days" ? 7 : 0; continue; }
      const number = Number(raw);
      if (!Number.isFinite(number) || number < 0 || ((key === "moq" || key === "lead_time_days") && (!Number.isInteger(number) || number < 1 || number > 365))) throw new Error("INVALID:Nilai angka tidak valid: " + key + ".");
      values[key] = number;
      continue;
    }
    const value = raw === null || raw === undefined ? "" : String(raw).trim();
    values[key] = value === "" ? null : value;
  }

  if (resource === "categories" && !values.slug && typeof values.name === "string") {
    values.slug = values.name.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
  }
  if (resource === "users") {
    const password = typeof body.password === "string" ? body.password : "";
    if (!id && password.length < 8) throw new Error("INVALID:Password minimal 8 karakter.");
    if (id && password.length > 0 && password.length < 8) throw new Error("INVALID:Password minimal 8 karakter.");
    if (password.length >= 8) values.password = await bcrypt.hash(password, 12);
    if (!id) values.role ??= "cashier";
    if (typeof values.email === "string") values.email = values.email.toLowerCase();
  }

  if (!id) {
    for (const field of required[resource] ?? []) if (!values[field]) throw new Error("INVALID:Field " + field + " wajib diisi.");
    if (resource === "customers" && !values.type) values.type = "retail";
    if (resource === "products") { values.unit ??= "pcs"; values.stock_alert ??= 10; }
    if (resource !== "users") values.is_active ??= true;
    return createResource(resource, values);
  }
  return updateResource(resource, id, values);
}
