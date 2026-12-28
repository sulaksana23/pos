@php
    // Isian satuan yang gagal memakai nama kolom yang sama dengan produk, jadi jangan sampai mengisi form produk.
    $unitInput = $errors->unit->any() ? old() : [];

    if ($unitInput !== []) {
        session()->forget('_old_input');
    }
@endphp

<x-app-layout title="Edit Produk">
    <div class="mx-auto max-w-xl">
        <a href="{{ route('products.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke daftar produk
        </a>

        <div class="card mt-2.5">
            <div class="card-head">
                <div>
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="pencil" class="h-4 w-4 shrink-0 text-slate-400" /> Edit Produk</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">{{ $product->name }} &middot; {{ $product->sku }}</p>
                </div>
            </div>

            <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data" class="space-y-3 p-4">
                @csrf
                @method('PUT')
                @include('products._fields', ['product' => $product])

                <div class="flex items-center gap-2 pt-1">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Perubahan</button>
                    <a href="{{ route('products.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
                </div>
            </form>
        </div>

        <div class="card mt-2.5">
            <div class="card-head">
                <div>
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="archive-box" class="h-4 w-4 shrink-0 text-slate-400" /> Satuan besar</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">Jual per dus, lusin, atau karung dengan harga dan barcode sendiri. Stok tetap dihitung per biji.</p>
                </div>
            </div>
            <ul class="divide-y divide-slate-100 text-xs">
                @foreach ($product->units as $unit)
                    <li class="flex items-center justify-between gap-2 px-4 py-2.5">
                        <span>
                            <span class="font-medium text-slate-800">{{ $unit->name }}</span>
                            <span class="text-slate-500">isi @angka($unit->qty) · @rupiah($unit->price)</span>
                            @if ($unit->barcode)
                                <span class="block font-mono text-[11px] text-slate-400">{{ $unit->barcode }}</span>
                            @endif
                        </span>
                        <form method="POST" action="{{ route('products.units.destroy', [$product, $unit]) }}" data-question="Hapus satuan {{ $unit->name }}?" onsubmit="return confirm(this.dataset.question)">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Hapus satuan {{ $unit->name }}" class="btn btn-sm btn-danger"><x-icon name="trash" /></button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('products.units.store', $product) }}" class="grid grid-cols-2 gap-2 border-t border-slate-100 p-4 sm:grid-cols-[1fr_80px_1fr_1fr_auto] sm:items-end">
                @csrf
                <div>
                    <label for="unit_name" class="label">Nama</label>
                    <input id="unit_name" type="text" name="name" required maxlength="20" placeholder="Dus" value="{{ $unitInput['name'] ?? '' }}" class="input" />
                </div>
                <div>
                    <label for="unit_qty" class="label">Isi</label>
                    <input id="unit_qty" type="number" name="qty" required min="2" step="1" placeholder="24" value="{{ $unitInput['qty'] ?? '' }}" class="input tabular-nums" />
                </div>
                <div>
                    <label for="unit_price" class="label">Harga jual (Rp)</label>
                    <input id="unit_price" type="number" name="price" required min="1" step="1" value="{{ $unitInput['price'] ?? '' }}" class="input tabular-nums" />
                </div>
                <div>
                    <label for="unit_barcode" class="label">Barcode</label>
                    <input id="unit_barcode" type="text" name="barcode" maxlength="64" value="{{ $unitInput['barcode'] ?? '' }}" onkeydown="if (event.key === 'Enter') event.preventDefault()" class="input font-mono" />
                </div>
                <button type="submit" class="btn btn-primary max-sm:col-span-2"><x-icon name="plus" /> Tambah</button>
                @foreach ($errors->unit->all() as $message)
                    <p class="col-span-full text-[11px] text-rose-600">{{ $message }}</p>
                @endforeach
            </form>
        </div>
    </div>
</x-app-layout>
