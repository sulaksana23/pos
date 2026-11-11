import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { errorResponse, requireAdmin } from "@/lib/http";
import { getStoreSettings, updateStoreSettings } from "@/services/settings-service";

export async function GET() {
  try {
    await requireSession();
    return NextResponse.json({ settings: await getStoreSettings() });
  } catch (error) { return errorResponse(error); }
}

export async function PATCH(request: NextRequest) {
  try {
    const user = await requireSession();
    requireAdmin(user.role);
    const settings = await updateStoreSettings(await request.json());
    return NextResponse.json({ settings });
  } catch (error) { return errorResponse(error); }
}
