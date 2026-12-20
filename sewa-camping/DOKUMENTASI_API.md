# Sistem Penyewaan Alat Camping

Aplikasi Native PHP + MySQL dengan REST API JSON dan antarmuka HTML/CSS/JavaScript. Dirancang untuk Laragon dan PHP 8.1+ dengan ekstensi PDO MySQL serta cURL (untuk fitur AI).

## Instalasi di Laragon

1. Salin folder proyek ini ke `C:\laragon\www\sewa-camping`.
2. Jalankan Apache dan MySQL melalui Laragon.
3. Buka phpMyAdmin atau HeidiSQL, lalu impor `database.sql`. Skrip membuat database `db_sewa_camping` dengan charset `utf8mb4` serta mengisi data demo.
4. Sesuaikan koneksi MySQL di `config/database.php` bila berbeda dari nilai default Laragon (`root`, password kosong).
5. `config/secrets.php` berisi konfigurasi OmniRoute lokal dan sudah dikecualikan dari Git. Untuk lingkungan lain, salin `config/secrets.example.php` ke nama tersebut dan isi kredensial secara lokal. Jangan masukkan kredensial ke JavaScript atau repositori.
6. Akses `http://localhost/sewa-camping/`. Login demo: `admin`, `petugas1`, `petugas2`, atau `petugas3`; password awal semua akun adalah `admin123`.

Data staf demo hanya untuk ujian/lokal. Ganti kata sandi sebelum digunakan di lingkungan nyata.

## Struktur tabel

- **users**: akun petugas (`username`, `password_hash`, nama); hanya petugas internal dapat login.
- **alat**: inventaris (`nama_alat`, jenis, kapasitas opsional/tergantung jenis, stok_total).
- **penyewaan**: identitas penyewa, nomor HP, rentang tanggal, tanggal pengembalian aktual, status (`Dipesan`, `Diambil`, `Kembali`, `Batal`), catatan dan waktu transaksi.
- **detail_penyewaan**: item alat dan jumlah untuk transaksi. Relasi menggunakan foreign key dan transaksi berstatus batal tetap disimpan.

Pengecekan stok memakai rentang beririsan (`tanggal_ambil <= tanggal_kembali_baru` dan `tanggal_kembali >= tanggal_ambil_baru`) dan hanya menghitung status `Dipesan`/`Diambil`. Pembuatan transaksi memvalidasi ketersediaan lagi dalam transaksi database.

## Format umum API

Semua endpoint menerima dan mengembalikan JSON; sesi login PHP dipakai untuk autentikasi. Endpoint selain login membutuhkan sesi petugas aktif. Kesalahan mengembalikan `{"success":false,"message":"..."}` dengan HTTP status yang sesuai.

### `POST api/login.php`

Login petugas menggunakan session.

Request:
```json
{"username":"admin","password":"admin123"}
```
Response:
```json
{"success":true,"data":{"id":1,"username":"admin","nama":"Administrator"}}
```

### `POST api/logout.php`

Menghapus sesi petugas.

Request:
```json
{}
```
Response:
```json
{"success":true,"message":"Anda sudah logout."}
```

### `GET api/alat.php`

Mengambil inventaris dan stok total. Untuk memeriksa ketersediaan pada periode, kirim dua query parameter:
`api/alat.php?tanggal_ambil=2026-12-25&tanggal_kembali=2026-12-27`.

Response (dengan rentang tanggal):
```json
{"success":true,"data":[{"id":1,"nama_alat":"Tenda Dome","jenis":"tenda","kapasitas":"4 orang","stok_total":6,"stok_tersedia":4}]}
```

### `POST api/alat.php`

Menambahkan alat. Kapasitas diwajibkan untuk `tenda` dan `tas`.

Request:
```json
{"nama_alat":"Tenda Keluarga","jenis":"tenda","kapasitas":"4 orang","stok_total":3}
```
Response:
```json
{"success":true,"message":"Alat berhasil ditambahkan.","data":{"id":9}}
```

