<?php

namespace App\Services;

use App\Exceptions\ThermalPrinterException;
use App\Models\Branch;
use App\Models\KitchenTicket;
use App\Models\Setting;
use App\Models\Transaction;
use App\Support\Money;
use App\Support\StoreClock;
use Closure;
use Illuminate\Support\Str;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\Printer;
use Throwable;

/**
 * Cetak langsung ke printer thermal (ESC/POS lewat jaringan, umumnya port 9100).
 */
class ThermalPrinter
{
    /**
     * Batas waktu koneksi ke printer (detik).
     */
    public const CONNECT_TIMEOUT = 3;

    /**
     * @param  (Closure(string, int): PrintConnector)|null  $connectorFactory  Pembuat koneksi printer; bisa diganti di test.
     */
    public function __construct(private ?Closure $connectorFactory = null) {}

    /**
     * Cetak struk penjualan.
     *
     * @throws ThermalPrinterException
     */
    public function printReceipt(Transaction $transaction): void
    {
        $transaction->loadMissing(['items', 'user', 'returns', 'payments', 'exchangeOf', 'customer']);

        $this->send(fn (Printer $printer, int $width) => $this->writeReceipt($printer, $width, $transaction));
    }

    /**
     * Cetak tiket dapur.
     *
     * @throws ThermalPrinterException
     */
    public function printKitchenTicket(KitchenTicket $ticket): void
    {
        $ticket->loadMissing(['items', 'user', 'transaction', 'openBill']);

        $this->send(fn (Printer $printer, int $width) => $this->writeKitchenTicket($printer, $width, $ticket));
    }

    /**
     * Buka koneksi, tulis isi lewat $writer, potong kertas, lalu tutup.
     *
     * @param  Closure(Printer, int): void  $writer
     *
     * @throws ThermalPrinterException
     */
    private function send(Closure $writer): void
    {
        if (! Setting::printerEnabled()) {
            throw new ThermalPrinterException('Printer thermal belum diaktifkan di Pengaturan Toko.');
        }

        $host = Branch::currentPrinterHost();

        if ($host === '') {
            throw new ThermalPrinterException('Alamat IP printer thermal belum diisi di Pengaturan Toko.');
        }

        try {
            $connector = $this->connector($host, Setting::printerPort());
        } catch (Throwable $e) {
            throw new ThermalPrinterException("Printer {$host}:".Setting::printerPort().' tidak dapat dihubungi. Pastikan printer menyala dan terhubung ke jaringan yang sama.', previous: $e);
        }

        try {
            $printer = new Printer($connector, CapabilityProfile::load('default'));
            $writer($printer, Setting::printerLineChars());
            $printer->feed(2);
            $printer->cut();
            $printer->close();
        } catch (Throwable $e) {
            throw new ThermalPrinterException('Gagal mengirim data ke printer thermal: '.$e->getMessage(), previous: $e);
        }
    }

    private function connector(string $host, int $port): PrintConnector
    {
        if ($this->connectorFactory) {
            return ($this->connectorFactory)($host, $port);
        }

        return new NetworkPrintConnector($host, $port, self::CONNECT_TIMEOUT);
    }

