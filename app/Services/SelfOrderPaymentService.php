<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Models\OpenBill;
use App\Models\OpenBillItem;
use App\Models\QrisCharge;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money;
use App\Support\QrCode;
use App\Support\RetryOnDuplicate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Pelanggan melunasi pesanan mejanya sendiri dengan QRIS, tanpa kasir.
 */
class SelfOrderPaymentService
{
    /**
     * Pemilik penjualan yang dibayar dari halaman meja; akunnya tidak bisa dipakai masuk.
     */
    private const SYSTEM_EMAIL = 'pesanan-qr@pos.invalid';

    /**
     * Umur kode sebelum dibuatkan yang baru, sama dengan masa berlaku QRIS di Midtrans.
     */
    private const CODE_MINUTES = 15;

    public function __construct(
        private readonly QrisService $qris,
        private readonly SaleService $sales,
        private readonly KitchenTicketService $kitchen,
    ) {}

    /**
     * Kode untuk membayar seluruh pesanan ini. Kode yang masih berlaku dengan nominal sama dipakai lagi.
     */
    public function charge(OpenBill $bill): QrisCharge
    {
        if (! $this->qris->enabled()) {
            throw ValidationException::withMessages(['payment' => 'Pembayaran QRIS belum tersedia. Silakan bayar di kasir.']);
        }

        if ($bill->paidCharge()->exists()) {
            throw ValidationException::withMessages(['payment' => 'Pembayaran QRIS sudah kami terima. Kasir akan menyelesaikannya.']);
        }

        $amount = $this->quote($bill);
        $pending = $this->pending($bill);

        if ($pending !== null && $pending->amount === $amount) {
            return $pending;
        }

        $this->close($bill);

        $charge = $this->qris->charge($amount, (int) $this->systemUser()->id);
        $charge->update(['open_bill_id' => $bill->id]);

        return $charge;
    }

    /**
     * Tanyakan kode yang belum dibayar ke Midtrans, dan simpan penjualannya begitu lunas.
     */
    public function sync(OpenBill $bill): void
    {
        $charge = $this->pending($bill);

        // Halaman meja terbuka untuk siapa saja, jadi Midtrans paling sering ditanya sekali tiap 4 detik.
        if ($charge !== null && Cache::add("qris-sync-{$charge->id}", true, 4) && $this->qris->refresh($charge)->status === QrisCharge::PAID) {
            $this->settle($charge);
        }
    }

    /**
     * Dipanggil setelah pemberitahuan Midtrans dicatat.
     */
    public function settleOrder(string $orderId): void
    {
        $charge = QrisCharge::withoutGlobalScope(BranchScope::class)->where('order_id', $orderId)->first();

        if ($charge === null || $charge->status !== QrisCharge::PAID || $charge->transaction_id !== null) {
            return;
        }

        Branch::enter((int) $charge->branch_id);

        if ($charge->open_bill_id !== null) {
            $this->settle($charge);
        } elseif ((int) $charge->user_id === (int) User::query()->where('email', self::SYSTEM_EMAIL)->value('id')) {
            $this->reportUnmatched($charge);
        }
    }

    /**
     * Tutup semua kode yang belum dibayar sebelum pesanannya diubah, dihapus, atau dibayar dengan cara lain.
     *
     * @return ?QrisCharge pembayaran yang sudah masuk tetapi belum menjadi penjualan
     */
    public function close(OpenBill $bill): ?QrisCharge
    {
        $pending = QrisCharge::query()->where('open_bill_id', $bill->id)->where('status', QrisCharge::PENDING)->get();

        foreach ($pending as $charge) {
            if ($this->qris->expire($charge)->status === QrisCharge::PAID && $this->settle($charge) !== null) {
                throw ValidationException::withMessages(['payment' => 'Pesanan ini baru saja dibayar pelanggan lewat QRIS. Muat ulang halaman.']);
            }
        }

        return $bill->paidCharge()->first();
    }

    /**
     * Seperti close(), tetapi menolak bila uangnya sudah masuk.
     *
     * @param  array<int, int|string|null>  $usedChargeIds  kode yang memang sedang dipakai kasir
     */
    public function closeOrFail(OpenBill $bill, array $usedChargeIds = []): void
    {
        $paid = $this->close($bill);

        if ($paid !== null && ! in_array($paid->id, array_map('intval', $usedChargeIds), true)) {
            throw ValidationException::withMessages([
                'payment' => 'Pelanggan sudah membayar '.Money::rupiah($paid->amount)." lewat QRIS untuk {$bill->code}. Muat ulang kasir, buka pesanannya, lalu selesaikan dengan pembayaran itu.",
            ]);
        }
    }

