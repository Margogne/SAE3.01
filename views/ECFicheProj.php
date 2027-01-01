<?php
require_once("../controller/ECController.php");
require_once("../model/DocModel.php");

$idProj = doc_get_current_proj_id();

// Traitements avant toute sortie HTML (téléchargement, upload, suppression)
doc_proj_handle_download($idProj);
doc_proj_handle_post($idProj);
doc_proj_handle_delete($idProj);

// Données du projet via ECModel.php (chargées une seule fois)
$projet       = ($idProj > 0) ? get_projet($idProj) : false;
$labProj      = $projet ? get_lab_from_projet($idProj) : false;
$ecProj       = $projet ? get_EC_from_proj($idProj) : false;
$expsProj     = $projet ? get_experimentations_from_projet($idProj) : [];
$sallesRaw    = $projet ? get_salles_from_proj($idProj) : [];
$materielsRaw = $projet ? get_materiels_from_proj($idProj) : [];

// Déduplication des salles et matériels (plusieurs sessions peuvent partager la même ressource)
$salles = [];
if (is_array($sallesRaw)) {
    foreach ($sallesRaw as $salle) {
        $key = (string) ($salle['id_ress'] ?? $salle['nom_ress'] ?? '');
        if ($key !== '' && !isset($salles[$key])) {
            $salles[$key] = $salle;
        }
    }
}
$materiels = [];
if (is_array($materielsRaw)) {
    foreach ($materielsRaw as $mat) {
        $key = (string) ($mat['id_ress'] ?? $mat['nom_ress'] ?? '');
        if ($key !== '' && !isset($materiels[$key])) {
            $materiels[$key] = $mat;
        }
    }
}

// Données des documents via DocModel.php
$docsProj       = $projet ? doc_get_documents_from_proj($idProj) : [];
$docTypes       = doc_get_allowed_types();
$docAcceptAttr  = doc_get_accept_attr();
$docDeleteToken = doc_get_delete_token();
// Priorité à doc_get_delete_feedback() car doc_get_feedback() renvoie un message générique pour tout doc_err inconnu
$docFeedback    = doc_get_delete_feedback() ?? doc_proj_get_feedback();

