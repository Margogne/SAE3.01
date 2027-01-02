<?php
/**
 * Gestion des documents liés aux expérimentations (upload, liste, détails, téléchargement).
 * Réutilise get_bdd() fourni par model/ECModel.php (chargé via controller/ECController.php).
 * Aucune dépendance JavaScript requise.
 */

if (!defined('DOC_MAX_FILE_SIZE')) {
    define('DOC_MAX_FILE_SIZE', 20 * 1024 * 1024); // 20 Mo max côté applicatif
}

if (!defined('DOC_ALLOWED_EXTENSIONS')) {
    define('DOC_ALLOWED_EXTENSIONS', [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'odt', 'ods', 'odp', 'ppt', 'pptx',
        'png', 'jpg', 'jpeg', 'webp',
        'zip', 'json', 'xml', 'md'
    ]);
}

if (!defined('DOC_ALLOWED_TYPES')) {
    define('DOC_ALLOWED_TYPES', [
        'protocole expérimental',
        'questionnaires',
        'fiches de consentement',
        'rapport technique',
        'autres documents administratifs'
    ]);
}

if (!defined('DOC_FORBIDDEN_MIMES')) {
    define('DOC_FORBIDDEN_MIMES', [
        'text/x-php',
        'text/php',
        'application/x-php',
        'application/x-httpd-php',
        'application/x-httpd-php-source',
        'application/x-sh',
        'application/x-shellscript',
        'application/x-executable',
        'application/x-elf',
        'application/x-dosexec',
        'application/x-msdownload',
        'application/x-msdos-program'
    ]);
}

/**
 * Retourne l'identifiant d'expérimentation courant depuis l'URL (insensible à la casse de la clé).
 */
function doc_get_current_exp_id(): int
{
    $get = array_change_key_case($_GET, CASE_LOWER);
    return isset($get['id_exp']) ? max(0, (int) $get['id_exp']) : 0;
}

/**
 * Retourne la liste des catégories (type_doc) autorisées.
 */
function doc_get_allowed_types(): array
{
    return DOC_ALLOWED_TYPES;
}

/**
 * Retourne la chaîne d'attribut accept="" pour le champ <input type="file">.
 */
function doc_get_accept_attr(): string
{
    return implode(',', array_map(static function (string $ext): string {
        return '.' . $ext;
    }, DOC_ALLOWED_EXTENSIONS));
}

/**
 * Ouvre la connexion PDO existante en activant le mode exceptions pour une gestion propre des erreurs.
 */
function doc_get_pdo(): PDO
{
    if (!function_exists('get_bdd')) {
        require_once __DIR__ . '/ECModel.php';
    }
    $bdd = get_bdd();
    $bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $bdd;
}

/**
 * Retourne le chemin absolu du répertoire racine de stockage des documents.
 */
function doc_get_storage_root(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'documents';
}

/**
 * Crée automatiquement uploads/documents/exp_<id>/ (+ protection .htaccess & index.html)
 * et vérifie que le dossier est accessible en écriture.
 */
function doc_ensure_storage_dir(int $idExp): ?string
{
    if ($idExp <= 0) {
        return null;
    }

    $baseDir = doc_get_storage_root();
    $expDir = $baseDir . DIRECTORY_SEPARATOR . 'exp_' . $idExp;

    if (!is_dir($expDir) && !@mkdir($expDir, 0755, true) && !is_dir($expDir)) {
        return null;
    }

    $htaccessPath = $baseDir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($htaccessPath)) {
        $htaccess = "<IfModule mod_authz_core.c>\n"
            . "    <FilesMatch \"\\.(php|phtml|php[0-9]|phar|cgi|pl|py|sh)$\">\n"
            . "        Require all denied\n"
            . "    </FilesMatch>\n"
            . "</IfModule>\n";
        @file_put_contents($htaccessPath, $htaccess);
    }

    $indexPath = $baseDir . DIRECTORY_SEPARATOR . 'index.html';
    if (!file_exists($indexPath)) {
        @file_put_contents($indexPath, '');
    }

    $expIndexPath = $expDir . DIRECTORY_SEPARATOR . 'index.html';
    if (!file_exists($expIndexPath)) {
        @file_put_contents($expIndexPath, '');
    }

    if (!is_dir($expDir) || !is_writable($expDir)) {
        return null;
    }

    return $expDir;
}

/**
 * Vérifie qu'une expérimentation existe bien en base.
 */
