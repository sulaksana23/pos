<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'store_address' => ['nullable', 'string', 'max:255'],
            'store_phone' => ['nullable', 'string', 'max:30'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'loyalty_earn_per' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'loyalty_point_value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $keys = ['store_name', 'store_address', 'store_phone', 'receipt_footer', 'default_tax_rate', 'loyalty_earn_per', 'loyalty_point_value'];
        $before = collect($keys)->mapWithKeys(fn (string $key) => [$key => (string) Setting::get($key, '')])->all();

        Setting::set('store_name', trim($validated['store_name']));
        Setting::set('store_address', trim((string) ($validated['store_address'] ?? '')));
        Setting::set('store_phone', trim((string) ($validated['store_phone'] ?? '')));
        Setting::set('receipt_footer', trim((string) ($validated['receipt_footer'] ?? '')));
        Setting::set('default_tax_rate', (string) round((float) $validated['default_tax_rate'], 2));
        Setting::set('loyalty_earn_per', (string) (int) ($validated['loyalty_earn_per'] ?? 0));
        Setting::set('loyalty_point_value', (string) (int) ($validated['loyalty_point_value'] ?? 0));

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
