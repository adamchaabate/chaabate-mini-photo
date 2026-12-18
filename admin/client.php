<?php
/**
 * admin/client.php — Galerie des photos d'une commande + lightbox.
 */
require_once __DIR__ . '/../config.php';
start_secure_session();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login.php'); exit; }

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    header('Location: dashboard.php?msg=notfound');
    exit;
}

try {
    $stmt = db()->prepare('SELECT * FROM clients WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $client = $stmt->fetch();
} catch (Throwable $ex) {
    error_log('[miniphoto] client: ' . $ex->getMessage());
    header('Location: dashboard.php?msg=error');
    exit;
}
if (!$client) {
    header('Location: dashboard.php?msg=notfound');
    exit;
}

$dir    = client_folder_abs($client['folder_path']);
$photos = $dir ? list_images($dir) : [];
$token  = csrf_token();
$isDone = $client['status'] === 'done';
$waText = 'Salam ' . $client['name'] . ', 3ndna commande dyal ' . (int) $client['photo_count'] . ' tsawer (total ' . (int) $client['total_price'] . ' DH). Chno l theme li bghiti l les photos?';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#8B4A2B">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($client['name']) ?> — Commande #<?= (int) $id ?></title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../style.css">
</head>
<body>

<header class="admin-header">
    <div class="admin-header__inner">
        <a class="admin-brand" href="dashboard.php">
            <img src="../logo.png" alt="" width="44" height="44">
            <span><?= e(BUSINESS_NAME) ?> · Admin</span>
        </a>
        <a class="btn btn--ghost btn--sm" href="dashboard.php">← Retour</a>
    </div>
</header>

<main class="page page--wide">
    <section class="card gallery-head">
        <div class="client-card__head">
            <div>
                <h1 class="title"><?= e($client['name']) ?></h1>
                <p class="muted">
                    Commande #<?= (int) $id ?> · <?= e($client['phone']) ?> ·
                    <?= (int) $client['photo_count'] ?> × <?= PRICE_PER_PHOTO ?> DH = <strong><?= (int) $client['total_price'] ?> DH</strong>
                </p>
            </div>
            <span class="badge <?= $isDone ? 'badge--done' : 'badge--pending' ?>"><?= $isDone ? 'Terminée' : 'En attente' ?></span>
        </div>
        <div class="actions">
            <a class="btn btn--whatsapp btn--sm" href="<?= e(whatsapp_link_for_local($client['phone'], $waText)) ?>" target="_blank" rel="noopener">WhatsApp</a>
            <a class="btn btn--secondary btn--sm" href="download.php?id=<?= (int) $id ?>">Télécharger ZIP</a>
            <a class="btn <?= $isDone ? 'btn--ghost' : 'btn--success' ?> btn--sm btn--wide" href="mark_done.php?id=<?= (int) $id ?>&amp;token=<?= e($token) ?>&amp;back=client">
                <?= $isDone ? 'Remettre en attente' : 'Marquer terminée' ?>
            </a>
        </div>
    </section>

    <?php if (!$dir): ?>
        <p class="alert alert--error" role="alert">Le dossier photos de cette commande est introuvable.</p>
    <?php elseif (!$photos): ?>
        <p class="alert alert--error" role="alert">Aucune photo dans ce dossier.</p>
    <?php else: ?>
        <ul class="gallery" id="gallery">
            <?php foreach ($photos as $i => $f):
                $src = 'photo.php?id=' . (int) $id . '&f=' . rawurlencode($f);
            ?>
                <li class="gallery-item">
                    <button type="button" data-index="<?= $i ?>" data-src="<?= e($src) ?>" aria-label="Agrandir la photo <?= $i + 1 ?>">
                        <img src="<?= e($src) ?>" alt="Photo <?= $i + 1 ?> de <?= e($client['name']) ?>" loading="lazy" width="300" height="300">
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>

<!-- Lightbox -->
<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Photo agrandie" hidden>
    <button type="button" class="lightbox__btn lightbox__close" id="lb-close" aria-label="Fermer">×</button>
    <button type="button" class="lightbox__btn lightbox__prev" id="lb-prev" aria-label="Photo précédente">‹</button>
    <img class="lightbox__img" id="lb-img" src="" alt="">
    <button type="button" class="lightbox__btn lightbox__next" id="lb-next" aria-label="Photo suivante">›</button>
    <p class="lightbox__count" id="lb-count"></p>
</div>

<script>
(function () {
    'use strict';
    var gallery = document.getElementById('gallery');
    if (!gallery) return;

    var items = Array.prototype.slice.call(gallery.querySelectorAll('button[data-src]'));
    var lb = document.getElementById('lightbox');
    var img = document.getElementById('lb-img');
    var count = document.getElementById('lb-count');
    var closeBtn = document.getElementById('lb-close');
    var current = 0;
    var lastFocus = null;

    function show(i) {
        current = (i + items.length) % items.length;
        img.src = items[current].getAttribute('data-src');
        img.alt = 'Photo ' + (current + 1);
        count.textContent = (current + 1) + ' / ' + items.length;
    }
    function open(i) {
        lastFocus = document.activeElement;
        show(i);
        lb.hidden = false;
        document.body.style.overflow = 'hidden';
        closeBtn.focus();
    }
    function close() {
        lb.hidden = true;
        document.body.style.overflow = '';
        if (lastFocus) lastFocus.focus();
    }

    gallery.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-index]');
        if (b) open(Number(b.getAttribute('data-index')));
    });
    closeBtn.addEventListener('click', close);
    document.getElementById('lb-prev').addEventListener('click', function () { show(current - 1); });
    document.getElementById('lb-next').addEventListener('click', function () { show(current + 1); });
    lb.addEventListener('click', function (e) { if (e.target === lb) close(); });
    document.addEventListener('keydown', function (e) {
        if (lb.hidden) return;
        if (e.key === 'Escape') close();
        if (e.key === 'ArrowLeft') show(current - 1);
        if (e.key === 'ArrowRight') show(current + 1);
    });

    // Swipe mobile
    var startX = null;
    lb.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
    lb.addEventListener('touchend', function (e) {
        if (startX === null) return;
        var dx = e.changedTouches[0].clientX - startX;
        if (Math.abs(dx) > 50) show(current + (dx < 0 ? 1 : -1));
        startX = null;
    });
})();
</script>
</body>
</html>
