<?php
/**
 * admin/delete.php — Supprime la commande (ligne BDD) ET son dossier photos.
 * Protégé par jeton CSRF + confirm() côté client.
 */
require_once __DIR__ . '/../config.php';
start_secure_session();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login.php'); exit; }

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!csrf_check($_GET['token'] ?? null)) {
    header('Location: dashboard.php?msg=csrf');
    exit;
}
if (!$id || $id < 1) {
    header('Location: dashboard.php?msg=notfound');
    exit;
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT folder_path FROM clients WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $folder = $stmt->fetchColumn();

    if ($folder === false) {
        header('Location: dashboard.php?msg=notfound');
        exit;
    }

    // 1. Supprime le dossier (uniquement s'il est bien dans uploads/)
    $abs = client_folder_abs((string) $folder);
    if ($abs) {
        rrmdir($abs);
    }

    // 2. Supprime la ligne
    $pdo->prepare('DELETE FROM clients WHERE id = :id')->execute([':id' => $id]);
} catch (Throwable $ex) {
    error_log('[miniphoto] delete: ' . $ex->getMessage());
    header('Location: dashboard.php?msg=error');
    exit;
}

header('Location: dashboard.php?msg=deleted');
exit;
