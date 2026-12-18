<?php
/**
 * success.php — Page de confirmation après une commande.
 * Les infos viennent de la session (pas de l'URL) pour éviter d'exposer
 * les commandes des autres clients.
 */
require_once __DIR__ . '/config.php';
start_secure_session();

$order = $_SESSION['last_order'] ?? null;
$waText = $order
    ? 'Salam ' . BUSINESS_NAME . ', ana ' . $order['name'] . ', sift commande #' . $order['id'] . ' (' . $order['count'] . ' tsawer).'
    : 'Salam ' . BUSINESS_NAME . ' !';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#8B4A2B">
    <meta name="robots" content="noindex">
    <title>Commande reçue — <?= e(BUSINESS_NAME) ?></title>
    <link rel="icon" href="logo.png" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="page page--center">
    <section class="polaroid success-card" aria-labelledby="success-title">
        <img src="logo.png" alt="Logo <?= e(BUSINESS_NAME) ?>" class="brand-logo" width="96" height="96">

        <?php if ($order): ?>
            <div class="success-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            </div>
            <h1 id="success-title" class="title">Merci <?= e($order['name']) ?> !</h1>
            <p class="lead">
                Votre commande <strong>#<?= (int) $order['id'] ?></strong> a bien été reçue.
            </p>
            <p class="summary-line">
                <?= (int) $order['count'] ?> photos × <?= PRICE_PER_PHOTO ?> DH = <strong><?= (int) $order['total'] ?> DH</strong>
            </p>
            <p class="muted">Paiement à la livraison (COD). Nous vous contacterons sur WhatsApp.</p>
        <?php else: ?>
            <h1 id="success-title" class="title">Aucune commande récente</h1>
            <p class="muted">Vous pouvez passer une nouvelle commande depuis la page d&apos;accueil.</p>
        <?php endif; ?>

        <div class="btn-row">
            <a class="btn btn--whatsapp" href="<?= e(business_whatsapp_link($waText)) ?>" target="_blank" rel="noopener">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M9.5 9.5c.5 2 2 3.5 4 4l1.2-1.2 2 1-.5 1.7c-3.5.3-7.4-3.6-7.2-7.2l1.7-.5 1 2Z"/></svg>
                WhatsApp
            </a>
            <a class="btn btn--instagram" href="<?= e(INSTAGRAM_URL) ?>" target="_blank" rel="noopener">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><path d="M17.5 6.5h.01"/></svg>
                Instagram
            </a>
        </div>

        <a class="link-back" href="index.html">Nouvelle commande</a>
    </section>
</main>
</body>
</html>
