<?php
include_once("../model/ECModel.php") ;
require_once("../model/DocModel.php");
session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if(isset($_POST["titre_exp"]) && isset( $_POST["desc_exp"]) && isset($_POST["id_proj"])){
    insert_exp();
}
if (isset($_POST["nom_proj"]) && isset($_POST["desc_proj"]) && isset($_POST["datefin_proj"]) && isset($_POST["id_lab"])) {
    $newProjId = insert_proj();
    if ($newProjId > 0) {
        header('Location: ECFicheProj.php?id_proj=' . $newProjId);
        exit();
    }
}
if (isset($_POST['titre_incid'], $_POST['desc_incid'], $_POST['id_sess'])) {
    insert_incident();
}
if (isset($_POST['desc_rap'])) {
    insert_rapport();
}
// Traitement du retrait d'un participant (n'interfère pas avec retrib_action)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action_part'] ?? '') === 'retirer_participant') {
    $idExpPost  = (int) ($_POST['id_exp'] ?? 0);
    $idUtilPost = (int) ($_POST['id_util'] ?? 0);
    $tokenPost  = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $tokenPost)) {
        $_SESSION['ec_part_flash'] = [
            'type' => 'error',
            'text' => 'Requête invalide (jeton de sécurité expiré). Veuillez réessayer.'
        ];
    } else {
        $result = retirer_participant_from_exp($idExpPost, $idUtilPost);
        $_SESSION['ec_part_flash'] = [
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        ];
    }

    $redirectUrl = 'ECListePart.php' . ($idExpPost > 0 ? '?id_exp=' . $idExpPost : '') . '#participants-section';
    header('Location: ' . $redirectUrl);
    exit();
}
$userNom = $_SESSION['user_nom'] ?? 'Utilisateur';
$userPrenom = $_SESSION['user_prenom'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'Enseignant chercheur';
$initials = strtoupper(mb_substr($userPrenom, 0, 1) . mb_substr($userNom, 0, 1)) ?: 'U';

$docIdExp          = doc_get_current_exp_id();
doc_handle_download($docIdExp);
doc_handle_delete($docIdExp);
doc_handle_post($docIdExp);
$documentsExp      = doc_get_documents_from_exp($docIdExp);
$docDeleteFeedback = doc_get_delete_feedback();
$docFeedback       = $docDeleteFeedback ?? doc_get_feedback();
$docOpenAddTab     = ($docDeleteFeedback === null && $docFeedback !== null && $docFeedback['type'] === 'error');
$docDeleteToken    = doc_get_delete_token();



?>