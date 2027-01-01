<?php



function get_participants_from_exp($id): array
{
    $bdd = get_bdd();
    $sql = "SELECT
                u.id_util,
                u.nom_util,
                u.prenom_util,
                u.type_util,
                u.date_util,
                u.genre_util,
                u.langues_util,
                u.contr_util,
                u.spec_util,
                MAX(t.num_ordre) AS num_ordre,
                MAX(r.nom_role) AS nom_role,
                MAX(CASE WHEN t.id_util IS NOT NULL THEN 1 ELSE 0 END) AS via_travailler,
                COUNT(DISTINCT p.id_sess) AS nb_sessions,
                MIN(CASE WHEN p.id_sess IS NOT NULL THEN s_e.datedeb_sess END) AS premiere_session,
                COUNT(DISTINCT CASE WHEN ar.statut_attrib <> 'annule' THEN ar.id_attrib END) AS nb_retribs,
                COUNT(DISTINCT CASE WHEN ar.statut_attrib = 'remis' THEN ar.id_attrib END) AS nb_retribs_remis,
                COUNT(DISTINCT CASE WHEN ar.statut_attrib = 'attribue' THEN ar.id_attrib END) AS nb_retribs_attribue
            FROM UTILISATEUR AS u
            INNER JOIN EXPERIMENTATION AS e
                ON e.id_exp = :id_exp
            LEFT JOIN TRAVAILLER AS t
                ON t.id_exp = e.id_exp AND t.id_util = u.id_util
            LEFT JOIN SESSION AS s_e
                ON s_e.id_exp = e.id_exp
            LEFT JOIN PARTICIPER AS p
                ON p.id_sess = s_e.id_sess AND p.id_util = u.id_util
            LEFT JOIN REFERENCER AS r
                ON r.id_proj = e.id_proj AND r.id_util = u.id_util
            LEFT JOIN attribution_retrib AS ar
                ON ar.id_exp = e.id_exp AND ar.id_util = u.id_util
            WHERE u.type_util = 'externe'
              AND (t.id_util IS NOT NULL OR p.id_util IS NOT NULL)
            GROUP BY
                u.id_util, u.nom_util, u.prenom_util, u.type_util,
                u.date_util, u.genre_util, u.langues_util, u.contr_util, u.spec_util
            ORDER BY u.nom_util ASC, u.prenom_util ASC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([':id_exp' => (int) $id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Filtre et normalise une liste d'identifiants entiers positifs uniques.
 */
function _ec_normalize_ids(array $ids): array
{
    $clean = [];
    foreach ($ids as $id) {
        $v = (int) $id;
        if ($v > 0) {
            $clean[$v] = $v;
        }
    }
    return array_values($clean);
}

/**
 * Toutes les expérimentations (via TRAVAILLER et/ou PARTICIPER -> SESSION)
 * indexées par id_util.
 */
function get_participants_experimentations_map(array $userIds): array
{
    $ids = _ec_normalize_ids($userIds);
    if (empty($ids)) {
        return [];
    }

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $bdd = get_bdd();

    $sql = "SELECT
                u_src.id_util,
                e.id_exp,
                e.titre_exp,
                e.desc_exp,
                e.datedeb_exp,
                e.datefin_exp,
                e.dur_exp,
                e.retrib_exp,
                e.id_proj,
                pr.nom_proj,
                l.nom_lab,
                l.ville_lab,
                MAX(r.nom_role) AS nom_role,
                MAX(u_src.via_travailler) AS via_travailler,
                MAX(u_src.num_ordre) AS num_ordre,
                SUM(u_src.nb_sess) AS nb_sessions
            FROM (
                SELECT t.id_util, t.id_exp, 1 AS via_travailler, t.num_ordre AS num_ordre, 0 AS nb_sess
                FROM TRAVAILLER AS t
                WHERE t.id_util IN ($ph)
                UNION ALL
                SELECT p.id_util, s.id_exp, 0 AS via_travailler, NULL AS num_ordre, COUNT(DISTINCT p.id_sess) AS nb_sess
                FROM PARTICIPER AS p
                INNER JOIN SESSION AS s ON s.id_sess = p.id_sess
                WHERE p.id_util IN ($ph)
                GROUP BY p.id_util, s.id_exp
            ) AS u_src
            INNER JOIN EXPERIMENTATION AS e ON e.id_exp = u_src.id_exp
            LEFT JOIN PROJET AS pr ON pr.id_proj = e.id_proj
            LEFT JOIN LABORATOIRE AS l ON l.id_lab = pr.id_lab
            LEFT JOIN REFERENCER AS r ON r.id_proj = e.id_proj AND r.id_util = u_src.id_util
            GROUP BY
                u_src.id_util, e.id_exp, e.titre_exp, e.desc_exp, e.datedeb_exp, e.datefin_exp,
                e.dur_exp, e.retrib_exp, e.id_proj, pr.nom_proj, l.nom_lab, l.ville_lab
            ORDER BY u_src.id_util ASC, e.datedeb_exp DESC, e.id_exp DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute(array_merge($ids, $ids));

    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(int) $row['id_util']][] = $row;
    }
    return $map;
}

/**
 * Sessions (table PARTICIPER) indexées par [id_util][id_exp].
 */
function get_participants_sessions_map(array $userIds): array
{
    $ids = _ec_normalize_ids($userIds);
    if (empty($ids)) {
        return [];
    }

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $bdd = get_bdd();

    $sql = "SELECT
                p.id_util,
                s.id_sess,
                s.id_exp,
                s.datedeb_sess,
                s.datefin_sess,
                s.statut_sess
            FROM PARTICIPER AS p
            INNER JOIN SESSION AS s ON s.id_sess = p.id_sess
            WHERE p.id_util IN ($ph)
            ORDER BY p.id_util ASC, s.datedeb_sess DESC, s.id_sess DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute($ids);

    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(int) $row['id_util']][(int) $row['id_exp']][] = $row;
    }
    return $map;
}

