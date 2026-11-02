import { NextResponse } from "next/server";

export function errorResponse(error: unknown) {
  const message = error instanceof Error ? error.message : "Terjadi kesalahan.";
  const code = typeof error === "object" && error !== null && "code" in error ? String((error as { code: unknown }).code) : "";
  if (message === "UNAUTHENTICATED") return NextResponse.json({ error: "Silakan login kembali." }, { status: 401 });
  if (message === "FORBIDDEN") return NextResponse.json({ error: "Akses khusus administrator." }, { status: 403 });
  if (message.startsWith("INVALID:")) return NextResponse.json({ error: message.slice(8) }, { status: 400 });
  if (code === "ER_DUP_ENTRY") return NextResponse.json({ error: "Kode, SKU, barcode, atau email tersebut sudah digunakan." }, { status: 409 });
  if (code === "ER_NO_REFERENCED_ROW_2") return NextResponse.json({ error: "Data terkait tidak ditemukan. Periksa pilihan produk, pelanggan, pemasok, atau gudang." }, { status: 400 });
  console.error("POS API error:", error);
  return NextResponse.json({ error: "Terjadi kesalahan pada server." }, { status: 500 });
}

export function invalid(message: string): never { throw new Error("INVALID:" + message); }
export function requireAdmin(role: string) { if (role !== "admin") throw new Error("FORBIDDEN"); }
