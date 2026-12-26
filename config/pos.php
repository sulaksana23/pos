<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Pajak default (PPN)
    |--------------------------------------------------------------------------
    |
    | Persentase pajak awal yang dipakai di layar kasir. Kasir masih bisa
    | mengubahnya per transaksi. Isi 0 untuk menonaktifkan pajak default.
    |
    */
    'tax_rate' => (float) env('POS_TAX_RATE', 0),

    /*
    |--------------------------------------------------------------------------
    | Zona waktu toko
    |--------------------------------------------------------------------------
    |
    | Dipakai sampai admin memilih zona di menu Pengaturan. Database selalu
    | menyimpan UTC.
    |
    */
    'timezone' => env('POS_TIMEZONE', 'Asia/Makassar'),

    /*
    |--------------------------------------------------------------------------
    | Pendaftaran akun publik
    |--------------------------------------------------------------------------
    |
    | Secara default halaman daftar hanya terbuka saat belum ada pengguna sama
    | sekali (pengguna pertama otomatis menjadi admin). Setelah itu akun baru
    | dibuat admin lewat menu Pengguna. Isi true untuk membuka pendaftaran
    | kasir secara publik.
    |
    */
    'allow_registration' => (bool) env('POS_ALLOW_REGISTRATION', false),

    /*
    |--------------------------------------------------------------------------
    | Backup otomatis
    |--------------------------------------------------------------------------
    |
    | Jam backup harian (format HH:MM, jam toko) dan jumlah file backup terbaru yang
    | disimpan di storage/app/backups. Jalankan scheduler (php artisan
    | schedule:work) atau service "scheduler" di docker-compose.
    |
    */
    'backup_time' => env('POS_BACKUP_TIME', '23:30'),

    'backup_keep' => (int) env('POS_BACKUP_KEEP', 14),

    'backup_path' => env('POS_BACKUP_PATH', storage_path('app/backups')),
];
