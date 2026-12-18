<?php
/**
 * upload.php — Réception des commandes (POST multipart/form-data).
 *
 * Pour rester sous la limite de taille de requête d'InfinityFree, le JS envoie
 * la commande en 3 étapes (toutes en POST multipart vers ce fichier) :
 *   1. action=start  : nom + téléphone + nombre de photos  → crée un dossier temporaire
 *   2. action=photo  : 1 photo compressée par requête       → enregistrée dans le dossier
 *   3. action=finish : vérifie le total, insère en BDD, renomme le dossier {id}_{timestamp}_{nom}
 * Une commande n'apparaît dans l'admin qu'après "finish".
 */

require_once __DIR__ . '/config.php';
start_secure_session();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** Réponse JSON + arrêt. */
function respond(bool $ok, array $data = [], int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['ok' => $ok] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $message, int $status = 400): void
{
    respond(false, ['error' => $message], $status);
}

/** Supprime les dossiers temporaires abandonnés (> 6h). Pas de cron sur InfinityFree. */
function cleanup_stale_tmp(): void
{
    foreach (glob(UPLOAD_DIR . '/tmp_*', GLOB_ONLYDIR) ?: [] as $dir) {
        if (filemtime($dir) < time() - 6 * 3600) {
            rrmdir($dir);
        }
    }
    // ZIP temporaires restés après un téléchargement interrompu
    foreach (glob(UPLOAD_DIR . '/zip_*.zip') ?: [] as $zip) {
        if (filemtime($zip) < time() - 3600) {
            @unlink($zip);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Méthode non autorisée.', 405);
}

// Si la requête dépasse post_max_size, PHP vide $_POST et $_FILES.
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    fail('Fichier trop volumineux pour le serveur.', 413);
}

if (!ensure_upload_dir()) {
    fail("Le dossier d'envoi n'est pas accessible en écriture. Contactez-nous sur WhatsApp.", 500);
}

$action = $_POST['action'] ?? '';

switch ($action) {

    /* ---------------- ÉTAPE 1 : démarrer la commande ---------------- */
    case 'start':
        $name  = clean_name($_POST['name'] ?? '');
        $phone = normalize_phone($_POST['phone'] ?? '');
        $count = filter_var($_POST['count'] ?? null, FILTER_VALIDATE_INT);

        if ($name === null) {
            fail('Le nom doit contenir entre 2 et 60 caractères.');
        }
        if ($phone === null) {
            fail('Numéro invalide. Utilisez un numéro marocain commençant par 06 ou 07 (10 chiffres).');
        }
        if ($count === false || $count < MIN_PHOTOS) {
            fail('Minimum ' . MIN_PHOTOS . ' photos par commande.');
        }
        if ($count > MAX_PHOTOS) {
            fail('Maximum ' . MAX_PHOTOS . ' photos par commande.');
        }

        cleanup_stale_tmp();

        // Si une commande précédente était en cours dans cette session, on la nettoie.
        if (!empty($_SESSION['pending']['dir'])) {
            rrmdir(UPLOAD_DIR . '/' . $_SESSION['pending']['dir']);
        }

        $token  = bin2hex(random_bytes(16));
        $tmpDir = 'tmp_' . $token;
        if (!@mkdir(UPLOAD_DIR . '/' . $tmpDir, 0755)) {
            fail("Impossible de préparer l'envoi. Réessayez.", 500);
        }

        $_SESSION['pending'] = [
            'token'    => $token,
            'name'     => $name,
            'phone'    => $phone,
            'expected' => $count,
            'dir'      => $tmpDir,
            'files'    => 0,
            'started'  => time(),
        ];
        respond(true, ['token' => $token]);

    /* ---------------- ÉTAPE 2 : recevoir une photo ---------------- */
    case 'photo':
        $p = $_SESSION['pending'] ?? null;
        if (!$p || !hash_equals($p['token'], (string) ($_POST['token'] ?? ''))) {
            fail('Session expirée. Rechargez la page et recommencez.', 409);
        }
        // Index 1..N envoyé par le JS : un renvoi (retry) écrase le même fichier au lieu d'en créer un doublon.
        $index = filter_var($_POST['index'] ?? null, FILTER_VALIDATE_INT);
        if ($index === false || $index < 1 || $index > $p['expected'] || $index > MAX_PHOTOS) {
            fail('Numéro de photo invalide.');
        }

        $file = $_FILES['photo'] ?? null;
        if (!$file || is_array($file['name'])) {
            fail('Aucune photo reçue.');
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            fail('Photo trop volumineuse (max 10 Mo).', 413);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            fail("Échec de l'envoi d'une photo. Réessayez.");
        }
        if ($file['size'] <= 0 || $file['size'] > MAX_FILE_SIZE) {
            fail('Photo trop volumineuse (max 10 Mo).', 413);
        }

        // Vérification du vrai type de fichier (finfo + getimagesize).
        $mime = class_exists('finfo')
            ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])
            : (getimagesize($file['tmp_name'])['mime'] ?? '');
        $info = @getimagesize($file['tmp_name']);
        $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

        if (!isset(ALLOWED_MIME[$mime]) || $info === false || !in_array($info[2], $allowedTypes, true)) {
            fail('Format non accepté. Seules les images JPG, PNG ou WEBP sont autorisées.', 415);
        }

        $dirAbs = UPLOAD_DIR . '/' . $p['dir'];
        $ext    = ALLOWED_MIME[$mime];
        $base   = sprintf('photo_%02d', $index);
        foreach (glob($dirAbs . '/' . $base . '.*') ?: [] as $old) {
            @unlink($old); // remplace un envoi précédent du même index
        }
        $dest = $dirAbs . '/' . $base . '.' . $ext;

        if (!is_dir($dirAbs) || !move_uploaded_file($file['tmp_name'], $dest)) {
            fail("Impossible d'enregistrer la photo. Réessayez.", 500);
        }
        @chmod($dest, 0644);

        $received = count(list_images($dirAbs));
        $_SESSION['pending']['files'] = $received;
        respond(true, ['received' => $received]);

    /* ---------------- ÉTAPE 3 : finaliser la commande ---------------- */
    case 'finish':
        $p = $_SESSION['pending'] ?? null;
        if (!$p || !hash_equals($p['token'], (string) ($_POST['token'] ?? ''))) {
            fail('Session expirée. Rechargez la page et recommencez.', 409);
        }

        $tmpAbs = UPLOAD_DIR . '/' . $p['dir'];
        $count  = is_dir($tmpAbs) ? count(list_images($tmpAbs)) : 0;

        if ($count < MIN_PHOTOS) {
            fail('Minimum ' . MIN_PHOTOS . ' photos par commande (reçues : ' . $count . ').');
        }
        if ($count > MAX_PHOTOS) {
            fail('Maximum ' . MAX_PHOTOS . ' photos par commande.');
        }

        $total = $count * PRICE_PER_PHOTO;

        try {
            $pdo = db();
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO clients (name, phone, photo_count, total_price, folder_path, status)
                 VALUES (:name, :phone, :count, :total, :folder, \'pending\')'
            );
            $stmt->execute([
                ':name'   => $p['name'],
                ':phone'  => $p['phone'],
                ':count'  => $count,
                ':total'  => $total,
                ':folder' => $p['dir'],
            ]);
            $id = (int) $pdo->lastInsertId();

            // Nom final : {id}_{timestamp}_{nom_sanitized}
            $finalDir = $id . '_' . time() . '_' . safe_folder_part($p['name']);
            if (@rename($tmpAbs, UPLOAD_DIR . '/' . $finalDir)) {
                $pdo->prepare('UPDATE clients SET folder_path = :f WHERE id = :id')
                    ->execute([':f' => $finalDir, ':id' => $id]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[miniphoto] finish error: ' . $ex->getMessage());
            fail("Erreur serveur lors de l'enregistrement de la commande. Réessayez.", 500);
        }

        unset($_SESSION['pending']);
        $_SESSION['last_order'] = ['id' => $id, 'name' => $p['name'], 'count' => $count, 'total' => $total];
        session_regenerate_id(true);

        respond(true, ['id' => $id, 'redirect' => 'success.php']);

    default:
        fail('Action inconnue.');
}
