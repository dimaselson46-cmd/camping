<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('PUT');
require_auth();
$input = json_input();
$id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
$status = $input['status'] ?? '';
$allowed = ['Diambil', 'Kembali', 'Batal'];
if ($id === false || $id < 1 || !in_array($status, $allowed, true)) {
    respond(['success' => false, 'message' => 'ID atau status tidak valid.'], 422);
}
$pdo = db();
$stmt = $pdo->prepare('SELECT status FROM penyewaan WHERE id = :id FOR UPDATE');
$pdo->beginTransaction();
$stmt->execute(['id' => $id]);
$rental = $stmt->fetch();
if (!$rental) {
    $pdo->rollBack();
    respond(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
}
$current = $rental['status'];
$transitions = [
    'Dipesan' => ['Diambil', 'Batal'],
    'Diambil' => ['Kembali', 'Batal'],
];
if (!in_array($status, $transitions[$current] ?? [], true)) {
    $pdo->rollBack();
    respond(['success' => false, 'message' => "Perubahan status dari {$current} ke {$status} tidak diizinkan."], 409);
}
$update = $pdo->prepare(
    "UPDATE penyewaan
     SET status = :status, tanggal_dikembalikan = CASE WHEN :returned_status = 'Kembali' THEN CURDATE() ELSE tanggal_dikembalikan END
     WHERE id = :id"
);
$update->execute(['status' => $status, 'returned_status' => $status, 'id' => $id]);
$pdo->commit();
respond(['success' => true, 'message' => "Status transaksi diperbarui menjadi {$status}."]);