function doc_check_exp_exists(int $idExp): bool
{
    if ($idExp <= 0) {
        return false;
    }
    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare('SELECT id_exp FROM experimentation WHERE id_exp = :id_exp LIMIT 1');
        $stmt->execute([':id_exp' => $idExp]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Récupère les documents d'une expérimentation (les plus récents en premier).
 */
function doc_get_documents_from_exp(int $idExp): array
{
    if ($idExp <= 0) {
        return [];
    }
    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare('SELECT * FROM document WHERE id_exp = :id_exp ORDER BY id_doc DESC');
        $stmt->execute([':id_exp' => $idExp]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Résout de manière sécurisée un chemin relatif (uploads/documents/...) vers un fichier réel sur le disque.
 * Empêche toute traversée de répertoire (path traversal).
 */
function doc_resolve_file_path(string $relativePath): ?string
{
    $relativePath = trim($relativePath);
    if ($relativePath === '' || strpos($relativePath, "\0") !== false) {
        return null;
    }

    $normalized = str_replace('\\', '/', $relativePath);
    $normalized = ltrim($normalized, '/');

    if (strpos($normalized, 'uploads/documents/') !== 0 || strpos($normalized, '..') !== false) {
        return null;
    }

    $baseReal = realpath(doc_get_storage_root());
    if ($baseReal === false) {
        return null;
    }

    $candidate = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    $realFile = realpath($candidate);
    if ($realFile === false) {
        return null;
    }

    $prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($realFile, $prefix) !== 0) {
        return null;
    }

    if (!is_file($realFile) || !is_readable($realFile)) {
        return null;
    }

    return $realFile;
}

/**
 * Indique si le fichier physique associé à une ligne document existe et est lisible.
 */
function doc_file_exists(array $doc): bool
{
    return doc_resolve_file_path((string) ($doc['chemin_doc'] ?? '')) !== null;
}

/**
 * Déduit l'extension du document (en priorité depuis chemin_doc, sinon depuis nom_doc).
 */
function doc_get_extension(array $doc): string
{
    $source = trim((string) ($doc['chemin_doc'] ?? ''));
    if ($source === '') {
        $source = trim((string) ($doc['nom_doc'] ?? ''));
    }
    $ext = strtolower((string) pathinfo($source, PATHINFO_EXTENSION));
    return preg_replace('/[^a-z0-9]/', '', $ext) ?? '';
}

/**
 * Fournit le libellé et les couleurs de badge selon l'extension (aucune dépendance CDN).
 */
function doc_get_extension_meta(string $ext): array
{
    $ext = strtolower($ext);
    if ($ext === 'pdf') {
        return ['label' => 'PDF', 'bg' => '#ffe4e6', 'color' => '#be123c'];
    }
    if (in_array($ext, ['doc', 'docx', 'odt', 'rtf'], true)) {
        return ['label' => strtoupper($ext), 'bg' => '#dbeafe', 'color' => '#1d4ed8'];
    }
    if (in_array($ext, ['xls', 'xlsx', 'ods', 'csv'], true)) {
        return ['label' => strtoupper($ext), 'bg' => '#dcfce7', 'color' => '#15803d'];
    }
    if (in_array($ext, ['ppt', 'pptx', 'odp'], true)) {
        return ['label' => strtoupper($ext), 'bg' => '#ffedd5', 'color' => '#c2410c'];
    }
    if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
        return ['label' => 'IMG', 'bg' => '#f3e8ff', 'color' => '#7e22ce'];
    }
    if ($ext === 'zip') {
        return ['label' => 'ZIP', 'bg' => '#fef3c7', 'color' => '#b45309'];
    }
    if (in_array($ext, ['txt', 'md', 'json', 'xml'], true)) {
        return ['label' => strtoupper($ext), 'bg' => '#e2e8f0', 'color' => '#334155'];
    }
    return ['label' => $ext !== '' ? strtoupper(substr($ext, 0, 4)) : 'DOC', 'bg' => '#f8eae6', 'color' => '#c94a29'];
}

/**
 * Formate une taille en octets selon les conventions françaises.
 */
function doc_format_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' o';
    }
    if ($bytes < 1024 * 1024) {
        $kb = $bytes / 1024;
        return ($kb < 10 ? number_format($kb, 1, ',', ' ') : number_format($kb, 0, ',', ' ')) . ' Ko';
    }
    $mb = $bytes / (1024 * 1024);
    return number_format($mb, 1, ',', ' ') . ' Mo';
}

/**
 * Retourne le poids formaté d'un document à partir du fichier réel sur le serveur.
 */
function doc_get_size_label(array $doc): string
{
    $absPath = doc_resolve_file_path((string) ($doc['chemin_doc'] ?? ''));
    if ($absPath === null) {
        return 'Non déposé';
    }
    $size = @filesize($absPath);
    if ($size === false) {
        return 'Indisponible';
    }
    return doc_format_size((int) $size);
}

/**
 * Construit un nom de fichier propre pour l'en-tête de téléchargement (conserve l'extension réelle).
 */
function doc_get_download_name(array $doc): string
{
    $rawName = trim((string) ($doc['nom_doc'] ?? 'document'));
    $cleanName = preg_replace('/[\/\\\\:\*\?"<>\|\x00-\x1F]+/', '_', $rawName);
    $cleanName = trim((string) $cleanName, " ._\t\n\r");
    if ($cleanName === '') {
        $cleanName = 'document';
    }

    $realExt = strtolower((string) pathinfo((string) ($doc['chemin_doc'] ?? ''), PATHINFO_EXTENSION));
    if ($realExt !== '') {
        $currentExt = strtolower((string) pathinfo($cleanName, PATHINFO_EXTENSION));
        if ($currentExt !== $realExt) {
            $cleanName .= '.' . $realExt;
        }
    }

    return $cleanName;
}

/**
 * Détermine un type MIME approprié pour le téléchargement.
 */
function doc_get_mime_type(string $absPath, string $ext): string
{
    $map = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt'  => 'application/vnd.oasis.opendocument.text',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp'  => 'application/vnd.oasis.opendocument.presentation',
        'csv'  => 'text/csv; charset=utf-8',
        'txt'  => 'text/plain; charset=utf-8',
        'md'   => 'text/markdown; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'xml'  => 'application/xml; charset=utf-8',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'zip'  => 'application/zip'
    ];

    if (isset($map[$ext])) {
        return $map[$ext];
    }

    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detected = @finfo_file($finfo, $absPath);
            @finfo_close($finfo);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }
    }

    return 'application/octet-stream';
}

