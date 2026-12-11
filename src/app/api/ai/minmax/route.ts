import { NextRequest, NextResponse } from "next/server";
import { requireSession } from "@/lib/auth";
import { errorResponse } from "@/lib/http";
import { buildMinMaxReport } from "@/services/minmax-service";

export async function GET(request: NextRequest) {
  try {
    await requireSession();
    const search = request.nextUrl.searchParams;
    const level = Number(search.get("serviceLevel") ?? 95);
    const review = Number(search.get("reviewDays") ?? 7);
    const warehouse = Number(search.get("warehouseId") ?? 0);
    const report = await buildMinMaxReport({
      serviceLevel: Number.isFinite(level) ? Math.min(99, Math.max(80, level)) : 95,
      reviewDays: Number.isInteger(review) ? Math.min(60, Math.max(1, review)) : 7,
      warehouseId: Number.isInteger(warehouse) && warehouse > 0 ? warehouse : null,
    });
    return NextResponse.json(report);
  } catch (error) { return errorResponse(error); }
}
