import { z } from "zod";
import { findStoreSettings, saveStoreSettings } from "@/repositories/settings-repository";

const settingsInput = z.object({
  store_name: z.string().trim().min(2, "Nama toko minimal 2 karakter.").max(120),
  address: z.string().trim().max(500),
  phone: z.string().trim().max(50),
  receipt_footer: z.string().trim().max(255),
  tax_enabled: z.boolean(),
  tax_rate: z.coerce.number().min(0).max(100),
});

export async function getStoreSettings() {
  const settings = await findStoreSettings();
  if (!settings) throw new Error("Data pengaturan toko tidak tersedia.");
  return { ...settings, tax_rate: Number(settings.tax_rate) };
}

export async function updateStoreSettings(input: unknown) {
  const parsed = settingsInput.safeParse(input);
  if (!parsed.success) {
    const issue = parsed.error.issues[0];
    throw new Error("INVALID:" + (issue?.message ?? "Pengaturan toko tidak valid."));
  }
  const settings = await saveStoreSettings(parsed.data);
  return { ...settings, tax_rate: Number(settings.tax_rate) };
}
