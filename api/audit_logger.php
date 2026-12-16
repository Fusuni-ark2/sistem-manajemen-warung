<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
/** Server-side audit writer. Application code only appends records; it never accepts client-supplied audit rows. */
function appendAuditEvent(string $dataDir, array $actor, string $action, string $object = ''): bool {
    if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) return false;
    $file = $dataDir . DIRECTORY_SEPARATOR . 'audit.json';
    $lockFile = $dataDir . DIRECTORY_SEPARATOR . 'audit.lock';
    $lock = fopen($lockFile, 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) { if ($lock) fclose($lock); return false; }
    $rows = [];
    if (is_file($file)) {
        $decoded = json_decode((string)file_get_contents($file), true);
        if (is_array($decoded)) $rows = $decoded;
    }
    $username = (string)($actor['username'] ?? 'system');
    $name = (string)($actor['name'] ?? $username);
    $role = (string)($actor['role'] ?? 'System');
    $rows[] = [
        'id' => bin2hex(random_bytes(12)),
        'timestamp' => date(DATE_ATOM),
        'time' => date('d/m/Y, H.i.s'),
        'user' => $name . ' (' . $username . ')',
        'username' => $username,
        'role' => $role,
        'action' => $action,
        'object' => $object,
        'source' => 'server'
    ];
    $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ok = $json !== false && file_put_contents($file . '.tmp', $json, LOCK_EX) !== false && rename($file . '.tmp', $file);
    if (!$ok) @unlink($file . '.tmp');
    flock($lock, LOCK_UN); fclose($lock);
    return $ok;
}
