<?php

namespace App\Http\Controllers;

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
        ]);

        Setting::set('store_name', trim($validated['store_name']));
        Setting::set('store_address', trim((string) ($validated['store_address'] ?? '')));
        Setting::set('store_phone', trim((string) ($validated['store_phone'] ?? '')));
        Setting::set('receipt_footer', trim((string) ($validated['receipt_footer'] ?? '')));
        Setting::set('default_tax_rate', (string) round((float) $validated['default_tax_rate'], 2));

        return redirect()->route('settings.edit')->with('success', 'Pengaturan toko berhasil disimpan.');
    }
}
