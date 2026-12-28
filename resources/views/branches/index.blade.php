@php
    $fields = [
        'name' => ['Nama cabang', 100],
        'address' => ['Alamat (kosong: ikut Pengaturan)', 255],
        'phone' => ['Telepon (kosong: ikut Pengaturan)', 30],
        'printer_host' => ['IP printer thermal (kosong: ikut Pengaturan)', 255],
    ];
@endphp

<x-app-layout title="Cabang">
    <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="building-storefront" class="h-4 w-4" /></span>
        Cabang
    </h2>
    <p class="mt-0.5 max-w-2xl text-xs text-slate-500">Produk, harga, pelanggan, voucher, dan supplier dipakai bersama. Stok, penjualan, kas, dan meja dihitung per cabang. Pindah cabang lewat pilihan di atas halaman.</p>

    <div class="mt-3 grid items-start gap-3 lg:grid-cols-[minmax(0,1fr)_320px]">
        <ul class="card divide-y divide-slate-100 overflow-hidden">
            @foreach ($branches as $branch)
                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3.5 py-3">
                    <div class="min-w-40 flex-1">
                        <p class="text-[13px] font-medium text-slate-800">
                            {{ $branch->name }}
                            @unless ($branch->is_active)<span class="ml-2 text-[11px] font-normal text-slate-400">Nonaktif</span>@endunless
                        </p>
                        <p class="text-[11px] font-medium text-cyan-700">{{ $branch->businessLabel() }}</p>
                        <p class="text-[11px] text-slate-500">{{ $branch->address ?? 'Alamat ikut Pengaturan' }}</p>
                        <p class="text-[11px] text-slate-500">{{ $timezones[$branch->timezone] ?? 'Zona waktu ikut Pengaturan' }}, {{ $staff[$branch->id] ?? 0 }} pengguna aktif</p>
                    </div>
                    <a href="{{ route('branches.index', ['edit' => $branch->id]) }}" class="btn btn-ghost btn-sm">Ubah</a>
                </li>
            @endforeach
        </ul>

        <form method="POST" action="{{ $editing ? route('branches.update', $editing) : route('branches.store') }}" class="card space-y-3 p-3.5">
            @csrf
            @if ($editing) @method('PUT') @endif
            <h3 class="card-title">{{ $editing ? 'Ubah '.$editing->name : 'Tambah cabang' }}</h3>
            @foreach ($fields as $field => [$label, $max])
                <div>
                    <label for="branch_{{ $field }}" class="label">{{ $label }}</label>
                    <input id="branch_{{ $field }}" type="text" name="{{ $field }}" maxlength="{{ $max }}" @required($field === 'name') value="{{ old($field, $editing?->{$field}) }}" class="input" />
                    @error($field)<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div>
                <label for="branch_business_type" class="label">Jenis usaha</label>
                <select id="branch_business_type" name="business_type" class="input">
                    @foreach ($businessTypes as $value => $label)
                        <option value="{{ $value }}" @selected(old('business_type', $editing?->business_type ?? \App\Models\Branch::RESTAURANT) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-slate-500">Toko retail tidak menampilkan meja, reservasi, dapur, dan pesanan terbuka.</p>
                @error('business_type')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="branch_timezone" class="label">Zona waktu</label>
                <select id="branch_timezone" name="timezone" class="input">
                    <option value="">Ikut Pengaturan</option>
                    @foreach ($timezones as $value => $label)
                        <option value="{{ $value }}" @selected(old('timezone', $editing?->timezone) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($editing && $editing->id !== \App\Models\Branch::MAIN)
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing->is_active)) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                    Cabang aktif
                </label>
            @endif
            @error('is_active')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary flex-1">{{ $editing ? 'Simpan cabang' : 'Tambah cabang' }}</button>
                @if ($editing)<a href="{{ route('branches.index') }}" class="btn btn-ghost">Batal</a>@endif
            </div>
        </form>
    </div>
</x-app-layout>
