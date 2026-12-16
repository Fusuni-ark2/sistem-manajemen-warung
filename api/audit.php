<?php

declare(strict_types=1);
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
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
function auditRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (empty($_SESSION['user'])) auditRespond(401, ['ok' => false, 'error' => 'Sesi login tidak ditemukan.']);
if (($_SESSION['user']['role'] ?? '') !== 'Owner') auditRespond(403, ['ok' => false, 'error' => 'Riwayat audit server hanya dapat diakses oleh Owner.']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    auditRespond(405, ['ok' => false, 'error' => 'Method tidak didukung.']);
}
$file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'audit.json';
if (!is_file($file)) auditRespond(200, ['ok' => true, 'events' => []]);
$rows = json_decode((string)file_get_contents($file), true);
if (!is_array($rows)) auditRespond(500, ['ok' => false, 'error' => 'File audit.json tidak valid.']);
auditRespond(200, ['ok' => true, 'events' => array_reverse($rows)]);
