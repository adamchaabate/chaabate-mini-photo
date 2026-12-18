<?php
/**
 * admin/photo.php — Sert une photo à l'admin connecté.
 * (uploads/ est bloqué par .htaccess, donc les images passent par ce script.)
 */
require_once __DIR__ . '/../config.php';
start_secure_session();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login.php'); exit; }

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$f  = (string) ($_GET['f'] ?? '');

// Nom de fichier strict : uniquement photo_XX.ext généré par upload.php
if (!$id || !preg_match('/^[a-zA-Z0-9_-]+\.(jpe?g|png|webp)$/i', $f)) {
    http_response_code(400);
    exit;
}

$stmt = db()->prepare('SELECT folder_path FROM clients WHERE id = :id');
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();
$dir = $row ? client_folder_abs($row['folder_path']) : null;
$path = $dir ? $dir . '/' . $f : null;

if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}

$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
