<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Layar dapur: semua pengguna aktif yang sudah login boleh mendengarkan.
 * Kanal publik self-order.{token} tidak memerlukan otorisasi.
 */
Broadcast::channel('kitchen', function (User $user): bool {
    return (bool) $user->active;
});
