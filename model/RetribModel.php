<?php
/**
 * Gestion des rétributions / subventions, codes (Amazon, LimeSurvey, etc.) et attributions aux participants.
 * Réutilise get_bdd() fourni par model/ECModel.php (chargé via controller/ECController.php).
 * Aucune dépendance JavaScript requise.
 */

if (!defined('RETRIB_ALLOWED_TYPES')) {
    define('RETRIB_ALLOWED_TYPES', [
        'Code réduction',
        'Bon d\'achat',
        'Coupon LimeSurvey',
        'Virement bancaire',
        'Chèque',
        'Espèces',
        'Crédit universitaire',
        'Autre'
    ]);
}

if (!defined('RETRIB_ALLOWED_CURRENCIES')) {
    define('RETRIB_ALLOWED_CURRENCIES', ['€', '$', '£', 'CHF', 'Crédits', 'Autre']);
}

if (!defined('RETRIB_MAX_BATCH_GEN')) {
    define('RETRIB_MAX_BATCH_GEN', 200);
}

if (!defined('RETRIB_MAX_BATCH_IMPORT')) {
    define('RETRIB_MAX_BATCH_IMPORT', 500);
}

function retrib_get_current_exp_id(): int
{
    $get = array_change_key_case($_GET, CASE_LOWER);
    return isset($get['id_exp']) ? max(0, (int) $get['id_exp']) : 0;
}

function retrib_get_allowed_types(): array
{
    return RETRIB_ALLOWED_TYPES;
}

function retrib_get_allowed_currencies(): array
{
    return RETRIB_ALLOWED_CURRENCIES;
}

function retrib_get_pdo(): PDO
{
    if (!function_exists('get_bdd')) {
        require_once __DIR__ . '/ECModel.php';
    }
    $bdd = get_bdd();
    $bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $bdd;
}

function retrib_get_csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['retrib_csrf_token']) || !is_string($_SESSION['retrib_csrf_token'])) {
        try {
            $_SESSION['retrib_csrf_token'] = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            $_SESSION['retrib_csrf_token'] = hash('sha256', uniqid((string) mt_rand(), true));
        }
    }
    return $_SESSION['retrib_csrf_token'];
}

function retrib_verify_csrf(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessionToken = (string) ($_SESSION['retrib_csrf_token'] ?? '');
    $postedToken  = (string) ($_POST['retrib_csrf_token'] ?? '');
    if ($sessionToken === '' || $postedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $postedToken);
}

function retrib_redirect(int $idExp, string $param, string $value, string $hash = 'retrib-section', string $ctx = '', array $extra = []): void
{
    $query = [
        'id_exp' => $idExp,
        $param   => $value
    ];
    if ($ctx !== '') {
        $query['retrib_ctx'] = $ctx;
    }
    foreach ($extra as $k => $v) {
        $query[$k] = $v;
    }
    $url = 'ECListePart.php?' . http_build_query($query) . ($hash !== '' ? '#' . ltrim($hash, '#') : '');
    header('Location: ' . $url);
    exit();
}

function retrib_parse_amount(string $raw): ?string
{
    $clean = str_replace([' ', "\xc2\xa0", ','], ['', '', '.'], trim($raw));
    if ($clean === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $clean)) {
        return null;
    }
    $val = (float) $clean;
    if ($val < 0 || $val > 99999999.99) {
        return null;
    }
    return number_format($val, 2, '.', '');
}

function retrib_format_amount($amount): string
{
    $val = (float) $amount;
    if (abs($val - round($val)) < 0.005) {
        return number_format($val, 0, ',', ' ');
    }
    return number_format($val, 2, ',', ' ');
}

function retrib_sanitize_url(string $raw): ?string
{
    $url = trim($raw);
    if ($url === '') {
        return null;
    }
    if (!preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*:#', $url)) {
        $url = 'https://' . $url;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return '__INVALID__';
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '__INVALID__';
    }
    return mb_substr($url, 0, 255);
}

