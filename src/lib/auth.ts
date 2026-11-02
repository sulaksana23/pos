import { cookies } from "next/headers";
import { SignJWT, jwtVerify } from "jose";

export type SessionUser = { id: number; name: string; email: string; role: "admin" | "cashier" };
const cookieName = "pos_session";

function secret() {
  const value = process.env.SESSION_SECRET;
  if (!value || value.length < 32) throw new Error("SESSION_SECRET harus berisi minimal 32 karakter.");
  return new TextEncoder().encode(value);
}

export async function createSession(user: SessionUser) {
  const token = await new SignJWT(user).setProtectedHeader({ alg: "HS256" }).setIssuedAt().setExpirationTime("12h").sign(secret());
  const store = await cookies();
  store.set(cookieName, token, {
    httpOnly: true,
    sameSite: "lax",
    secure: process.env.NODE_ENV === "production",
    path: "/",
    maxAge: 60 * 60 * 12,
  });
}

export async function getSession(): Promise<SessionUser | null> {
  const token = (await cookies()).get(cookieName)?.value;
  if (!token) return null;
  try {
    const { payload } = await jwtVerify(token, secret());
    if (typeof payload.id !== "number" || typeof payload.email !== "string" || typeof payload.role !== "string") return null;
    return { id: payload.id, name: String(payload.name ?? "Kasir"), email: payload.email, role: payload.role === "admin" ? "admin" : "cashier" };
  } catch {
    return null;
  }
}

export async function requireSession() {
  const user = await getSession();
  if (!user) throw new Error("UNAUTHENTICATED");
  return user;
}

export async function clearSession() {
  (await cookies()).delete(cookieName);
}
