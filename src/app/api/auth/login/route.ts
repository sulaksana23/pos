import { NextRequest, NextResponse } from "next/server";
import bcrypt from "bcryptjs";
import { z } from "zod";
import { createSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";
import type { RowDataPacket } from "mysql2/promise";

const input = z.object({ email: z.email(), password: z.string().min(1) });
type UserRow = RowDataPacket & { id: number; name: string; email: string; password: string; role: "admin" | "cashier" };

export async function POST(request: NextRequest) {
  try {
    const body = input.safeParse(await request.json());
    if (!body.success) throw new Error("INVALID:Email dan password wajib diisi.");
    await ensureSchema();
    const [rows] = await pool.execute<UserRow[]>("SELECT id, name, email, password, role FROM users WHERE email = ? LIMIT 1", [body.data.email.toLowerCase()]);
    const user = rows[0];
    if (!user || !(await bcrypt.compare(body.data.password, user.password))) throw new Error("INVALID:Email atau password salah.");
    const role = user.role === "admin" ? "admin" : "cashier";
    await createSession({ id: user.id, name: user.name, email: user.email, role });
    return NextResponse.json({ user: { id: user.id, name: user.name, email: user.email, role } });
  } catch (error) { return errorResponse(error); }
}
