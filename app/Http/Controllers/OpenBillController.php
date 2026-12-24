<?php

namespace App\Http\Controllers;

use App\Http\Requests\OpenBill\MergeOpenBillRequest;
use App\Http\Requests\OpenBill\MoveOpenBillRequest;
use App\Http\Requests\OpenBill\SplitOpenBillRequest;
use App\Http\Requests\OpenBill\StoreOpenBillRequest;
use App\Models\OpenBill;
use App\Services\OpenBillService;
use Illuminate\Http\JsonResponse;

class OpenBillController extends Controller
{
    public function __construct(private OpenBillService $openBills) {}

    /**
     * Simpan pesanan berjalan (belum dibayar) untuk meja/pelanggan.
     * Bila open_bill_id dikirim, isi pesanan yang ada diganti.
     */
    public function store(StoreOpenBillRequest $request): JsonResponse
    {
        $bill = $this->openBills->save($request->validated(), $request->user());

        return response()->json(['open_bill' => $bill->toPayload()]);
    }

    /**
     * Pindahkan pesanan terbuka ke meja lain.
     */
    public function move(MoveOpenBillRequest $request, OpenBill $openBill): JsonResponse
    {
        $bill = $this->openBills->move($openBill, $request->validated()['table_number']);

        return response()->json(['open_bill' => $bill->toPayload()]);
    }

    /**
     * Gabungkan pesanan terbuka lain (sumber) ke pesanan ini (tujuan).
     */
    public function merge(MergeOpenBillRequest $request, OpenBill $openBill): JsonResponse
    {
        $sourceId = (int) $request->validated()['source_bill_id'];

        $merged = $this->openBills->merge($openBill, $sourceId);

        return response()->json([
            'open_bill' => $merged->toPayload(),
            'removed_bill_id' => $sourceId,
        ]);
    }

    /**
     * Pisahkan sebagian item pesanan terbuka ke pesanan terbuka baru.
     */
    public function split(SplitOpenBillRequest $request, OpenBill $openBill): JsonResponse
    {
        [$original, $split] = $this->openBills->split($openBill, $request->validated()['items']);

        return response()->json([
            'open_bill' => $original->toPayload(),
            'split_bill' => $split->toPayload(),
        ]);
    }

    /**
     * Hapus pesanan terbuka (mis. pelanggan batal).
     */
    public function destroy(OpenBill $openBill): JsonResponse
    {
        $this->openBills->delete($openBill);

        return response()->json(['deleted' => true]);
    }
}