function retrib_is_safe_url(?string $url): bool
{
    if ($url === null || trim($url) === '') {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

function retrib_exp_exists(int $idExp): bool
{
    if ($idExp <= 0) {
        return false;
    }
    try {
        $bdd = retrib_get_pdo();
        $stmt = $bdd->prepare('SELECT 1 FROM EXPERIMENTATION WHERE id_exp = :id_exp LIMIT 1');
        $stmt->execute([':id_exp' => $idExp]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function retrib_get_by_exp(int $idExp): array
{
    if ($idExp <= 0) {
        return [];
    }
    try {
        $bdd = retrib_get_pdo();
        $sql = 'SELECT r.*,
                       (SELECT COUNT(*) FROM attribution_retrib a WHERE a.id_retrib = r.id_retrib) AS nb_attributions
                FROM retribution r
                WHERE r.id_exp = :id_exp
                ORDER BY r.actif_retrib DESC, r.id_retrib DESC';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([':id_exp' => $idExp]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

function retrib_get_code_stats_by_exp(int $idExp): array
{
    if ($idExp <= 0) {
        return [];
    }
    try {
        $bdd = retrib_get_pdo();
        $sql = 'SELECT c.id_retrib,
                       COUNT(*) AS total,
                       SUM(CASE WHEN c.statut_code = \'disponible\' THEN 1 ELSE 0 END) AS dispo,
                       SUM(CASE WHEN c.statut_code = \'attribue\' THEN 1 ELSE 0 END) AS attribue,
                       SUM(CASE WHEN c.statut_code = \'revoque\' THEN 1 ELSE 0 END) AS revoque
                FROM code_retrib c
                INNER JOIN retribution r ON r.id_retrib = c.id_retrib
                WHERE r.id_exp = :id_exp
                GROUP BY c.id_retrib';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([':id_exp' => $idExp]);
        $stats = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stats[(int) $row['id_retrib']] = [
                'total'    => (int) $row['total'],
                'dispo'    => (int) $row['dispo'],
                'attribue' => (int) $row['attribue'],
                'revoque'  => (int) $row['revoque']
            ];
        }
        return $stats;
    } catch (Throwable $e) {
        return [];
    }
}

function retrib_get_codes_by_exp(int $idExp): array
{
    if ($idExp <= 0) {
        return [];
    }
    try {
        $bdd = retrib_get_pdo();
        $sql = 'SELECT c.*,
                       u.nom_util,
                       u.prenom_util,
                       a.date_attrib
                FROM code_retrib c
                INNER JOIN retribution r ON r.id_retrib = c.id_retrib
                LEFT JOIN attribution_retrib a ON a.id_code = c.id_code
                LEFT JOIN UTILISATEUR u ON u.id_util = a.id_util
                WHERE r.id_exp = :id_exp
                ORDER BY FIELD(c.statut_code, \'disponible\', \'attribue\', \'revoque\'), c.id_code DESC';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([':id_exp' => $idExp]);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rid = (int) $row['id_retrib'];
            if (!isset($grouped[$rid])) {
                $grouped[$rid] = [];
            }
            $grouped[$rid][] = $row;
        }
        return $grouped;
    } catch (Throwable $e) {
        return [];
    }
}

function retrib_get_attributions_by_util(int $idExp): array
{
    if ($idExp <= 0) {
        return [];
    }
    try {
        $bdd = retrib_get_pdo();
        $sql = 'SELECT a.*,
                       r.type_retrib,
                       r.plateforme_retrib,
                       r.url_retrib,
                       c.valeur_code
                FROM attribution_retrib a
                INNER JOIN retribution r ON r.id_retrib = a.id_retrib
                LEFT JOIN code_retrib c ON c.id_code = a.id_code
                WHERE a.id_exp = :id_exp
                ORDER BY a.date_attrib DESC, a.id_attrib DESC';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([':id_exp' => $idExp]);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = (int) $row['id_util'];
            if (!isset($grouped[$uid])) {
                $grouped[$uid] = [];
            }
            $grouped[$uid][] = $row;
        }
        return $grouped;
    } catch (Throwable $e) {
        return [];
    }
}

function retrib_generate_random_string(int $length): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIdx = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $maxIdx)];
    }
    return $out;
}

function retrib_handle_export_csv(int $idExp): void
{
    if (!isset($_GET['export_codes'])) {
        return;
    }
    $idRetrib = (int) $_GET['export_codes'];
    if ($idExp <= 0 || $idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_retrib');
    }

    try {
        $bdd = retrib_get_pdo();
        $stmtR = $bdd->prepare('SELECT id_retrib, plateforme_retrib, type_retrib, montant_retrib, devise_retrib
                                FROM retribution
                                WHERE id_retrib = :id_retrib AND id_exp = :id_exp LIMIT 1');
        $stmtR->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
        $retrib = $stmtR->fetch(PDO::FETCH_ASSOC);
        if (!$retrib) {
            retrib_redirect($idExp, 'retrib_err', 'bad_retrib');
        }

        $stmtC = $bdd->prepare('SELECT c.valeur_code, c.statut_code, u.nom_util, u.prenom_util, a.date_attrib
                                FROM code_retrib c
                                LEFT JOIN attribution_retrib a ON a.id_code = c.id_code
                                LEFT JOIN UTILISATEUR u ON u.id_util = a.id_util
                                WHERE c.id_retrib = :id_retrib
                                ORDER BY c.id_code ASC');
        $stmtC->execute([':id_retrib' => $idRetrib]);
        $codes = $stmtC->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        retrib_redirect($idExp, 'retrib_err', 'db_error');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) ($retrib['plateforme_retrib'] ?: $retrib['type_retrib']));
    $slug = trim((string) $slug, '_') ?: 'codes';
    $filename = 'codes_exp' . $idExp . '_' . $slug . '_' . date('Ymd') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');

    $out = fopen('php://output', 'wb');
    fputcsv($out, ['token', 'statut', 'participant', 'montant', 'plateforme', 'date_attribution'], ',', '"', '');
    $montantLabel = retrib_format_amount($retrib['montant_retrib']) . ' ' . $retrib['devise_retrib'];
    foreach ($codes as $c) {
        $participant = trim((string) ($c['prenom_util'] ?? '') . ' ' . (string) ($c['nom_util'] ?? ''));
        fputcsv($out, [
            (string) $c['valeur_code'],
            (string) $c['statut_code'],
            $participant,
            $montantLabel,
            (string) $retrib['plateforme_retrib'],
            (string) ($c['date_attrib'] ?? '')
        ], ',', '"', '');
    }
    fclose($out);
    exit();
}

function retrib_handle_post(int $idExp): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    $action = (string) ($_POST['retrib_action'] ?? '');
    if ($action === '') {
        return;
    }

    if (!retrib_verify_csrf()) {
        retrib_redirect($idExp, 'retrib_err', 'bad_csrf');
    }

    if ($idExp <= 0 || !retrib_exp_exists($idExp)) {
        retrib_redirect($idExp, 'retrib_err', 'bad_exp');
    }

    switch ($action) {
        case 'create_retrib':
            retrib_action_create($idExp);
            break;
        case 'update_retrib':
            retrib_action_update($idExp);
            break;
        case 'toggle_retrib':
            retrib_action_toggle($idExp);
            break;
        case 'delete_retrib':
            retrib_action_delete($idExp);
            break;
        case 'generate_codes':
            retrib_action_generate_codes($idExp);
            break;
        case 'import_codes':
            retrib_action_import_codes($idExp);
            break;
        case 'delete_code':
            retrib_action_delete_code($idExp);
            break;
        case 'assign_retrib':
            retrib_action_assign($idExp);
            break;
        case 'mark_remis':
            retrib_action_mark_remis($idExp);
            break;
        default:
            retrib_redirect($idExp, 'retrib_err', 'unknown_action');
    }
}

function retrib_validate_fields(): array
{
    $montant = retrib_parse_amount((string) ($_POST['montant_retrib'] ?? ''));
    if ($montant === null) {
        return ['ok' => false, 'err' => 'bad_amount'];
    }

    $devise = trim((string) ($_POST['devise_retrib'] ?? '€'));
    if ($devise === 'Autre') {
        $devise = trim((string) ($_POST['devise_custom'] ?? ''));
    }
    if ($devise === '') {
        $devise = '€';
    }
    $devise = mb_substr($devise, 0, 10);

    $type = trim((string) ($_POST['type_retrib'] ?? ''));
    if (!in_array($type, RETRIB_ALLOWED_TYPES, true)) {
        $type = 'Autre';
    }

    $plateforme = trim((string) ($_POST['plateforme_retrib'] ?? ''));
    $plateforme = mb_substr($plateforme, 0, 100);

    $url = retrib_sanitize_url((string) ($_POST['url_retrib'] ?? ''));
    if ($url === '__INVALID__') {
        return ['ok' => false, 'err' => 'bad_url'];
    }

    $descRaw = trim((string) ($_POST['desc_retrib'] ?? ''));
    $desc = $descRaw !== '' ? mb_substr($descRaw, 0, 500) : null;

    $utiliseCode = isset($_POST['utilise_code']) ? 1 : 0;

    return [
        'ok'           => true,
        'montant'      => $montant,
        'devise'       => $devise,
        'type'         => $type,
        'plateforme'   => $plateforme,
        'url'          => $url,
        'desc'         => $desc,
        'utilise_code' => $utiliseCode
    ];
}

function retrib_action_create(int $idExp): void
{
    $data = retrib_validate_fields();
    if (!$data['ok']) {
        retrib_redirect($idExp, 'retrib_err', $data['err'], 'retrib-add', 'add');
    }

    try {
        $bdd = retrib_get_pdo();
        $sql = 'INSERT INTO retribution (montant_retrib, devise_retrib, type_retrib, plateforme_retrib, url_retrib, desc_retrib, utilise_code, actif_retrib, id_exp)
                VALUES (:montant, :devise, :type, :plateforme, :url, :desc, :utilise_code, 1, :id_exp)';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([
            ':montant'      => $data['montant'],
            ':devise'       => $data['devise'],
            ':type'         => $data['type'],
            ':plateforme'   => $data['plateforme'],
            ':url'          => $data['url'],
            ':desc'         => $data['desc'],
            ':utilise_code' => $data['utilise_code'],
            ':id_exp'       => $idExp
        ]);
    } catch (PDOException $e) {
        error_log('[RetribModel create] ' . $e->getMessage());
        if ((string) $e->getCode() === '42S02') {
            retrib_redirect($idExp, 'retrib_err', 'db_schema', 'retrib-add', 'add');
        }
        retrib_redirect($idExp, 'retrib_err', 'db_error', 'retrib-add', 'add');
    }

    retrib_redirect($idExp, 'retrib_msg', 'created', 'retrib-section');
}

function retrib_action_update(int $idExp): void
{
    $idRetrib = (int) ($_POST['id_retrib'] ?? 0);
    if ($idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
    }

    $data = retrib_validate_fields();
    if (!$data['ok']) {
        retrib_redirect($idExp, 'retrib_err', $data['err'], 'retrib-edit-' . $idRetrib, 'edit_' . $idRetrib);
    }

    $actif = isset($_POST['actif_retrib']) ? 1 : 0;

    try {
        $bdd = retrib_get_pdo();
        $sql = 'UPDATE retribution
                SET montant_retrib = :montant,
                    devise_retrib = :devise,
                    type_retrib = :type,
                    plateforme_retrib = :plateforme,
                    url_retrib = :url,
                    desc_retrib = :desc,
                    utilise_code = :utilise_code,
                    actif_retrib = :actif
                WHERE id_retrib = :id_retrib AND id_exp = :id_exp';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([
            ':montant'      => $data['montant'],
            ':devise'       => $data['devise'],
            ':type'         => $data['type'],
            ':plateforme'   => $data['plateforme'],
            ':url'          => $data['url'],
            ':desc'         => $data['desc'],
            ':utilise_code' => $data['utilise_code'],
            ':actif'        => $actif,
            ':id_retrib'    => $idRetrib,
            ':id_exp'       => $idExp
        ]);
    } catch (Throwable $e) {
        error_log('[RetribModel update] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', 'retrib-edit-' . $idRetrib, 'edit_' . $idRetrib);
    }

    retrib_redirect($idExp, 'retrib_msg', 'updated', 'retrib-section');
}

