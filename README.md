# BookRent API

Backend REST API untuk aplikasi **BookRent**, yaitu aplikasi peminjaman dan pengembalian buku digital.
Dibuat dengan **Laravel 12**, **MySQL**, dan **Laravel Sanctum** sebagai bagian dari Mini Project Mobile Programming 2026 (Kelompok 2, Sesi 13: Implementasi Backend dan Pengujian).
API ini nantinya dipakai oleh aplikasi frontend Flutter.

| Anggota | NIM | Peran |
|---|---|---|
| Ahmad Mofidur Robbiyal Aqla | 2495114006 | Ketua |
| Fadli Hasan | 2495114035 | Anggota |
| M Zakki Asshidiqi | 2495114054 | Anggota |

Dosen pengampu: Edwin Hari Agus Prastyo, S.Kom., M.Kom.
Program Studi S1 Teknik Informatika, Fakultas Teknologi Informasi, Universitas Hasyim Asy'ari Tebuireng Jombang.

---

## Teknologi

- PHP 8.4, Laravel 12
- MySQL 8 (database `bookrent_db`)
- Laravel Sanctum (token Bearer untuk aplikasi mobile)
- Eloquent ORM, API Resource, Form Validation
- PHPUnit (feature test) dan Postman / Newman (pengujian endpoint)

## Target Backend Sesi 13 (Kelompok 2) yang sudah diimplementasikan

| No | Target | Endpoint utama |
|---|---|---|
| 1 | API Register, Login, dan Logout | `POST /api/register`, `POST /api/login`, `POST /api/logout`, `GET /api/me` |
| 2 | API Dashboard Perpustakaan | `GET /api/dashboard` (isi berbeda untuk Admin dan User) |
| 3 | API Kategori dan Data Buku | `GET/POST/PUT/DELETE /api/categories`, `GET /api/books` |
| 4 | API CRUD Buku dan Upload Gambar | `POST/PUT/DELETE /api/books`, `POST /api/books/{id}/cover` |
| 5 | API Search, Filter, dan Detail Buku | `GET /api/books?search=&category_id=&available=&year=&sort=`, `GET /api/books/{id}` |
| 6 | API Pengajuan Peminjaman Buku | `POST /api/loans`, `GET /api/loans`, `PATCH /api/loans/{id}/cancel` |
| 7 | API Persetujuan dan Penolakan Peminjaman | `PATCH /api/loans/{id}/approve`, `PATCH /api/loans/{id}/reject` |
| 8 | API Pengembalian dan Status Peminjaman | `PATCH /api/loans/{id}/pickup`, `POST /api/loans/{id}/return`, `PATCH /api/loans/{id}/pay-fine` |
| 9 | API Notifikasi dan Riwayat Peminjaman | `GET /api/notifications`, `PATCH /api/notifications/{id}/read`, `GET /api/history` |
| 10 | API Profil Pengguna | `GET/PUT /api/profile`, `POST /api/profile/photo`, `PUT /api/profile/password` |

## Struktur Database

Enam tabel dasar sesuai rancangan ERD (ditambah tabel bawaan Laravel seperti `personal_access_tokens`):

| Tabel | Fungsi | Relasi |
|---|---|---|
| `users` | Akun Admin dan User (anggota) | 1:N ke `transactions` (peminjam & admin pemroses), 1:N ke `notifications` |
| `categories` | Kategori buku | 1:N ke `items` |
| `items` | Data buku, stok total, stok tersedia, sampul | N:1 ke `categories`, 1:N ke `transaction_details` |
| `transactions` | Pengajuan peminjaman beserta status, tanggal, denda | N:1 ke `users`, 1:N ke `transaction_details` |
| `transaction_details` | Rincian buku per transaksi, kondisi saat kembali, denda per buku | N:1 ke `transactions` dan `items` |
| `notifications` | Notifikasi untuk pengguna | N:1 ke `users` dan `transactions` |

Siklus status peminjaman: `pending → approved → borrowed → returned`, dengan cabang `rejected`, `cancelled`, dan `overdue`.

Aturan bisnis utama:

- maksimal **3 buku** aktif per anggota;
- lama pinjam **7 hari** sejak buku diambil;
- buku yang disetujui harus diambil dalam **2 hari**, jika tidak otomatis dibatalkan;
- denda keterlambatan **Rp1.000 per hari per buku**, ditambah denda kerusakan/kehilangan yang diisi admin;
- anggota yang masih punya pinjaman terlambat atau denda belum lunas tidak dapat mengajukan pinjaman baru.

## Instalasi

```bash
git clone https://github.com/RequimeOfficial/Mobile-Programing-sesi-13.git
cd Mobile-Programing-sesi-13
composer install
cp .env.example .env
php artisan key:generate
```

Buat database MySQL bernama `bookrent_db`, sesuaikan `DB_USERNAME`/`DB_PASSWORD` di `.env`, lalu:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

API dapat diakses di `http://127.0.0.1:8000/api`.

### Akun demo (dari seeder)

| Role | Email | Password |
|---|---|---|
| Admin | admin@bookrent.test | Admin@2026 |
| User | anggota@bookrent.test | User@2026 |
| User | siti@bookrent.test | User@2026 |
| User | budi@bookrent.test | User@2026 |

Seeder juga mengisi 6 kategori, 14 buku, dan contoh transaksi berstatus `returned`, `borrowed`, `rejected`, dan `pending`.

## Format Respons

Semua respons berbentuk JSON dengan format yang seragam.

```json
{
  "success": true,
  "message": "Daftar buku berhasil dimuat.",
  "data": [ ... ],
  "meta": { "current_page": 1, "per_page": 15, "total": 14, "last_page": 1 }
}
```

Respons gagal:

```json
{ "success": false, "message": "Data yang dikirim tidak valid.", "errors": { "email": ["..."] } }
```

| Kode | Arti |
|---|---|
| 200 / 201 | Berhasil / data dibuat |
| 401 | Belum login atau token tidak valid |
| 403 | Role tidak memiliki akses |
| 404 | Data tidak ditemukan |
| 409 | Data sedang dipakai (mis. buku sedang dipinjam) |
| 422 | Validasi gagal atau melanggar aturan bisnis |

Endpoint yang membutuhkan login memakai header `Authorization: Bearer {token}`.

## Daftar Endpoint

| Method | Endpoint | Akses | Keterangan |
|---|---|---|---|
| POST | `/api/register` | Publik | Registrasi anggota |
| POST | `/api/login` | Publik | Login, mendapatkan token |
| POST | `/api/logout` | Login | Hapus token aktif |
| GET | `/api/me` | Login | Data pengguna yang sedang login |
| GET | `/api/dashboard` | Login | Ringkasan sesuai role |
| GET | `/api/categories` | Login | Daftar kategori + jumlah buku |
| GET | `/api/categories/{id}` | Login | Detail kategori |
| POST | `/api/categories` | Admin | Tambah kategori |
| PUT | `/api/categories/{id}` | Admin | Ubah kategori |
| DELETE | `/api/categories/{id}` | Admin | Hapus kategori (ditolak bila masih ada buku) |
| GET | `/api/books` | Login | Katalog, pencarian, filter, urutan, pagination |
| GET | `/api/books/{id}` | Login | Detail buku |
| POST | `/api/books` | Admin | Tambah buku (boleh multipart dengan field `cover`) |
| PUT | `/api/books/{id}` | Admin | Ubah buku (stok tersedia disesuaikan otomatis) |
| POST | `/api/books/{id}/cover` | Admin | Upload gambar sampul (multipart, field `cover`) |
| DELETE | `/api/books/{id}` | Admin | Hapus buku (soft delete, ditolak bila sedang dipinjam) |
| GET | `/api/loans` | Login | Daftar peminjaman (User: milik sendiri, Admin: semua) |
| GET | `/api/loans/{id}` | Login | Detail peminjaman |
| POST | `/api/loans` | User | Ajukan peminjaman `{ "book_ids": [1,2], "notes": "" }` |
| PATCH | `/api/loans/{id}/cancel` | User | Batalkan pengajuan yang masih pending |
| PATCH | `/api/loans/{id}/approve` | Admin | Setujui pengajuan |
| PATCH | `/api/loans/{id}/reject` | Admin | Tolak pengajuan `{ "reason": "..." }` |
| PATCH | `/api/loans/{id}/pickup` | Admin | Konfirmasi buku diambil (jatuh tempo +7 hari) |
| POST | `/api/loans/{id}/return` | Admin | Catat pengembalian & kondisi buku |
| PATCH | `/api/loans/{id}/pay-fine` | Admin | Konfirmasi pembayaran denda |
| GET | `/api/history` | Login | Riwayat peminjaman selesai |
| GET | `/api/notifications` | Login | Daftar notifikasi (`?unread=1`) |
| GET | `/api/notifications/unread-count` | Login | Jumlah notifikasi belum dibaca |
| PATCH | `/api/notifications/{id}/read` | Login | Tandai satu notifikasi dibaca |
| PATCH | `/api/notifications/read-all` | Login | Tandai semua dibaca |
| GET | `/api/profile` | Login | Lihat profil |
| PUT | `/api/profile` | Login | Ubah profil |
| POST | `/api/profile/photo` | Login | Upload foto profil (multipart, field `photo`) |
| PUT | `/api/profile/password` | Login | Ganti password |
| GET | `/api/users` | Admin | Daftar anggota |
| GET | `/api/users/{id}` | Admin | Detail anggota + ringkasan pinjaman |
| PATCH | `/api/users/{id}/toggle-active` | Admin | Aktifkan / nonaktifkan akun |

