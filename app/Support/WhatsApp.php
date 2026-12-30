<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Purchase;
use App\Models\Setting;
use App\Models\Transaction;

/**
 * Tautan WhatsApp dengan pesan yang sudah terisi; petugas menekan kirim sendiri.
 */
final class WhatsApp
{
    /**
     * Tanpa nomor, WhatsApp meminta petugas memilih kontak.
     */
    public static function url(?string $phone, string $text): string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return "https://wa.me/{$digits}?text=".rawurlencode($text);
    }

    public static function receipt(Transaction $transaction): string
    {
        $lines = [
            '*'.Setting::storeName().'*',
            'No. '.$transaction->receipt_no,
            (string) StoreClock::format($transaction->created_at),
            '',
        ];

        foreach ($transaction->items as $item) {
            $lines[] = "{$item->qty}x {$item->product_name}: ".Money::rupiah($item->subtotal);
        }

        $lines[] = '';

        if ($transaction->shownDiscount() > 0) {
            $lines[] = 'Diskon: -'.Money::rupiah($transaction->shownDiscount());
        }

        if ($transaction->rounding() > 0) {
            $lines[] = 'Pembulatan: -'.Money::rupiah($transaction->rounding());
        }

        if ($transaction->tax > 0) {
            $lines[] = 'PPN: '.Money::rupiah($transaction->tax);
        }

        $lines[] = '*Total: '.Money::rupiah($transaction->total).'*';

        foreach ($transaction->payments as $payment) {
            $lines[] = $payment->methodLabel().': '.Money::rupiah($payment->amount);
        }

        if ($transaction->change > 0) {
            $lines[] = 'Kembalian: '.Money::rupiah($transaction->change);
        }

        $lines[] = '';
        $lines[] = 'Terima kasih sudah berbelanja!';

        return self::url($transaction->customer?->phone, implode("\n", $lines));
    }

    public static function purchaseOrder(Purchase $purchase): string
    {
        $purchase->loadMissing(['items', 'supplier']);
        $lines = [
            "*Pesanan {$purchase->code}*",
            'Dari: '.Setting::storeName(),
            'Tanggal: '.$purchase->ordered_at->format('d/m/Y'),
            '',
        ];

        foreach ($purchase->items as $item) {
            $lines[] = "- {$item->product_name}: {$item->qtyLabel($item->qty)} = ".Money::rupiah($item->subtotal);
        }

        $lines[] = '';
        $lines[] = '*Total: '.Money::rupiah($purchase->total).'*';

        if ($purchase->not_after) {
            $lines[] = "Mohon dikirim paling lambat {$purchase->not_after->format('d/m/Y')}.";
        }

        if (filled($purchase->note)) {
            $lines[] = "Catatan: {$purchase->note}";
        }

        $lines[] = '';
        $lines[] = 'Mohon konfirmasi pesanan ini. Terima kasih.';

        return self::url($purchase->supplier->phone, implode("\n", $lines));
    }

    public static function debtReminder(Customer $customer): string
    {
        return self::url(
            $customer->phone,
            "Halo {$customer->name}, ini dari ".Setting::storeName().'. Kami ingin mengingatkan sisa kasbon sebesar '
                .Money::rupiah($customer->debt).'. Terima kasih.',
        );
    }
}
