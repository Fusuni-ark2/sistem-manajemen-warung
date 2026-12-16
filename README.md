# TOKO GUMAI BERLIAN — XAMPP + PHP + JSON

Versi ini mengubah prototype statis menjadi aplikasi web yang berkomunikasi dengan backend PHP melalui HTTP API. Data disimpan ke `data/database.json` di server lokal, bukan lagi hanya di LocalStorage browser.

## 1. Instalasi di XAMPP (Windows)

1. Pastikan XAMPP sudah terpasang.
2. Salin seluruh folder `TOKO_GUMAI_BERLIAN_XAMPP` ke:
   `C:\xampp\htdocs\`
3. Jalankan **Apache** dari XAMPP Control Panel.
4. Buka Chrome dan akses:
   `http://localhost/TOKO_GUMAI_BERLIAN_XAMPP/`
5. Login sebagai Admin atau Owner. Login masih simulasi untuk prototype.

> Jangan membuka `index.html` dengan double-click atau alamat `file:///...`. API PHP hanya berjalan melalui Apache/XAMPP.

## 2. Cara kerja komunikasi jaringan

- Frontend: `index.html` (HTML, CSS, JavaScript).
- Backend: `api/db.php` (PHP).
- Database: `data/database.json`.
- `GET api/db.php`: frontend mengambil database dari server.
- `POST api/db.php`: frontend mengirim snapshot terbaru untuk disimpan.
- Tab Network browser akan menampilkan request ke `api/db.php`.

Saat pertama dijalankan, jika `database.json` belum ada, data contoh di frontend akan disimpan ke server saat aplikasi melakukan render pertama.

## 3. Uji koneksi API

Buka:
`http://localhost/TOKO_GUMAI_BERLIAN_XAMPP/api/db.php`

Jika database belum dibuat, hasilnya kurang lebih:
```json
{"ok":true,"exists":false,"data":null}
```

Setelah aplikasi dibuka, file `data/database.json` akan dibuat otomatis.

## 4. Pengujian

1. Login sebagai Admin.
2. Buat transaksi dari Kasir / POS.
3. Periksa `data/database.json` — transaksi harus masuk ke array `sales`.
4. Catat pembelian/restock supplier.
5. Periksa array `purchases` dan stok di `products`.
6. Refresh browser, data seharusnya tetap ada.
7. Login sebagai Owner di browser/perangkat yang sama dan periksa data yang sama.
8. Buka DevTools → Network → Fetch/XHR, lalu perhatikan request `db.php`.

## 5. Struktur folder

```text
TOKO_GUMAI_BERLIAN_XAMPP/
├── index.html
├── api/
│   ├── db.php
│   └── .htaccess
├── data/
│   └── .htaccess
└── README.md
```

## 6. Catatan teknis dan batasan

- Ini prototype lokal. Login Admin/Owner belum memiliki autentikasi server yang aman.
- Endpoint saat ini menerima snapshot database penuh dari browser. Jangan publikasikan ke internet.
- PHP menggunakan file lock untuk mengurangi risiko dua request menulis bersamaan, tetapi strategi snapshot penuh masih dapat menyebabkan perubahan terakhir menimpa perubahan lain pada akses multi-user bersamaan.
- Untuk LAN, gunakan satu komputer sebagai server XAMPP dan akses dari perangkat lain melalui IP lokal server, misalnya `http://192.168.1.10/TOKO_GUMAI_BERLIAN_XAMPP/`. Pastikan firewall mengizinkan Apache pada jaringan privat.
- Untuk operasional toko sungguhan dan banyak pengguna, migrasikan ke endpoint per transaksi dan database SQLite/MySQL dengan transaksi atomik.
- Folder `data` dilindungi `.htaccess` agar file JSON tidak dapat dibaca langsung melalui URL. Backup tetap bisa dilakukan melalui tombol aplikasi.


## Initial Setup dan Go-Live

Menu **Initial Setup** hanya tersedia untuk Owner. Sebelum persiapan dijalankan, pastikan backup development sudah disimpan di luar folder aplikasi.

1. Pilih **Initial Setup → Mulai Persiapan Awal**.
2. Server membuat arsip `database.json`, `audit.json`, dan `users.json` di `data/backups/` sebelum mengubah database aktif.
3. Data transaksi, pembelian, pengeluaran, dan aktivitas lokal uji coba dikosongkan. Master barang, kategori, supplier, akun, dan stok dipertahankan.
4. Audit Log lama diarsipkan; Audit Log aktif dimulai dari catatan persiapan.
5. Periksa data master dan sesuaikan stok melalui **Data Barang** berdasarkan hitung fisik.
6. Setelah semua benar, ketik `AKTIFKAN TOKO` dan aktifkan Go-Live. Menu Initial Setup kemudian terkunci.

Status setup disimpan pada `data/setup_state.json`. Jangan menghapus atau mengubah file ini secara manual. Folder backup berada di dalam direktori `data` yang dibatasi oleh aturan akses `.htaccess`.

**Catatan:** sistem masih menggunakan penyimpanan JSON dan cocok untuk prototipe/penggunaan lokal terbatas. Untuk operasional bisnis yang kritis, rencanakan migrasi ke database relasional dan mekanisme backup terjadwal di luar server aplikasi.

ya di bantu AI juga sih hehe
