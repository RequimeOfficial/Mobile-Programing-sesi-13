<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Data awal BookRent:
     *  - 1 admin  : admin@bookrent.test   / Admin@2026
     *  - 3 anggota: anggota@bookrent.test / User@2026 (juga siti@, budi@)
     *  - 6 kategori, 14 buku, dan beberapa contoh transaksi dengan status berbeda.
     */
    public function run(LoanService $loans): void
    {
        $admin = User::create([
            'name' => 'Admin Perpustakaan',
            'email' => 'admin@bookrent.test',
            'phone' => '081200000001',
            'password' => 'Admin@2026',
            'address' => 'Perpustakaan Kampus',
            'role' => User::ROLE_ADMIN,
        ]);

        $members = collect([
            ['Anggota Demo', 'anggota@bookrent.test', '081200000002'],
            ['Siti Rahmawati', 'siti@bookrent.test', '081200000003'],
            ['Budi Santoso', 'budi@bookrent.test', '081200000004'],
        ])->map(fn ($m) => User::create([
            'name' => $m[0],
            'email' => $m[1],
            'phone' => $m[2],
            'password' => 'User@2026',
            'address' => 'Jombang, Jawa Timur',
            'member_number' => User::generateMemberNumber(),
            'role' => User::ROLE_USER,
        ]));

        $categories = collect([
            ['Novel', 'Karya fiksi sastra Indonesia dan dunia.', 'book'],
            ['Teknologi & Pemrograman', 'Buku pemrograman, rekayasa perangkat lunak, dan teknologi.', 'code'],
            ['Sains', 'Ilmu pengetahuan alam dan populer.', 'science'],
            ['Sejarah', 'Sejarah Indonesia dan dunia.', 'history'],
            ['Agama', 'Kajian keislaman dan keagamaan.', 'mosque'],
            ['Pengembangan Diri', 'Motivasi, kebiasaan, dan produktivitas.', 'self'],
        ])->mapWithKeys(fn ($c) => [$c[0] => Category::create([
            'name' => $c[0], 'slug' => Str::slug($c[0]), 'description' => $c[1], 'icon' => $c[2],
        ])]);

        $books = [
            ['Novel', 'Laskar Pelangi', 'Andrea Hirata', 'Bentang Pustaka', 2005, 529, 5, 'Rak A-1'],
            ['Novel', 'Bumi Manusia', 'Pramoedya Ananta Toer', 'Lentera Dipantara', 2005, 535, 4, 'Rak A-1'],
            ['Novel', 'Negeri 5 Menara', 'Ahmad Fuadi', 'Gramedia Pustaka Utama', 2009, 423, 3, 'Rak A-2'],
            ['Novel', 'Cantik Itu Luka', 'Eka Kurniawan', 'Gramedia Pustaka Utama', 2015, 505, 2, 'Rak A-2'],
            ['Teknologi & Pemrograman', 'Clean Code', 'Robert C. Martin', 'Prentice Hall', 2008, 464, 3, 'Rak B-1'],
            ['Teknologi & Pemrograman', 'Laravel: Up & Running', 'Matt Stauffer', "O'Reilly Media", 2023, 554, 2, 'Rak B-1'],
            ['Teknologi & Pemrograman', 'Flutter in Action', 'Eric Windmill', 'Manning', 2020, 368, 2, 'Rak B-2'],
            ['Teknologi & Pemrograman', 'Algoritma dan Pemrograman', 'Rinaldi Munir', 'Informatika', 2016, 412, 1, 'Rak B-2'],
            ['Sains', 'A Brief History of Time', 'Stephen Hawking', 'Bantam Books', 1988, 256, 2, 'Rak C-1'],
            ['Sejarah', 'Sapiens', 'Yuval Noah Harari', 'Harper', 2015, 443, 3, 'Rak D-1'],
            ['Sejarah', 'Sejarah Indonesia Modern', 'M.C. Ricklefs', 'Serambi', 2008, 845, 1, 'Rak D-1'],
            ['Agama', 'Ihya Ulumuddin Jilid 1', 'Imam Al-Ghazali', 'Republika', 2011, 380, 2, 'Rak E-1'],
            ['Pengembangan Diri', 'Atomic Habits', 'James Clear', 'Avery', 2018, 320, 4, 'Rak F-1'],
            ['Pengembangan Diri', 'Filosofi Teras', 'Henry Manampiring', 'Penerbit Buku Kompas', 2018, 346, 0, 'Rak F-1'],
        ];
        $item = [];
        foreach ($books as $b) {
            $item[$b[1]] = Item::create([
                'category_id' => $categories[$b[0]]->id,
                'code' => Item::generateCode(),
                'title' => $b[1],
                'author' => $b[2],
                'publisher' => $b[3],
                'publish_year' => $b[4],
                'pages' => $b[5],
                'description' => "Buku \"{$b[1]}\" karya {$b[2]}.",
                'stock' => $b[6],
                'available_stock' => $b[6],
                'shelf_location' => $b[7],
            ]);
        }

        [$demo, $siti, $budi] = [$members[0], $members[1], $members[2]];

        // Riwayat: sudah dikembalikan
        $done = $loans->submit($demo, [$item['Laskar Pelangi']->id], 'Untuk tugas resensi.');
        $loans->approve($done, $admin);
        $loans->pickup($done->fresh());
        $loans->returnBooks($done->fresh());

        // Sedang dipinjam
        $active = $loans->submit($siti, [$item['Bumi Manusia']->id, $item['Clean Code']->id]);
        $loans->approve($active, $admin, 'Ambil di meja layanan lantai 1.');
        $loans->pickup($active->fresh());

        // Ditolak
        $rejected = $loans->submit($budi, [$item['Sapiens']->id]);
        $loans->reject($rejected, $admin, 'Kartu anggota belum diperpanjang.');

        // Menunggu persetujuan
        $loans->submit($demo, [$item['Atomic Habits']->id, $item['Negeri 5 Menara']->id], 'Mohon diproses.');
    }
}