/**
 * Redirige vers ECFicheExp.php (pattern PRG) en rouvrant la modale de gestion.
 */
function doc_redirect_with_status(int $idExp, string $param, string $value): void
{
    $url = 'ECFicheExp.php?id_exp=' . $idExp . '&' . $param . '=' . rawurlencode($value) . '#doc-modal';
    header('Location: ' . $url);
    exit();
}

/**
 * Gère le téléchargement sécurisé via ?id_exp=<id>&download_doc=<id_doc>.
 */
function doc_handle_download(int $idExp): void
{
    if (!isset($_GET['download_doc'])) {
        return;
    }

    $idDoc = (int) $_GET['download_doc'];
    if ($idExp <= 0 || $idDoc <= 0) {
        doc_redirect_with_status($idExp, 'doc_err', 'file_missing');
    }

    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare('SELECT * FROM document WHERE id_doc = :id_doc AND id_exp = :id_exp LIMIT 1');
        $stmt->execute([
            ':id_doc' => $idDoc,
            ':id_exp' => $idExp
        ]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        doc_redirect_with_status($idExp, 'doc_err', 'db_error');
    }

    if (!$doc) {
        doc_redirect_with_status($idExp, 'doc_err', 'file_missing');
    }

    $absPath = doc_resolve_file_path((string) ($doc['chemin_doc'] ?? ''));
    if ($absPath === null) {
        doc_redirect_with_status($idExp, 'doc_err', 'file_missing');
    }

    $size = @filesize($absPath);
    if ($size === false) {
        doc_redirect_with_status($idExp, 'doc_err', 'file_missing');
    }

    $ext = strtolower((string) pathinfo($absPath, PATHINFO_EXTENSION));
    $downloadName = doc_get_download_name($doc);
    $asciiFallback = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
    $asciiFallback = str_replace(['"', '\\'], '_', (string) $asciiFallback);
    $mime = doc_get_mime_type($absPath, $ext);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $asciiFallback . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('Content-Length: ' . $size);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    readfile($absPath);
    exit();
}

/**
 * Traite l'ajout d'un document (POST multipart) puis redirige vers la modale.
 */
function doc_handle_post(int $idExp): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    // Cas où le fichier dépasse post_max_size (PHP vide alors $_POST et $_FILES)
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        doc_redirect_with_status($idExp, 'doc_err', 'post_too_large');
    }

    if (($_POST['doc_action'] ?? '') !== 'upload') {
        return;
    }

    if ($idExp <= 0 || !doc_check_exp_exists($idExp)) {
        doc_redirect_with_status($idExp, 'doc_err', 'bad_exp');
    }

    if (!isset($_FILES['fichier_doc']) || !is_array($_FILES['fichier_doc'])) {
        doc_redirect_with_status($idExp, 'doc_err', 'no_file');
    }

    $file = $_FILES['fichier_doc'];
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode !== UPLOAD_ERR_OK) {
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            doc_redirect_with_status($idExp, 'doc_err', 'too_large');
        }
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            doc_redirect_with_status($idExp, 'doc_err', 'no_file');
        }
        if ($errorCode === UPLOAD_ERR_PARTIAL) {
            doc_redirect_with_status($idExp, 'doc_err', 'partial');
        }
        doc_redirect_with_status($idExp, 'doc_err', 'upload_error');
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $origName = (string) ($file['name'] ?? '');
    $fileSize = (int) ($file['size'] ?? 0);

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        doc_redirect_with_status($idExp, 'doc_err', 'upload_error');
    }

    if ($fileSize <= 0) {
        doc_redirect_with_status($idExp, 'doc_err', 'empty_file');
    }

    if ($fileSize > DOC_MAX_FILE_SIZE) {
        doc_redirect_with_status($idExp, 'doc_err', 'too_large');
    }

    $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, DOC_ALLOWED_EXTENSIONS, true)) {
        doc_redirect_with_status($idExp, 'doc_err', 'bad_ext');
    }

    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = strtolower((string) @finfo_file($finfo, $tmpName));
            @finfo_close($finfo);
            if ($detectedMime !== '' && in_array($detectedMime, DOC_FORBIDDEN_MIMES, true)) {
                doc_redirect_with_status($idExp, 'doc_err', 'bad_mime');
            }
        }
    }

    $nomSaisi = trim((string) ($_POST['nom_doc'] ?? ''));
    $nomSaisi = (string) preg_replace('/\s+/u', ' ', $nomSaisi);
    if ($nomSaisi === '') {
        $nomSaisi = trim((string) pathinfo($origName, PATHINFO_FILENAME));
    }
    if ($nomSaisi === '') {
        $nomSaisi = 'document';
    }
    $nomDoc = mb_substr($nomSaisi, 0, 150);

    $typeDoc = trim((string) ($_POST['type_doc'] ?? ''));
    if (!in_array($typeDoc, DOC_ALLOWED_TYPES, true)) {
        $typeDoc = 'autres documents administratifs';
    }

    $descSaisie = trim((string) ($_POST['desc_doc'] ?? ''));
    $descDoc = $descSaisie !== '' ? mb_substr($descSaisie, 0, 500) : null;

    $expDir = doc_ensure_storage_dir($idExp);
    if ($expDir === null) {
        doc_redirect_with_status($idExp, 'doc_err', 'storage_not_writable');
    }

    try {
        $rand = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $rand = substr(md5(uniqid((string) mt_rand(), true)), 0, 12);
    }

    $storedName = 'doc_' . $idExp . '_' . date('Ymd_His') . '_' . $rand . '.' . $ext;
    $destAbs = $expDir . DIRECTORY_SEPARATOR . $storedName;
    $cheminRel = 'uploads/documents/exp_' . $idExp . '/' . $storedName;

    if (!@move_uploaded_file($tmpName, $destAbs)) {
        doc_redirect_with_status($idExp, 'doc_err', 'move_failed');
    }

    @chmod($destAbs, 0644);

    try {
        $bdd = doc_get_pdo();
        $sql = 'INSERT INTO document (nom_doc, type_doc, desc_doc, chemin_doc, id_exp)
                VALUES (:nom_doc, :type_doc, :desc_doc, :chemin_doc, :id_exp)';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([
            ':nom_doc'    => $nomDoc,
            ':type_doc'   => $typeDoc,
            ':desc_doc'   => $descDoc,
            ':chemin_doc' => $cheminRel,
            ':id_exp'     => $idExp
        ]);
    } catch (PDOException $e) {
        @unlink($destAbs);
        $msg = $e->getMessage();
        if ($e->getCode() === '42S22' || stripos($msg, 'Unknown column') !== false) {
            doc_redirect_with_status($idExp, 'doc_err', 'db_schema');
        }
        doc_redirect_with_status($idExp, 'doc_err', 'db_error');
    } catch (Throwable $e) {
        @unlink($destAbs);
        doc_redirect_with_status($idExp, 'doc_err', 'db_error');
    }

    doc_redirect_with_status($idExp, 'doc_msg', 'ok');
}