/**
 * Projets référencés (table REFERENCER) indexés par id_util.
 */
function get_participants_projets_ref_map(array $userIds): array
{
    $ids = _ec_normalize_ids($userIds);
    if (empty($ids)) {
        return [];
    }

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $bdd = get_bdd();

    $sql = "SELECT
                r.id_util,
                pr.id_proj,
                pr.nom_proj,
                pr.datedeb_proj,
                pr.datefin_proj,
                l.nom_lab,
                l.ville_lab,
                r.nom_role
            FROM REFERENCER AS r
            INNER JOIN PROJET AS pr ON pr.id_proj = r.id_proj
            LEFT JOIN LABORATOIRE AS l ON l.id_lab = pr.id_lab
            WHERE r.id_util IN ($ph)
            ORDER BY r.id_util ASC, pr.datedeb_proj DESC, pr.id_proj DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute($ids);

    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(int) $row['id_util']][] = $row;
    }
    return $map;
}

/**
 * Historique complet des rétributions (toutes expérimentations) indexé par id_util.
 */
function get_participants_retributions_map(array $userIds): array
{
    $ids = _ec_normalize_ids($userIds);
    if (empty($ids)) {
        return [];
    }

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $bdd = get_bdd();

    $sql = "SELECT
                ar.id_util,
                ar.id_attrib,
                ar.date_attrib,
                ar.montant_attrib,
                ar.devise_attrib,
                ar.note_attrib,
                ar.statut_attrib,
                ar.id_exp,
                e.titre_exp,
                r.type_retrib,
                r.plateforme_retrib,
                cr.valeur_code
            FROM attribution_retrib AS ar
            INNER JOIN retribution AS r ON r.id_retrib = ar.id_retrib
            INNER JOIN EXPERIMENTATION AS e ON e.id_exp = ar.id_exp
            LEFT JOIN code_retrib AS cr ON cr.id_code = ar.id_code
            WHERE ar.id_util IN ($ph)
            ORDER BY ar.id_util ASC, ar.date_attrib DESC, ar.id_attrib DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute($ids);

    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(int) $row['id_util']][] = $row;
    }
    return $map;
}

/**
 * Retire un participant externe d'une expérimentation sans casser les rétributions.
 */
