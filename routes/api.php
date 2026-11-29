<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\HistoryController;
use App\Http\Controllers\Api\LoanController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| BookRent REST API  (prefix otomatis: /api)
|--------------------------------------------------------------------------
| Publik    : register, login
| Login     : header Authorization: Bearer {token}
| role:user : pengajuan & pembatalan peminjaman
| role:admin: kelola kategori, buku, anggota, dan proses transaksi
*/

Route::get('/', fn () => response()->json([
    'success' => true,
    'message' => 'BookRent API berjalan.',
    'data' => ['app' => 'BookRent', 'version' => '1.0.0'],
]));

// 1. Autentikasi
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // 2. Dashboard perpustakaan (isi menyesuaikan role)
    Route::get('/dashboard', DashboardController::class);

    // 3. Kategori & data buku (baca: semua role)
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{category}', [CategoryController::class, 'show']);
    Route::get('/books', [BookController::class, 'index']);          // search, filter
    Route::get('/books/{book}', [BookController::class, 'show']);    // detail

    // 6. Peminjaman (daftar & detail untuk semua role)
    Route::get('/loans', [LoanController::class, 'index']);
    Route::get('/loans/{loan}', [LoanController::class, 'show']);

    // 9. Notifikasi & riwayat
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id');
    Route::get('/history', HistoryController::class);

    // 10. Profil pengguna
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);

    // Khusus anggota (User)
    Route::middleware('role:user')->group(function () {
        Route::post('/loans', [LoanController::class, 'store']);
        Route::patch('/loans/{loan}/cancel', [LoanController::class, 'cancel']);
    });

    // Khusus Admin
    Route::middleware('role:admin')->group(function () {
        // 4. CRUD kategori & buku + upload gambar
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

        Route::post('/books', [BookController::class, 'store']);
        Route::put('/books/{book}', [BookController::class, 'update']);
        Route::post('/books/{book}/cover', [BookController::class, 'uploadCover']);
        Route::delete('/books/{book}', [BookController::class, 'destroy']);

        // 7–8. Persetujuan, penolakan, pengambilan, pengembalian, denda
        Route::patch('/loans/{loan}/approve', [LoanController::class, 'approve']);
        Route::patch('/loans/{loan}/reject', [LoanController::class, 'reject']);
        Route::patch('/loans/{loan}/pickup', [LoanController::class, 'pickup']);
        Route::post('/loans/{loan}/return', [LoanController::class, 'returnBooks']);
        Route::patch('/loans/{loan}/pay-fine', [LoanController::class, 'payFine']);

        // Master data anggota
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive']);
    });
});
