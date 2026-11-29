<?php

use App\Services\LoanService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 | Pengecekan harian peminjaman:
 | - borrowed yang lewat jatuh tempo  -> overdue + notifikasi
 | - approved yang tidak diambil 2 hari -> cancelled + stok dikembalikan
 | - pengingat H-1 jatuh tempo
 */
Artisan::command('loans:check', function (LoanService $loans) {
    $result = $loans->dailyCheck();
    $this->info("Terlambat: {$result['overdue']}, dibatalkan otomatis: {$result['expired']}, pengingat H-1: {$result['reminded']}");
})->purpose('Cek status peminjaman harian (overdue, batas ambil, pengingat)');

Schedule::command('loans:check')->dailyAt('00:05');