function retirer_participant_from_exp(int $idExp, int $idUtil): array
{
    if ($idExp <= 0 || $idUtil <= 0) {
        return ['ok' => false, 'message' => 'Paramètres invalides.'];
    }

    $bdd = get_bdd();
    $bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    try {
        $bdd->beginTransaction();

        // 1. Vérifier que l'utilisateur existe et est bien externe
        $stmtUser = $bdd->prepare(
            "SELECT nom_util, prenom_util, type_util
             FROM UTILISATEUR
             WHERE id_util = :id_util"
        );
        $stmtUser->execute([':id_util' => $idUtil]);
        $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

        if (!$user || $user['type_util'] !== 'externe') {
            $bdd->rollBack();
            return ['ok' => false, 'message' => "Seul un participant externe peut être retiré."];
        }

        // 2. Projet parent de l'expérimentation
        $stmtExp = $bdd->prepare(
            "SELECT id_proj FROM EXPERIMENTATION WHERE id_exp = :id_exp"
        );
        $stmtExp->execute([':id_exp' => $idExp]);
        $exp = $stmtExp->fetch(PDO::FETCH_ASSOC);

        if (!$exp) {
            $bdd->rollBack();
            return ['ok' => false, 'message' => "Expérimentation introuvable."];
        }

        $idProj = $exp['id_proj'] !== null ? (int) $exp['id_proj'] : null;

        // 3. Retrait de TRAVAILLER
        $stmtTrav = $bdd->prepare(
            "DELETE FROM TRAVAILLER WHERE id_exp = :id_exp AND id_util = :id_util"
        );
        $stmtTrav->execute([':id_exp' => $idExp, ':id_util' => $idUtil]);
        $deletedTrav = $stmtTrav->rowCount();

        // 4. Retrait des sessions de cette expérimentation dans PARTICIPER
        $stmtPart = $bdd->prepare(
            "DELETE p
             FROM PARTICIPER AS p
             INNER JOIN SESSION AS s ON s.id_sess = p.id_sess
             WHERE s.id_exp = :id_exp AND p.id_util = :id_util"
        );
        $stmtPart->execute([':id_exp' => $idExp, ':id_util' => $idUtil]);
        $deletedPart = $stmtPart->rowCount();

        if ($deletedTrav === 0 && $deletedPart === 0) {
            $bdd->rollBack();
            return ['ok' => false, 'message' => "Ce participant n'est pas (ou plus) inscrit à cette expérimentation."];
        }

        // 5. Nettoyage conditionnel de REFERENCER (uniquement si rôle 'participant' et plus aucune autre exp dans le projet)
        $removedProjRef = false;
        if ($idProj !== null) {
            $stmtRem = $bdd->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.id_util
                    FROM TRAVAILLER AS t
                    INNER JOIN EXPERIMENTATION AS e ON e.id_exp = t.id_exp
                    WHERE e.id_proj = :id_proj1 AND t.id_util = :id_util1
                    UNION ALL
                    SELECT p.id_util
                    FROM PARTICIPER AS p
                    INNER JOIN SESSION AS s ON s.id_sess = p.id_sess
                    INNER JOIN EXPERIMENTATION AS e ON e.id_exp = s.id_exp
                    WHERE e.id_proj = :id_proj2 AND p.id_util = :id_util2
                ) AS remaining"
            );
            $stmtRem->execute([
                ':id_proj1' => $idProj,
                ':id_util1' => $idUtil,
                ':id_proj2' => $idProj,
                ':id_util2' => $idUtil
            ]);

            if ((int) $stmtRem->fetchColumn() === 0) {
                $stmtRef = $bdd->prepare(
                    "DELETE FROM REFERENCER
                     WHERE id_proj = :id_proj
                       AND id_util = :id_util
                       AND nom_role = 'participant'"
                );
                $stmtRef->execute([':id_proj' => $idProj, ':id_util' => $idUtil]);
                $removedProjRef = $stmtRef->rowCount() > 0;
            }
        }

        // 6. Compter les rétributions conservées pour informer l'enseignant-chercheur
        $stmtRetrib = $bdd->prepare(
            "SELECT COUNT(*)
             FROM attribution_retrib
             WHERE id_exp = :id_exp
               AND id_util = :id_util
               AND statut_attrib <> 'annule'"
        );
        $stmtRetrib->execute([':id_exp' => $idExp, ':id_util' => $idUtil]);
        $nbRetribs = (int) $stmtRetrib->fetchColumn();

        $bdd->commit();

        $nomComplet = trim(($user['prenom_util'] ?? '') . ' ' . ($user['nom_util'] ?? ''));
        $msg = $nomComplet . " a été retiré(e) de l'expérimentation";
        if ($deletedPart > 0) {
            $msg .= ' (' . $deletedPart . ' session(s) désinscrite(s))';
        }
        $msg .= '.';
        if ($removedProjRef) {
            $msg .= " Son rôle « participant » sur le projet parent a également été retiré.";
        }
        if ($nbRetribs > 0) {
            $msg .= " L'historique de " . $nbRetribs . " rétribution(s) (et les codes associés) a été conservé.";
        }

        return ['ok' => true, 'message' => $msg];
    } catch (Throwable $e) {
        if ($bdd->inTransaction()) {
            $bdd->rollBack();
        }
        error_log('Erreur retirer_participant_from_exp: ' . $e->getMessage());
        return ['ok' => false, 'message' => "Erreur base de données lors du retrait du participant."];
    }
}

