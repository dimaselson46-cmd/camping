<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_auth();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $pickup = $_GET['tanggal_ambil'] ?? null;
    $returned = $_GET['tanggal_kembali'] ?? null;
    if ($pickup === null && $returned === null) {
        $stmt = $pdo->query('SELECT id, nama_alat, jenis, kapasitas, stok_total, stok_total AS stok_tersedia FROM alat ORDER BY nama_alat');
        respond(['success' => true, 'data' => $stmt->fetchAll()]);
    }
    validate_date_range($pickup, $returned);
    respond(['success' => true, 'data' => available_inventory($pdo, $pickup, $returned)]);
}

require_method('POST');
$input = json_input();
$name = trim((string) ($input['nama_alat'] ?? ''));
$type = (string) ($input['jenis'] ?? '');
$capacity = trim((string) ($input['kapasitas'] ?? ''));
$stock = filter_var($input['stok_total'] ?? null, FILTER_VALIDATE_INT);
$types = ['tenda', 'tas', 'kompor', 'matras', 'lampu', 'lainnya'];
if ($name === '' || !in_array($type, $types, true) || $stock === false || $stock < 0) {
    respond(['success' => false, 'message' => 'Nama, jenis, dan stok alat harus valid.'], 422);
}
if (in_array($type, ['tenda', 'tas'], true) && $capacity === '') {
    respond(['success' => false, 'message' => 'Kapasitas wajib diisi untuk tenda dan tas.'], 422);
}
$stmt = $pdo->prepare('INSERT INTO alat (nama_alat, jenis, kapasitas, stok_total) VALUES (:nama, :jenis, :kapasitas, :stok)');
$stmt->execute([
    'nama' => $name,
    'jenis' => $type,
    'kapasitas' => in_array($type, ['tenda', 'tas'], true) ? $capacity : null,
    'stok' => $stock,
]);
respond(['success' => true, 'message' => 'Alat berhasil ditambahkan.', 'data' => ['id' => (int) $pdo->lastInsertId()]], 201);
