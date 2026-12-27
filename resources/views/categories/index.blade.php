<x-app-layout title="Kategori">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                    <x-icon name="tag" class="h-4 w-4" />
                </span>
                Kategori Produk
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">Master kategori untuk produk. Kategori aktif muncul sebagai pilihan di form produk dan laporan per kategori.</p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                {{ $categories->count() }} kategori
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                {{ $uncategorizedCount }} produk tanpa kategori
            </span>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-head">
            <h2 class="card-title flex items-center gap-1.5"><x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Tambah Kategori</h2>
        </div>
        <form method="POST" action="{{ route('categories.store') }}" class="grid gap-2.5 p-3.5 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end">
            @csrf
            <div>
                <label for="name" class="label">Nama kategori <span class="text-rose-500">*</span></label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="64"
                       placeholder="mis. Minuman" class="input" />
                @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <label class="flex h-9 items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="is_active" value="1" checked class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                Aktif
            </label>
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Tambah</button>
        </form>
    </div>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Kategori</th>
                        <th class="th text-center">Produk</th>
                        <th class="th">Status</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($categories as $category)
                        <tr>
                            <td class="stack-title td">
                                <form id="category-update-{{ $category->id }}" method="POST" action="{{ route('categories.update', $category) }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="name" value="{{ $category->name }}" required maxlength="64" aria-label="Nama kategori"
                                           class="input h-8 w-full max-w-xs font-semibold" />
                                </form>
                            </td>
                            <td data-label="Produk" class="td text-center tabular-nums">
                                @if ($category->products_count > 0)
                                    <a href="{{ route('products.index', ['category' => $category->name]) }}" class="font-medium text-cyan-600 hover:text-cyan-700">
                                        {{ $category->products_count }}
                                    </a>
                                @else
                                    <span class="text-slate-400">0</span>
                                @endif
                            </td>
                            <td data-label="Status" class="td">
                                <label class="flex items-center gap-1.5 text-[11px] text-slate-500">
                                    <input type="checkbox" name="is_active" value="1" form="category-update-{{ $category->id }}" @checked($category->is_active)
                                           class="h-3 w-3 rounded border-slate-300 accent-cyan-600" />
                                    Aktif
                                </label>
                            </td>
                            <td class="stack-actions td text-right whitespace-nowrap">
                                <button type="submit" form="category-update-{{ $category->id }}" class="btn btn-ghost btn-sm">
                                    <x-icon name="check" /> Simpan
                                </button>
                                <form method="POST" action="{{ route('categories.destroy', $category) }}" class="ml-1 inline"
                                      onsubmit="return confirm('Hapus kategori {{ $category->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">
                                        <x-icon name="trash" /> Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="tag" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada kategori. Tambahkan kategori di atas agar bisa dipilih di form produk.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