/*-----------------------------------------
            Base
-----------------------------------------*/
function get_bdd()
{
    $serveur = "localhost";
    $base = "lab_project_grp04";
    $user = "root";
    $password = "";

    $dsn = "mysql:host=$serveur;dbname=$base;charset=utf8mb4";
    $pdo =  new PDO($dsn, $user, $password);

    return $pdo;
}
/*-----------------------------------------
            Get
-----------------------------------------*/

/* #Projet */
function get_projet($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM projet WHERE id_proj=\''. $id .'\'');
    $result = $query->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function get_projets(){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM projet') ;
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

function get_projets_with_search(string $search=''): array
{
    $bdd = get_bdd();
    $idUtil = (int) ($_SESSION['user_id'] ?? 0);

    $sql = "SELECT DISTINCT p.*
            FROM projet AS p
            INNER JOIN referencer AS r ON r.id_proj = p.id_proj
            WHERE r.id_util = :id_util";
    $params = [
        ':id_util' => $idUtil
    ];
    if ($search !== '') {
        $sql .= " AND (p.nom_proj LIKE :search OR p.desc_proj LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }
    $stmt = $bdd->prepare($sql);
    $stmt->execute($params);
    $result= $stmt->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

function get_projets_from_util($id) : array{
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM projet JOIN referencer on referencer.id_proj=projet.id_proj WHERE id_util = \''.$id.'\'') ;
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

function get_projet_from_exp($id){
    $bdd = get_bdd();
    $sql = "SELECT * FROM experimentation JOIN projet on projet.id_proj=experimentation.id_proj WHERE experimentation.id_exp = :id_exp";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([ ':id_exp' => $id ]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/* #Laboratoire */
function get_labs()
{
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM laboratoire');
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}
function get_lab_from_exp($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM experimentation as e 
    JOIN projet as p on p.id_proj=e.id_proj JOIN laboratoire as l on l.id_lab=p.id_lab WHERE e.id_exp = \''.$_GET['id_exp'].'\'');
    $result = $query->fetch(PDO::FETCH_ASSOC);
    return $result;
}
function get_lab_from_projet($id){
    $bdd = get_bdd();
    $sql = "SELECT * FROM projet as p JOIN laboratoire as l on l.id_lab=p.id_lab WHERE p.id_proj = :id_proj";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([ ':id_proj' => $id ]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/* #Expérimentation */
function get_experimentation($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM experimentation WHERE id_exp=\''. $id .'\'');
    $result = $query->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function get_experimentations_from_util($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM experimentation JOIN travailler on experimentation.id_exp=travailler.id_exp 
    WHERE id_util = '.$id.' ORDER BY datefin_exp DESC LIMIT 5') ;
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

function get_experimentations_from_projet($id): array
{
    $bdd = get_bdd();
    $sql = "SELECT *
            FROM experimentation
            WHERE id_proj = :id_proj
            ORDER BY datedeb_exp DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([
        ':id_proj' => $id
    ]);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return $result;
}

function get_prochaine_echeance_exp_from_util($id): string
{
    $bdd = get_bdd();
    $sql = "SELECT e.titre_exp, e.datefin_exp
            FROM experimentation AS e
            INNER JOIN travailler AS t ON t.id_exp = e.id_exp
            WHERE t.id_util = :id_util
              AND e.datefin_exp >= CURDATE()
            ORDER BY e.datefin_exp ASC
            LIMIT 1";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([
        ':id_util' => (int) ($id ?? 0)
    ]);
    $prochaine = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$prochaine || empty($prochaine['datefin_exp'])) {
        return 'Aucune échéance à venir';
    }
    $date = new DateTimeImmutable($prochaine['datefin_exp']);
    return $date->format('d/m/Y');
}

/* #Session */
/* #Session */
function get_sessions_from_exp($id): array
{
    $bdd = get_bdd();
    $sql = "SELECT id_sess, datedeb_sess, datefin_sess, statut_sess
            FROM session
            WHERE id_exp = :id_exp
            ORDER BY datedeb_sess DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([
        ':id_exp' => (int) $id
    ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* #Ressource */
function get_materiels(){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM ressource WHERE desc_ress LIKE \'Matériel%\'');
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

function get_materiel_from_exp($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM ressource JOIN contenir on contenir.id_ress=ressource.id_ress JOIN session ON session.id_sess=contenir.id_sess '.
    'WHERE id_exp=\''. $id .'\' AND nom_ress LIKE \'Matériel%\'');
    $result = $query->fetchALL(PDO::FETCH_ASSOC);
    return $result;
}
function get_materiels_from_proj($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM ressource JOIN contenir on contenir.id_ress=ressource.id_ress JOIN session ON session.id_sess=contenir.id_sess '.
    'JOIN experimentation as e on e.id_exp=session.id_exp '.
    'WHERE e.id_proj=\''. $id .'\' AND nom_ress LIKE \'Matériel%\'');
    $result = $query->fetchALL(PDO::FETCH_ASSOC);
    return $result;
}

function get_salles(){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM ressource WHERE desc_ress LIKE \'Salle%\'');
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}
function get_salle_from_exp($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM ressource JOIN contenir on contenir.id_ress=ressource.id_ress JOIN session ON session.id_sess=contenir.id_sess '.
    'WHERE id_exp=\''. $id .'\' AND nom_ress LIKE \'Salle%\'');
    $result = $query->fetchALL(PDO::FETCH_ASSOC);
    return $result;
}
function get_salles_from_proj($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM ressource JOIN contenir on contenir.id_ress=ressource.id_ress JOIN session ON session.id_sess=contenir.id_sess '.
    'JOIN experimentation as e on e.id_exp=session.id_exp '.
    'WHERE e.id_proj=\''. $id .'\' AND nom_ress LIKE \'Salle%\'');
    $result = $query->fetchALL(PDO::FETCH_ASSOC);
    return $result;
}

function get_ressources_from_util($id){
    $bdd = get_bdd();
    $query = "SELECT DISTINCT r.*
            FROM ressource AS r
            INNER JOIN contenir AS c ON c.id_ress = r.id_ress
            INNER JOIN session AS s ON s.id_sess = c.id_sess
            INNER JOIN experimentation AS e ON e.id_exp = s.id_exp
            INNER JOIN travailler AS t ON t.id_exp = e.id_exp
            WHERE t.id_util = :id_util";

    $stmt = $bdd->prepare($query);
    $stmt->execute([
        ':id_util' => ($id ?? 0)
    ]);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return count($result);
}

/* #Utilisateur */
function get_participants_from_util($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM utilisateur as u '.
    'JOIN travailler AS t on t.id_util=u.id_util JOIN experimentation as e ON e.id_exp=t.id_exp JOIN projet as p ON p.id_proj=e.id_proj JOIN referencer as r ON r.id_proj=p.id_proj '.
    'WHERE r.id_util = '.$id .' AND u.type_util=\'externe\'');
    $result = $query->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}


/**
 * Récupère les informations d'un participant externe vérifié comme rattaché à l'expérimentation.
 */
function get_participant_in_exp(int $idExp, int $idUtil): ?array
{
    if ($idExp <= 0 || $idUtil <= 0) {
        return null;
    }

    $bdd = get_bdd();
    $sql = "SELECT
                u.id_util,
                u.nom_util,
                u.prenom_util,
                u.type_util,
                u.date_util,
                u.genre_util,
                u.langues_util,
                u.contr_util,
                u.spec_util,
                MAX(t.num_ordre) AS num_ordre,
                MAX(r.nom_role) AS nom_role,
                MAX(CASE WHEN t.id_util IS NOT NULL THEN 1 ELSE 0 END) AS via_travailler,
                COUNT(DISTINCT p.id_sess) AS nb_sessions,
                COUNT(DISTINCT CASE WHEN ar.statut_attrib <> 'annule' THEN ar.id_attrib END) AS nb_retribs
            FROM UTILISATEUR AS u
            INNER JOIN EXPERIMENTATION AS e
                ON e.id_exp = :id_exp
            LEFT JOIN TRAVAILLER AS t
                ON t.id_exp = e.id_exp AND t.id_util = u.id_util
            LEFT JOIN SESSION AS s_e
                ON s_e.id_exp = e.id_exp
            LEFT JOIN PARTICIPER AS p
                ON p.id_sess = s_e.id_sess AND p.id_util = u.id_util
            LEFT JOIN REFERENCER AS r
                ON r.id_proj = e.id_proj AND r.id_util = u.id_util
            LEFT JOIN attribution_retrib AS ar
                ON ar.id_exp = e.id_exp AND ar.id_util = u.id_util
            WHERE u.id_util = :id_util
              AND u.type_util = 'externe'
              AND (t.id_util IS NOT NULL OR p.id_util IS NOT NULL)
            GROUP BY
                u.id_util, u.nom_util, u.prenom_util, u.type_util,
                u.date_util, u.genre_util, u.langues_util, u.contr_util, u.spec_util";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([
        ':id_exp'  => $idExp,
        ':id_util' => $idUtil
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/**
 * Liste toutes les expérimentations auxquelles le participant est rattaché
 * (via TRAVAILLER et/ou PARTICIPER -> SESSION), sans doublon.
 */
function get_participant_experimentations(int $idUtil): array
{
    $bdd = get_bdd();
    $sql = "SELECT
                e.id_exp,
                e.titre_exp,
                e.desc_exp,
                e.datedeb_exp,
                e.datefin_exp,
                e.dur_exp,
                e.retrib_exp,
                e.id_proj,
                pr.nom_proj,
                l.nom_lab,
                l.ville_lab,
                MAX(r.nom_role) AS nom_role,
                MAX(CASE WHEN t.id_util IS NOT NULL THEN 1 ELSE 0 END) AS via_travailler,
                MAX(t.num_ordre) AS num_ordre,
                COUNT(DISTINCT pa.id_sess) AS nb_sessions
            FROM EXPERIMENTATION AS e
            LEFT JOIN PROJET AS pr
                ON pr.id_proj = e.id_proj
            LEFT JOIN LABORATOIRE AS l
                ON l.id_lab = pr.id_lab
            LEFT JOIN TRAVAILLER AS t
                ON t.id_exp = e.id_exp AND t.id_util = :id_util1
            LEFT JOIN SESSION AS s
                ON s.id_exp = e.id_exp
            LEFT JOIN PARTICIPER AS pa
                ON pa.id_sess = s.id_sess AND pa.id_util = :id_util2
            LEFT JOIN REFERENCER AS r
                ON r.id_proj = e.id_proj AND r.id_util = :id_util3
            WHERE (t.id_util IS NOT NULL OR pa.id_util IS NOT NULL)
            GROUP BY
                e.id_exp, e.titre_exp, e.desc_exp, e.datedeb_exp, e.datefin_exp,
                e.dur_exp, e.retrib_exp, e.id_proj, pr.nom_proj, l.nom_lab, l.ville_lab
            ORDER BY e.datedeb_exp DESC, e.id_exp DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([
        ':id_util1' => $idUtil,
        ':id_util2' => $idUtil,
        ':id_util3' => $idUtil
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Sessions auxquelles le participant est inscrit (table PARTICIPER), indexées par id_exp.
 */
function get_participant_sessions_by_exp(int $idUtil): array
{
    $bdd = get_bdd();
    $sql = "SELECT
                s.id_sess,
                s.id_exp,
                s.datedeb_sess,
                s.datefin_sess,
                s.statut_sess
            FROM PARTICIPER AS p
            INNER JOIN SESSION AS s
                ON s.id_sess = p.id_sess
            WHERE p.id_util = :id_util
            ORDER BY s.datedeb_sess DESC, s.id_sess DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([':id_util' => $idUtil]);

    $grouped = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $sess) {
        $grouped[(int) $sess['id_exp']][] = $sess;
    }

    return $grouped;
}

/**
 * Projets dans lesquels l'utilisateur est référencé (table REFERENCER).
 */
function get_participant_projets_references(int $idUtil): array
{
    $bdd = get_bdd();
    $sql = "SELECT
                pr.id_proj,
                pr.nom_proj,
                pr.datedeb_proj,
                pr.datefin_proj,
                l.nom_lab,
                l.ville_lab,
                r.nom_role
            FROM REFERENCER AS r
            INNER JOIN PROJET AS pr
                ON pr.id_proj = r.id_proj
            LEFT JOIN LABORATOIRE AS l
                ON l.id_lab = pr.id_lab
            WHERE r.id_util = :id_util
            ORDER BY pr.datedeb_proj DESC, pr.id_proj DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([':id_util' => $idUtil]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Historique des rétributions attribuées au participant.
 */
function get_participant_retributions(int $idUtil): array
{
    $bdd = get_bdd();
    $sql = "SELECT
                ar.id_attrib,
                ar.date_attrib,
                ar.montant_attrib,
                ar.devise_attrib,
                ar.note_attrib,
                ar.statut_attrib,
                ar.id_exp,
                e.titre_exp,
                r.type_retrib,
                r.plateforme_retrib,
                cr.valeur_code
            FROM attribution_retrib AS ar
            INNER JOIN retribution AS r
                ON r.id_retrib = ar.id_retrib
            INNER JOIN EXPERIMENTATION AS e
                ON e.id_exp = ar.id_exp
            LEFT JOIN code_retrib AS cr
                ON cr.id_code = ar.id_code
            WHERE ar.id_util = :id_util
            ORDER BY ar.date_attrib DESC, ar.id_attrib DESC";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([':id_util' => $idUtil]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Retire un participant externe d'une expérimentation :
 * - Supprime le lien TRAVAILLER pour (id_exp, id_util)
 * - Supprime les inscriptions PARTICIPER pour les sessions de cette expérimentation
 * - Nettoie REFERENCER uniquement si son rôle est 'participant' ET qu'il n'est plus lié
 *   à aucune autre expérimentation du même projet
 * - Conserve attribution_retrib (traçabilité comptable)
 */


function get_EC_from_proj($id){
    $bdd = get_bdd();
    $query = $bdd->query('SELECT * FROM utilisateur as u JOIN referencer as r on r.id_util=u.id_util WHERE r.id_proj=\''.$id.'\'');
    $result = $query->fetch(PDO::FETCH_ASSOC);

    return $result;
}

/* #Document */
function get_documents_from_exp($id): array{
    $bdd = get_bdd();
    $sql = "SELECT * FROM document WHERE document.id_exp = :id_exp";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([ ':id_exp' => $id ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function get_documents_from_proj($id): array{
    $bdd = get_bdd();
    $sql = "SELECT * FROM document JOIN experimentation as e on e.id_exp=document.id_exp WHERE e.id_proj = :id_proj";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([ ':id_proj' => $id ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* #Incident */
function get_incidents_from_exp($id): array{
    $bdd = get_bdd();
    $sql = "SELECT * FROM incident AS i INNER JOIN session AS s ON s.id_sess = i.id_sess WHERE s.id_exp = :id_exp";

    $stmt = $bdd->prepare($sql);
    $stmt->execute([ ':id_exp' => $id ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* #Rapport */
function get_rapport_from_exp($id): array{
    $bdd = get_bdd();
    $sql = "SELECT * FROM rapport  WHERE rapport.id_exp = :id_exp ORDER BY date_rap DESC";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([ ':id_exp' => $id ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
/*-----------------------------------------
            Insert
-----------------------------------------*/
function insert_exp(){
    $bdd = get_bdd();
    $sql = "INSERT INTO experimentation (
            titre_exp,
            desc_exp,
            datefin_exp,
            dur_exp,
            retrib_exp,
            datedeb_exp,
            id_proj
        ) VALUES (
            :titre_exp,
            :desc_exp,
            :datefin_exp,
            :dur_exp,
            :retrib_exp,
            :datedeb_exp,
            :id_proj
        )";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([
    ':titre_exp'   => $_POST['titre_exp'] ?? '',
    ':desc_exp'    => $_POST['desc_exp'] ?? '',
    ':datefin_exp' => $_POST['datefin_exp'] ?? null,
    ':dur_exp'     => $dur_exp = (new DateTimeImmutable($_POST['datedeb_exp']))->diff(new DateTimeImmutable($_POST['datefin_exp']))->m + ((new DateTimeImmutable($_POST['datedeb_exp']))->diff(new DateTimeImmutable($_POST['datefin_exp']))->y * 12).' mois',
    ':retrib_exp'  => $_POST['retrib_exp'] ?? null,
    ':datedeb_exp' => $_POST['datedeb_exp'] ?? null,
    ':id_proj'     =>$_POST['id_proj'] ?? 0 
]);
}

function insert_proj(): int
{
    $bdd = get_bdd();
    require_once __DIR__ . '/DocModel.php';

    $idModeleRaw = isset($_POST['id_modele']) ? (int) $_POST['id_modele'] : 0;
    $idModele = ($idModeleRaw > 0 && doc_check_modele_exists($idModeleRaw)) ? $idModeleRaw : null;

    $sql = "INSERT INTO projet (
            nom_proj,
            desc_proj,
            datedeb_proj,
            datefin_proj,
            id_lab,
            id_modele
        ) VALUES (
            :nom_proj,
            :desc_proj,
            :datedeb_proj,
            :datefin_proj,
            :id_lab,
            :id_modele
        )";
    $stmt = $bdd->prepare($sql);
    $stmt->execute([
        ':nom_proj'     => $_POST['nom_proj'] ?? '',
        ':desc_proj'    => $_POST['desc_proj'] ?? '',
        ':datedeb_proj' => (new DateTimeImmutable())->format('Y-m-d'),
        ':datefin_proj' => !empty($_POST['datefin_proj']) ? $_POST['datefin_proj'] : null,
        ':id_lab'       => (int) ($_POST['id_lab'] ?? 0),
        ':id_modele'    => $idModele,
    ]);

    $idProj = (int) $bdd->lastInsertId();

    $idUtil = (int) ($_SESSION['user_id'] ?? 0);
    if ($idProj > 0 && $idUtil > 0) {
        try {
            $stmtRef = $bdd->prepare(
                "INSERT IGNORE INTO referencer (id_proj, id_util, nom_role)
                 VALUES (:id_proj, :id_util, 'responsable')"
            );
            $stmtRef->execute([
                ':id_proj' => $idProj,
                ':id_util' => $idUtil,
            ]);
        } catch (Throwable $e) {
            // Ne bloque pas la création du projet si le rattachement échoue
        }
    }

    if ($idProj > 0 && $idModele !== null) {
        doc_copy_modele_to_proj($idModele, $idProj);
    }

    return $idProj;
}

function insert_incident()
{
    
    $titreIncid = trim((string) ($_POST['titre_incid'] ?? ''));
    $descIncid  = trim((string) ($_POST['desc_incid'] ?? ''));
    $idSess     = ($_POST['id_sess'] ?? 0);

    if ($titreIncid === '' || $idSess <= 0) {
        return false;
    }

    $bdd = get_bdd();
    $sql = "INSERT INTO incident (titre_incid, desc_incid, id_sess)
            VALUES (:titre_incid, :desc_incid, :id_sess)";
    $stmt = $bdd->prepare($sql);

    $stmt->execute([
        ':titre_incid' => $titreIncid,
        ':desc_incid'  => $descIncid,
        ':id_sess'     => $idSess
    ]);
}

function insert_rapport()
{
    $getParams = array_change_key_case($_GET, CASE_LOWER);

    $idExp = (int) ($getParams['id_exp'] ?? 0);

    $titreRap = trim((string) ($_POST['titre_rap'] ?? ''));
    $descRap  = trim((string) ($_POST['desc_rap'] ?? ''));

    $nbParticipantRap = count(get_participants_from_exp($idExp));
    $nbIncidRap       = count(get_incidents_from_exp($idExp));
    $dateRap          = date('Y-m-d');

    $bdd = get_bdd();
    $sql = "INSERT INTO rapport (titre_rap, nbparticipant_rap, nbincid_rap, desc_rap, date_rap, id_exp)
            VALUES (:titre_rap, :nbparticipant_rap, :nbincid_rap, :desc_rap, :date_rap, :id_exp)";

    $stmt = $bdd->prepare($sql);

    $stmt->execute([
        ':titre_rap'         => $titreRap,
        ':nbparticipant_rap' => $nbParticipantRap,
        ':nbincid_rap'       => $nbIncidRap,
        ':desc_rap'          => $descRap,
        ':date_rap'          => $dateRap,
        ':id_exp'            => $idExp
    ]);
}








?>