/**
 * Retourne le message de retour (succès ou erreur) à afficher dans la modale.
 */
function doc_get_feedback(): ?array
{
    if (isset($_GET['doc_msg']) && $_GET['doc_msg'] === 'ok') {
        return [
            'type' => 'success',
            'text' => 'Le document a bien été ajouté et enregistré dans cette expérimentation.'
        ];
    }

    if (!isset($_GET['doc_err'])) {
        return null;
    }

    $code = (string) $_GET['doc_err'];
    $messages = [
        'post_too_large'       => 'Le fichier dépasse la limite serveur (post_max_size dans php.ini).',
        'too_large'            => 'Le fichier est trop volumineux (max. 20 Mo, ou limite upload_max_filesize du serveur).',
        'no_file'              => 'Aucun fichier sélectionné. Glissez-déposez un fichier ou cliquez dans la zone dédiée.',
        'empty_file'           => 'Le fichier sélectionné est vide.',
        'partial'              => 'Le transfert du fichier a été interrompu. Veuillez réessayer.',
        'bad_ext'              => 'Format de fichier non autorisé. Extensions acceptées : PDF, Office, CSV, TXT, ODT, images, ZIP, JSON, XML, MD.',
        'bad_mime'             => 'Le contenu réel de ce fichier a été refusé par mesure de sécurité.',
        'bad_exp'              => 'Expérimentation introuvable.',
        'storage_not_writable' => 'Impossible de créer ou d’écrire dans uploads/documents/. Vérifiez les droits d’écriture (www-data sur Linux).',
        'move_failed'          => 'Erreur lors de la sauvegarde du fichier sur le serveur.',
        'file_missing'         => 'Ce fichier n’est pas disponible sur le serveur (aucun fichier physique associé).',
        'db_schema'            => 'La table document ne possède pas encore les colonnes desc_doc et chemin_doc. Exécutez l’ALTER TABLE SQL puis réessayez.',
        'db_error'             => 'Une erreur est survenue lors de l’enregistrement en base de données.',
        'upload_error'         => 'Une erreur technique est survenue pendant l’envoi du fichier.'
    ];

    return [
        'type' => 'error',
        'text' => $messages[$code] ?? $messages['upload_error']
    ];
}

/**
 * Retourne (ou initialise) un jeton CSRF de session pour sécuriser la suppression.
 */
function doc_get_delete_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['doc_csrf_token']) || !is_string($_SESSION['doc_csrf_token'])) {
        try {
            $_SESSION['doc_csrf_token'] = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            $_SESSION['doc_csrf_token'] = hash('sha256', uniqid((string) mt_rand(), true));
        }
    }
    return $_SESSION['doc_csrf_token'];
}

/**
 * Supprime un document (entrée BDD + fichier physique associé) via POST doc_action=delete.
 */