Contoh body pengembalian:

```json
{
  "items": [
    { "item_id": 1, "condition": "baik" },
    { "item_id": 3, "condition": "rusak", "damage_fine": 15000 }
  ]
}
```

## Pengecekan Harian (Scheduler)

Perintah `php artisan loans:check` dijadwalkan setiap hari pukul 00.05 untuk:

- mengubah pinjaman yang lewat jatuh tempo menjadi `overdue` dan mengirim notifikasi;
- membatalkan pengajuan `approved` yang tidak diambil lebih dari 2 hari (stok dikembalikan);
- mengirim pengingat H-1 sebelum jatuh tempo.

Di server, jalankan `php artisan schedule:work` (atau cron `schedule:run`).

## Pengujian

### Feature test (PHPUnit)

Test memakai database MySQL terpisah `bookrent_test` (lihat `phpunit.xml`).

```bash
php artisan test
```

Hasil terakhir: **42 test lulus (235 assertion)**, lihat [`docs/pengujian/hasil-phpunit.txt`](docs/pengujian/hasil-phpunit.txt).

### Postman / Newman

Koleksi ada di folder [`postman/`](postman):

- `BookRent-API.postman_collection.json` berisi 64 request dalam 10 folder sesuai target backend;
- `BookRent-Lokal.postman_environment.json` berisi `base_url = http://127.0.0.1:8000`;
- `files/` berisi gambar contoh untuk uji upload.

Import keduanya ke Postman, pilih environment **BookRent Lokal**, lalu jalankan *Run collection* secara berurutan pada database hasil `migrate:fresh --seed`. Token dan ID otomatis disimpan ke variabel koleksi.

Lewat terminal:

```bash
npx newman run postman/BookRent-API.postman_collection.json -e postman/BookRent-Lokal.postman_environment.json --working-dir postman
```

Hasil terakhir: **64 request, 155 assertion, 0 gagal**. Laporan HTML ada di [`docs/pengujian/laporan-newman.html`](docs/pengujian/laporan-newman.html) dan laporan lengkap di [`docs/Laporan-Pengujian-Backend-BookRent.pdf`](docs/Laporan-Pengujian-Backend-BookRent.pdf).

## Struktur Folder Penting

```
app/
  Http/Controllers/Api/   AuthController, DashboardController, CategoryController, BookController,
                          LoanController, HistoryController, NotificationController, ProfileController, UserController
  Http/Middleware/        EnsureUserRole (role:admin / role:user), ForceJsonResponse
  Http/Resources/         Format JSON (User, Category, Book, Loan, Notification)
  Models/                 User, Category, Item, Transaction, TransactionDetail, Notification
  Services/               LoanService (aturan peminjaman), NotificationService
database/migrations/      Struktur 6 tabel
database/seeders/         Data awal & akun demo
routes/api.php            Seluruh endpoint
tests/Feature/            Feature test
postman/                  Koleksi & environment Postman
docs/                     Laporan hasil pengujian
```