function retrib_action_toggle(int $idExp): void
{
    $idRetrib = (int) ($_POST['id_retrib'] ?? 0);
    if ($idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
    }

    try {
        $bdd = retrib_get_pdo();
        $stmt = $bdd->prepare('UPDATE retribution SET actif_retrib = 1 - actif_retrib WHERE id_retrib = :id_retrib AND id_exp = :id_exp');
        $stmt->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
    } catch (Throwable $e) {
        error_log('[RetribModel toggle] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', 'retrib-section');
    }

    retrib_redirect($idExp, 'retrib_msg', 'toggled', 'retrib-section');
}

function retrib_action_delete(int $idExp): void
{
    $idRetrib = (int) ($_POST['id_retrib'] ?? 0);
    if ($idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
    }

    try {
        $bdd = retrib_get_pdo();
        $check = $bdd->prepare('SELECT COUNT(*) FROM attribution_retrib WHERE id_retrib = :id_retrib AND id_exp = :id_exp');
        $check->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
        if ((int) $check->fetchColumn() > 0) {
            retrib_redirect($idExp, 'retrib_err', 'has_attributions', 'retrib-section');
        }

        $stmt = $bdd->prepare('DELETE FROM retribution WHERE id_retrib = :id_retrib AND id_exp = :id_exp');
        $stmt->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
    } catch (PDOException $e) {
        error_log('[RetribModel delete] ' . $e->getMessage());
        if ((string) $e->getCode() === '23000') {
            retrib_redirect($idExp, 'retrib_err', 'has_attributions', 'retrib-section');
        }
        retrib_redirect($idExp, 'retrib_err', 'db_error', 'retrib-section');
    }

    retrib_redirect($idExp, 'retrib_msg', 'deleted', 'retrib-section');
}

