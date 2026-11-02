import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { errorResponse, requireAdmin } from "@/lib/http";
import { saveResource } from "@/services/resource-service";

type Context = { params: Promise<{ resource: string; id: string }> };

export async function PATCH(request: NextRequest, { params }: Context) {
  try {
    const user = await requireSession();
    const { resource, id: rawId } = await params;
    if (resource === "users") requireAdmin(user.role);
    const id = Number(rawId);
    if (!Number.isInteger(id) || id < 1) throw new Error("INVALID:ID tidak valid.");
    const body = await request.json();
    await saveResource(resource, body, id);
    return NextResponse.json({ ok: true });
  } catch (error) { return errorResponse(error); }
}
