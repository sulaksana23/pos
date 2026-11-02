import { NextResponse } from "next/server";
import { ensureSchema, pool } from "@/lib/db";

export async function GET() {
  try {
    await ensureSchema();
    await pool.query("SELECT 1");
    return NextResponse.json({ status: "ok" });
  } catch {
    return NextResponse.json({ status: "error" }, { status: 503 });
  }
}