function retrib_action_generate_codes(int $idExp): void
{
    $idRetrib = (int) ($_POST['id_retrib'] ?? 0);
    $ctx = 'codes_' . $idRetrib;
    $hash = 'retrib-codes-' . $idRetrib;

    $qty = (int) ($_POST['code_qty'] ?? 0);
    $len = (int) ($_POST['code_len'] ?? 8);
    $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_POST['code_prefix'] ?? ''))));
    $prefix = substr($prefix, 0, 30);

    if ($idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
    }
    if ($qty < 1 || $qty > RETRIB_MAX_BATCH_GEN) {
        retrib_redirect($idExp, 'retrib_err', 'bad_qty', $hash, $ctx);
    }
    if ($len < 6 || $len > 16) {
        $len = 8;
    }

    try {
        $bdd = retrib_get_pdo();
        $chk = $bdd->prepare('SELECT 1 FROM retribution WHERE id_retrib = :id_retrib AND id_exp = :id_exp LIMIT 1');
        $chk->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
        if (!$chk->fetchColumn()) {
            retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
        }

        $bdd->beginTransaction();
        $ins = $bdd->prepare('INSERT IGNORE INTO code_retrib (valeur_code, statut_code, id_retrib) VALUES (:val, \'disponible\', :id_retrib)');
        $created = 0;
        $attempts = 0;
        $maxAttempts = $qty * 10;

        while ($created < $qty && $attempts < $maxAttempts) {
            $attempts++;
            $code = $prefix . retrib_generate_random_string($len);
            $ins->execute([':val' => $code, ':id_retrib' => $idRetrib]);
            if ($ins->rowCount() > 0) {
                $created++;
            }
        }
        $bdd->commit();
    } catch (Throwable $e) {
        if (isset($bdd) && $bdd->inTransaction()) {
            $bdd->rollBack();
        }
        error_log('[RetribModel gen_codes] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', $hash, $ctx);
    }

    retrib_redirect($idExp, 'retrib_msg', 'codes_generated', $hash, $ctx, ['retrib_n' => $created]);
}

