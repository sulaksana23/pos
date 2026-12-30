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
    | sekali (pengguna pertama otomatis menjadi superadmin). Setelah itu akun baru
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

    // Folder kedua untuk salinan setiap backup, misalnya disk lain. Kosong = tidak disalin.
    'backup_copy_path' => env('POS_BACKUP_COPY_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Laporan harian
    |--------------------------------------------------------------------------
    |
    | Jam kirim (HH:MM, jam toko) dan tujuannya. Isi alamat email dipisah koma,
    | dan/atau token bot Telegram beserta id chat-nya. Butuh scheduler.
    |
    */
    'report_time' => env('POS_REPORT_TIME', '21:00'),

    'report_emails' => env('POS_REPORT_EMAILS'),

    'telegram_bot_token' => env('POS_TELEGRAM_BOT_TOKEN'),

    'telegram_chat_id' => env('POS_TELEGRAM_CHAT_ID'),

    /*
    |--------------------------------------------------------------------------
    | QRIS otomatis (Midtrans)
    |--------------------------------------------------------------------------
    |
    | Isi server key agar kasir bisa membuat kode QRIS per transaksi. Tanpa
    | POS_MIDTRANS_PRODUCTION, yang dipakai sandbox Midtrans. Arahkan
    | Payment Notification URL ke https://domain-anda/api/midtrans/notification.
    |
    */
    'midtrans_server_key' => env('POS_MIDTRANS_SERVER_KEY'),

    'midtrans_production' => (bool) env('POS_MIDTRANS_PRODUCTION', false),
];
