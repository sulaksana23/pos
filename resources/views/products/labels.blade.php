<x-app-layout title="Label Barcode">
    <div x-data="{
            products: @js($products),
            query: '',
            copies: {},
            setCount(product, count) { this.copies[product.id] = Math.min(200, Math.max(0, Number(count) || 0)); },
            matches() {
                const term = this.query.trim().toLowerCase();
                return this.products.filter(p => p.name.toLowerCase().includes(term) || p.code.toLowerCase().includes(term));
            },
            labels() {
                return this.products.filter(p => p.svg).flatMap(p =>
                    Array.from({ length: this.copies[p.id] || 0 }, (_, index) => ({ key: p.id + '-' + index, product: p })));
            },
         }">
        <div class="flex flex-wrap items-center justify-between gap-2.5 print:hidden">
            <div>
                <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">Label Barcode</h2>
                <p class="mt-0.5 text-xs text-slate-500">Isi jumlah label tiap produk, lalu cetak. Produk tanpa barcode memakai SKU.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('products.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" /> Kembali</a>
                <button type="button" onclick="window.print()" :disabled="labels().length === 0" class="btn btn-primary">
                    <x-icon name="printer" /> <span x-text="'Cetak ' + labels().length + ' label'"></span>
                </button>
            </div>
        </div>

        <div class="mt-3 grid items-start gap-3 lg:grid-cols-[320px_minmax(0,1fr)] print:mt-0 print:block">
            <div class="card overflow-hidden print:hidden">
                <input type="text" x-model="query" placeholder="Cari nama atau kode..." aria-label="Cari produk"
                       class="h-10 w-full border-b border-slate-100 px-3 text-xs outline-none" />
                <ul class="max-h-[60vh] divide-y divide-slate-100 overflow-y-auto">
                    <template x-for="product in matches()" :key="product.id">
                        <li class="flex items-center gap-2 px-3 py-2">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-medium text-slate-800" x-text="product.name"></p>
                                <p class="truncate font-mono text-[10px] text-slate-400" x-text="product.code"></p>
                                <p x-show="!product.svg" class="text-[10px] text-rose-600">Kode tidak bisa dijadikan barcode</p>
                            </div>
                            <button type="button" @click="setCount(product, product.stock)" :disabled="!product.svg"
                                    class="text-[10px] font-semibold text-cyan-700 hover:underline">Sesuai stok</button>
                            <input type="number" min="0" max="200" :disabled="!product.svg"
                                   :value="copies[product.id] || 0" @input="setCount(product, $event.target.value)"
                                   :aria-label="'Jumlah label ' + product.name"
                                   class="h-8 w-16 rounded-md border border-slate-200 px-2 text-right text-xs tabular-nums outline-none focus:border-cyan-500" />
                        </li>
                    </template>
                </ul>
                <p x-show="matches().length === 0" class="px-3 py-6 text-center text-xs text-slate-400">Produk tidak ditemukan.</p>
            </div>

            <div>
                <p x-show="labels().length === 0" class="rounded-xl border border-dashed border-slate-300 px-4 py-12 text-center text-xs text-slate-400 print:hidden">
                    Belum ada label. Isi jumlahnya di daftar produk.
                </p>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4 print:grid-cols-4 print:p-1">
                    <template x-for="label in labels()" :key="label.key">
                        <div class="break-inside-avoid rounded-md border border-slate-300 bg-white px-1.5 py-2 text-center text-black">
                            <p class="truncate text-[11px] font-semibold" x-text="label.product.name"></p>
                            <div class="mt-1" x-html="label.product.svg" role="img" :aria-label="'Barcode ' + label.product.code"></div>
                            <p class="font-mono text-[10px]" x-text="label.product.code"></p>
                            <p class="text-[13px] font-bold tabular-nums" x-text="label.product.price"></p>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
