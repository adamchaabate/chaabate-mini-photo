<?php
/**
 * admin/dashboard.php — Liste des commandes (plus récentes en premier).
 */
require_once __DIR__ . '/../config.php';
start_secure_session();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login.php'); exit; }

$dbError = null;
$clients = [];
$total = 0;
$pending = 0;

try {
    $clients = db()->query('SELECT id, name, phone, photo_count, total_price, status, created_at FROM clients ORDER BY created_at DESC, id DESC')->fetchAll();
    $total = count($clients);
    foreach ($clients as $c) {
        if ($c['status'] === 'pending') {
            $pending++;
        }
    }
} catch (Throwable $ex) {
    error_log('[miniphoto] dashboard: ' . $ex->getMessage());
    $dbError = 'Connexion à la base de données impossible. Vérifiez les identifiants dans config.php.';
}

// Messages "toast" après une action (mark_done / delete / download)
$messages = [
    'done'      => ['Commande marquée terminée.', 'success'],
    'pending'   => ['Commande remise en attente.', 'success'],
    'deleted'   => ['Commande supprimée.', 'success'],
    'notfound'  => ['Commande introuvable.', 'error'],
    'nofolder'  => ['Dossier photos introuvable pour cette commande.', 'error'],
    'nozip'     => ['ZipArchive indisponible sur le serveur.', 'error'],
    'zipfail'   => ['Impossible de créer le fichier ZIP.', 'error'],
    'csrf'      => ['Action expirée, réessayez.', 'error'],
    'error'     => ['Une erreur est survenue.', 'error'],
];
$msgKey = $_GET['msg'] ?? '';
$toast = $messages[$msgKey] ?? null;
$token = csrf_token();

/** Formate la date : 29/10/2026 à 14:05 */
function fmt_date(string $ts): string
{
    $t = strtotime($ts);
    return $t ? date('d/m/Y', $t) . ' à ' . date('H:i', $t) : $ts;
}

