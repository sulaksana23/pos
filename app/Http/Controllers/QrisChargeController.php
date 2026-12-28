<?php

namespace App\Http\Controllers;

use App\Models\QrisCharge;
use App\Services\QrisService;
use App\Services\SelfOrderPaymentService;
use App\Support\QrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class QrisChargeController extends Controller
{
    public function __construct(private readonly QrisService $qris) {}

    /**
     * Minta kode QRIS untuk nominal ini ke Midtrans.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:1000000000']]);

        if (! $this->qris->enabled()) {
            throw ValidationException::withMessages([
                'amount' => 'QRIS otomatis belum diatur. Isi POS_MIDTRANS_SERVER_KEY di .env.',
            ]);
        }

        return $this->payload($this->qris->charge((int) $validated['amount'], (int) $request->user()->id));
    }

    public function show(QrisCharge $charge): JsonResponse
    {
        return $this->payload($this->qris->refresh($charge));
    }

    /**
     * Dipanggil Midtrans saat status pembayaran berubah; tanda tangannya yang membuktikan, bukan session.
     */
    public function notify(Request $request, SelfOrderPaymentService $selfOrders): JsonResponse
    {
        abort_unless($this->qris->notify($request->all()), 403);
        $selfOrders->settleOrder((string) $request->input('order_id'));

        return response()->json(['ok' => true]);
    }

    private function payload(QrisCharge $charge): JsonResponse
    {
        return response()->json([
            'id' => $charge->id,
            'amount' => $charge->amount,
            'status' => $charge->status,
            'qr_svg' => QrCode::svg($charge->qr_string, 6, 2),
        ]);
    }
}
