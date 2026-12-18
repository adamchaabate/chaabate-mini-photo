<?php
/**
 * admin/login.php — Formulaire de connexion (mot de passe unique).
 */
require_once __DIR__ . '/../config.php';
start_secure_session();

// Déjà connecté → tableau de bord
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

$locked = !empty($_SESSION['lock_until']) && $_SESSION['lock_until'] > time();
$error  = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
if ($locked) {
    $error = 'Trop de tentatives, réessayez plus tard.';
}
$notConfigured = ADMIN_PASSWORD_HASH === '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#8B4A2B">
    <meta name="robots" content="noindex, nofollow">
    <title>Connexion admin — <?= e(BUSINESS_NAME) ?></title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../style.css">
</head>
<body>
<main class="page page--center">
    <section class="card login-card" aria-labelledby="login-title">
        <img src="../logo.png" alt="Logo <?= e(BUSINESS_NAME) ?>" class="brand-logo" width="88" height="88">
        <h1 id="login-title" class="title">Espace admin</h1>
        <p class="muted"><?= e(BUSINESS_NAME) ?> — <?= e(BUSINESS_OWNER) ?></p>

        <?php if ($notConfigured): ?>
            <p class="alert alert--error" role="alert">
                Mot de passe non configuré : générez un hash avec <code>generate_hash.php</code> et collez-le dans <code>config.php</code> (ADMIN_PASSWORD_HASH).
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p class="alert alert--error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>

        <form action="login_process.php" method="post" class="stack">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div class="field">
                <label for="password">Mot de passe</label>
                <input class="input" type="password" id="password" name="password" required autocomplete="current-password" autofocus <?= $locked ? 'disabled' : '' ?>>
            </div>
            <button type="submit" class="btn btn--primary btn--block btn--lg" <?= $locked ? 'disabled' : '' ?>>Se connecter</button>
        </form>

        <a class="link-back" href="../index.html" style="text-align:center">← Retour au site</a>
    </section>
</main>
</body>
</html>