/** Affiche 0612345678 → 06 12 34 56 78 */
function fmt_phone(string $p): string
{
    return trim(chunk_split($p, 2, ' '));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#8B4A2B">
    <meta name="robots" content="noindex, nofollow">
    <title>Tableau de bord — <?= e(BUSINESS_NAME) ?></title>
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
        <a class="btn btn--ghost btn--sm" href="logout.php">Déconnexion</a>
    </div>
</header>

<main class="page page--wide">

    <section class="stats" aria-label="Statistiques">
        <div class="stat">
            <p class="stat__label">Total clients:</p>
            <p class="stat__value" id="total-clients"><?= (int) $total ?></p>
        </div>
        <div class="stat-mini">
            <span class="badge badge--pending"><?= (int) $pending ?> en attente</span>
            <span class="badge badge--done"><?= (int) ($total - $pending) ?> terminée(s)</span>
        </div>
    </section>

    <?php if ($dbError): ?>
        <p class="alert alert--error" role="alert"><?= e($dbError) ?></p>
    <?php elseif ($total === 0): ?>
        <div class="card empty-state">
            <p>Aucune commande pour le moment.</p>
        </div>
    <?php else: ?>
        <ul class="client-grid">
            <?php foreach ($clients as $c):
                $id      = (int) $c['id'];
                $count   = (int) $c['photo_count'];
                $price   = (int) $c['total_price'];
                $isDone  = $c['status'] === 'done';
                $waText  = 'Salam ' . $c['name'] . ', 3ndna commande dyal ' . $count . ' tsawer (total ' . $price . ' DH). Chno l theme li bghiti l les photos?';
                $waLink  = whatsapp_link_for_local($c['phone'], $waText);
            ?>
            <li class="client-card<?= $isDone ? ' is-done' : '' ?>">
                <div class="client-card__head">
                    <div>
                        <h2 class="client-card__name"><?= e($c['name']) ?></h2>
                        <p class="client-card__id">Commande #<?= $id ?></p>
                    </div>
                    <span class="badge <?= $isDone ? 'badge--done' : 'badge--pending' ?>">
                        <?= $isDone ? 'Terminée' : 'En attente' ?>
                    </span>
                </div>

                <div class="client-meta">
                    <div class="client-meta__row">
                        <span class="phone"><?= e(fmt_phone($c['phone'])) ?></span>
                        <button type="button" class="btn btn--secondary btn--sm js-copy" data-copy="<?= e($c['phone']) ?>" aria-label="Copier le numéro de <?= e($c['name']) ?>">Copier</button>
                    </div>
                    <div class="client-meta__row">
                        <span class="client-meta__label">Photos</span>
                        <span><?= $count ?> × <?= PRICE_PER_PHOTO ?> DH = <strong><?= $price ?> DH</strong></span>
                    </div>
                    <div class="client-meta__row">
                        <span class="client-meta__label">Date</span>
                        <time datetime="<?= e(date('c', strtotime($c['created_at']))) ?>"><?= e(fmt_date($c['created_at'])) ?></time>
                    </div>
                </div>

                <div class="actions">
                    <a class="btn btn--whatsapp btn--wide" href="<?= e($waLink) ?>" target="_blank" rel="noopener">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M9.5 9.5c.5 2 2 3.5 4 4l1.2-1.2 2 1-.5 1.7c-3.5.3-7.4-3.6-7.2-7.2l1.7-.5 1 2Z"/></svg>
                        WhatsApp
                    </a>
                    <a class="btn btn--secondary btn--sm" href="download.php?id=<?= $id ?>">Télécharger ZIP</a>
                    <a class="btn btn--secondary btn--sm" href="client.php?id=<?= $id ?>">Voir</a>
                    <a class="btn <?= $isDone ? 'btn--ghost' : 'btn--success' ?> btn--sm" href="mark_done.php?id=<?= $id ?>&amp;token=<?= e($token) ?>">
                        <?= $isDone ? 'Remettre en attente' : 'Marquer terminée' ?>
                    </a>
                    <a class="btn btn--danger btn--sm js-delete" href="delete.php?id=<?= $id ?>&amp;token=<?= e($token) ?>" data-name="<?= e($c['name']) ?>">Supprimer</a>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>

<div class="toast<?= $toast ? ' toast--' . e($toast[1]) : '' ?>" id="toast" role="status" aria-live="polite"><?= $toast ? e($toast[0]) : '' ?></div>

<script>
(function () {
    'use strict';
    var toast = document.getElementById('toast');
    var toastTimer;

    function showToast(msg, type) {
        if (msg) toast.textContent = msg;
        toast.className = 'toast is-visible' + (type ? ' toast--' + type : '');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toast.classList.remove('is-visible'); }, 2500);
    }

    // Toast après redirection (?msg=...)
    if (toast.textContent.trim()) {
        showToast(null, toast.className.indexOf('toast--error') > -1 ? 'error' : 'success');
        history.replaceState(null, '', 'dashboard.php');
    }

    // Copie avec fallback execCommand (vieux navigateurs / HTTP)
    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, text.length);
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(ta);
            ok ? resolve() : reject();
        });
    }

    document.addEventListener('click', function (e) {
        var copyBtn = e.target.closest('.js-copy');
        if (copyBtn) {
            copyText(copyBtn.getAttribute('data-copy')).then(function () {
                copyBtn.textContent = 'Copié !';
                setTimeout(function () { copyBtn.textContent = 'Copier'; }, 1500);
            }).catch(function () {
                showToast('Copie impossible', 'error');
            });
            return;
        }

        var delBtn = e.target.closest('.js-delete');
        if (delBtn && !confirm('Supprimer la commande de « ' + delBtn.getAttribute('data-name') + ' » et toutes ses photos ? Action irréversible.')) {
            e.preventDefault();
        }
    });
})();
</script>
</body>
</html>
