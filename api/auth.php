<?php

declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');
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
$dataDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
function out(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function readUsers(string $file): array
{
    if (!is_file($file)) out(500, ['ok' => false, 'error' => 'File akun pengguna tidak ditemukan.']);
    $v = json_decode((string)file_get_contents($file), true);
    if (!is_array($v)) out(500, ['ok' => false, 'error' => 'File akun pengguna tidak valid.']);
    return $v;
}
function writeUsers(string $file, array $users): void
{
    $json = json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($file . '.tmp', $json, LOCK_EX) === false || !rename($file . '.tmp', $file)) out(500, ['ok' => false, 'error' => 'Gagal menyimpan akun pengguna. Periksa izin folder data.']);
}
function textLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}
function ownerOnly(): void
{
    if (($_SESSION['user']['role'] ?? '') !== 'Owner') out(403, ['ok' => false, 'error' => 'Aksi ini hanya dapat dilakukan oleh Owner.']);
}
function cleanUser(string $username, array $u): array
{
    return ['username' => $username, 'name' => $u['name'] ?? $username, 'role' => $u['role'] ?? 'Admin', 'status' => $u['status'] ?? 'Aktif'];
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf_token'];
}
function requireCsrf(): void
{
    $provided = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        out(403, ['ok' => false, 'error' => 'Token keamanan tidak valid atau kedaluwarsa. Muat ulang halaman.']);
    }
}
$file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'users.json';
$action = $_GET['action'] ?? 'me';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($action === 'csrf' && $method === 'GET') {
    out(200, ['ok' => true, 'csrfToken' => csrfToken()]);
}
if ($action === 'login' && $method === 'POST') {
    requireCsrf();
    $b = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $username = strtolower(trim((string)($b['username'] ?? '')));
    $password = (string)($b['password'] ?? '');
    $users = readUsers($file);
    $u = $users[$username] ?? null;
    if (!$u || ($u['status'] ?? 'Aktif') !== 'Aktif' || !password_verify($password, (string)($u['hash'] ?? ''))) {
        appendAuditEvent($dataDir, ['username' => $username !== '' ? $username : 'unknown', 'name' => $username !== '' ? $username : 'Unknown', 'role' => 'Unknown'], 'Login gagal', 'Percobaan autentikasi');
        out(401, ['ok' => false, 'error' => 'Username atau password tidak sesuai, atau akun nonaktif.']);
    }
    session_regenerate_id(true);
    // Token CSRF dipertahankan pada session baru setelah login.
    $_SESSION['user'] = ['username' => $username, 'name' => $u['name'], 'role' => $u['role']];
    appendAuditEvent($dataDir, $_SESSION['user'], 'Login berhasil', 'Sesi autentikasi');
    out(200, ['ok' => true, 'user' => $_SESSION['user']]);
}
if ($action === 'logout') {
    if ($method !== 'POST') { header('Allow: POST'); out(405, ['ok' => false, 'error' => 'Logout wajib menggunakan POST.']); }
    requireCsrf();
    if (!empty($_SESSION['user'])) appendAuditEvent($dataDir, $_SESSION['user'], 'Logout', 'Sesi autentikasi');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    out(200, ['ok' => true]);
}
if ($action === 'me') {
    if (empty($_SESSION['user'])) out(401, ['ok' => false, 'authenticated' => false]);
    out(200, ['ok' => true, 'user' => $_SESSION['user']]);
}
if (str_starts_with($action, 'admin-')) {
    ownerOnly();
    requireCsrf();
    if ($method !== 'POST') out(405, ['ok' => false, 'error' => 'Gunakan POST.']);
    $b = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $users = readUsers($file);
    $username = strtolower(trim((string)($b['username'] ?? '')));
    if ($action === 'admin-list') {
        $rows = [];
        foreach ($users as $key => $u) {
            if (($u['role'] ?? '') === 'Admin') $rows[] = cleanUser((string)$key, $u);
        }
        out(200, ['ok' => true, 'users' => $rows]);
    }
    if ($action === 'admin-create') {
        $name = trim((string)($b['name'] ?? ''));
        $password = (string)($b['password'] ?? '');
        if (!preg_match('/^[a-z0-9._-]{4,30}$/', $username)) out(422, ['ok' => false, 'error' => 'Username 4–30 karakter: huruf kecil, angka, titik, garis bawah, atau minus.']);
        if (isset($users[$username])) out(409, ['ok' => false, 'error' => 'Username sudah digunakan.']);
        if (textLength($name) < 2 || textLength($name) > 60) out(422, ['ok' => false, 'error' => 'Nama harus 2–60 karakter.']);
        if (strlen($password) < 8) out(422, ['ok' => false, 'error' => 'Password awal minimal 8 karakter.']);
        $users[$username] = ['name' => $name, 'role' => 'Admin', 'status' => 'Aktif', 'hash' => password_hash($password, PASSWORD_DEFAULT)];
        writeUsers($file, $users);
        appendAuditEvent($dataDir, $_SESSION['user'], 'Membuat akun Admin', $username);
        out(201, ['ok' => true, 'user' => cleanUser($username, $users[$username])]);
    }
    if ($action === 'admin-update') {
        if (!isset($users[$username]) || ($users[$username]['role'] ?? '') !== 'Admin') out(404, ['ok' => false, 'error' => 'Akun Admin tidak ditemukan.']);
        $name = trim((string)($b['name'] ?? ''));
        if (textLength($name) < 2 || textLength($name) > 60) out(422, ['ok' => false, 'error' => 'Nama harus 2–60 karakter.']);
        $users[$username]['name'] = $name;
        writeUsers($file, $users);
        appendAuditEvent($dataDir, $_SESSION['user'], 'Mengubah data Admin', $username);
        out(200, ['ok' => true, 'user' => cleanUser($username, $users[$username])]);
    }
    if ($action === 'admin-status') {
        if (!isset($users[$username]) || ($users[$username]['role'] ?? '') !== 'Admin') out(404, ['ok' => false, 'error' => 'Akun Admin tidak ditemukan.']);
        $status = (string)($b['status'] ?? '');
        if (!in_array($status, ['Aktif', 'Nonaktif'], true)) out(422, ['ok' => false, 'error' => 'Status tidak valid.']);
        $users[$username]['status'] = $status;
        writeUsers($file, $users);
        appendAuditEvent($dataDir, $_SESSION['user'], $status === 'Aktif' ? 'Mengaktifkan akun Admin' : 'Menonaktifkan akun Admin', $username);
        out(200, ['ok' => true, 'user' => cleanUser($username, $users[$username])]);
    }
    if ($action === 'admin-reset-password') {
        if (!isset($users[$username]) || ($users[$username]['role'] ?? '') !== 'Admin') out(404, ['ok' => false, 'error' => 'Akun Admin tidak ditemukan.']);
        $password = (string)($b['password'] ?? '');
        if (strlen($password) < 8) out(422, ['ok' => false, 'error' => 'Password baru minimal 8 karakter.']);
        $users[$username]['hash'] = password_hash($password, PASSWORD_DEFAULT);
        writeUsers($file, $users);
        appendAuditEvent($dataDir, $_SESSION['user'], 'Reset password Admin', $username);
        out(200, ['ok' => true, 'message' => 'Password berhasil diperbarui.']);
    }
    out(400, ['ok' => false, 'error' => 'Aksi manajemen Admin tidak dikenal.']);
}
out(405, ['ok' => false, 'error' => 'Aksi autentikasi tidak didukung.']);
