<?php

namespace App\Http\Controllers;

use App\Http\Requests\ModifierGroup\ModifierGroupRequest;
use App\Models\ModifierGroup;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ModifierGroupController extends Controller
{
    /**
     * Daftar grup varian/tambahan beserta opsi dan jumlah produk yang memakainya.
     */
    public function index(): View
    {
        $groups = ModifierGroup::query()
            ->with('modifiers')
            ->withCount('products')
            ->orderBy('name')
            ->get();

        return view('modifier-groups.index', compact('groups'));
    }

    public function create(): View
    {
        return view('modifier-groups.form', [
            'group' => new ModifierGroup(['is_active' => true]),
            'products' => $this->productOptions(),
            'selectedProductIds' => [],
        ]);
    }

    public function store(ModifierGroupRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request): void {
            $group = ModifierGroup::create($request->groupAttributes());
            $this->syncOptions($group, $validated['options']);
            $group->products()->sync($validated['product_ids'] ?? []);
        });

        return redirect()->route('modifier-groups.index')->with('success', 'Grup varian/tambahan berhasil ditambahkan.');
    }

    public function edit(ModifierGroup $modifierGroup): View
    {
        return view('modifier-groups.form', [
            'group' => $modifierGroup->load('modifiers'),
            'products' => $this->productOptions(),
            'selectedProductIds' => $modifierGroup->products()->pluck('products.id')->all(),
        ]);
    }

    public function update(ModifierGroupRequest $request, ModifierGroup $modifierGroup): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($modifierGroup, $validated, $request): void {
            $modifierGroup->update($request->groupAttributes());
            $this->syncOptions($modifierGroup, $validated['options']);
            $modifierGroup->products()->sync($validated['product_ids'] ?? []);
        });

        return redirect()->route('modifier-groups.index')->with('success', 'Grup varian/tambahan berhasil diperbarui.');
    }

    /**
     * Hapus grup. Riwayat transaksi aman karena pilihan disimpan sebagai snapshot.
     */
    public function destroy(ModifierGroup $modifierGroup): RedirectResponse
    {
        $modifierGroup->delete();

        return redirect()->route('modifier-groups.index')->with('success', "Grup {$modifierGroup->name} berhasil dihapus.");
    }

    /**
     * Simpan opsi: perbarui yang sudah ada, tambah yang baru, hapus yang dibuang.
     *
     * @param  array<int, array{id?: ?int, name: string, price?: ?int, is_active?: bool}>  $options
     */
    private function syncOptions(ModifierGroup $group, array $options): void
    {
        $existing = $group->modifiers()->get()->keyBy('id');
        $keptIds = [];

        foreach (array_values($options) as $index => $option) {
            $attributes = [
                'name' => trim($option['name']),
                'price' => (int) ($option['price'] ?? 0),
                'is_active' => (bool) ($option['is_active'] ?? false),
                'sort_order' => $index,
            ];

            $modifier = filled($option['id'] ?? null) ? $existing->get((int) $option['id']) : null;

            if ($modifier) {
                $modifier->update($attributes);
            } else {
                $modifier = $group->modifiers()->create($attributes);
            }

            $keptIds[] = $modifier->id;
        }

        $group->modifiers()->whereNotIn('id', $keptIds)->delete();
    }

    /**
     * @return Collection<int, Product>
     */
    private function productOptions(): Collection
    {
        return Product::query()->orderBy('name')->get(['id', 'name', 'category', 'is_active']);
    }
}
