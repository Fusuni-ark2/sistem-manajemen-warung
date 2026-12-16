<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Lax']);
session_start();
require_once __DIR__ . '/audit_logger.php';
function setupOut(int $status, array $body): void { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
if (($_SESSION['user']['role'] ?? '') !== 'Owner') setupOut(403,['ok'=>false,'error'=>'Fitur Initial Setup hanya dapat diakses Owner.']);
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method==='POST') {
 $token=(string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''); $expected=(string)($_SESSION['csrf_token'] ?? '');
 if ($token==='' || $expected==='' || !hash_equals($expected,$token)) setupOut(403,['ok'=>false,'error'=>'Token keamanan tidak valid. Muat ulang halaman.']);
}
$dataDir=dirname(__DIR__).DIRECTORY_SEPARATOR.'data';
$dbFile=$dataDir.DIRECTORY_SEPARATOR.'database.json';
$stateFile=$dataDir.DIRECTORY_SEPARATOR.'setup_state.json';
$state=is_file($stateFile)?json_decode((string)file_get_contents($stateFile),true):[];
if (!is_array($state)) setupOut(500,['ok'=>false,'error'=>'Status Initial Setup tidak valid.']);
if ($method==='GET') setupOut(200,['ok'=>true,'state'=>$state ?: ['status'=>'not_started']]);
if ($method!=='POST') { header('Allow: GET, POST'); setupOut(405,['ok'=>false,'error'=>'Method tidak didukung.']); }
$body=json_decode((string)file_get_contents('php://input'),true) ?: [];
$action=(string)($body['action'] ?? '');
if ($action==='prepare') {
 if (($state['status'] ?? 'not_started')!=='not_started') setupOut(409,['ok'=>false,'error'=>'Persiapan awal sudah pernah dijalankan.']);
 if (!is_file($dbFile)) setupOut(404,['ok'=>false,'error'=>'database.json tidak ditemukan.']);
 $lock=fopen($dataDir.DIRECTORY_SEPARATOR.'database.lock','c+');
 if (!$lock || !flock($lock,LOCK_EX)) setupOut(500,['ok'=>false,'error'=>'Database sedang digunakan. Coba lagi.']);
 $db=json_decode((string)file_get_contents($dbFile),true);
 if (!is_array($db) || ($db['schema'] ?? '')!=='toko-gumai-berlian') { flock($lock,LOCK_UN); fclose($lock); setupOut(500,['ok'=>false,'error'=>'Struktur database tidak valid.']); }
 $backupDir=$dataDir.DIRECTORY_SEPARATOR.'backups';
 if (!is_dir($backupDir) && !mkdir($backupDir,0775,true) && !is_dir($backupDir)) { flock($lock,LOCK_UN); fclose($lock); setupOut(500,['ok'=>false,'error'=>'Folder backup tidak dapat dibuat.']); }
 @file_put_contents($backupDir.DIRECTORY_SEPARATOR.'.htaccess', "Require all denied\n");
 $stamp=date('Ymd_His');
 foreach (['database.json','audit.json','users.json'] as $file) if (is_file($dataDir.DIRECTORY_SEPARATOR.$file) && !copy($dataDir.DIRECTORY_SEPARATOR.$file,$backupDir.DIRECTORY_SEPARATOR.'pre_go_live_'.$stamp.'_'.$file)) { flock($lock,LOCK_UN); fclose($lock); setupOut(500,['ok'=>false,'error'=>'Backup '.$file.' gagal. Tidak ada data yang direset.']); }
 // Pertahankan master data, akun, dan stok; kosongkan hanya catatan operasional demo.
 $counts=['transaksi'=>count($db['sales']??[]),'pembelian'=>count($db['purchases']??[]),'pengeluaran'=>count($db['expenses']??[]),'aktivitas_lokal'=>count($db['activity']??[])];
 $db['sales']=[]; $db['purchases']=[]; $db['expenses']=[]; $db['activity']=[];
 $db['_revision']=(int)($db['_revision']??0)+1; $db['exportedAt']=date(DATE_ATOM);
 $json=json_encode($db,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 $tmp=$dbFile.'.setup.tmp';
 if ($json===false || file_put_contents($tmp,$json,LOCK_EX)===false || !rename($tmp,$dbFile)) { @unlink($tmp); flock($lock,LOCK_UN); fclose($lock); setupOut(500,['ok'=>false,'error'=>'Gagal menyimpan hasil persiapan. Backup awal tetap tersedia.']); }
 flock($lock,LOCK_UN); fclose($lock);
 $auditFile=$dataDir.DIRECTORY_SEPARATOR.'audit.json'; file_put_contents($auditFile,"[]",LOCK_EX);
 $state=['status'=>'prepared','prepared_at'=>date(DATE_ATOM),'prepared_by'=>$_SESSION['user']['username']??'owner','backup_file'=>'backups/pre_go_live_'.$stamp.'_database.json','audit_archive'=>'backups/pre_go_live_'.$stamp.'_audit.json','users_backup'=>'backups/pre_go_live_'.$stamp.'_users.json','cleared_counts'=>$counts];
 $stateJson=json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 if ($stateJson===false || file_put_contents($stateFile.'.tmp',$stateJson,LOCK_EX)===false || !rename($stateFile.'.tmp',$stateFile)) setupOut(500,['ok'=>false,'error'=>'Data sudah disiapkan, tetapi status setup gagal disimpan. Hubungi pengelola sebelum melanjutkan.']);
 appendAuditEvent($dataDir,$_SESSION['user'],'Initial Setup: persiapan data','Backup dibuat; transaksi/pembelian/pengeluaran demo dikosongkan.');
 setupOut(200,['ok'=>true,'state'=>$state,'message'=>'Data operasional demo dibersihkan. Master data, stok, dan akun dipertahankan.']);
}
if ($action==='activate') {
 if (($state['status'] ?? '')!=='prepared') setupOut(409,['ok'=>false,'error'=>'Jalankan persiapan awal terlebih dahulu.']);
 if (strtoupper(trim((string)($body['confirmation']??'')))!=='AKTIFKAN TOKO') setupOut(422,['ok'=>false,'error'=>'Konfirmasi aktivasi tidak sesuai.']);
 $state['status']='live'; $state['activated_at']=date(DATE_ATOM); $state['activated_by']=$_SESSION['user']['username']??'owner';
 $json=json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 if ($json===false || file_put_contents($stateFile.'.tmp',$json,LOCK_EX)===false || !rename($stateFile.'.tmp',$stateFile)) setupOut(500,['ok'=>false,'error'=>'Gagal mengunci status Go-Live.']);
 appendAuditEvent($dataDir,$_SESSION['user'],'Go-Live diaktifkan','Initial Setup dikunci.');
 setupOut(200,['ok'=>true,'state'=>$state,'message'=>'Go-Live aktif. Initial Setup dikunci.']);
}
setupOut(400,['ok'=>false,'error'=>'Aksi Initial Setup tidak dikenal.']);
