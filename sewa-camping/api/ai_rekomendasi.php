<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
require_auth();
$input = json_input();
$story = trim((string) ($input['kebutuhan'] ?? ''));
validate_date_range($input['tanggal_ambil'] ?? null, $input['tanggal_kembali'] ?? null);
if ($story === '') {
    respond(['success' => false, 'message' => 'Ceritakan kebutuhan pelanggan terlebih dahulu.'], 422);
}

$pdo = db();
$inventory = array_values(array_filter(
    available_inventory($pdo, $input['tanggal_ambil'], $input['tanggal_kembali']),
    static fn (array $item): bool => (int) $item['stok_tersedia'] > 0
));
if (!$inventory) {
    respond(['success' => true, 'data' => ['rekomendasi' => [], 'catatan' => 'Tidak ada alat dengan stok tersedia pada rentang tanggal ini.']]);
}

$secretsPath = __DIR__ . '/../config/secrets.php';
if (!is_file($secretsPath)) {
    error_log('OmniRoute configuration file is missing.');
    respond(['success' => false, 'message' => 'File config/secrets.php tidak ditemukan pada proyek yang sedang dijalankan.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 503);
}
$secrets = require $secretsPath;
$apiKey = (string) ($secrets['OMNIROUTE_API_KEY'] ?? '');
$apiUrl = (string) ($secrets['OMNIROUTE_API_URL'] ?? '');
$model = (string) ($secrets['OMNIROUTE_MODEL'] ?? '');
if ($apiKey === '' || $apiUrl === '' || $model === '') {
    error_log('OmniRoute configuration is incomplete.');
    respond(['success' => false, 'message' => 'Konfigurasi OmniRoute belum lengkap. Periksa URL, API key, dan model di config/secrets.php.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 503);
}
if (!function_exists('curl_init')) {
    error_log('OmniRoute request unavailable: PHP cURL extension is disabled.');
    respond(['success' => false, 'message' => 'Ekstensi cURL PHP belum aktif. Aktifkan cURL pada PHP Laragon, lalu restart Apache.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 503);
}

$systemPrompt = 'Anda membantu petugas menyusun saran perlengkapan camping. Gunakan hanya alat_id dari inventaris tersedia yang diberikan; jumlah harus bilangan bulat positif dan tidak boleh melebihi stok_tersedia untuk alat tersebut. Balas hanya JSON valid berbentuk {"rekomendasi":[{"alat_id":1,"nama_alat":"...","jumlah":1,"alasan":"..."}],"catatan":"..."}. Jangan mengarang barang/inventaris. Dilarang keras menilai atau memastikan apakah jalur pendakian aman atau tidak aman; keselamatan jalur adalah wewenang pemandu.';
$payload = [
    'model' => $model,
    'temperature' => 0.3,
    'response_format' => ['type' => 'json_object'],
    'messages' => [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'user', 'content' => "Kebutuhan pelanggan: {$story}\nTanggal sewa: {$input['tanggal_ambil']} sampai {$input['tanggal_kembali']}.\nInventaris tersedia (gunakan data ini saja): " . json_encode($inventory, JSON_UNESCAPED_UNICODE)],
    ],
];

$curl = curl_init($apiUrl);
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
]);
$responseBody = curl_exec($curl);
$curlError = curl_error($curl);
$httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);
if ($responseBody === false) {
    error_log('OmniRoute connection failed: ' . ($curlError ?: 'unknown cURL error'));
    respond(['success' => false, 'message' => 'Koneksi ke OmniRoute gagal' . ($curlError !== '' ? ': ' . $curlError : '.') . ' Periksa internet dan koneksi HTTPS server.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 502);
}
if ($httpStatus < 200 || $httpStatus >= 300) {
    error_log("OmniRoute returned HTTP {$httpStatus}.");
    $hint = match ($httpStatus) {
        401, 403 => ' Periksa API key dan hak aksesnya.',
        404 => ' Periksa URL endpoint OmniRoute.',
        429 => ' Periksa kuota atau batas permintaan akun.',
        400 => ' Periksa nama model dan format permintaan.',
        default => '',
    };
    respond(['success' => false, 'message' => "OmniRoute menolak permintaan (HTTP {$httpStatus}).{$hint}", 'data' => ['rekomendasi' => [], 'catatan' => '']], 502);
}

$response = json_decode($responseBody, true);
$content = $response['choices'][0]['message']['content'] ?? null;
$recommendation = is_string($content) ? json_decode($content, true) : null;
if (!is_array($recommendation) || !isset($recommendation['rekomendasi'], $recommendation['catatan']) || !is_array($recommendation['rekomendasi'])) {
    error_log('OmniRoute returned an unexpected response format.');
    respond(['success' => false, 'message' => 'OmniRoute merespons, tetapi format sarannya tidak valid. Periksa model dan dukungan JSON pada layanan.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 502);
}
$byId = [];
foreach ($inventory as $item) {
    $byId[(int) $item['id']] = $item;
}
$totals = [];
$reasons = [];
foreach ($recommendation['rekomendasi'] as $entry) {
    if (!is_array($entry)) {
        error_log('OmniRoute recommendation item was not an object.');
        respond(['success' => false, 'message' => 'Format item rekomendasi dari OmniRoute tidak valid. Anda tetap dapat memilih alat manual.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 502);
    }
    $id = filter_var($entry['alat_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($entry['jumlah'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $quantity === false || $quantity < 1 || !isset($byId[$id])) {
        error_log('OmniRoute recommended an unknown item or invalid quantity.');
        respond(['success' => false, 'message' => 'Saran OmniRoute berisi alat atau jumlah yang tidak valid. Anda tetap dapat memilih alat manual.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 502);
    }
    $totals[$id] = ($totals[$id] ?? 0) + $quantity;
    $reasons[$id] = $reasons[$id] ?? trim((string) ($entry['alasan'] ?? ''));
}
$validated = [];
foreach ($totals as $id => $quantity) {
    if ($quantity > (int) $byId[$id]['stok_tersedia']) {
        error_log('OmniRoute recommendation exceeded available inventory.');
        respond(['success' => false, 'message' => 'Saran OmniRoute melebihi stok tersedia. Silakan pilih alat secara manual.', 'data' => ['rekomendasi' => [], 'catatan' => '']], 502);
    }
    $validated[] = [
        'alat_id' => (int) $id,
        'nama_alat' => $byId[$id]['nama_alat'],
        'jumlah' => $quantity,
        'alasan' => mb_substr($reasons[$id], 0, 500),
        'stok_tersedia' => (int) $byId[$id]['stok_tersedia'],
    ];
}
respond(['success' => true, 'data' => ['rekomendasi' => $validated, 'catatan' => mb_substr((string) $recommendation['catatan'], 0, 1000)]]);