    /**
     * Keadaan pembayaran untuk halaman meja.
     *
     * @return array{status: string, amount: int, qr_svg: ?string}|null
     */
    public function payload(OpenBill $bill): ?array
    {
        $charge = $bill->paidCharge()->first() ?? $this->pending($bill);

        return $charge === null ? null : [
            'status' => $charge->status,
            'amount' => $charge->amount,
            'qr_svg' => $charge->status === QrisCharge::PENDING ? QrCode::svg($charge->qr_string, 6, 2) : null,
        ];
    }

    /**
     * Jadikan pesanan yang sudah dibayar sebagai penjualan. Bila totalnya berubah atau stoknya habis,
     * pesanan tetap terbuka dan kasir menyelesaikannya dengan pembayaran yang sudah masuk.
     */
    private function settle(QrisCharge $charge): ?Transaction
    {
        try {
            return RetryOnDuplicate::transaction(function () use ($charge): ?Transaction {
                $bill = OpenBill::query()->lockForUpdate()->find($charge->open_bill_id);

                if ($bill === null) {
                    return null;
                }

                $sale = $this->sale($bill, (int) $charge->user_id, [
                    ['method' => 'qris', 'amount' => $charge->amount, 'qris_charge_id' => $charge->id],
                ]);
                $this->kitchen->linkOpenBillTicket($bill->load('items'), $sale);
                $bill->delete();

                return $sale;
            });
        } catch (HttpExceptionInterface) {
            return null;
        }
    }

    /**
     * Total yang harus dibayar, dihitung dengan mencoba penjualannya lalu membatalkannya.
     */
    private function quote(OpenBill $bill): int
    {
        DB::beginTransaction();

        try {
            $total = $this->sale($bill, (int) $this->systemUser()->id, null)->total;
        } catch (HttpExceptionInterface $exception) {
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        } finally {
            DB::rollBack();
        }

        if ($total < 1) {
            throw ValidationException::withMessages(['payment' => 'Pesanan ini tidak perlu dibayar. Silakan hubungi kasir.']);
        }

        return (int) $total;
    }

    /**
     * @param  array<int, array{method: string, amount: int, qris_charge_id?: ?int}>|null  $payments  null berarti uang pas
     */
    private function sale(OpenBill $bill, int $userId, ?array $payments): Transaction
    {
        return $this->sales->create(
            $bill->items()->get()->map(fn (OpenBillItem $item): array => [
                'product_id' => (int) $item->product_id,
                'qty' => (int) $item->qty,
                'discount' => (int) $item->discount,
                'note' => $item->note,
                'modifier_ids' => $item->modifierIds(),
                'unit_id' => $item->unit_id,
                'enforce_required_modifiers' => false,
            ])->all(),
            0,
            $userId,
            'qris',
            0,
            (float) Setting::defaultTaxRate(),
            $payments,
            null,
            [
                'order_type' => $bill->order_type,
                'table_number' => $bill->table_number,
                'customer_name' => $bill->customer_name,
                'order_note' => $bill->note,
                'customer_id' => $bill->customer_id,
            ],
        );
    }

    private function pending(OpenBill $bill): ?QrisCharge
    {
        return QrisCharge::query()
            ->where('open_bill_id', $bill->id)
            ->where('status', QrisCharge::PENDING)
            ->where('created_at', '>=', now()->subMinutes(self::CODE_MINUTES))
            ->latest('id')
            ->first();
    }

    /**
     * Uang masuk setelah pesanannya ditutup: catat sekali supaya pemilik toko bisa mengembalikannya.
     */
    private function reportUnmatched(QrisCharge $charge): void
    {
        $reported = ActivityLog::query()
            ->where('action', 'qris.unmatched')
            ->where('subject_type', $charge->getMorphClass())
            ->where('subject_id', $charge->id)
            ->exists();

        if (! $reported) {
            ActivityLog::record('qris.unmatched', 'QRIS '.Money::rupiah($charge->amount)." ({$charge->order_id}) dibayar setelah pesanannya ditutup. Kembalikan uangnya ke pelanggan.", $charge);
        }
    }

    private function systemUser(): User
    {
        return User::query()->firstOrCreate(['email' => self::SYSTEM_EMAIL], [
            'name' => 'Pesanan QR',
            'password' => Str::random(40),
            'role' => User::ROLE_KASIR,
            'active' => false,
        ]);
    }
}
