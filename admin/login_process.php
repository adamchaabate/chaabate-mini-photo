<?php
/**
 * admin/login_process.php — Vérifie le mot de passe (password_verify).
 * - usleep(500000) à chaque échec (ralentit le brute-force)
 * - après 5 échecs : blocage 15 minutes (compteur en session)
 */
require_once __DIR__ . '/../config.php';
start_secure_session();

const MAX_ATTEMPTS = 5;
const LOCK_SECONDS = 15 * 60;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

// Blocage actif ?
if (!empty($_SESSION['lock_until']) && $_SESSION['lock_until'] > time()) {
    $_SESSION['login_error'] = 'Trop de tentatives, réessayez plus tard.';
    header('Location: login.php');
    exit;
}

// Blocage expiré → on remet le compteur à zéro
if (!empty($_SESSION['lock_until']) && $_SESSION['lock_until'] <= time()) {
    unset($_SESSION['lock_until']);
    $_SESSION['login_attempts'] = 0;
}

if (!csrf_check($_POST['csrf'] ?? null)) {
    $_SESSION['login_error'] = 'Session expirée, réessayez.';
    header('Location: login.php');
    exit;
}

$password = (string) ($_POST['password'] ?? '');

if (ADMIN_PASSWORD_HASH !== '' && $password !== '' && password_verify($password, ADMIN_PASSWORD_HASH)) {
    // Succès : nouvelle session pour éviter la fixation de session
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['login_attempts'] = 0;
    unset($_SESSION['lock_until']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    header('Location: dashboard.php');
    exit;
}

// Échec
usleep(500000);
$_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;

if ($_SESSION['login_attempts'] >= MAX_ATTEMPTS) {
    $_SESSION['lock_until'] = time() + LOCK_SECONDS;
    $_SESSION['login_error'] = 'Trop de tentatives, réessayez plus tard.';
} else {
    $left = MAX_ATTEMPTS - $_SESSION['login_attempts'];
    $_SESSION['login_error'] = 'Mot de passe incorrect. ' . $left . ' tentative(s) restante(s).';
}

header('Location: login.php');
exit;