function retrib_action_import_codes(int $idExp): void
{
    $idRetrib = (int) ($_POST['id_retrib'] ?? 0);
    $ctx = 'codes_' . $idRetrib;
    $hash = 'retrib-codes-' . $idRetrib;

    $rawList = trim((string) ($_POST['codes_list'] ?? ''));
    if ($idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
    }
    if ($rawList === '') {
        retrib_redirect($idExp, 'retrib_err', 'empty_codes', $hash, $ctx);
    }

    $parts = preg_split('/[\r\n,;]+/', $rawList);
    $codes = [];
    foreach ($parts as $p) {
        $c = trim((string) $p);
        if ($c !== '') {
            $codes[] = mb_substr($c, 0, 100);
        }
    }
    if (empty($codes)) {
        retrib_redirect($idExp, 'retrib_err', 'empty_codes', $hash, $ctx);
    }
    if (count($codes) > RETRIB_MAX_BATCH_IMPORT) {
        $codes = array_slice($codes, 0, RETRIB_MAX_BATCH_IMPORT);
    }

    try {
        $bdd = retrib_get_pdo();
        $chk = $bdd->prepare('SELECT 1 FROM retribution WHERE id_retrib = :id_retrib AND id_exp = :id_exp LIMIT 1');
        $chk->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
        if (!$chk->fetchColumn()) {
            retrib_redirect($idExp, 'retrib_err', 'bad_retrib', 'retrib-section');
        }

        $bdd->beginTransaction();
        $ins = $bdd->prepare('INSERT IGNORE INTO code_retrib (valeur_code, statut_code, id_retrib) VALUES (:val, \'disponible\', :id_retrib)');
        $added = 0;
        $skipped = 0;
        foreach ($codes as $code) {
            $ins->execute([':val' => $code, ':id_retrib' => $idRetrib]);
            if ($ins->rowCount() > 0) {
                $added++;
            } else {
                $skipped++;
            }
        }
        $bdd->commit();
    } catch (Throwable $e) {
        if (isset($bdd) && $bdd->inTransaction()) {
            $bdd->rollBack();
        }
        error_log('[RetribModel import_codes] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', $hash, $ctx);
    }

    retrib_redirect($idExp, 'retrib_msg', 'codes_imported', $hash, $ctx, ['retrib_n' => $added, 'retrib_skip' => $skipped]);
}

