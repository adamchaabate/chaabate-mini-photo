<?php
/**
 * admin/download.php — Génère un ZIP des photos d'un client (ZipArchive) et le télécharge.
 * Anti-IDOR : admin connecté obligatoire + l'id doit exister en BDD + le dossier
 * doit être réellement dans uploads/ (vérifié avec realpath).
 */
require_once __DIR__ . '/../config.php';
start_secure_session();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login.php'); exit; }

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    header('Location: dashboard.php?msg=notfound');
    exit;
}

if (!class_exists('ZipArchive')) {
    header('Location: dashboard.php?msg=nozip');
    exit;
}

try {
    $stmt = db()->prepare('SELECT id, name, folder_path FROM clients WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $client = $stmt->fetch();
} catch (Throwable $ex) {
    error_log('[miniphoto] download: ' . $ex->getMessage());
    header('Location: dashboard.php?msg=error');
    exit;
}

if (!$client) {
    header('Location: dashboard.php?msg=notfound');
    exit;
}

$dir = client_folder_abs($client['folder_path']);
$photos = $dir ? list_images($dir) : [];
if (!$dir || !$photos) {
    header('Location: dashboard.php?msg=nofolder');
    exit;
}

// ZIP temporaire (dans uploads/ car le /tmp de l'hébergeur peut être limité)
$tmpZip = UPLOAD_DIR . '/zip_' . bin2hex(random_bytes(8)) . '.zip';
$zip = new ZipArchive();
if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    header('Location: dashboard.php?msg=zipfail');
    exit;
}
foreach ($photos as $f) {
    $zip->addFile($dir . '/' . $f, $f);
    // Les JPEG sont déjà compressés : on les stocke sans recompresser (plus rapide)
    if (method_exists($zip, 'setCompressionName')) {
        $zip->setCompressionName($f, ZipArchive::CM_STORE);
    }
}
if (!$zip->close() || !is_file($tmpZip)) {
    @unlink($tmpZip);
    header('Location: dashboard.php?msg=zipfail');
    exit;
}

$downloadName = 'commande_' . (int) $client['id'] . '_' . safe_folder_part($client['name']) . '.zip';

// Vide tout buffer de sortie pour ne pas corrompre le ZIP
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($tmpZip));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

readfile($tmpZip);
@unlink($tmpZip);
exit;
