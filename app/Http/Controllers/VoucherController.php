<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    public function store(Request $request): RedirectResponse
    {
        Voucher::create($this->validated($request));

        return redirect()->route('vouchers.index')->with('success', 'Voucher berhasil ditambahkan.');
    }

    public function edit(Voucher $voucher): View
    {
        return view('vouchers.edit', compact('voucher'));
    }

    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        $voucher->update($this->validated($request, $voucher));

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
    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'spend' => ['required', 'integer', 'min:0'],
        ]);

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

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Voucher $voucher = null): array
    {
        $request->merge(['code' => Voucher::normalizeCode((string) $request->input('code'))]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('vouchers', 'code')->ignore($voucher?->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in([Voucher::TYPE_NOMINAL, Voucher::TYPE_PERCENT])],
            'value' => ['required', 'integer', 'min:1', Rule::when($request->input('type') === Voucher::TYPE_PERCENT, ['max:100'])],
            'min_spend' => ['nullable', 'integer', 'min:0'],
            'max_discount' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.regex' => 'Kode hanya boleh huruf, angka, tanda - dan _.',
        ]);

        return [
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'value' => (int) $validated['value'],
            'min_spend' => (int) ($validated['min_spend'] ?? 0),
            'max_discount' => $validated['type'] === Voucher::TYPE_PERCENT && filled($validated['max_discount'] ?? null) ? (int) $validated['max_discount'] : null,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'usage_limit' => filled($validated['usage_limit'] ?? null) ? (int) $validated['usage_limit'] : null,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
