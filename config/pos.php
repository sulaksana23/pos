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
];
