<?php

namespace App\Services;

use App\Models\Concerns\BranchScope;
use App\Models\QrisCharge;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kode QRIS per transaksi lewat Midtrans.
 */
class QrisService
{
    public function enabled(): bool
    {
        return $this->key() !== '';
    }

    public function charge(int $amount, int $userId): QrisCharge
    {
        $orderId = 'POS-'.Str::uuid7();

        try {
            $response = $this->client()->post('/v2/charge', [
                'payment_type' => 'qris',
                'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $amount],
            ]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['amount' => 'Midtrans tidak bisa dihubungi. Coba lagi atau pakai metode lain.']);
        }

        $qrString = $response->json('qr_string');

        if (! is_string($qrString) || $qrString === '') {
            throw ValidationException::withMessages([
                'amount' => 'Midtrans menolak QRIS: '.($response->json('status_message') ?? 'tanpa keterangan'),
            ]);
        }

        return QrisCharge::create([
            'order_id' => $orderId,
            'user_id' => $userId,
            'amount' => $amount,
            'qr_string' => $qrString,
        ]);
    }

    /**
     * Baca status terbaru dari Midtrans selama kodenya belum dibayar.
     */
    public function refresh(QrisCharge $charge): QrisCharge
    {
        if ($charge->status !== QrisCharge::PENDING) {
            return $charge;
        }

        try {
            $status = $this->client()->get("/v2/{$charge->order_id}/status")->json('transaction_status');
        } catch (ConnectionException) {
            return $charge;
        }

        $this->record($charge->order_id, (string) $status);

        return $charge->refresh();
    }

    /**
     * Matikan kode yang belum dibayar. Bila ternyata sudah dibayar, statusnya menjadi lunas.
     */
    public function expire(QrisCharge $charge): QrisCharge
    {
        try {
            $this->client()->post("/v2/{$charge->order_id}/expire");
        } catch (ConnectionException) {
            // Kodenya kedaluwarsa sendiri; pembayaran yang telanjur masuk tetap tercatat lewat pemberitahuan.
        }

        if ($this->refresh($charge)->status === QrisCharge::PENDING) {
            $charge->update(['status' => QrisCharge::FAILED]);
        }

        return $charge;
    }

    /**
     * Terapkan pemberitahuan Midtrans; hanya dipercaya bila tanda tangannya cocok.
     *
     * @param  array<string, mixed>  $payload
     */
    public function notify(array $payload): bool
    {
        $text = fn (string $key): string => is_scalar($payload[$key] ?? null) ? (string) $payload[$key] : '';
        $expected = self::signature($text('order_id'), $text('status_code'), $text('gross_amount'), $this->key());

        if (! $this->enabled() || ! hash_equals($expected, $text('signature_key'))) {
            return false;
        }

        $this->record($text('order_id'), $text('transaction_status'));

        return true;
    }

    public static function signature(string $orderId, string $statusCode, string $grossAmount, string $serverKey): string
    {
        return hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
    }

    private function record(string $orderId, string $transactionStatus): void
    {
        $status = QrisCharge::statusFromMidtrans($transactionStatus);

        if ($status === QrisCharge::PENDING) {
            return;
        }

        QrisCharge::withoutGlobalScope(BranchScope::class)
            ->where('order_id', $orderId)
            // Kode yang sudah kami tutup bisa saja tetap terbayar.
            ->whereIn('status', $status === QrisCharge::PAID ? [QrisCharge::PENDING, QrisCharge::FAILED] : [QrisCharge::PENDING])
            ->update(['status' => $status]);
    }

    private function key(): string
    {
        return trim((string) config('pos.midtrans_server_key'));
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('pos.midtrans_production') ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com')
            ->withBasicAuth($this->key(), '')
            ->acceptJson()
            ->timeout(15);
    }
}
