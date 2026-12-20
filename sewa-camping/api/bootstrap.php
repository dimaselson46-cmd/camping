<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_input(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        respond(['success' => false, 'message' => 'Body harus berupa JSON yang valid.'], 400);
    }
    return $data;
}

function require_method(string ...$methods): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        respond(['success' => false, 'message' => 'Metode HTTP tidak diizinkan.'], 405);
    }
}

function require_auth(): void
{
    if (empty($_SESSION['user_id'])) {
        respond(['success' => false, 'message' => 'Silakan login sebagai petugas.'], 401);
    }
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $config = require __DIR__ . '/../config/database.php';
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['database'],
        $config['charset']
    );
    try {
        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $exception) {
        error_log('Database connection failed: ' . $exception->getMessage());
        respond(['success' => false, 'message' => 'Tidak dapat terhubung ke database. Periksa konfigurasi dan layanan MySQL.'], 500);
    }
    return $pdo;
}

function valid_date(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function validate_date_range(mixed $pickup, mixed $returned): void
{
    if (!is_string($pickup) || !is_string($returned) || !valid_date($pickup) || !valid_date($returned)) {
        respond(['success' => false, 'message' => 'Tanggal harus berformat YYYY-MM-DD.'], 422);
    }
    if ($returned < $pickup) {
        respond(['success' => false, 'message' => 'Tanggal kembali tidak boleh sebelum tanggal ambil.'], 422);
    }
}

function stock_for(PDO $pdo, int $alatId, string $pickup, string $returned): int
{
    $stmt = $pdo->prepare(
        "SELECT a.stok_total - COALESCE(SUM(CASE
            WHEN p.status IN ('Dipesan','Diambil') THEN d.jumlah ELSE 0 END), 0) AS stok_tersedia
         FROM alat a
         LEFT JOIN detail_penyewaan d ON d.alat_id = a.id
         LEFT JOIN penyewaan p ON p.id = d.penyewaan_id
           AND p.status IN ('Dipesan','Diambil')
           AND p.tanggal_ambil <= :returned
           AND p.tanggal_kembali >= :pickup
         WHERE a.id = :alat_id
         GROUP BY a.id, a.stok_total"
    );
    $stmt->execute(['pickup' => $pickup, 'returned' => $returned, 'alat_id' => $alatId]);
    $row = $stmt->fetch();
    return $row ? max(0, (int) $row['stok_tersedia']) : -1;
}

function available_inventory(PDO $pdo, string $pickup, string $returned): array
{
    $stmt = $pdo->query('SELECT id, nama_alat, jenis, kapasitas, stok_total FROM alat ORDER BY nama_alat');
    $inventory = [];
    foreach ($stmt->fetchAll() as $item) {
        $item['stok_tersedia'] = stock_for($pdo, (int) $item['id'], $pickup, $returned);
        $inventory[] = $item;
    }
    return $inventory;
}
