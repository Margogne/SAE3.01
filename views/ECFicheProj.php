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
$docsProj          = $projet ? doc_get_documents_from_proj($idProj) : [];
$docDeleteFeedback = doc_get_delete_feedback();
$docFeedback       = $docDeleteFeedback ?? doc_proj_get_feedback();
$docOpenAddTab     = ($docDeleteFeedback === null && $docFeedback !== null && $docFeedback['type'] === 'error');
$docDeleteToken    = doc_get_delete_token();
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Fiche détaillée projet - <?= htmlspecialchars((string) ($projet['nom_proj'] ?? 'Projet introuvable'), ENT_QUOTES, 'UTF-8') ?> - Le Mans Université</title>
  <link rel="stylesheet" href="../style/ECFicheProj.css?v=<?= filemtime(__DIR__ . '/../style/ECFicheProj.css') ?>" />
  <link rel="stylesheet" href="../style/ECheader.css?v=<?= filemtime(__DIR__ . '/../style/ECheader.css') ?>" />
  <link rel="stylesheet" href="../style/Doc.css?v=<?= filemtime(__DIR__ . '/../style/Doc.css') ?>" />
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

              <section class="panel documents-panel" id="doc-section">
                <div class="panel-title document-heading">
                  <h2><span class="fa-solid" aria-hidden="true">&#xf1c1;</span>Documents &amp; Livrables du Projet</h2>
                  <a class="add-button doc-manage-btn" href="#doc-modal">
                    <img src="../assets/img/Gear.svg" alt="" class="doc-gear-icon" /> Gérer
                  </a>
                </div>

                <div class="file-list">
                  <?php if (empty($docsProj)) { ?>
                    <div class="doc-sidebar-empty">Aucun document associé à ce projet pour le moment.</div>
                  <?php } else { ?>
                    <?php foreach ($docsProj as $doc) {
                      $docExt    = doc_get_extension($doc);
                      $docMeta   = doc_get_extension_meta($docExt);
                      $docExists = doc_file_exists($doc);
                      $docSize   = doc_get_size_label($doc);
                      $docOrigin = trim((string) ($doc['titre_exp'] ?? ''));
                      if ($docOrigin === '') {
                        $docOrigin = 'Document du projet';
                      }
                    ?>
                      <div class="file-row">
                        <span class="doc-ext-badge" style="background: <?= htmlspecialchars($docMeta['bg'], ENT_QUOTES, 'UTF-8') ?>; color: <?= htmlspecialchars($docMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                          <?= htmlspecialchars($docMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <a class="file-copy doc-row-main" href="#doc-detail-<?= (int) $doc['id_doc'] ?>">
                          <strong><?= htmlspecialchars((string) ($doc['nom_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                          <small><?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($docOrigin, ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($docSize, ENT_QUOTES, 'UTF-8') ?></small>
                        </a>
                        <?php if ($docExists) { ?>
                          <a class="doc-row-dl" href="ECFicheProj.php?id_proj=<?= $idProj ?>&amp;download_doc=<?= (int) $doc['id_doc'] ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                              <polyline points="7 10 12 15 17 10" />
                              <line x1="12" y1="15" x2="12" y2="3" />
                            </svg>
                            Télécharger
                          </a>
                        <?php } else { ?>
                          <button type="button" class="doc-row-dl doc-row-dl--missing" disabled title="Aucun fichier physique déposé sur le serveur">
                            Indisponible
                          </button>
                        <?php } ?>
                      </div>
                    <?php } ?>
                  <?php } ?>
                </div>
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

            <section class="panel documents-panel">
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

  <?php if ($projet) { ?>
    <!-- Pop-up principal : Gestion des documents (2 onglets purs CSS) -->
    <section class="doc-modal" id="doc-modal" role="dialog" aria-modal="true" aria-labelledby="doc-modal-title">
      <a class="doc-modal-backdrop" href="ECFicheProj.php?id_proj=<?= $idProj ?>#doc-section" aria-label="Fermer"></a>
      <div class="doc-modal-card">
        <div class="doc-modal-header">
          <div>
            <p class="doc-eyebrow">Documents &amp; livrables</p>
            <h2 id="doc-modal-title">Gérer les documents</h2>
          </div>
          <a class="doc-modal-close" href="ECFicheProj.php?id_proj=<?= $idProj ?>#doc-section" aria-label="Fermer">×</a>
        </div>

        <input class="doc-tab-radio" type="radio" name="doc_modal_tab" id="doc-tab-list" <?= $docOpenAddTab ? '' : 'checked' ?> />
        <input class="doc-tab-radio" type="radio" name="doc_modal_tab" id="doc-tab-add" <?= $docOpenAddTab ? 'checked' : '' ?> />

        <nav class="doc-tabs-bar" aria-label="Onglets de gestion des documents">
          <label class="doc-tab-label" for="doc-tab-list">
            Liste des documents
            <span class="doc-tab-count"><?= count($docsProj) ?></span>
          </label>
          <label class="doc-tab-label" for="doc-tab-add">+ Ajouter un document</label>
        </nav>

        <div class="doc-modal-body">
          <?php if ($docFeedback !== null) { ?>
            <div class="doc-alert doc-alert--<?= htmlspecialchars($docFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
              <span><?= htmlspecialchars($docFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
              <a class="doc-alert-close" href="ECFicheProj.php?id_proj=<?= $idProj ?>#doc-modal" aria-label="Fermer le message">×</a>
            </div>
          <?php } ?>

          <!-- Onglet 1 : Liste des documents -->
          <div class="doc-panel doc-panel-list">
            <?php if (empty($docsProj)) { ?>
              <div class="doc-empty-state">
                <?php if (empty($expsProj)) { ?>
                  <p>Ce projet ne possède encore aucune expérimentation. Créez-en une avant d’ajouter un document.</p>
                <?php } else { ?>
                  <p>Aucun document n’est encore enregistré pour ce projet.</p>
                  <label class="doc-btn-primary" for="doc-tab-add">Ajouter un premier document</label>
                <?php } ?>
              </div>
            <?php } else { ?>
              <div class="doc-list">
                <?php foreach ($docsProj as $doc) {
                  $docExt    = doc_get_extension($doc);
                  $docMeta   = doc_get_extension_meta($docExt);
                  $docSize   = doc_get_size_label($doc);
                  $docDesc   = trim((string) ($doc['desc_doc'] ?? ''));
                  $docOrigin = trim((string) ($doc['titre_exp'] ?? ''));
                  if ($docOrigin === '') {
                    $docOrigin = 'Document du projet';
                  }
                ?>
                  <a class="doc-list-item" href="#doc-detail-<?= (int) $doc['id_doc'] ?>">
                    <span class="doc-ext-badge" style="background: <?= htmlspecialchars($docMeta['bg'], ENT_QUOTES, 'UTF-8') ?>; color: <?= htmlspecialchars($docMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                      <?= htmlspecialchars($docMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <span class="doc-list-copy">
                      <strong><?= htmlspecialchars((string) ($doc['nom_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                      <small><?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($docOrigin, ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($docSize, ENT_QUOTES, 'UTF-8') ?></small>
                      <?php if ($docDesc !== '') { ?>
                        <span class="doc-list-desc"><?= htmlspecialchars($docDesc, ENT_QUOTES, 'UTF-8') ?></span>
                      <?php } ?>
                    </span>
                    <span class="doc-list-arrow">Voir détails →</span>
                  </a>
                <?php } ?>
              </div>
            <?php } ?>
          </div>

          <!-- Onglet 2 : Ajouter un document -->
          <div class="doc-panel doc-panel-add">
            <?php if (empty($expsProj)) { ?>
              <div class="doc-empty-state">
                <p>Ce projet ne possède encore aucune expérimentation.<br />Les documents étant rattachés à une expérimentation, créez-en une avant de déposer un fichier.</p>
              </div>
            <?php } else { ?>
              <form class="doc-upload-form" method="POST" action="ECFicheProj.php?id_proj=<?= $idProj ?>" enctype="multipart/form-data">
                <input type="hidden" name="doc_action" value="upload" />

                <div class="doc-dropzone-wrap">
                  <div class="doc-dropzone">
                    <div class="doc-dropzone-content">
                      <span class="doc-dropzone-icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                          <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                          <polyline points="17 8 12 3 7 8" />
                          <line x1="12" y1="3" x2="12" y2="15" />
                        </svg>
                      </span>
                      <strong>Glissez-déposez un fichier ici</strong>
                      <span>ou cliquez dans cette zone pour ouvrir l’explorateur de fichiers</span>
                    </div>
                    <input
                      class="doc-dropzone-input"
                      type="file"
                      name="fichier_doc"
                      id="doc-file-input"
                      required
                      accept="<?= htmlspecialchars(doc_get_accept_attr(), ENT_QUOTES, 'UTF-8') ?>"
                    />
                  </div>
                  <small class="doc-form-hint">Formats acceptés : PDF, Word, Excel, CSV, TXT, ODT, PPT, images, ZIP, JSON, XML, MD • Taille max. : 20 Mo.</small>
                </div>

                <label class="doc-form-field">
                  <span>Expérimentation de rattachement</span>
                  <select name="id_exp" required>
                    <option value="">-- Choisir une expérimentation --</option>
                    <?php foreach ($expsProj as $exp) { ?>
                      <option value="<?= (int) $exp['id_exp'] ?>" <?= count($expsProj) === 1 ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $exp['titre_exp'], ENT_QUOTES, 'UTF-8') ?>
                      </option>
                    <?php } ?>
                  </select>
                </label>

                <div class="doc-form-row">
                  <label class="doc-form-field">
                    <span>Nom du document</span>
                    <input type="text" name="nom_doc" maxlength="150" placeholder="Ex. : Protocole ergonomique v3" />
                    <small class="doc-form-hint">Optionnel — reprend le nom du fichier si vide.</small>
                  </label>

                  <label class="doc-form-field">
                    <span>Type de document</span>
                    <select name="type_doc">
                      <?php foreach (doc_get_allowed_types() as $typeOpt) { ?>
                        <option value="<?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>">
                          <?= htmlspecialchars(ucfirst($typeOpt), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                      <?php } ?>
                    </select>
                  </label>
                </div>

                <label class="doc-form-field">
                  <span>Description</span>
                  <textarea name="desc_doc" maxlength="500" rows="3" placeholder="Décrivez brièvement le contenu ou l’usage de ce document…"></textarea>
                </label>

                <div class="doc-form-actions">
                  <label class="doc-btn-secondary" for="doc-tab-list">Annuler</label>
                  <button class="doc-btn-primary" type="submit">Ajouter le document</button>
                </div>
              </form>
            <?php } ?>
          </div>
        </div>
      </div>
    </section>

    <!-- Sous-modales : Détails de chaque document + confirmation de suppression -->
    <?php foreach ($docsProj as $doc) {
      $docId     = (int) $doc['id_doc'];
      $docExpId  = (int) $doc['id_exp'];
      $docName   = (string) ($doc['nom_doc'] ?? '');
      $docExists = doc_file_exists($doc);
      $docSize   = doc_get_size_label($doc);
      $docDesc   = trim((string) ($doc['desc_doc'] ?? ''));
    ?>
      <section class="doc-modal doc-detail-modal" id="doc-detail-<?= $docId ?>" role="dialog" aria-modal="true" aria-labelledby="doc-detail-title-<?= $docId ?>">
        <a class="doc-modal-backdrop" href="#doc-modal" aria-label="Retour à la liste"></a>
        <article class="doc-modal-card doc-detail-card">
          <div class="doc-modal-header">
            <div>
              <p class="doc-eyebrow">Détails du document</p>
              <h2 id="doc-detail-title-<?= $docId ?>"><?= htmlspecialchars($docName, ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <a class="doc-modal-close" href="#doc-modal" aria-label="Retour à la liste">×</a>
          </div>

          <div class="doc-modal-body">
            <dl class="doc-detail-list">
              <div>
                <dt>Nom</dt>
                <dd><?= htmlspecialchars($docName, ENT_QUOTES, 'UTF-8') ?></dd>
              </div>
              <div>
                <dt>Origine</dt>
                <dd>
                  <?php if ($docExpId > 0) { ?>
                    <a href="ECFicheExp.php?id_exp=<?= $docExpId ?>">
                      <?= htmlspecialchars((string) ($doc['titre_exp'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </a>
                  <?php } else { ?>
                    Document du projet (modèle)
                  <?php } ?>
                </dd>
              </div>
              <div>
                <dt>Type</dt>
                <dd><?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd>
              </div>
              <div>
                <dt>Poids</dt>
                <dd><?= htmlspecialchars($docSize, ENT_QUOTES, 'UTF-8') ?></dd>
              </div>
              <div>
                <dt>Description</dt>
                <dd>
                  <?php if ($docDesc !== '') { ?>
                    <?= nl2br(htmlspecialchars($docDesc, ENT_QUOTES, 'UTF-8')) ?>
                  <?php } else { ?>
                    <span class="doc-detail-muted">Aucune description renseignée.</span>
                  <?php } ?>
                </dd>
              </div>
            </dl>

            <?php if (!$docExists) { ?>
              <p class="doc-missing-note">Ce document apparaît en base de données mais aucun fichier physique n’est encore présent sur le serveur.</p>
            <?php } ?>

            <div class="doc-form-actions doc-detail-actions">
              <a class="doc-btn-danger" href="#doc-confirm-delete-<?= $docId ?>">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <polyline points="3 6 5 6 21 6" />
                  <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                  <path d="M10 11v6" />
                  <path d="M14 11v6" />
                  <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
                </svg>
                Supprimer
              </a>

              <div class="doc-detail-actions-right">
                <a class="doc-btn-secondary" href="#doc-modal">← Retour à la liste</a>
                <?php if ($docExists) { ?>
                  <a class="doc-btn-primary" href="ECFicheProj.php?id_proj=<?= $idProj ?>&amp;download_doc=<?= $docId ?>">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                      <polyline points="7 10 12 15 17 10" />
                      <line x1="12" y1="15" x2="12" y2="3" />
                    </svg>
                    Télécharger
                  </a>
                <?php } else { ?>
                  <button type="button" class="doc-btn-primary doc-btn-primary--disabled" disabled>Télécharger</button>
                <?php } ?>
              </div>
            </div>
          </div>
        </article>
      </section>

      <section class="doc-modal doc-confirm-modal" id="doc-confirm-delete-<?= $docId ?>" role="dialog" aria-modal="true" aria-labelledby="doc-confirm-title-<?= $docId ?>">
        <a class="doc-modal-backdrop" href="#doc-detail-<?= $docId ?>" aria-label="Annuler la suppression"></a>
        <article class="doc-modal-card doc-confirm-card">
          <div class="doc-modal-header">
            <div>
              <p class="doc-eyebrow">Suppression</p>
              <h2 id="doc-confirm-title-<?= $docId ?>">Confirmer la suppression</h2>
            </div>
            <a class="doc-modal-close" href="#doc-detail-<?= $docId ?>" aria-label="Annuler">×</a>
          </div>

          <div class="doc-modal-body">
            <p class="doc-confirm-copy">
              Êtes-vous sûr de vouloir supprimer définitivement <strong><?= htmlspecialchars($docName, ENT_QUOTES, 'UTF-8') ?></strong> ?
              <?php if ($docExists) { ?>
                Le fichier enregistré sur le serveur sera également effacé.
              <?php } ?>
              Cette action est irréversible.
            </p>

            <form method="POST" action="ECFicheProj.php?id_proj=<?= $idProj ?>">
              <input type="hidden" name="doc_action" value="delete" />
              <input type="hidden" name="id_doc" value="<?= $docId ?>" />
              <input type="hidden" name="doc_csrf_token" value="<?= htmlspecialchars($docDeleteToken, ENT_QUOTES, 'UTF-8') ?>" />

              <div class="doc-form-actions">
                <a class="doc-btn-secondary" href="#doc-detail-<?= $docId ?>">Annuler</a>
                <button class="doc-btn-danger-solid" type="submit">Confirmer la suppression</button>
              </div>
            </form>
          </div>
        </article>
      </section>
    <?php } ?>
  <?php } ?>
</body>

</html>