function doc_handle_delete(int $idExp): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    if (($_POST['doc_action'] ?? '') !== 'delete') {
        return;
    }

    $idDoc = isset($_POST['id_doc']) ? (int) $_POST['id_doc'] : 0;
    if ($idExp <= 0 || $idDoc <= 0) {
        doc_redirect_with_status($idExp, 'doc_err', 'bad_doc');
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessionToken = (string) ($_SESSION['doc_csrf_token'] ?? '');
    $postedToken  = (string) ($_POST['doc_csrf_token'] ?? '');
    if ($sessionToken === '' || $postedToken === '' || !hash_equals($sessionToken, $postedToken)) {
        doc_redirect_with_status($idExp, 'doc_err', 'bad_csrf');
    }

    try {
        $bdd = doc_get_pdo();
        $stmtSelect = $bdd->prepare('SELECT id_doc, chemin_doc FROM document WHERE id_doc = :id_doc AND id_exp = :id_exp LIMIT 1');
        $stmtSelect->execute([
            ':id_doc' => $idDoc,
            ':id_exp' => $idExp
        ]);
        $doc = $stmtSelect->fetch(PDO::FETCH_ASSOC);

        if (!$doc) {
            doc_redirect_with_status($idExp, 'doc_err', 'bad_doc');
        }

        $absPath = doc_resolve_file_path((string) ($doc['chemin_doc'] ?? ''));

        $stmtDelete = $bdd->prepare('DELETE FROM document WHERE id_doc = :id_doc AND id_exp = :id_exp');
        $stmtDelete->execute([
            ':id_doc' => $idDoc,
            ':id_exp' => $idExp
        ]);

        if ($stmtDelete->rowCount() <= 0) {
            doc_redirect_with_status($idExp, 'doc_err', 'delete_failed');
        }
    } catch (Throwable $e) {
        doc_redirect_with_status($idExp, 'doc_err', 'delete_failed');
    }

    if ($absPath !== null && is_file($absPath)) {
        if (!@unlink($absPath)) {
            doc_redirect_with_status($idExp, 'doc_msg', 'deleted_orphan');
        }
    }

    doc_redirect_with_status($idExp, 'doc_msg', 'deleted');
}

/**
 * Retourne le message de retour lié à une suppression (ou null si aucun).
 */
function doc_get_delete_feedback(): ?array
{
    if (isset($_GET['doc_msg'])) {
        if ($_GET['doc_msg'] === 'deleted') {
            return [
                'type' => 'success',
                'text' => 'Le document a bien été supprimé de cette expérimentation.'
            ];
        }
        if ($_GET['doc_msg'] === 'deleted_orphan') {
            return [
                'type' => 'warning',
                'text' => 'Le document a été retiré de la base, mais le fichier physique n’a pas pu être effacé du serveur (droits d’écriture).'
            ];
        }
    }

    if (!isset($_GET['doc_err'])) {
        return null;
    }

    $messages = [
        'bad_doc'       => 'Document introuvable pour cette expérimentation.',
        'bad_csrf'      => 'La demande de suppression a expiré. Rechargez la page puis réessayez.',
        'delete_failed' => 'Une erreur est survenue lors de la suppression du document.'
    ];

    $code = (string) $_GET['doc_err'];
    return isset($messages[$code]) ? ['type' => 'error', 'text' => $messages[$code]] : null;
}

/* =========================================================================
 * Extensions Projet (ECFicheProj.php) — réutilisent les helpers ci-dessus
 * sans modifier le comportement de ECFicheExp.php.
 * ========================================================================= */

/**
 * Retourne l'identifiant du projet courant depuis l'URL (insensible à la casse de la clé).
 */
function doc_get_current_proj_id(): int
{
    $get = array_change_key_case($_GET, CASE_LOWER);
    return isset($get['id_proj']) ? max(0, (int) $get['id_proj']) : 0;
}

/**
 * Vérifie qu'un projet existe bien en base.
 */
