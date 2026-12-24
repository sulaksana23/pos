<?php

namespace App\Http\Controllers;

use App\Models\ModifierGroup;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        DB::transaction(function () use ($validated, $request): void {
            $group = ModifierGroup::create($this->groupAttributes($validated, $request));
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

    public function update(Request $request, ModifierGroup $modifierGroup): RedirectResponse
    {
        $validated = $this->validated($request);

        DB::transaction(function () use ($modifierGroup, $validated, $request): void {
            $modifierGroup->update($this->groupAttributes($validated, $request));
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
     * @return array{name: string, is_multiple?: bool, is_required?: bool, is_active?: bool, options: array<int, array{id?: ?int, name: string, price?: ?int, is_active?: bool}>, product_ids?: array<int, int>}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'is_multiple' => ['nullable', 'boolean'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'options' => ['required', 'array', 'min:1', 'max:50'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:64'],
            'options.*.price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'options.*.is_active' => ['nullable', 'boolean'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ], [
            'options.required' => 'Tambahkan minimal satu opsi.',
            'options.*.name.required' => 'Nama opsi wajib diisi.',
        ]);

        $names = collect($validated['options'])->map(fn (array $option) => mb_strtolower(trim($option['name'])));

        if ($names->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['options' => 'Nama opsi dalam satu grup tidak boleh sama.']);
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{name: string, is_multiple: bool, is_required: bool, is_active: bool}
     */
    private function groupAttributes(array $validated, Request $request): array
    {
        return [
            'name' => trim($validated['name']),
            'is_multiple' => $request->boolean('is_multiple'),
            'is_required' => $request->boolean('is_required'),
            'is_active' => $request->boolean('is_active'),
        ];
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