### `GET api/sewa.php`

Daftar pantauan hanya berisi status `Dipesan`/`Diambil`; transaksi terlambat diurutkan dahulu, lalu tanggal kembali terdekat.

Response:
```json
{"success":true,"data":[{"id":1,"nama_penyewa":"Andi Pratama","no_hp":"081234567801","tanggal_ambil":"2026-12-15","tanggal_kembali":"2026-12-18","status":"Diambil","terlambat":1,"items":"Tenda Dome x1"}]}
```

### `POST api/sewa.php`

Menyimpan transaksi dan item. `items` wajib berisi sedikitnya satu alat. Stok diperiksa ulang secara transaksional; jika stok tidak mencukupi, API mengembalikan HTTP `409`.

Request:
```json
{"nama_penyewa":"Sari","no_hp":"081234567899","tanggal_ambil":"2026-12-25","tanggal_kembali":"2026-12-27","catatan":"Akhir pekan","items":[{"alat_id":1,"jumlah":2},{"alat_id":4,"jumlah":1}]}
```
Response:
```json
{"success":true,"message":"Transaksi penyewaan berhasil disimpan.","data":{"id":6}}
```

### `PUT api/sewa_status.php`

Mengubah status tanpa menghapus transaksi. Perubahan yang didukung: `Dipesan → Diambil/Batal` serta `Diambil → Kembali/Batal`.

Request:
```json
{"id":2,"status":"Diambil"}
```
Response:
```json
{"success":true,"message":"Status transaksi diperbarui menjadi Diambil."}
```

### `GET api/riwayat.php?no_hp=081234567801`

Mengambil semua transaksi nomor HP tersebut, ringkasan total pembatalan, serta total transaksi yang tanggal pengembalian aktualnya melewati tanggal kembali yang dijadwalkan.

Response:
```json
{"success":true,"data":{"ringkasan":{"total_transaksi":2,"total_batal":1,"total_terlambat":1},"riwayat":[{"id":1,"nama_penyewa":"Andi Pratama","no_hp":"081234567801","tanggal_ambil":"2026-12-15","tanggal_kembali":"2026-12-18","status":"Kembali","terlambat":1,"items":"Tenda Dome x1","catatan":null}]}}
```

### `POST api/ai_rekomendasi.php`

Mengirim kebutuhan pelanggan dan tanggal sewa ke OmniRoute dari backend. Hanya inventaris dengan stok pada rentang tanggal yang dikirim. Respons model diverifikasi terhadap inventaris dan batas stok sebelum diteruskan ke frontend. Bila timeout (12 detik), konfigurasi/API gagal atau JSON tidak valid, API mengembalikan `success:false` dengan pesan diagnostik yang tidak mengungkap API key; rincian teknis dicatat pada PHP error log. Hasil rekomendasi dapat diubah di keranjang sebelum transaksi dibuat.

Request:
```json
{"kebutuhan":"4 orang, dua malam, cuaca hujan dan medan dingin","tanggal_ambil":"2026-12-25","tanggal_kembali":"2026-12-27"}
```
Response:
```json
{"success":true,"data":{"rekomendasi":[{"alat_id":1,"nama_alat":"Tenda Dome","jumlah":1,"alasan":"Ruang untuk empat orang","stok_tersedia":4}],"catatan":"Sesuaikan perlengkapan dengan arahan pemandu."}}
```

Kredensial AI tidak pernah dikirim ke browser. Prompt melarang AI menilai atau memastikan keamanan jalur; penilaian tersebut wewenang pemandu.

## Catatan aturan bisnis

- Penyewa tidak memiliki akun; pencarian riwayat dilakukan staf berdasarkan nomor HP.
- Pembatalan mengubah status transaksi menjadi `Batal`; baris dan detailnya tidak dihapus. Status tersebut tidak lagi mengurangi stok.
- Tidak ada fitur DP/pembayaran online atau peta jalur pendakian.
- Password akun demo memakai `password_hash` bcrypt dan diverifikasi dengan `password_verify`.