function doc_check_proj_exists(int $idProj): bool
{
    if ($idProj <= 0) {
        return false;
    }
    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare('SELECT id_proj FROM projet WHERE id_proj = :id_proj LIMIT 1');
        $stmt->execute([':id_proj' => $idProj]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Vérifie qu'une expérimentation appartient bien au projet donné.
 */
function doc_check_exp_in_proj(int $idExp, int $idProj): bool
{
    if ($idExp <= 0 || $idProj <= 0) {
        return false;
    }
    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare(
            'SELECT id_exp FROM experimentation WHERE id_exp = :id_exp AND id_proj = :id_proj LIMIT 1'
        );
        $stmt->execute([
            ':id_exp'  => $idExp,
            ':id_proj' => $idProj
        ]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Retourne le chemin absolu du répertoire racine des modèles de documents.
 */
function doc_get_modeles_root(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'modeles';
}

/**
 * Crée automatiquement uploads/documents/proj_<id>/ (+ protection .htaccess & index.html)
 * et vérifie que le dossier est accessible en écriture.
 */
function doc_ensure_proj_storage_dir(int $idProj): ?string
{
    if ($idProj <= 0) {
        return null;
    }

    $baseDir = doc_get_storage_root();
    $projDir = $baseDir . DIRECTORY_SEPARATOR . 'proj_' . $idProj;

    if (!is_dir($projDir) && !@mkdir($projDir, 0755, true) && !is_dir($projDir)) {
        return null;
    }

    $htaccessPath = $baseDir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($htaccessPath)) {
        $htaccess = "<IfModule mod_authz_core.c>\n"
            . "    <FilesMatch \"\\.(php|phtml|php[0-9]|phar|cgi|pl|py|sh)$\">\n"
            . "        Require all denied\n"
            . "    </FilesMatch>\n"
            . "</IfModule>\n";
        @file_put_contents($htaccessPath, $htaccess);
    }

    $indexPath = $baseDir . DIRECTORY_SEPARATOR . 'index.html';
    if (!file_exists($indexPath)) {
        @file_put_contents($indexPath, '');
    }

    $projIndexPath = $projDir . DIRECTORY_SEPARATOR . 'index.html';
    if (!file_exists($projIndexPath)) {
        @file_put_contents($projIndexPath, '');
    }

    if (!is_dir($projDir) || !is_writable($projDir)) {
        return null;
    }

    return $projDir;
}

/**
 * Résout de manière sécurisée un chemin relatif (uploads/modeles/...) vers un fichier réel sur le disque.
 */
function doc_resolve_modele_file_path(string $relativePath): ?string
{
    $relativePath = trim($relativePath);
    if ($relativePath === '' || strpos($relativePath, "\0") !== false) {
        return null;
    }

    $normalized = str_replace('\\', '/', $relativePath);
    $normalized = ltrim($normalized, '/');

    if (strpos($normalized, 'uploads/modeles/') !== 0 || strpos($normalized, '..') !== false) {
        return null;
    }

    $baseReal = realpath(doc_get_modeles_root());
    if ($baseReal === false) {
        return null;
    }

    $candidate = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    $realFile = realpath($candidate);
    if ($realFile === false) {
        return null;
    }

    $prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($realFile, $prefix) !== 0) {
        return null;
    }

    if (!is_file($realFile) || !is_readable($realFile)) {
        return null;
    }

    return $realFile;
}

/**
 * Retourne les modèles de projet actifs avec la liste de leurs documents types.
 */
function doc_get_modeles_projet(): array
{
    try {
        $bdd = doc_get_pdo();
        $stmtMod = $bdd->query(
            'SELECT id_modele, nom_modele, desc_modele
             FROM modele_projet
             WHERE actif_modele = 1
             ORDER BY nom_modele ASC'
        );
        $modeles = $stmtMod->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($modeles) || empty($modeles)) {
            return [];
        }

        $stmtDocs = $bdd->query(
            'SELECT id_mod_doc, nom_mod_doc, type_doc, desc_mod_doc, chemin_mod_doc, id_modele
             FROM modele_document
             ORDER BY id_mod_doc ASC'
        );
        $docsRows = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
        $docsByModele = [];
        if (is_array($docsRows)) {
            foreach ($docsRows as $docRow) {
                $mId = (int) ($docRow['id_modele'] ?? 0);
                $docsByModele[$mId][] = $docRow;
            }
        }

        foreach ($modeles as &$mod) {
            $mId = (int) $mod['id_modele'];
            $mod['documents'] = $docsByModele[$mId] ?? [];
        }
        unset($mod);

        return $modeles;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Vérifie qu'un modèle de projet actif existe en base.
 */
function doc_check_modele_exists(int $idModele): bool
{
    if ($idModele <= 0) {
        return false;
    }
    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare(
            'SELECT id_modele FROM modele_projet WHERE id_modele = :id_modele AND actif_modele = 1 LIMIT 1'
        );
        $stmt->execute([':id_modele' => $idModele]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Copie physiquement les documents d'un modèle dans uploads/documents/proj_<idProj>/
 * et les insère dans la table document (rattachés directement au projet).
 */
function doc_copy_modele_to_proj(int $idModele, int $idProj): int
{
    if ($idModele <= 0 || $idProj <= 0) {
        return 0;
    }

    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare(
            'SELECT nom_mod_doc, type_doc, desc_mod_doc, chemin_mod_doc
             FROM modele_document
             WHERE id_modele = :id_modele
             ORDER BY id_mod_doc ASC'
        );
        $stmt->execute([':id_modele' => $idModele]);
        $modDocs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return 0;
    }

    if (!is_array($modDocs) || empty($modDocs)) {
        return 0;
    }

    $projDir = doc_ensure_proj_storage_dir($idProj);
    $copiedCount = 0;

    try {
        $bdd = doc_get_pdo();
        $stmtInsert = $bdd->prepare(
            'INSERT INTO document (nom_doc, type_doc, desc_doc, chemin_doc, id_exp, id_proj)
             VALUES (:nom_doc, :type_doc, :desc_doc, :chemin_doc, NULL, :id_proj)'
        );
    } catch (Throwable $e) {
        return 0;
    }

    foreach ($modDocs as $modDoc) {
        $srcRel = (string) ($modDoc['chemin_mod_doc'] ?? '');
        $srcAbs = doc_resolve_modele_file_path($srcRel);
        $cheminRel = '';
        $destAbs = null;

        if ($srcAbs !== null && $projDir !== null) {
            $ext = strtolower((string) pathinfo($srcAbs, PATHINFO_EXTENSION));
            $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?? '';
            try {
                $rand = bin2hex(random_bytes(6));
            } catch (Throwable $e) {
                $rand = substr(md5(uniqid((string) mt_rand(), true)), 0, 12);
            }
            $storedName = 'proj_' . $idProj . '_' . date('Ymd_His') . '_' . $rand . ($ext !== '' ? '.' . $ext : '');
            $candidateDest = $projDir . DIRECTORY_SEPARATOR . $storedName;
            if (@copy($srcAbs, $candidateDest)) {
                @chmod($candidateDest, 0644);
                $destAbs = $candidateDest;
                $cheminRel = 'uploads/documents/proj_' . $idProj . '/' . $storedName;
            }
        }

        try {
            $stmtInsert->execute([
                ':nom_doc'    => mb_substr((string) ($modDoc['nom_mod_doc'] ?? 'Document'), 0, 150),
                ':type_doc'   => $modDoc['type_doc'] !== null && $modDoc['type_doc'] !== '' ? (string) $modDoc['type_doc'] : null,
                ':desc_doc'   => $modDoc['desc_mod_doc'] !== null && $modDoc['desc_mod_doc'] !== '' ? mb_substr((string) $modDoc['desc_mod_doc'], 0, 500) : null,
                ':chemin_doc' => $cheminRel,
                ':id_proj'    => $idProj
            ]);
            $copiedCount++;
        } catch (Throwable $e) {
            if ($destAbs !== null && is_file($destAbs)) {
                @unlink($destAbs);
            }
        }
    }

    return $copiedCount;
}

/**
 * Récupère tous les documents rattachés directement au projet (issus d'un modèle)
 * ainsi que ceux liés à ses expérimentations (les plus récents en premier).
 */
function doc_get_documents_from_proj(int $idProj): array
{
    if ($idProj <= 0) {
        return [];
    }
    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare(
            'SELECT d.*, e.titre_exp
             FROM document AS d
             LEFT JOIN experimentation AS e ON e.id_exp = d.id_exp
             WHERE d.id_proj = :id_proj_direct OR e.id_proj = :id_proj_exp
             ORDER BY d.id_doc DESC'
        );
        $stmt->execute([
            ':id_proj_direct' => $idProj,
            ':id_proj_exp'    => $idProj
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Redirige vers ECFicheProj.php (pattern PRG) en rouvrant la modale de gestion.
 */
function doc_proj_redirect_with_status(int $idProj, string $param, string $value): void
{
    $url = 'ECFicheProj.php?id_proj=' . $idProj . '&' . $param . '=' . rawurlencode($value) . '#doc-modal';
    header('Location: ' . $url);
    exit();
}

/**
 * Gère le téléchargement sécurisé d'un document depuis ?id_proj=<id>&download_doc=<id_doc>.
 */
function doc_proj_handle_download(int $idProj): void
{
    if (!isset($_GET['download_doc'])) {
        return;
    }

    $idDoc = (int) $_GET['download_doc'];
    if ($idProj <= 0 || $idDoc <= 0) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'file_missing');
    }

    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare(
            'SELECT d.*
             FROM document AS d
             LEFT JOIN experimentation AS e ON e.id_exp = d.id_exp
             WHERE d.id_doc = :id_doc AND (d.id_proj = :id_proj_direct OR e.id_proj = :id_proj_exp)
             LIMIT 1'
        );
        $stmt->execute([
            ':id_doc'         => $idDoc,
            ':id_proj_direct' => $idProj,
            ':id_proj_exp'    => $idProj
        ]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'db_error');
    }

    if (!$doc) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'file_missing');
    }

    $absPath = doc_resolve_file_path((string) ($doc['chemin_doc'] ?? ''));
    if ($absPath === null) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'file_missing');
    }

    $size = @filesize($absPath);
    if ($size === false) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'file_missing');
    }

    $ext = strtolower((string) pathinfo($absPath, PATHINFO_EXTENSION));
    $downloadName = doc_get_download_name($doc);
    $asciiFallback = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
    $asciiFallback = str_replace(['"', '\\'], '_', (string) $asciiFallback);
    $mime = doc_get_mime_type($absPath, $ext);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $asciiFallback . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('Content-Length: ' . $size);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    readfile($absPath);
    exit();
}

