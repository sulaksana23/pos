<?php

namespace App\Support;

use App\Models\Customer;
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

        if ($transaction->discount > 0) {
            $lines[] = 'Diskon: -'.Money::rupiah($transaction->discount);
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

    public static function debtReminder(Customer $customer): string
    {
        return self::url(
            $customer->phone,
            "Halo {$customer->name}, ini dari ".Setting::storeName().'. Kami ingin mengingatkan sisa kasbon sebesar '
                .Money::rupiah($customer->debt).'. Terima kasih.',
        );
    }
}