    private function writeReceipt(Printer $printer, int $width, Transaction $transaction): void
    {
        $address = Branch::currentAddress();
        $phone = Branch::currentPhone();
        $footer = (string) Setting::get('receipt_footer', 'Terima kasih sudah berbelanja!');

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode(Printer::MODE_EMPHASIZED | Printer::MODE_DOUBLE_HEIGHT);
        $printer->text($this->clean(Setting::storeName())."\n");
        $printer->selectPrintMode();
        foreach (array_filter([$address, $phone]) as $line) {
            $printer->text($this->wrap($line, $width));
        }
        $printer->text("Struk Pembayaran\n");
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text($this->separator($width));

        $printer->text($this->row('No. Struk', $transaction->receipt_no, $width));
        $printer->text($this->row('Tanggal', StoreClock::format($transaction->created_at), $width));
        $printer->text($this->row('Kasir', $transaction->user->name ?? '-', $width));
        $printer->text($this->row('Metode', $transaction->paymentMethodLabel(), $width));
        $printer->text($this->row('Tipe', $transaction->orderLabel(), $width));
        if (filled($transaction->order_note)) {
            $printer->text($this->wrap('Catatan: '.$transaction->order_note, $width));
        }
        if ($transaction->exchangeOf) {
            $printer->text($this->row('Tukar dari', $transaction->exchangeOf->receipt_no, $width));
        }

        if ($transaction->isVoided()) {
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->selectPrintMode(Printer::MODE_EMPHASIZED | Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $printer->text("DIBATALKAN\n");
            $printer->selectPrintMode();
            $printer->text($this->wrap(trim((StoreClock::format($transaction->voided_at) ?? '').' - '.$transaction->void_reason), $width));
            $printer->setJustification(Printer::JUSTIFY_LEFT);
        }

        $printer->text($this->separator($width));

        foreach ($transaction->items as $item) {
            $printer->setEmphasis(true);
            $printer->text($this->wrap($item->product_name, $width));
            $printer->setEmphasis(false);
            if ($item->modifiers) {
                $printer->text($this->wrap('  + '.$item->modifierSummary(), $width));
            }
            $printer->text($this->row('  '.$item->qty.' x '.Money::rupiah($item->price), Money::rupiah($item->subtotal), $width));
            if ($item->discount > 0) {
                $printer->text($this->row('  '.($item->promotion ?? 'Diskon item'), '- '.Money::rupiah($item->discount), $width));
            }
            if (filled($item->note)) {
                $printer->text($this->wrap('  Catatan: '.$item->note, $width));
            }
        }

        $printer->text($this->separator($width));

        $printer->text($this->row('Subtotal', Money::rupiah($transaction->subtotal), $width));
        if ($transaction->shownDiscount() > 0) {
            $printer->text($this->row('Diskon', '- '.Money::rupiah($transaction->shownDiscount()), $width));
        }
        if ($transaction->rounding() > 0) {
            $printer->text($this->row('Pembulatan', '- '.Money::rupiah($transaction->rounding()), $width));
        }
        if ($transaction->voucher_code) {
            $printer->text($this->row('Voucher '.$transaction->voucher_code, '- '.Money::rupiah($transaction->voucher_discount), $width));
        }
        if ($transaction->points_redeemed > 0) {
            $printer->text($this->row('Poin ditukar ('.$transaction->points_redeemed.')', '- '.Money::rupiah($transaction->points_discount), $width));
        }
        if ($transaction->tax > 0) {
            $rate = rtrim(rtrim(number_format((float) $transaction->tax_rate, 2, ',', '.'), '0'), ',');
            $printer->text($this->row("PPN {$rate}%", Money::rupiah($transaction->tax), $width));
        }

        $printer->setEmphasis(true);
        $printer->text($this->row('TOTAL', Money::rupiah($transaction->total), $width));
        $printer->setEmphasis(false);

        $returnedTotal = (int) $transaction->returns->sum('refund_total');
        if ($returnedTotal > 0) {
            $printer->text($this->row('Retur', '- '.Money::rupiah($returnedTotal), $width));
        }

        if ($transaction->payments->count() > 1) {
            foreach ($transaction->payments as $payment) {
                $printer->text($this->row($payment->methodLabel(), Money::rupiah($payment->amount), $width));
            }
            if ($transaction->change > 0) {
                $printer->text($this->row('Kembalian', Money::rupiah($transaction->change), $width));
            }
        } else {
            $printer->text($this->row($transaction->paidLabel(), Money::rupiah($transaction->cash), $width));
            if ($transaction->payment_method === 'cash') {
                $printer->text($this->row('Kembalian', Money::rupiah($transaction->change), $width));
            }
        }

        if ($transaction->customer) {
            $printer->text($this->separator($width));
            $printer->text($this->row('Member', $transaction->customer->name, $width));
            if ($transaction->points_earned > 0) {
                $printer->text($this->row('Poin didapat', '+'.$transaction->points_earned, $width));
            }
            $printer->text($this->row('Saldo poin', (string) $transaction->customer->points, $width));
            if ($transaction->customer->debt > 0) {
                $printer->text($this->row('Sisa kasbon', Money::rupiah($transaction->customer->debt), $width));
            }
        }

        $printer->text($this->separator($width));
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text($this->wrap($footer !== '' ? $footer : 'Terima kasih sudah berbelanja!', $width));
        $printer->text($this->wrap('Barang yang sudah dibeli tidak dapat ditukar tanpa struk.', $width));
        $printer->setJustification(Printer::JUSTIFY_LEFT);
    }

    private function writeKitchenTicket(Printer $printer, int $width, KitchenTicket $ticket): void
    {
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text($this->clean(Setting::storeName())."\n");
        $printer->selectPrintMode(Printer::MODE_EMPHASIZED | Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
        $printer->text("TIKET DAPUR\n");
        $printer->text($this->clean($ticket->ticket_no)."\n");
        $printer->selectPrintMode();
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text($this->separator($width));

        $printer->text($this->row('Waktu', StoreClock::format($ticket->created_at), $width));
        $printer->setEmphasis(true);
        $printer->text($this->wrap('Pesanan: '.$ticket->orderLabel(), $width));
        $printer->setEmphasis(false);
        $printer->text($this->row('Kasir', $ticket->user->name ?? '-', $width));
        if ($ticket->transaction) {
            $printer->text($this->row('Struk', $ticket->transaction->receipt_no, $width));
        } elseif ($ticket->openBill) {
            $printer->text($this->row('Bill', $ticket->openBill->code, $width));
        }

        $printer->text($this->separator($width));

        foreach ($ticket->items as $item) {
            $printer->selectPrintMode(Printer::MODE_EMPHASIZED | Printer::MODE_DOUBLE_HEIGHT);
            $printer->text($this->wrap($item->qty.'x '.$item->product_name, $width));
            $printer->selectPrintMode();
            if ($item->modifiers) {
                $printer->setEmphasis(true);
                $printer->text($this->wrap('   + '.collect($item->modifiers)->pluck('name')->implode(', '), $width));
                $printer->setEmphasis(false);
            }
            if (filled($item->note)) {
                $printer->text($this->wrap('   CATATAN: '.$item->note, $width));
            }
        }

        if (filled($ticket->note)) {
            $printer->text($this->separator($width));
            $printer->setEmphasis(true);
            $printer->text($this->wrap('CATATAN PESANAN: '.$ticket->note, $width));
            $printer->setEmphasis(false);
        }

        $printer->text($this->separator($width));
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text($ticket->items->sum('qty')." item\n");
        $printer->setEmphasis(false);
        $printer->setJustification(Printer::JUSTIFY_LEFT);
    }

    /**
     * Garis pemisah selebar kertas.
     */
    private function separator(int $width): string
    {
        return str_repeat('-', $width)."\n";
    }

    /**
     * Satu baris label kiri + nilai rata kanan; label dipotong bila terlalu panjang.
     */
    private function row(string $label, string $value, int $width): string
    {
        $label = $this->clean($label);
        $value = $this->clean($value);
        $space = $width - mb_strlen($value) - 1;

        if ($space < 1) {
            return $this->wrap($label, $width).$this->wrap($value, $width);
        }

        $label = mb_strlen($label) > $space ? mb_substr($label, 0, $space) : $label;

        return str_pad($label, $width - mb_strlen($value)).$value."\n";
    }

    /**
     * Bungkus teks panjang sesuai lebar kertas.
     */
    private function wrap(string $text, int $width): string
    {
        return wordwrap($this->clean($text), $width, "\n", true)."\n";
    }

    /**
     * Ubah ke ASCII agar aman untuk code page default printer.
     */
    private function clean(string $text): string
    {
        return Str::ascii(str_replace(['·', '—', '–'], ['-', '-', '-'], $text));
    }
}