/**
 * Traite l'ajout d'un document depuis ECFicheProj.php (associé à une expérimentation du projet)
 * puis redirige vers la modale.
 */
function doc_proj_handle_post(int $idProj): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'post_too_large');
    }

    if (($_POST['doc_action'] ?? '') !== 'upload') {
        return;
    }

    if ($idProj <= 0 || !doc_check_proj_exists($idProj)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'bad_proj');
    }

    if (!function_exists('get_experimentations_from_projet')) {
        require_once __DIR__ . '/ECModel.php';
    }

    $expsProj = get_experimentations_from_projet($idProj);
    if (empty($expsProj)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'no_exp');
    }

    $idExp = isset($_POST['id_exp']) ? (int) $_POST['id_exp'] : 0;
    if (!doc_check_exp_in_proj($idExp, $idProj)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'exp_not_in_proj');
    }

    if (!isset($_FILES['fichier_doc']) || !is_array($_FILES['fichier_doc'])) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'no_file');
    }

    $file = $_FILES['fichier_doc'];
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode !== UPLOAD_ERR_OK) {
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            doc_proj_redirect_with_status($idProj, 'doc_err', 'too_large');
        }
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            doc_proj_redirect_with_status($idProj, 'doc_err', 'no_file');
        }
        if ($errorCode === UPLOAD_ERR_PARTIAL) {
            doc_proj_redirect_with_status($idProj, 'doc_err', 'partial');
        }
        doc_proj_redirect_with_status($idProj, 'doc_err', 'upload_error');
    }

    $tmpName  = (string) ($file['tmp_name'] ?? '');
    $origName = (string) ($file['name'] ?? '');
    $fileSize = (int) ($file['size'] ?? 0);

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'upload_error');
    }
    if ($fileSize <= 0) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'empty_file');
    }
    if ($fileSize > DOC_MAX_FILE_SIZE) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'too_large');
    }

    $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, DOC_ALLOWED_EXTENSIONS, true)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'bad_ext');
    }

    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = strtolower((string) @finfo_file($finfo, $tmpName));
            @finfo_close($finfo);
            if ($detectedMime !== '' && in_array($detectedMime, DOC_FORBIDDEN_MIMES, true)) {
                doc_proj_redirect_with_status($idProj, 'doc_err', 'bad_mime');
            }
        }
    }

    $nomSaisi = trim((string) ($_POST['nom_doc'] ?? ''));
    $nomSaisi = (string) preg_replace('/\s+/u', ' ', $nomSaisi);
    if ($nomSaisi === '') {
        $nomSaisi = trim((string) pathinfo($origName, PATHINFO_FILENAME));
    }
    if ($nomSaisi === '') {
        $nomSaisi = 'document';
    }
    $nomDoc = mb_substr($nomSaisi, 0, 150);

    $typeDoc = trim((string) ($_POST['type_doc'] ?? ''));
    if (!in_array($typeDoc, DOC_ALLOWED_TYPES, true)) {
        $typeDoc = 'autres documents administratifs';
    }

    $descSaisie = trim((string) ($_POST['desc_doc'] ?? ''));
    $descDoc = $descSaisie !== '' ? mb_substr($descSaisie, 0, 500) : null;

    $expDir = doc_ensure_storage_dir($idExp);
    if ($expDir === null) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'storage_not_writable');
    }

    try {
        $rand = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $rand = substr(md5(uniqid((string) mt_rand(), true)), 0, 12);
    }

    $storedName = 'doc_' . $idExp . '_' . date('Ymd_His') . '_' . $rand . '.' . $ext;
    $destAbs    = $expDir . DIRECTORY_SEPARATOR . $storedName;
    $cheminRel  = 'uploads/documents/exp_' . $idExp . '/' . $storedName;

    if (!@move_uploaded_file($tmpName, $destAbs)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'move_failed');
    }

    @chmod($destAbs, 0644);

    try {
        $bdd = doc_get_pdo();
        $stmt = $bdd->prepare(
            'INSERT INTO document (nom_doc, type_doc, desc_doc, chemin_doc, id_exp)
             VALUES (:nom_doc, :type_doc, :desc_doc, :chemin_doc, :id_exp)'
        );
        $stmt->execute([
            ':nom_doc'    => $nomDoc,
            ':type_doc'   => $typeDoc,
            ':desc_doc'   => $descDoc,
            ':chemin_doc' => $cheminRel,
            ':id_exp'     => $idExp
        ]);
    } catch (PDOException $e) {
        @unlink($destAbs);
        $msg = $e->getMessage();
        if ($e->getCode() === '42S22' || stripos($msg, 'Unknown column') !== false) {
            doc_proj_redirect_with_status($idProj, 'doc_err', 'db_schema');
        }
        doc_proj_redirect_with_status($idProj, 'doc_err', 'db_error');
    } catch (Throwable $e) {
        @unlink($destAbs);
        doc_proj_redirect_with_status($idProj, 'doc_err', 'db_error');
    }

    doc_proj_redirect_with_status($idProj, 'doc_msg', 'ok');
}

