import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { errorResponse, requireAdmin } from "@/lib/http";
import { getResources, saveResource } from "@/services/resource-service";

type Context = { params: Promise<{ resource: string }> };

export async function GET(_request: NextRequest, { params }: Context) {
  try {
    const user = await requireSession();
    const { resource } = await params;
    if (resource === "users") requireAdmin(user.role);
    return NextResponse.json({ data: await getResources(resource) });
  } catch (error) { return errorResponse(error); }
}

export async function POST(request: NextRequest, { params }: Context) {
  try {
    const user = await requireSession();
    const { resource } = await params;
    if (resource === "users") requireAdmin(user.role);
    const body = await request.json();
    const id = await saveResource(resource, body);
    return NextResponse.json({ id }, { status: 201 });
  } catch (error) { return errorResponse(error); }
}
