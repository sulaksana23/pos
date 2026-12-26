@props(['setup'])

@php
    $steps = [
        [$setup['store'], 'Isi data toko', 'Nama, alamat, dan zona waktu untuk struk dan laporan.', [[route('settings.edit'), 'Buka Pengaturan']]],
        [$setup['products'], 'Masukkan produk', 'Banyak produk bisa dimasukkan sekaligus dari Excel.', [[route('products.import'), 'Impor dari Excel'], [route('products.create'), 'Tambah satu']]],
        [$setup['cashier'], 'Buat akun kasir', 'Lewati bila kamu sendiri yang menjaga kasir.', [[route('users.create'), 'Tambah kasir']]],
        [false, 'Catat penjualan pertama', 'Setelah ini, daftar langkah awal hilang.', $setup['products'] ? [[route('kasir'), 'Buka Kasir']] : []],
    ];
@endphp

<section class="card mt-3.5 p-4">
    <h3 class="text-[13px] font-semibold text-slate-800">Langkah awal</h3>
    <ol class="mt-2 divide-y divide-slate-100">
        @foreach ($steps as [$done, $title, $hint, $links])
            <li class="flex flex-wrap items-center gap-x-3 gap-y-1.5 py-2.5">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold {{ $done ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                    @if ($done)<x-icon name="check" class="h-3.5 w-3.5" />@else{{ $loop->iteration }}@endif
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium {{ $done ? 'text-slate-500' : 'text-slate-800' }}">{{ $title }}@if ($done)<span class="sr-only"> (selesai)</span>@endif</p>
                    @unless ($done)<p class="text-[11px] text-slate-500">{{ $hint }}</p>@endunless
                </div>
                @unless ($done)
                    <div class="flex w-full gap-3 pl-9 sm:w-auto sm:pl-0">
                        @foreach ($links as [$url, $label])
                            <a href="{{ $url }}" class="text-xs font-semibold text-cyan-700 hover:underline">{{ $label }}</a>
                        @endforeach
                    </div>
                @endunless
            </li>
        @endforeach
    </ol>
</section>