function retrib_action_delete_code(int $idExp): void
{
    $idRetrib = (int) ($_POST['id_retrib'] ?? 0);
    $idCode   = (int) ($_POST['id_code'] ?? 0);
    $ctx = 'codes_' . $idRetrib;
    $hash = 'retrib-codes-' . $idRetrib;

    if ($idRetrib <= 0 || $idCode <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_code', $hash, $ctx);
    }

    try {
        $bdd = retrib_get_pdo();
        $sql = 'DELETE c FROM code_retrib c
                INNER JOIN retribution r ON r.id_retrib = c.id_retrib
                WHERE c.id_code = :id_code
                  AND c.id_retrib = :id_retrib
                  AND r.id_exp = :id_exp
                  AND c.statut_code = \'disponible\'';
        $stmt = $bdd->prepare($sql);
        $stmt->execute([
            ':id_code'   => $idCode,
            ':id_retrib' => $idRetrib,
            ':id_exp'    => $idExp
        ]);
        if ($stmt->rowCount() <= 0) {
            retrib_redirect($idExp, 'retrib_err', 'code_locked', $hash, $ctx);
        }
    } catch (Throwable $e) {
        error_log('[RetribModel delete_code] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', $hash, $ctx);
    }

    retrib_redirect($idExp, 'retrib_msg', 'code_deleted', $hash, $ctx);
}

