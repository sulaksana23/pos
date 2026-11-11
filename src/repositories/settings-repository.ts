import { ensureSchema, pool } from "@/lib/db";

const settingsColumns = `store_name, address, phone, receipt_footer, tax_enabled, tax_rate, updated_at`;

export async function findStoreSettings() {
  await ensureSchema();
  const { rows } = await pool.query(`SELECT ${settingsColumns} FROM store_settings WHERE id = 1`);
  return rows[0] ?? null;
}

export async function saveStoreSettings(settings: {
  store_name: string;
  address: string;
  phone: string;
  receipt_footer: string;
  tax_enabled: boolean;
  tax_rate: number;
}) {
  await ensureSchema();
  const { rows } = await pool.query(`UPDATE store_settings SET
    store_name = $1,
    address = $2,
    phone = $3,
    receipt_footer = $4,
    tax_enabled = $5,
    tax_rate = $6,
    updated_at = CURRENT_TIMESTAMP
    WHERE id = 1
    RETURNING ${settingsColumns}`,
  [settings.store_name, settings.address || null, settings.phone || null, settings.receipt_footer, settings.tax_enabled, settings.tax_rate]);
  return rows[0];
}
