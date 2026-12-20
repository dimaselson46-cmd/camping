<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
$input = json_input();
$username = trim((string) ($input['username'] ?? ''));
$password = (string) ($input['password'] ?? '');
if ($username === '' || $password === '') {
    respond(['success' => false, 'message' => 'Username dan password wajib diisi.'], 422);
}

$stmt = db()->prepare('SELECT id, username, nama, password_hash FROM users WHERE username = :username LIMIT 1');
$stmt->execute(['username' => $username]);
$user = $stmt->fetch();
if (!$user || !password_verify($password, $user['password_hash'])) {
    respond(['success' => false, 'message' => 'Username atau password salah.'], 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['user_name'] = $user['nama'];
respond(['success' => true, 'data' => ['id' => (int) $user['id'], 'username' => $user['username'], 'nama' => $user['nama']]]);
