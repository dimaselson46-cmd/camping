<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('GET');
require_auth();
$phone = trim((string) ($_GET['no_hp'] ?? ''));
if ($phone === '') {
    respond(['success' => false, 'message' => 'Parameter no_hp wajib diisi.'], 422);
}
$pdo = db();
$stmt = $pdo->prepare(
    "SELECT p.id, p.nama_penyewa, p.no_hp, p.tanggal_ambil, p.tanggal_kembali, p.tanggal_dikembalikan, p.status, p.catatan,
            CASE WHEN p.tanggal_dikembalikan > p.tanggal_kembali THEN 1 ELSE 0 END AS terlambat,
            GROUP_CONCAT(CONCAT(a.nama_alat, ' x', d.jumlah) ORDER BY a.nama_alat SEPARATOR ', ') AS items
     FROM penyewaan p
     LEFT JOIN detail_penyewaan d ON d.penyewaan_id = p.id
     LEFT JOIN alat a ON a.id = d.alat_id
     WHERE p.no_hp = :no_hp
     GROUP BY p.id
     ORDER BY p.created_at DESC, p.id DESC"
);
$stmt->execute(['no_hp' => $phone]);
$rentals = $stmt->fetchAll();
$summaryStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_transaksi,
            COALESCE(SUM(status = 'Batal'), 0) AS total_batal,
            COALESCE(SUM(status = 'Kembali' AND tanggal_dikembalikan > tanggal_kembali), 0) AS total_terlambat
     FROM penyewaan WHERE no_hp = :no_hp"
);
$summaryStmt->execute(['no_hp' => $phone]);
respond(['success' => true, 'data' => ['ringkasan' => $summaryStmt->fetch(), 'riwayat' => $rentals]]);
