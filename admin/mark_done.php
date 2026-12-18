<?php
/**
 * admin/mark_done.php — Bascule le statut pending ⇄ done.
 * Protégé par jeton CSRF (token) dans l'URL.
 */
require_once __DIR__ . '/../config.php';
start_secure_session();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login.php'); exit; }

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$backToClient = ($_GET['back'] ?? '') === 'client';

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
    $stmt = $pdo->prepare('SELECT status FROM clients WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $current = $stmt->fetchColumn();

    if ($current === false) {
        header('Location: dashboard.php?msg=notfound');
        exit;
    }

    $new = $current === 'done' ? 'pending' : 'done';
    $pdo->prepare('UPDATE clients SET status = :s WHERE id = :id')->execute([':s' => $new, ':id' => $id]);
} catch (Throwable $ex) {
    error_log('[miniphoto] mark_done: ' . $ex->getMessage());
    header('Location: dashboard.php?msg=error');
    exit;
}

header('Location: ' . ($backToClient ? 'client.php?id=' . $id : 'dashboard.php?msg=' . $new));
exit;
