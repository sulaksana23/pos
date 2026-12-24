<?php

namespace App\Http\Controllers;

use App\Http\Requests\Voucher\CheckVoucherRequest;
use App\Http\Requests\Voucher\VoucherRequest;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class VoucherController extends Controller
{
    public function index(): View
    {
        return view('vouchers.index', [
            'vouchers' => Voucher::query()->latest('id')->paginate(20),
            'voucher' => new Voucher(['type' => Voucher::TYPE_NOMINAL, 'is_active' => true]),
        ]);
    }

    public function store(VoucherRequest $request): RedirectResponse
    {
        Voucher::create($request->voucherData());

        return redirect()->route('vouchers.index')->with('success', 'Voucher berhasil ditambahkan.');
    }

    public function edit(Voucher $voucher): View
    {
        return view('vouchers.edit', compact('voucher'));
    }

    public function update(VoucherRequest $request, Voucher $voucher): RedirectResponse
    {
        $voucher->update($request->voucherData());

        return redirect()->route('vouchers.index')->with('success', 'Voucher berhasil diperbarui.');
    }

    /**
     * Hapus voucher. Transaksi yang memakainya tetap menyimpan kode & potongannya.
     */
    public function destroy(Voucher $voucher): RedirectResponse
    {
        $voucher->delete();

        return redirect()->route('vouchers.index')->with('success', "Voucher {$voucher->code} berhasil dihapus.");
    }

    /**
     * Cek kode voucher dari layar kasir untuk belanja sebesar `spend` (JSON).
     */
    public function check(CheckVoucherRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $voucher = Voucher::where('code', Voucher::normalizeCode($validated['code']))->first();

        if (! $voucher) {
            return response()->json(['message' => 'Kode voucher tidak ditemukan.'], 422);
        }

        $reason = $voucher->unavailableReason((int) $validated['spend']);

        if ($reason !== null) {
            return response()->json(['message' => $reason], 422);
        }

        return response()->json([
            'code' => $voucher->code,
            'name' => $voucher->name,
            'type' => $voucher->type,
            'value' => $voucher->value,
            'min_spend' => $voucher->min_spend,
            'max_discount' => $voucher->max_discount,
            'discount' => $voucher->discountFor((int) $validated['spend']),
        ]);
    }
}