/**
 * Supprime un document appartenant au projet (entrée BDD + fichier physique) via POST doc_action=delete.
 */
function doc_proj_handle_delete(int $idProj): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    if (($_POST['doc_action'] ?? '') !== 'delete') {
        return;
    }

    $idDoc = isset($_POST['id_doc']) ? (int) $_POST['id_doc'] : 0;
    if ($idProj <= 0 || $idDoc <= 0) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'bad_doc');
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessionToken = (string) ($_SESSION['doc_csrf_token'] ?? '');
    $postedToken  = (string) ($_POST['doc_csrf_token'] ?? '');
    if ($sessionToken === '' || $postedToken === '' || !hash_equals($sessionToken, $postedToken)) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'bad_csrf');
    }

    try {
        $bdd = doc_get_pdo();
        $stmtSelect = $bdd->prepare(
            'SELECT d.id_doc, d.chemin_doc
             FROM document AS d
             LEFT JOIN experimentation AS e ON e.id_exp = d.id_exp
             WHERE d.id_doc = :id_doc AND (d.id_proj = :id_proj_direct OR e.id_proj = :id_proj_exp)
             LIMIT 1'
        );
        $stmtSelect->execute([
            ':id_doc'         => $idDoc,
            ':id_proj_direct' => $idProj,
            ':id_proj_exp'    => $idProj
        ]);
        $doc = $stmtSelect->fetch(PDO::FETCH_ASSOC);

        if (!$doc) {
            doc_proj_redirect_with_status($idProj, 'doc_err', 'bad_doc');
        }

        $absPath = doc_resolve_file_path((string) ($doc['chemin_doc'] ?? ''));

        $stmtDelete = $bdd->prepare(
            'DELETE FROM document WHERE id_doc = :id_doc'
        );
        $stmtDelete->execute([
            ':id_doc' => $idDoc
        ]);

        if ($stmtDelete->rowCount() <= 0) {
            doc_proj_redirect_with_status($idProj, 'doc_err', 'delete_failed');
        }
    } catch (Throwable $e) {
        doc_proj_redirect_with_status($idProj, 'doc_err', 'delete_failed');
    }

    if ($absPath !== null && is_file($absPath)) {
        if (!@unlink($absPath)) {
            doc_proj_redirect_with_status($idProj, 'doc_msg', 'deleted_orphan');
        }
    }

    doc_proj_redirect_with_status($idProj, 'doc_msg', 'deleted');
}

/**
 * Retourne le message de retour pour les erreurs spécifiques projet, ou délègue à doc_get_feedback().
 */
function doc_proj_get_feedback(): ?array
{
    if (isset($_GET['doc_err'])) {
        $projMessages = [
            'bad_proj'        => 'Projet introuvable.',
            'no_exp'          => 'Ce projet ne contient aucune expérimentation : créez-en une avant d’ajouter un document.',
            'exp_not_in_proj' => 'L’expérimentation sélectionnée n’appartient pas à ce projet.'
        ];
        $code = (string) $_GET['doc_err'];
        if (isset($projMessages[$code])) {
            return [
                'type' => 'error',
                'text' => $projMessages[$code]
            ];
        }
    }

    return doc_get_feedback();
}