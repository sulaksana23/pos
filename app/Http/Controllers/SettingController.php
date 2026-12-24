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
            'default_tax_rate' => Setting::defaultTaxRate(),
            'loyalty_earn_per' => Setting::loyaltyEarnPer(),
            'loyalty_point_value' => Setting::loyaltyPointValue(),
        ];

        return view('settings.edit', compact('settings'));
    }

    /**
     * Simpan pengaturan toko.
     */
    public function update(UpdateSettingRequest $request): RedirectResponse
    {
        $keys = ['store_name', 'store_address', 'store_phone', 'receipt_footer', 'default_tax_rate', 'loyalty_earn_per', 'loyalty_point_value'];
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