function retrib_action_assign(int $idExp): void
{
    $idUtil     = (int) ($_POST['id_util'] ?? 0);
    $idRetrib   = (int) ($_POST['id_retrib'] ?? 0);
    $idCode     = (int) ($_POST['id_code'] ?? 0);
    $manualCode = trim((string) ($_POST['manual_code'] ?? ''));
    $noteRaw    = trim((string) ($_POST['note_attrib'] ?? ''));
    $note       = $noteRaw !== '' ? mb_substr($noteRaw, 0, 255) : null;

    $ctx = 'pay_' . $idUtil;
    $hash = 'retrib-pay-' . $idUtil;

    if ($idUtil <= 0 || $idRetrib <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_assign', $hash, $ctx);
    }

    try {
        $bdd = retrib_get_pdo();

        $chkPart = $bdd->prepare('SELECT 1 FROM travailler t INNER JOIN UTILISATEUR u ON u.id_util = t.id_util WHERE t.id_exp = :id_exp AND t.id_util = :id_util AND u.type_util = \'externe\' LIMIT 1');
        $chkPart->execute([':id_exp' => $idExp, ':id_util' => $idUtil]);
        if (!$chkPart->fetchColumn()) {
            retrib_redirect($idExp, 'retrib_err', 'bad_part', 'retrib-section');
        }

        $bdd->beginTransaction();

        $stmtR = $bdd->prepare('SELECT * FROM retribution WHERE id_retrib = :id_retrib AND id_exp = :id_exp AND actif_retrib = 1 LIMIT 1');
        $stmtR->execute([':id_retrib' => $idRetrib, ':id_exp' => $idExp]);
        $retrib = $stmtR->fetch(PDO::FETCH_ASSOC);
        if (!$retrib) {
            $bdd->rollBack();
            retrib_redirect($idExp, 'retrib_err', 'bad_retrib', $hash, $ctx);
        }

        $chosenCodeId = null;

        if ((int) $retrib['utilise_code'] === 1) {
            if ($manualCode !== '') {
                $manualCode = mb_substr($manualCode, 0, 100);
                $selExisting = $bdd->prepare('SELECT id_code, statut_code FROM code_retrib WHERE id_retrib = :id_retrib AND valeur_code = :val LIMIT 1 FOR UPDATE');
                $selExisting->execute([':id_retrib' => $idRetrib, ':val' => $manualCode]);
                $existing = $selExisting->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    if ($existing['statut_code'] !== 'disponible') {
                        $bdd->rollBack();
                        retrib_redirect($idExp, 'retrib_err', 'duplicate_code', $hash, $ctx);
                    }
                    $chosenCodeId = (int) $existing['id_code'];
                    $updCode = $bdd->prepare('UPDATE code_retrib SET statut_code = \'attribue\' WHERE id_code = :id_code');
                    $updCode->execute([':id_code' => $chosenCodeId]);
                } else {
                    $insCode = $bdd->prepare('INSERT INTO code_retrib (valeur_code, statut_code, id_retrib) VALUES (:val, \'attribue\', :id_retrib)');
                    $insCode->execute([':val' => $manualCode, ':id_retrib' => $idRetrib]);
                    $chosenCodeId = (int) $bdd->lastInsertId();
                }
            } elseif ($idCode > 0) {
                $selCode = $bdd->prepare('SELECT id_code FROM code_retrib WHERE id_code = :id_code AND id_retrib = :id_retrib AND statut_code = \'disponible\' LIMIT 1 FOR UPDATE');
                $selCode->execute([':id_code' => $idCode, ':id_retrib' => $idRetrib]);
                $found = $selCode->fetchColumn();
                if (!$found) {
                    $bdd->rollBack();
                    retrib_redirect($idExp, 'retrib_err', 'code_mismatch', $hash, $ctx);
                }
                $chosenCodeId = (int) $found;
                $updCode = $bdd->prepare('UPDATE code_retrib SET statut_code = \'attribue\' WHERE id_code = :id_code');
                $updCode->execute([':id_code' => $chosenCodeId]);
            } else {
                $selCode = $bdd->prepare('SELECT id_code FROM code_retrib WHERE id_retrib = :id_retrib AND statut_code = \'disponible\' ORDER BY id_code ASC LIMIT 1 FOR UPDATE');
                $selCode->execute([':id_retrib' => $idRetrib]);
                $found = $selCode->fetchColumn();
                if (!$found) {
                    $bdd->rollBack();
                    retrib_redirect($idExp, 'retrib_err', 'no_code_available', $hash, $ctx);
                }
                $chosenCodeId = (int) $found;
                $updCode = $bdd->prepare('UPDATE code_retrib SET statut_code = \'attribue\' WHERE id_code = :id_code');
                $updCode->execute([':id_code' => $chosenCodeId]);
            }
        }

        $insAttrib = $bdd->prepare('INSERT INTO attribution_retrib (montant_attrib, devise_attrib, note_attrib, statut_attrib, id_retrib, id_code, id_util, id_exp)
                                    VALUES (:montant, :devise, :note, \'attribue\', :id_retrib, :id_code, :id_util, :id_exp)');
        $insAttrib->execute([
            ':montant'   => $retrib['montant_retrib'],
            ':devise'    => $retrib['devise_retrib'],
            ':note'      => $note,
            ':id_retrib' => $idRetrib,
            ':id_code'   => $chosenCodeId,
            ':id_util'   => $idUtil,
            ':id_exp'    => $idExp
        ]);

        $bdd->commit();
    } catch (Throwable $e) {
        if (isset($bdd) && $bdd->inTransaction()) {
            $bdd->rollBack();
        }
        error_log('[RetribModel assign] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', $hash, $ctx);
    }

    retrib_redirect($idExp, 'retrib_msg', 'assigned', $hash, $ctx);
}

