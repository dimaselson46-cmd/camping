CREATE DATABASE IF NOT EXISTS db_sewa_camping
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_sewa_camping;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS detail_penyewaan;
DROP TABLE IF EXISTS penyewaan;
DROP TABLE IF EXISTS alat;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE alat (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_alat VARCHAR(120) NOT NULL,
    jenis ENUM('tenda','tas','kompor','matras','lampu','lainnya') NOT NULL,
    kapasitas VARCHAR(60) NULL,
    stok_total INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_alat_kapasitas CHECK (
        (jenis IN ('tenda','tas') AND kapasitas IS NOT NULL AND kapasitas <> '')
        OR (jenis NOT IN ('tenda','tas') AND (kapasitas IS NULL OR kapasitas <> ''))
    )
) ENGINE=InnoDB;

CREATE TABLE penyewaan (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_penyewa VARCHAR(120) NOT NULL,
    no_hp VARCHAR(30) NOT NULL,
    tanggal_ambil DATE NOT NULL,
    tanggal_kembali DATE NOT NULL,
    tanggal_dikembalikan DATE NULL,
    status ENUM('Dipesan','Diambil','Kembali','Batal') NOT NULL DEFAULT 'Dipesan',
    catatan TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_penyewaan_tanggal_status (tanggal_kembali, status),
    INDEX idx_penyewaan_no_hp (no_hp),
    CONSTRAINT chk_tanggal_sewa CHECK (tanggal_kembali >= tanggal_ambil)
) ENGINE=InnoDB;

CREATE TABLE detail_penyewaan (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    penyewaan_id INT UNSIGNED NOT NULL,
    alat_id INT UNSIGNED NOT NULL,
    jumlah INT UNSIGNED NOT NULL,
    UNIQUE KEY uq_penyewaan_alat (penyewaan_id, alat_id),
    CONSTRAINT fk_detail_penyewaan FOREIGN KEY (penyewaan_id)
        REFERENCES penyewaan(id) ON DELETE RESTRICT,
    CONSTRAINT fk_detail_alat FOREIGN KEY (alat_id)
        REFERENCES alat(id) ON DELETE RESTRICT,
    CONSTRAINT chk_detail_jumlah CHECK (jumlah > 0)
) ENGINE=InnoDB;

-- Semua akun staf memakai password awal admin123; ganti password setelah instalasi.
INSERT INTO users (username, password_hash, nama) VALUES
('admin',   '$2y$10$AM1tn.iHzQqC8cXLLZTf3O7FRqqnFSxaqavsGyUJfq6Gd8l8ZujKG', 'Administrator'),
('petugas1','$2y$10$AM1tn.iHzQqC8cXLLZTf3O7FRqqnFSxaqavsGyUJfq6Gd8l8ZujKG', 'Petugas Satu'),
('petugas2','$2y$10$AM1tn.iHzQqC8cXLLZTf3O7FRqqnFSxaqavsGyUJfq6Gd8l8ZujKG', 'Petugas Dua'),
('petugas3','$2y$10$AM1tn.iHzQqC8cXLLZTf3O7FRqqnFSxaqavsGyUJfq6Gd8l8ZujKG', 'Petugas Tiga');

INSERT INTO alat (nama_alat, jenis, kapasitas, stok_total) VALUES
('Tenda Dome', 'tenda', '4 orang', 6),
('Tenda Ultralight', 'tenda', '2 orang', 4),
('Carrier', 'tas', '60 liter', 10),
('Kompor Portable', 'kompor', NULL, 8),
('Matras Lipat', 'matras', NULL, 15),
('Lampu Camping', 'lampu', NULL, 12),
('Sleeping Bag', 'lainnya', NULL, 10),
('Nesting Set', 'lainnya', NULL, 5);

-- Dua contoh pertama menunjukkan transaksi terlambat dan aktif (gunakan tanggal relatif).
INSERT INTO penyewaan
    (nama_penyewa, no_hp, tanggal_ambil, tanggal_kembali, tanggal_dikembalikan, status, catatan)
VALUES
('Andi Pratama', '081234567801', DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL, 'Diambil', 'Contoh terlambat, belum dikembalikan'),
('Budi Santoso', '081234567802', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 3 DAY), NULL, 'Dipesan', 'Pesanan akhir pekan'),
('Citra Lestari', '081234567803', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY), NULL, 'Diambil', 'Sedang digunakan'),
('Dewi Anggraini', '081234567804', DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 7 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'Kembali', 'Contoh dikembalikan terlambat'),
('Eko Saputra', '081234567805', DATE_SUB(CURDATE(), INTERVAL 4 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL, 'Batal', 'Dibatalkan pelanggan');

INSERT INTO detail_penyewaan (penyewaan_id, alat_id, jumlah) VALUES
(1, 1, 1), (1, 3, 1),
(2, 1, 2), (2, 4, 1),
(3, 2, 1), (3, 5, 2),
(4, 1, 1), (4, 6, 2),
(5, 3, 2);
