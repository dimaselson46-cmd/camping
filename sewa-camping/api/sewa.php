<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_auth();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query(
        "SELECT p.id, p.nama_penyewa, p.no_hp, p.tanggal_ambil, p.tanggal_kembali, p.status, p.catatan,
                CASE WHEN p.tanggal_kembali < CURDATE() THEN 1 ELSE 0 END AS terlambat,
                GROUP_CONCAT(CONCAT(a.nama_alat, ' x', d.jumlah) ORDER BY a.nama_alat SEPARATOR ', ') AS items
         FROM penyewaan p
         LEFT JOIN detail_penyewaan d ON d.penyewaan_id = p.id
         LEFT JOIN alat a ON a.id = d.alat_id
         WHERE p.status IN ('Dipesan','Diambil')
         GROUP BY p.id
         ORDER BY (p.tanggal_kembali < CURDATE()) DESC, p.tanggal_kembali ASC, p.id ASC"
    );
    respond(['success' => true, 'data' => $stmt->fetchAll()]);
}

require_method('POST');
$input = json_input();
$name = trim((string) ($input['nama_penyewa'] ?? ''));
$phone = trim((string) ($input['no_hp'] ?? ''));
$items = $input['items'] ?? null;
validate_date_range($input['tanggal_ambil'] ?? null, $input['tanggal_kembali'] ?? null);
$pickup = $input['tanggal_ambil'];
$returned = $input['tanggal_kembali'];
if ($name === '' || $phone === '' || !is_array($items) || count($items) === 0) {
    respond(['success' => false, 'message' => 'Nama, nomor HP, dan minimal satu item wajib diisi.'], 422);
}

$quantities = [];
foreach ($items as $item) {
    $id = filter_var($item['alat_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($item['jumlah'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1 || $quantity === false || $quantity < 1) {
        respond(['success' => false, 'message' => 'Setiap item harus memiliki alat_id dan jumlah bilangan positif.'], 422);
    }
    $quantities[$id] = ($quantities[$id] ?? 0) + $quantity;
}

try {
    $pdo->beginTransaction();
    $ids = array_keys($quantities);
    sort($ids, SORT_NUMERIC);
    $lock = $pdo->prepare('SELECT id FROM alat WHERE id = :id FOR UPDATE');
    foreach ($ids as $id) {
        $lock->execute(['id' => $id]);
        if (!$lock->fetch()) {
            throw new DomainException("Alat dengan ID {$id} tidak ditemukan.");
        }
        $available = stock_for($pdo, $id, $pickup, $returned);
        if ($quantities[$id] > $available) {
            throw new DomainException("Stok alat ID {$id} tidak cukup. Stok tersedia: {$available}.");
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO penyewaan (nama_penyewa, no_hp, tanggal_ambil, tanggal_kembali, status, catatan)
         VALUES (:nama, :no_hp, :ambil, :kembali, \'Dipesan\', :catatan)'
    );
    $stmt->execute([
        'nama' => $name,
        'no_hp' => $phone,
        'ambil' => $pickup,
        'kembali' => $returned,
        'catatan' => trim((string) ($input['catatan'] ?? '')) ?: null,
    ]);
    $rentalId = (int) $pdo->lastInsertId();
    $detail = $pdo->prepare('INSERT INTO detail_penyewaan (penyewaan_id, alat_id, jumlah) VALUES (:sewa, :alat, :jumlah)');
    foreach ($quantities as $id => $quantity) {
        $detail->execute(['sewa' => $rentalId, 'alat' => $id, 'jumlah' => $quantity]);
    }
    $pdo->commit();
    respond(['success' => true, 'message' => 'Transaksi penyewaan berhasil disimpan.', 'data' => ['id' => $rentalId]], 201);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(['success' => false, 'message' => $exception->getMessage()], 409);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Create rental failed: ' . $exception->getMessage());
    respond(['success' => false, 'message' => 'Transaksi gagal disimpan.'], 500);
}
