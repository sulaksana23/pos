<?php

namespace App\Http\Controllers;

use App\Http\Requests\Setting\UpdateSettingRequest;
use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Form pengaturan toko.
     */
    public function edit(): View
    {
        $settings = [
            'store_name' => Setting::storeName(),
            'store_address' => (string) Setting::get('store_address', ''),
            'store_phone' => (string) Setting::get('store_phone', ''),
            'receipt_footer' => (string) Setting::get('receipt_footer', 'Terima kasih sudah berbelanja!'),
            'timezone' => Setting::timezone(),
            'require_shift' => Setting::requireShift(),
            'max_cashier_discount' => Setting::maxCashierDiscount(),
            'cash_rounding' => Setting::cashRounding(),
            'default_tax_rate' => Setting::defaultTaxRate(),
            'loyalty_earn_per' => Setting::loyaltyEarnPer(),
            'loyalty_point_value' => Setting::loyaltyPointValue(),
            'printer_enabled' => Setting::printerEnabled(),
            'printer_host' => Setting::printerHost(),
            'printer_port' => Setting::printerPort(),
            'printer_paper_width' => Setting::printerPaperWidth(),
            'printer_auto_kitchen' => Setting::printerAutoKitchen(),
        ];

        return view('settings.edit', compact('settings'));
    }

    /**
     * Simpan pengaturan toko.
     */
    public function update(UpdateSettingRequest $request): RedirectResponse
    {
        $keys = ['store_name', 'store_address', 'store_phone', 'receipt_footer', 'timezone', 'require_shift', 'max_cashier_discount', 'cash_rounding', 'default_tax_rate', 'loyalty_earn_per', 'loyalty_point_value', 'printer_enabled', 'printer_host', 'printer_port', 'printer_paper_width', 'printer_auto_kitchen'];
        $before = collect($keys)->mapWithKeys(fn (string $key) => [$key => (string) Setting::get($key, '')])->all();

        foreach ($request->settings() as $key => $value) {
            Setting::set($key, $value);
        }

        $after = collect($keys)->mapWithKeys(fn (string $key) => [$key => (string) Setting::get($key, '')])->all();
        $changed = array_keys(array_diff_assoc($after, $before));

        if ($changed !== []) {
            ActivityLog::record('settings.update', 'Ubah pengaturan toko', null, [
                'before' => array_intersect_key($before, array_flip($changed)),
                'after' => array_intersect_key($after, array_flip($changed)),
            ]);
        }

        return redirect()->route('settings.edit')->with('success', 'Pengaturan toko berhasil disimpan.');
    }
}