$uploadErrCodes = [
    'post_too_large', 'too_large', 'no_file', 'empty_file', 'partial',
    'bad_ext', 'bad_mime', 'bad_exp', 'bad_proj', 'no_exp', 'exp_not_in_proj',
    'storage_not_writable', 'move_failed', 'db_schema', 'db_error', 'upload_error'
];
$openUploadTab = (isset($_GET['doc_err']) && in_array((string) $_GET['doc_err'], $uploadErrCodes, true))
    || (empty($docsProj) && !empty($expsProj));
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Fiche détaillée projet - <?= htmlspecialchars((string) ($projet['nom_proj'] ?? 'Projet introuvable'), ENT_QUOTES, 'UTF-8') ?> - Le Mans Université</title>
  <link rel="stylesheet" href="../style/ECFicheProj.css" />
  <link rel="stylesheet" href="../style/ECheader.css" />
  <link rel="stylesheet" href="../style/Doc.css" />
  <style>
    /* Styles isolés (.doc-*) pour le module documents et les modales CSS :target */
    .document-heading a.add-button {
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .doc-row-actions {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }

    .doc-ext-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 42px;
      padding: 4px 8px;
      border-radius: 6px;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.03em;
      flex-shrink: 0;
    }

    .doc-badge-exp {
      display: inline-block;
      background: #f8eae6;
      color: #c94a29;
      border-radius: 99px;
      padding: 2px 9px;
      font-size: 11px;
      font-weight: 700;
      text-decoration: none;
    }

    .doc-badge-exp:hover {
      text-decoration: underline;
    }

    .doc-badge-type {
      display: inline-block;
      background: #e2e8f0;
      color: #1d284f;
      border-radius: 99px;
      padding: 2px 9px;
      font-size: 11px;
      font-weight: 600;
    }

    .doc-empty-box {
      padding: 18px;
      border-radius: 8px;
      background: #f8fafc;
      border: 1px dashed #cbd5e1;
      text-align: center;
      color: #64748b;
      font-size: 13.5px;
      margin-top: 8px;
    }

    .doc-hint {
      font-size: 12.5px;
      color: #64748b;
    }

    .doc-alert {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 11px 14px;
      border-radius: 8px;
      margin: 10px 0 14px;
      font-size: 13px;
      font-weight: 600;
    }

    .doc-alert--success { background: #e8f5e9; color: #165e1c; border: 1px solid #a5d6a7; }
    .doc-alert--warning { background: #fff7ed; color: #9a3412; border: 1px solid #fdba74; }
    .doc-alert--error   { background: #fdecec; color: #8c1b1d; border: 1px solid #f5b5b6; }

    .doc-alert-close {
      color: inherit;
      text-decoration: none;
      font-size: 20px;
      font-weight: 700;
      line-height: 1;
    }

    .doc-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 8px 14px;
      border-radius: 6px;
      border: 1px solid transparent;
      font-family: inherit;
      font-size: 13px;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
      white-space: nowrap;
      line-height: 1.2;
    }

    .doc-btn-sm { padding: 6px 10px; font-size: 12px; }
    .doc-btn-primary { background: #c94a29; color: #fff; }
    .doc-btn-primary:hover { background: #a83c20; }
    .doc-btn-navy { background: #1d284f; color: #fff; }
    .doc-btn-navy:hover { background: #131b37; }
    .doc-btn-secondary { background: #fff; color: #1d284f; border-color: #cbd5e1; }
    .doc-btn-secondary:hover { background: #f1f5f9; }
    .doc-btn-danger { background: #fff; color: #991b1b; border-color: #fca5a5; }
    .doc-btn-danger:hover { background: #fee2e2; }
    .doc-btn-danger-solid { background: #b91c1c; color: #fff; }
    .doc-btn-danger-solid:hover { background: #991b1b; }
    .doc-btn-disabled { background: #e2e8f0; color: #64748b; cursor: not-allowed; }

    /* Neutralise un éventuel style global .document-row a de ECFicheProj.css sur nos boutons danger */
    .document-row .doc-row-actions a.doc-btn-danger {
      color: #991b1b;
      background: #fff;
      border: 1px solid #fca5a5;
    }
    .document-row .doc-row-actions a.doc-btn-danger:hover {
      background: #fee2e2;
    }

    /* Modales :target (zéro JS) */
    .doc-modal {
      position: fixed;
      inset: 0;
      z-index: 1000;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }

    .doc-modal:target { display: flex; }

    .doc-modal-backdrop {
      position: fixed;
      inset: 0;
      background: rgba(15, 23, 42, 0.62);
    }

    .doc-modal-card {
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 960px;
      max-height: calc(100vh - 40px);
      background: #fff;
      border-radius: 12px;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.35);
      color: #1e293b;
    }

    .doc-modal-card--sm { max-width: 500px; }

    .doc-modal-header {
      background: #1d284f;
      color: #fff;
      padding: 16px 20px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }

    .doc-modal-header--danger { background: #8c1b1d; }

    .doc-eyebrow {
      margin: 0 0 2px;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #cbd5e1;
    }

    .doc-modal-header h2 { margin: 0; font-size: 18px; color: #fff; }

    .doc-modal-close {
      color: #fff;
      text-decoration: none;
      font-size: 28px;
      line-height: 1;
      padding: 0 4px;
    }

    /* Onglets CSS via boutons radio */
    .doc-tab-radio { position: absolute; opacity: 0; pointer-events: none; }

    .doc-tabs-bar {
      display: flex;
      background: #f1f5f9;
      border-bottom: 1px solid #dce3e9;
      padding: 0 20px;
      gap: 6px;
    }

    .doc-tab-label {
      padding: 12px 16px;
      font-size: 13px;
      font-weight: 700;
      color: #64748b;
      border-bottom: 3px solid transparent;
      cursor: pointer;
    }

    .doc-tab-count {
      display: inline-block;
      margin-left: 5px;
      padding: 1px 7px;
      border-radius: 99px;
      background: #e2e8f0;
      color: #1d284f;
      font-size: 11px;
    }

    .doc-tab-radio-list:checked ~ .doc-tabs-bar .doc-tab-label-list,
    .doc-tab-radio-upload:checked ~ .doc-tabs-bar .doc-tab-label-upload {
      color: #1d284f;
      border-bottom-color: #c94a29;
    }

    .doc-modal-body {
      padding: 20px;
      overflow-y: auto;
    }

    .doc-panel { display: none; }
    .doc-tab-radio-list:checked ~ .doc-modal-body .doc-panel-list { display: block; }
    .doc-tab-radio-upload:checked ~ .doc-modal-body .doc-panel-upload { display: block; }

    .doc-table-wrap { overflow-x: auto; }

    .doc-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
    }

    .doc-table th,
    .doc-table td {
      text-align: left;
      padding: 10px;
      border-bottom: 1px solid #e2e8f0;
      vertical-align: middle;
    }

    .doc-table th {
      background: #f8fafc;
      font-size: 11.5px;
      text-transform: uppercase;
      color: #64748b;
    }

    .doc-form {
      display: flex;
      flex-direction: column;
      gap: 14px;
    }

    .doc-form-row {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    .doc-field {
      display: flex;
      flex-direction: column;
      gap: 5px;
      font-size: 13px;
      font-weight: 600;
      color: #152536;
    }

    .doc-field input[type="text"],
    .doc-field select,
    .doc-field textarea,
    .doc-field input[type="file"] {
      width: 100%;
      padding: 9px 11px;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      font: inherit;
      font-weight: 400;
      background: #fff;
      box-sizing: border-box;
    }

    .doc-field textarea { min-height: 84px; resize: vertical; }

    .doc-dropzone {
      border: 2px dashed #94a3b8;
      border-radius: 8px;
      padding: 18px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .doc-form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      padding-top: 10px;
      border-top: 1px solid #e2e8f0;
    }
    .doc-gear-icon {
    filter: brightness(0) invert(1);
    }
    @media (max-width: 720px) {
      .doc-form-row { grid-template-columns: 1fr; }
    }
  </style>
</head>

<body>
  <div class="app-shell">
    <div class="page">
      <?php
      $_POST['trait'] = '2';
      include '../model/ECheaderModel.php';
      ?>

      <section class="project-hero">
        <div class="hero-image"></div>
        <div class="hero-overlay"></div>
        <div class="hero-content">
          <button class="back-link" onclick="history.back()">
            <span class="fa-solid" aria-hidden="true">&#xf060;</span> Retour à la liste des projets
          </button>
          <h1><?= htmlspecialchars((string) ($projet['nom_proj'] ?? 'Projet introuvable'), ENT_QUOTES, 'UTF-8') ?></h1>
          <?php if ($projet): ?>
            <div class="project-meta">
              <span><span class="fa-solid" aria-hidden="true">&#xf133;</span> Fin estimée :
                <?= htmlspecialchars((string) ($projet['datefin_proj'] ?: 'Non renseignée'), ENT_QUOTES, 'UTF-8') ?></span>
              <span><span class="fa-solid" aria-hidden="true">&#xf1ad;</span> Laboratoire :
                <?= htmlspecialchars((string) ($labProj['nom_lab'] ?? 'Non renseigné'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <?php if (!$projet): ?>
        <main class="main-content">
          <section class="panel">
            <h2 class="panel-title">Projet introuvable</h2>
            <p>Vérifiez l’identifiant du projet dans l’URL ou revenez à la liste des projets.</p>
          </section>
        </main>
      <?php else: ?>
        <main class="main-content">
          <div class="content-grid">
            <div class="primary-column">
              <section class="panel description-panel">
                <h2 class="panel-title"><span class="fa-solid" aria-hidden="true">&#xf036;</span>Description &amp;
                  Objectifs Scientifiques</h2>
                <div class="body-copy">
                  <p><?= nl2br(htmlspecialchars((string) ($projet['desc_proj'] ?? ''), ENT_QUOTES, 'UTF-8')) ?></p>
                </div>
              </section>

              <section class="panel documents-panel" id="documents-section">
                <div class="panel-title document-heading">
                  <h2><span class="fa-solid" aria-hidden="true">&#xf1c1;</span>Documents &amp; Livrables du Projet (<?= count($docsProj) ?>)</h2>
                  <a class="add-button doc-manage-btn" href="#doc-modal">
                <img src="../assets/img/Gear.svg" alt="" class="doc-gear-icon" /> Gérer
              </a>
                </div>

                <?php if ($docFeedback !== null): ?>
                  <div class="doc-alert doc-alert--<?= htmlspecialchars($docFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
                    <span><?= htmlspecialchars($docFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
                    <a class="doc-alert-close" href="ECFicheProj.php?id_proj=<?= $idProj ?>#documents-section" aria-label="Fermer">×</a>
                  </div>
                <?php endif; ?>

                <?php if (empty($docsProj)): ?>
                  <div class="doc-empty-box">
                    <?php if (empty($expsProj)): ?>
                      Créez d’abord une expérimentation dans ce projet pour pouvoir y déposer des documents.
                    <?php else: ?>
                      Aucun document déposé dans les expérimentations de ce projet pour le moment.<br /><br />
                      <a href="#doc-modal" class="doc-btn doc-btn-primary doc-btn-sm">+ Ajouter un premier document</a>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  <div class="document-list">
                    <?php foreach ($docsProj as $doc):
                      $dId     = (int) $doc['id_doc'];
                      $extMeta = doc_get_extension_meta(doc_get_extension($doc));
                      $exists  = doc_file_exists($doc);
                    ?>
                      <article class="document-row">
                        <div class="document-info">
                          <span class="doc-ext-badge" style="background:<?= htmlspecialchars($extMeta['bg'], ENT_QUOTES, 'UTF-8') ?>;color:<?= htmlspecialchars($extMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                            <?= htmlspecialchars($extMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                          </span>
                          <span>
                            <strong><?= htmlspecialchars((string) $doc['nom_doc'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <small>
                              <?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                              • <?= htmlspecialchars((string) ($doc['titre_exp'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                              • <?= htmlspecialchars(doc_get_size_label($doc), ENT_QUOTES, 'UTF-8') ?>
                            </small>
                          </span>
                        </div>
                        <div class="doc-row-actions">
                          <?php if ($exists): ?>
                            <a href="ECFicheProj.php?id_proj=<?= $idProj ?>&amp;download_doc=<?= $dId ?>">
                              <span class="fa-solid" aria-hidden="true">&#xf019;</span> Télécharger
                            </a>
                          <?php else: ?>
                            <span class="doc-btn doc-btn-disabled doc-btn-sm">Absent</span>
                          <?php endif; ?>
                          <a href="#doc-delete-<?= $dId ?>" class="doc-btn doc-btn-danger doc-btn-sm">Supprimer</a>
                        </div>
                      </article>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </section>
            </div>

            <aside class="side-column">
              <section class="info-card terracotta">
                <h2><span class="fa-solid" aria-hidden="true">&#xf085;</span>Logistique (Gérée par le Gestionnaire)</h2>
                <div>
                  <p>
                    <span style="white-space: nowrap;">Salle assignée :</span>
                    <?php if (empty($salles)): ?>
                      <strong>Aucune</strong>
                    <?php else: ?>
                      <?php foreach ($salles as $salle): ?>
                        <strong><?= htmlspecialchars((string) ($salle['nom_ress'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </p>

                  <p>
                    <span style="white-space: nowrap;">Équipement réservé :</span>
                    <?php if (empty($materiels)): ?>
                      <strong>Aucun</strong>
                    <?php else: ?>
                      <?php foreach ($materiels as $mat): ?>
                        <strong><?= htmlspecialchars((string) ($mat['nom_ress'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </p>
                </div>
              </section>

              <section class="info-card">
                <h2><span class="fa-solid" aria-hidden="true">&#xf0c0;</span>Équipe &amp; Direction</h2>
                <div>
                  <p>
                    <span>Chercheur Référent :</span>
                    <strong>
                      <?php if ($ecProj): ?>
                        <?= htmlspecialchars(trim((string) ($ecProj['nom_util'] ?? '') . ' ' . (string) ($ecProj['prenom_util'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
                      <?php else: ?>
                        Non renseigné
                      <?php endif; ?>
                    </strong>
                  </p>
                </div>
              </section>
            </aside>

            <section class="experiments-card">
              <div style="display: flex; align-items: center; justify-content: space-between;">
                <h2 style="margin: 0;">Expérimentations</h2>
                <a href="ECCreateExp.php?id_proj=<?= $idProj ?>"
                  style="color: inherit; text-decoration: none;"><button class="add-button"><img
                      src="../assets/img/Plus.svg" alt="" /> Ajouter</button></a>
              </div>
              <?php foreach ($expsProj as $experimentation):
                $dateFin = (string) ($experimentation['datefin_exp'] ?? '');
                $estTerminee = ($dateFin !== '' && $dateFin <= (new DateTimeImmutable())->format('Y-m-d'));
              ?>
                <article class="experiment-row">
                  <span class="experiment-state" style="background: #d0d0d0"></span>
                  <span class="experiment-info">
                    <strong><?= htmlspecialchars((string) $experimentation['titre_exp'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <small><?= $estTerminee ? 'Terminée' : 'En cours' ?></small>
                  </span>
                  <time><?= htmlspecialchars($dateFin, ENT_QUOTES, 'UTF-8') ?></time>
                  <a href="ECFicheExp.php?id_exp=<?= (int) $experimentation['id_exp'] ?>"><button>Voir la
                      fiche <span class="fa-solid" aria-hidden="true">&#xf061;</span></button></a>
                </article>
              <?php endforeach; ?>
            </section>
          </div>
        </main>
      <?php endif; ?>
    </div>

    <footer><span class="fa-solid" aria-hidden="true">&#xf19c;</span><strong>Le Mans Université</strong><span>• Fiche
        détaillée projet</span></footer>
  </div>

  <?php if ($projet): ?>
    <!-- Modale principale : Gestion des documents du projet (100 % CSS :target) -->
    <section class="doc-modal" id="doc-modal" role="dialog" aria-modal="true" aria-labelledby="doc-modal-title">
      <a class="doc-modal-backdrop" href="#documents-section" aria-label="Fermer"></a>
      <article class="doc-modal-card">
        <div class="doc-modal-header">
          <div>
            <p class="doc-eyebrow">Projet #<?= $idProj ?> — <?= htmlspecialchars((string) $projet['nom_proj'], ENT_QUOTES, 'UTF-8') ?></p>
            <h2 id="doc-modal-title">Gestion des documents</h2>
          </div>
          <a class="doc-modal-close" href="#documents-section" aria-label="Fermer">×</a>
        </div>

        <input class="doc-tab-radio doc-tab-radio-list" type="radio" name="doc_proj_tab" id="doc-tab-list" <?= $openUploadTab ? '' : 'checked' ?> />
        <input class="doc-tab-radio doc-tab-radio-upload" type="radio" name="doc_proj_tab" id="doc-tab-upload" <?= $openUploadTab ? 'checked' : '' ?> />

        <nav class="doc-tabs-bar" aria-label="Onglets documents">
          <label class="doc-tab-label doc-tab-label-list" for="doc-tab-list">
            Documents du projet <span class="doc-tab-count"><?= count($docsProj) ?></span>
          </label>
          <label class="doc-tab-label doc-tab-label-upload" for="doc-tab-upload">
            + Ajouter un document
          </label>
        </nav>

        <div class="doc-modal-body">
          <?php if ($docFeedback !== null): ?>
            <div class="doc-alert doc-alert--<?= htmlspecialchars($docFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
              <span><?= htmlspecialchars($docFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
              <a class="doc-alert-close" href="ECFicheProj.php?id_proj=<?= $idProj ?>#doc-modal" aria-label="Fermer">×</a>
            </div>
          <?php endif; ?>

          <!-- Onglet 1 : Liste complète -->
          <div class="doc-panel doc-panel-list">
            <?php if (empty($docsProj)): ?>
              <div class="doc-empty-box">
                Aucun document enregistré pour ce projet.
                <?php if (!empty($expsProj)): ?>
                  <br /><br />
                  <label class="doc-btn doc-btn-primary doc-btn-sm" for="doc-tab-upload">Déposer un premier document</label>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <div class="doc-table-wrap">
                <table class="doc-table">
                  <thead>
                    <tr>
                      <th>Format</th>
                      <th>Document</th>
                      <th>Expérimentation</th>
                      <th>Catégorie</th>
                      <th>Taille</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($docsProj as $doc):
                      $dId     = (int) $doc['id_doc'];
                      $dExpId  = (int) $doc['id_exp'];
                      $extMeta = doc_get_extension_meta(doc_get_extension($doc));
                      $exists  = doc_file_exists($doc);
                    ?>
                      <tr>
                        <td>
                          <span class="doc-ext-badge" style="background:<?= htmlspecialchars($extMeta['bg'], ENT_QUOTES, 'UTF-8') ?>;color:<?= htmlspecialchars($extMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                            <?= htmlspecialchars($extMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                          </span>
                        </td>
                        <td>
                          <strong><?= htmlspecialchars((string) $doc['nom_doc'], ENT_QUOTES, 'UTF-8') ?></strong>
                          <?php if (!empty($doc['desc_doc'])): ?>
                            <div class="doc-hint"><?= htmlspecialchars((string) $doc['desc_doc'], ENT_QUOTES, 'UTF-8') ?></div>
                          <?php endif; ?>
                        </td>
                        <td>
                          <a class="doc-badge-exp" href="ECFicheExp.php?id_exp=<?= $dExpId ?>">
                            <?= htmlspecialchars((string) ($doc['titre_exp'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                          </a>
                        </td>
                        <td><span class="doc-badge-type"><?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td class="doc-hint"><?= htmlspecialchars(doc_get_size_label($doc), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                          <div class="doc-row-actions">
                            <?php if ($exists): ?>
                              <a class="doc-btn doc-btn-navy doc-btn-sm" href="ECFicheProj.php?id_proj=<?= $idProj ?>&amp;download_doc=<?= $dId ?>">Télécharger</a>
                            <?php else: ?>
                              <span class="doc-btn doc-btn-disabled doc-btn-sm">Absent</span>
                            <?php endif; ?>
                            <a class="doc-btn doc-btn-danger doc-btn-sm" href="#doc-delete-<?= $dId ?>">Supprimer</a>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <!-- Onglet 2 : Ajouter un document -->
          <div class="doc-panel doc-panel-upload">
            <?php if (empty($expsProj)): ?>
              <div class="doc-empty-box">
                Ce projet ne possède encore aucune expérimentation.<br />
                Les documents étant rattachés à une expérimentation, créez-en une avant de déposer un fichier.
              </div>
            <?php else: ?>
              <form class="doc-form" method="POST" action="ECFicheProj.php?id_proj=<?= $idProj ?>" enctype="multipart/form-data">
                <input type="hidden" name="doc_action" value="upload" />

                <div class="doc-form-row">
                  <label class="doc-field">
                    <span>Expérimentation de rattachement *</span>
                    <select name="id_exp" required>
                      <option value="">-- Choisir une expérimentation --</option>
                      <?php foreach ($expsProj as $exp): ?>
                        <option value="<?= (int) $exp['id_exp'] ?>" <?= count($expsProj) === 1 ? 'selected' : '' ?>>
                          <?= htmlspecialchars((string) $exp['titre_exp'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </label>

                  <label class="doc-field">
                    <span>Catégorie *</span>
                    <select name="type_doc" required>
                      <?php foreach ($docTypes as $t): ?>
                        <option value="<?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                </div>

                <label class="doc-field">
                  <span>Nom affiché du document (optionnel — sinon nom du fichier)</span>
                  <input type="text" name="nom_doc" maxlength="150" placeholder="Ex. : Protocole v2 — Test acoustique" />
                </label>

                <label class="doc-field">
                  <span>Description (optionnelle)</span>
                  <textarea name="desc_doc" maxlength="500" placeholder="Notes ou contexte utile pour ce document..."></textarea>
                </label>

                <div class="doc-dropzone">
                  <label class="doc-field">
                    <span>Fichier à déposer * (max. 20 Mo)</span>
                    <input type="file" name="fichier_doc" accept="<?= htmlspecialchars($docAcceptAttr, ENT_QUOTES, 'UTF-8') ?>" required />
                  </label>
                  <span class="doc-hint">
                    Formats acceptés : PDF, Office, CSV, TXT, ODT/ODS/ODP, images (PNG/JPG/WEBP), ZIP, JSON, XML, MD.
                  </span>
                </div>

                <div class="doc-form-actions">
                  <label class="doc-btn doc-btn-secondary" for="doc-tab-list">Annuler</label>
                  <button class="doc-btn doc-btn-primary" type="submit">Déposer le document</button>
                </div>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    </section>

    <!-- Modales de confirmation de suppression par document -->
    <?php foreach ($docsProj as $doc):
      $dId = (int) $doc['id_doc'];
    ?>
      <section class="doc-modal" id="doc-delete-<?= $dId ?>" role="dialog" aria-modal="true" aria-labelledby="doc-del-title-<?= $dId ?>">
        <a class="doc-modal-backdrop" href="#doc-modal" aria-label="Annuler"></a>
        <article class="doc-modal-card doc-modal-card--sm">
          <div class="doc-modal-header doc-modal-header--danger">
            <div>
              <p class="doc-eyebrow">Suppression</p>
              <h2 id="doc-del-title-<?= $dId ?>">Confirmer la suppression</h2>
            </div>
            <a class="doc-modal-close" href="#doc-modal" aria-label="Annuler">×</a>
          </div>
          <div class="doc-modal-body">
            <p style="margin:0 0 18px;font-size:14px;line-height:1.5;">
              Supprimer définitivement <strong><?= htmlspecialchars((string) $doc['nom_doc'], ENT_QUOTES, 'UTF-8') ?></strong>
              (expérimentation <em><?= htmlspecialchars((string) ($doc['titre_exp'] ?? ''), ENT_QUOTES, 'UTF-8') ?></em>) ?
              Le fichier sera retiré du serveur et cette action est irréversible.
            </p>
            <form method="POST" action="ECFicheProj.php?id_proj=<?= $idProj ?>">
              <input type="hidden" name="doc_action" value="delete" />
              <input type="hidden" name="id_doc" value="<?= $dId ?>" />
              <input type="hidden" name="doc_csrf_token" value="<?= htmlspecialchars($docDeleteToken, ENT_QUOTES, 'UTF-8') ?>" />
              <div class="doc-form-actions">
                <a class="doc-btn doc-btn-secondary" href="#doc-modal">Annuler</a>
                <button class="doc-btn doc-btn-danger-solid" type="submit">Supprimer</button>
              </div>
            </form>
          </div>
        </article>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</body>

</html>