function retrib_action_mark_remis(int $idExp): void
{
    $idAttrib = (int) ($_POST['id_attrib'] ?? 0);
    $idUtil   = (int) ($_POST['id_util'] ?? 0);
    $ctx = 'pay_' . $idUtil;
    $hash = 'retrib-pay-' . $idUtil;

    if ($idAttrib <= 0 || $idUtil <= 0) {
        retrib_redirect($idExp, 'retrib_err', 'bad_assign', $hash, $ctx);
    }

    try {
        $bdd = retrib_get_pdo();
        $stmt = $bdd->prepare('UPDATE attribution_retrib SET statut_attrib = \'remis\' WHERE id_attrib = :id_attrib AND id_util = :id_util AND id_exp = :id_exp');
        $stmt->execute([':id_attrib' => $idAttrib, ':id_util' => $idUtil, ':id_exp' => $idExp]);
    } catch (Throwable $e) {
        error_log('[RetribModel mark_remis] ' . $e->getMessage());
        retrib_redirect($idExp, 'retrib_err', 'db_error', $hash, $ctx);
    }

    retrib_redirect($idExp, 'retrib_msg', 'marked_remis', $hash, $ctx);
}

function retrib_get_feedback(): ?array
{
    $ctx = (string) ($_GET['retrib_ctx'] ?? '');

    if (isset($_GET['retrib_msg'])) {
        $code = (string) $_GET['retrib_msg'];
        $n    = (int) ($_GET['retrib_n'] ?? 0);
        $skip = (int) ($_GET['retrib_skip'] ?? 0);

        $messages = [
            'created'         => 'Le moyen de rétribution a bien été ajouté à cette expérimentation.',
            'updated'         => 'Le moyen de rétribution a bien été mis à jour.',
            'toggled'         => 'Le statut du moyen de rétribution a été modifié.',
            'deleted'         => 'Le moyen de rétribution (et ses codes non attribués) a bien été supprimé.',
            'codes_generated' => $n . ' code(s) unique(s) généré(s) et ajouté(s) au stock.',
            'codes_imported'  => $n . ' code(s) importé(s) avec succès' . ($skip > 0 ? ' (' . $skip . ' doublon(s) ignoré(s)).' : '.'),
            'code_deleted'    => 'Le code disponible a été supprimé du stock.',
            'assigned'        => 'La rétribution a bien été attribuée au participant.',
            'marked_remis'    => 'La rétribution est désormais marquée comme remise.'
        ];

        if (isset($messages[$code])) {
            return ['type' => 'success', 'text' => $messages[$code], 'ctx' => $ctx];
        }
    }

    if (isset($_GET['retrib_err'])) {
        $code = (string) $_GET['retrib_err'];
        $errors = [
            'bad_csrf'          => 'Jeton de sécurité invalide ou expiré. Rechargez la page puis réessayez.',
            'bad_exp'           => 'Expérimentation introuvable.',
            'bad_retrib'        => 'Moyen de rétribution introuvable ou inactif pour cette expérimentation.',
            'bad_amount'        => 'Montant invalide. Indiquez un nombre positif (ex. : 10 ou 12,50).',
            'bad_url'           => 'URL du site invalide (utilisez une adresse http:// ou https://).',
            'bad_qty'           => 'Quantité invalide (entier entre 1 et ' . RETRIB_MAX_BATCH_GEN . ').',
            'empty_codes'       => 'Aucun code valide détecté. Saisissez au moins un code.',
            'bad_code'          => 'Code introuvable.',
            'code_locked'       => 'Impossible de supprimer un code déjà attribué à un participant.',
            'code_mismatch'     => 'Le code sélectionné n’est plus disponible ou n’appartient pas au moyen de rétribution choisi.',
            'has_attributions'  => 'Ce moyen a déjà été attribué à au moins un participant. Désactivez-le plutôt que de le supprimer pour préserver l’historique.',
            'bad_part'          => 'Ce participant n’est pas inscrit à cette expérimentation.',
            'bad_assign'        => 'Données d’attribution incomplètes.',
            'duplicate_code'    => 'Ce code a déjà été attribué ou révoqué pour ce moyen de rétribution.',
            'no_code_available' => 'Aucun code disponible pour ce moyen. Générez ou importez des codes (ou saisissez un code à la volée).',
            'db_schema'         => 'Les tables retribution / code_retrib / attribution_retrib n’existent pas encore. Exécutez le script SQL d’abord.',
            'db_error'          => 'Erreur base de données lors de l’opération (détail dans error.log).',
            'unknown_action'    => 'Action non reconnue.'
        ];
        return ['type' => 'error', 'text' => $errors[$code] ?? $errors['db_error'], 'ctx' => $ctx];
    }

    return null;
}