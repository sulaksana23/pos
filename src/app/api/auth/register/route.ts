import { NextRequest, NextResponse } from "next/server";
import bcrypt from "bcryptjs";
import { z } from "zod";
import { createSession } from "@/lib/auth";
import { ensureSchema, pool } from "@/lib/db";
import { errorResponse } from "@/lib/http";

const input = z.object({ name: z.string().trim().min(2).max(100), email: z.email().max(255), password: z.string().min(8).max(100), adminToken: z.string().optional() });

export async function POST(request: NextRequest) {
  try {
    const body = input.safeParse(await request.json());
    if (!body.success) throw new Error("INVALID:Nama, email valid, dan password minimal 8 karakter wajib diisi.");
    await ensureSchema();
    const name = body.data.name;
    const email = body.data.email.toLowerCase();
    const { rows: existing } = await pool.query<{ id: number }>("SELECT id FROM users WHERE email = $1 LIMIT 1", [email]);
    if (existing.length) throw new Error("INVALID:Email sudah terdaftar.");
    const bootstrapEmail = process.env.BOOTSTRAP_ADMIN_EMAIL?.trim().toLowerCase();
    const bootstrapToken = process.env.BOOTSTRAP_ADMIN_TOKEN;
    const role = bootstrapEmail && bootstrapToken && email === bootstrapEmail && body.data.adminToken === bootstrapToken ? "admin" : "cashier";
    const { rows: created } = await pool.query<{ id: number }>("INSERT INTO users (name, email, password, role) VALUES ($1, $2, $3, $4) RETURNING id", [name, email, await bcrypt.hash(body.data.password, 12), role]);
    await createSession({ id: created[0].id, name, email, role });
    return NextResponse.json({ user: { name, email, role } }, { status: 201 });
  } catch (error) { return errorResponse(error); }
}
