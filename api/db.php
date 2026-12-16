<?php

declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
// Cookie session konsisten untuk seluruh endpoint API.
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/audit_logger.php';
$sessionUser = $_SESSION['user'] ?? null;
function requireCsrfToken(): void
{
    $provided = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        respond(403, ['ok' => false, 'error' => 'Token keamanan tidak valid atau kedaluwarsa. Muat ulang halaman.']);
    }
}
$sessionRole = is_array($sessionUser) ? ($sessionUser['role'] ?? '') : '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$dataDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
$dbFile = $dataDir . DIRECTORY_SEPARATOR . 'database.json';
$lockFile = $dataDir . DIRECTORY_SEPARATOR . 'database.lock';
function respond(int $status, array $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function readCurrentDatabase(string $dbFile): array
{
    if (!is_file($dbFile)) return ['exists' => false, 'data' => null, 'revision' => 0];
    $raw = file_get_contents($dbFile);
    $decoded = json_decode($raw ?: '', true);
    if (!is_array($decoded)) respond(500, ['ok' => false, 'error' => 'File database.json rusak atau bukan JSON valid.']);
    return ['exists' => true, 'data' => $decoded, 'revision' => (int)($decoded['_revision'] ?? 0)];
}
if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) respond(500, ['ok' => false, 'error' => 'Folder data tidak dapat dibuat.']);
if ($method === 'GET') {
    if (!$sessionUser) respond(401, ['ok' => false, 'error' => 'Sesi login tidak ditemukan. Silakan login kembali.']);
    $lock = fopen($lockFile, 'c+');
    if (!$lock || !flock($lock, LOCK_SH)) respond(500, ['ok' => false, 'error' => 'Tidak dapat mengunci database untuk dibaca.']);
    $current = readCurrentDatabase($dbFile);
    flock($lock, LOCK_UN);
    fclose($lock);
    respond(200, ['ok' => true] + $current);
}
if ($method === 'POST') {
    if (!$sessionUser) respond(401, ['ok' => false, 'error' => 'Sesi login tidak ditemukan. Silakan login kembali.']);
    requireCsrfToken();
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 5 * 1024 * 1024) respond(413, ['ok' => false, 'error' => 'Data kosong atau melebihi batas 5 MB.']);
    $payload = json_decode($raw, true);
    if (!is_array($payload) || ($payload['schema'] ?? '') !== 'toko-gumai-berlian') respond(400, ['ok' => false, 'error' => 'Format JSON tidak dikenali.']);

    // Hak akses ditentukan oleh session PHP, bukan data role dari browser.
    if (!in_array($sessionRole, ['Admin', 'Owner'], true)) {
        respond(403, ['ok' => false, 'error' => 'Role tidak memiliki izin untuk menyimpan data.']);
    }

    $operation = (string)($payload['operation'] ?? 'save');
    if ($operation === 'import' && $sessionRole !== 'Owner') {
        respond(403, ['ok' => false, 'error' => 'Impor database hanya dapat dilakukan oleh Owner.']);
    }
    if (!in_array($operation, ['save', 'import'], true)) {
        respond(400, ['ok' => false, 'error' => 'Operasi database tidak dikenal.']);
    }

    $expected = (int)($payload['expectedRevision'] ?? -1);
    $required = ['products', 'categories', 'suppliers', 'expenses', 'admins', 'sales', 'purchases', 'activity'];
    foreach ($required as $key) if (!isset($payload[$key]) || !is_array($payload[$key])) respond(422, ['ok' => false, 'error' => 'Struktur data tidak lengkap: ' . $key]);
    $lock = fopen($lockFile, 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) respond(500, ['ok' => false, 'error' => 'Tidak dapat mengunci database untuk ditulis.']);
    $current = readCurrentDatabase($dbFile);
    if ($sessionRole === 'Admin' && $current['exists']) {
        $currentAdmins = $current['data']['admins'] ?? [];
        $incomingAdmins = $payload['admins'] ?? [];
        if ($incomingAdmins !== $currentAdmins) {
            flock($lock, LOCK_UN);
            fclose($lock);
            respond(403, ['ok' => false, 'error' => 'Admin tidak diizinkan mengubah data akun Admin.']);
        }
    }

    if ($expected !== $current['revision']) {
        flock($lock, LOCK_UN);
        fclose($lock);
        respond(409, ['ok' => false, 'conflict' => true, 'error' => 'Database sudah diperbarui oleh sesi lain. Muat ulang data terbaru sebelum mencoba lagi.', 'currentRevision' => $current['revision']]);
    }
    unset($payload['expectedRevision'], $payload['operation']);
    $newRevision = $current['revision'] + 1;
    $payload['_revision'] = $newRevision;
    $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        flock($lock, LOCK_UN);
        fclose($lock);
        respond(400, ['ok' => false, 'error' => 'Gagal mengubah data menjadi JSON.']);
    }
    $tmp = $dbFile . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, $dbFile)) {
        @unlink($tmp);
        flock($lock, LOCK_UN);
        fclose($lock);
        respond(500, ['ok' => false, 'error' => 'Gagal menulis database.json. Periksa izin folder data.']);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    appendAuditEvent($dataDir, $sessionUser, $operation === 'import' ? 'Impor database' : 'Penyimpanan data', $operation === 'import' ? 'database.json' : 'database.json · revisi ' . $newRevision);
    respond(200, ['ok' => true, 'message' => 'Database JSON berhasil disimpan.', 'revision' => $newRevision, 'savedAt' => date(DATE_ATOM)]);
}
header('Allow: GET, POST');
respond(405, ['ok' => false, 'error' => 'Method tidak didukung.']);
