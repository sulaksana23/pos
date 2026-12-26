@php
    $columns = [
        ['sku', 'Wajib. Kode unik produk.', 'KP-001'],
        ['nama', 'Wajib untuk produk baru.', 'Kopi Susu'],
        ['kategori', 'Dibuat otomatis bila belum ada.', 'Minuman'],
        ['barcode', 'Atur kolomnya sebagai Teks di Excel.', '8991234567895'],
        ['harga_jual', 'Wajib untuk produk baru.', '18000'],
        ['harga_beli', 'Untuk menghitung laba.', '9000'],
        ['grosir_min', 'Jumlah beli mulai harga grosir.', '12'],
        ['harga_grosir', 'Harus lebih murah dari harga jual.', '16000'],
        ['stok', 'Stok awal, hanya untuk produk baru.', '25'],
        ['stok_minimum', 'Batas peringatan stok menipis.', '5'],
    ];
@endphp

<x-app-layout title="Impor Produk">
    <a href="{{ route('products.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
        <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke daftar produk
    </a>

    <div class="mt-3 grid items-start gap-3 lg:grid-cols-[360px_minmax(0,1fr)]">
        <form method="POST" action="{{ route('products.import.store') }}" enctype="multipart/form-data" class="card space-y-4 p-4 text-xs">
            @csrf
            <div>
                <p class="font-semibold text-slate-800">1. Unduh filenya</p>
                <p class="mt-0.5 text-slate-500">
                    {{ $count > 0 ? "Berisi {$count} produk yang sudah ada. Ubah atau tambahkan barisnya di Excel." : 'Berisi nama kolomnya saja. Isi satu produk per baris di Excel.' }}
                </p>
                <a href="{{ route('products.export') }}" class="btn btn-ghost mt-2"><x-icon name="download" /> Unduh CSV</a>
            </div>

            <div>
                <label for="file" class="font-semibold text-slate-800">2. Unggah hasilnya</label>
                <p class="mt-0.5 text-slate-500">Simpan dari Excel sebagai CSV, maksimal 2 MB.</p>
                <input id="file" type="file" name="file" accept=".csv,.txt,text/csv,text/plain" required class="input mt-2 h-auto py-1.5 text-xs" />
                @error('file')
                    <p class="mt-2 font-medium text-rose-600">Belum ada yang disimpan. Perbaiki baris yang disebut di atas, lalu unggah lagi.</p>
                @enderror
            </div>

            <button type="submit" class="btn btn-primary"><x-icon name="upload" /> Impor produk</button>
        </form>

        <div class="card overflow-hidden">
            <p class="border-b border-slate-100 px-4 py-3 text-xs text-slate-600">
                SKU yang sudah ada akan diperbarui, yang belum ada ditambahkan. Sel kosong tidak mengubah apa pun.
                Stok produk lama tidak ikut berubah; pakai <a href="{{ route('stock-adjustments.index') }}" class="font-semibold text-cyan-700 hover:underline">menu Stok</a>.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Kolom</th>
                            <th class="th">Isi</th>
                            <th class="th">Contoh</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-600">
                        @foreach ($columns as [$name, $meaning, $example])
                            <tr>
                                <td class="td font-mono text-[11px] text-slate-800">{{ $name }}</td>
                                <td class="td">{{ $meaning }}</td>
                                <td class="td whitespace-nowrap tabular-nums">{{ $example }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
