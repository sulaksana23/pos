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

            <form method="POST" action="{{ route('products.update', $product) }}" class="space-y-3 p-4">
                @csrf
                @method('PUT')
                @include('products._fields', ['product' => $product])

                <div class="flex items-center gap-2 pt-1">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Perubahan</button>
                    <a href="{{ route('products.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
