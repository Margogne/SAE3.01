<?php

require_once("../controller/ECController.php");



?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= get_experimentation($_GET['id_exp'])['titre_exp'] ?> - Le Mans Université</title>
  <link rel="stylesheet" href="../style/ECFicheExp.css" />
  <link rel="stylesheet" href="../style/ECheader.css" />
  <link rel="stylesheet" href="../style/Doc.css" />
</head>

<body>
  <div class="app-shell">
    <div class="page">
      <?php
      $_POST['trait'] = '2';
      include '../model/ECheaderModel.php';

      ?>

      <section class="hero">
        <div class="hero-content">
          <button class="back-link" onclick="history.back()">
            <span class="fa" aria-hidden="true"></span> Retour au
            projet
          </button>
          <!--<div class="tags">
              <span class="tag subject">Robotique &amp; Ergonomie</span>
              <span class="tag status"><span class="fa" aria-hidden="true"></span> En cours</span>
            </div>-->
          <h1><?= get_experimentation($_GET['id_exp'])['titre_exp'] ?></h1>
          <div class="hero-meta">
            <!--<span><span class="fa" aria-hidden="true"></span> Responsable : Dr. L. Oubahssi</span>-->
            <span><span class="fa" aria-hidden="true"></span> Début :
              <?= get_experimentation($_GET['id_exp'])['datedeb_exp'] ?></span>
            <span><span class="fa" aria-hidden="true"></span> Fin :
              <?= get_experimentation($_GET['id_exp'])['datefin_exp'] ?></span>
            <span><span class="fa" aria-hidden="true"></span> Laboratoire :
              <?= htmlspecialchars(get_lab_from_exp($_GET['id_exp'])['nom_lab']) ?></span>
          </div>
        </div>
        <!--<button class="primary terracotta planning">
            Ouvrir Planning Global
          </button>-->
      </section>

      <main>
        <div class="main-grid">
          <div class="left-column">
            <section class="logistics-card">
              <h2><span class="fa" aria-hidden="true"></span> Logistique</h2>
              <dl>
                <div>
                  <dt>Salle assignée :</dt>
                  <div>
                    <?php foreach (get_salle_from_exp($_GET['id_exp']) as $ress) { ?>
                      <dd><?= htmlspecialchars($ress['nom_ress']) ?></dd>
                      <!-- <dd>Halle Robotique Laval</dd> -->

                    <?php } ?>
                  </div>

                </div>
                <div>
                  <dt>Équipement réservé :</dt>
                  <div>
                    <?php foreach (get_materiel_from_exp($_GET['id_exp']) as $ress) { ?>
                      <dd><?= htmlspecialchars($ress['nom_ress']) ?></dd>
                      <!-- <dd>Robot Porteur H1</dd> -->

                    <?php } ?>
                  </div>

                </div>
                <!--<div>
                    <dt>Chercheur assigné :</dt>
                    <dd class="researchers">
                      <span>Dr. L. Oubahssi</span>
                      <span>Dr. S. Georges</span>
                    </dd>
                  </div>-->
                <div>
                  <dt>Nombre de participant</dt>
                  <dd><?= htmlspecialchars(count(get_participants_from_exp($_GET['id_exp']))) ?></dd>
                </div>
              </dl>
            </section>

            <section class="description card">
              <div class="card-heading">
                <h2><span class="fa" aria-hidden="true"></span> Description &amp; Objectifs Scientifiques</h2>
                <a href="ECListeRapport.php?id_exp=<?= $_GET['id_exp']?>" ><button class="secondary-button">
                  Voir les rapports d’activités
                </button></a>
              </div>
              <p><?= htmlspecialchars(get_experimentation($_GET['id_exp'])['desc_exp']) ?></p>
              <!--<p>
                  Ce projet étudie l’intégration de robots porteurs humanoïdes dans des environnements de travail
                  industriels ou logistiques.<br />
                  L’objectif principal est de réduire les troubles musculosquelettiques (TMS) liés aux tâches
                  répétitives de portage lourd, sans nécessiter la modification des infrastructures existantes.
                </p>
                <p>
                  Les données biométriques et ergonomiques collectées lors des phases d’expérimentation permettront
                  d’ajuster les algorithmes de suivi de trajectoire et de commande d’effort du robot.
                </p>-->
            </section>

            <section class="incidents">
              <div class="incident-heading">
                <h2><span class="fa" aria-hidden="true"></span> Suivi des incidents
                  (<?= htmlspecialchars(count(get_incidents_from_exp($_GET['id_exp']))) ?> incident(s) )</h2>
                <button>Modifier</button>
              </div>
              <?php foreach (get_incidents_from_exp($_GET['id_exp']) as $incident) { ?>
                <article class="incident-card">

                  <h3><span class="fa" aria-hidden="true"></span> <?= htmlspecialchars($incident['titre_incid']) ?></h3>
                  <p><?= htmlspecialchars($incident['desc_incid']) ?></p>
                </article>
                <!--<article class="incident-card">
                  <div class="date"><span class="fa" aria-hidden="true"></span> 28 sept.</div>
                  <h3><span class="fa" aria-hidden="true"></span> Recharge impossible du Robot Porteur H1</h3>
                  <p>
                    Le rechargement du robot s’est avéré impossible. Après pries en compte des circonstances, le
                    problème vient probablement du doc de charge donc plusieurs broche de contacts se seraient déplacées.
                  </p>
                  <p>Il faudrait une répération dans les 2 jours afin de ne pas prendre de retard sur les expérimentations</p>
                </article>-->
              <?php } ?>
              <?php $sessionsExp = get_sessions_from_exp((int) ($_GET['id_exp'] ?? 0)); ?>
              <?php if (empty($sessionsExp)) { ?>
                <p>Aucune session n'est associée à cette expérimentation : impossible d'ajouter un incident pour le moment.</p>
              <?php } else { ?>
                <form method="POST" action="ECFicheExp.php?id_exp=<?= (int) ($_GET['id_exp'] ?? 0) ?>">
                  <label class="field">
                    <select name="id_sess" required>
                      <option value="">-- Choisir une session --</option>
                      <?php foreach ($sessionsExp as $sess) {
                        $dateSess = !empty($sess['datedeb_sess'])
                          ? (new DateTimeImmutable($sess['datedeb_sess']))->format('d/m/Y H:i')
                          : 'Date non définie';
                        $statutSess = trim((string) ($sess['statut_sess'] ?? ''));
                        $labelSess = 'Session #' . (int) $sess['id_sess'] . ' — ' . $dateSess . ($statutSess !== '' ? ' (' . $statutSess . ')' : '');
                      ?>
                        <option value="<?= (int) $sess['id_sess'] ?>" <?= count($sessionsExp) === 1 ? 'selected' : '' ?>><?= htmlspecialchars($labelSess, ENT_QUOTES, 'UTF-8') ?></option>
                      <?php } ?>
                    </select>
                  </label>
                  <label class="field"><input name="titre_incid" required maxlength="50" type="text"
                      placeholder="Titre de l'incident" /></label>
                  <label class="field"><input name="desc_incid" required maxlength="400" type="text"
                      placeholder="Détails de l'incident" /></label>
                  <button class="add" type="submit">Ajouter</button>
                </form>
              <?php } ?>

            </section>
          </div>

          <aside class="documents card" id="doc-section">
            <div class="card-heading documents-heading">
              <h2><span class="fa" aria-hidden="true"></span> Documents &amp; Livrables du Projet</h2>
              <a class="primary terracotta add-button doc-manage-btn" href="#doc-modal">
                <img src="../assets/img/Gear.svg" alt="" class="doc-gear-icon" /> Gérer
              </a>
            </div>
            <!--<div class="visibility">
                <span><span class="fa" aria-hidden="true"></span> Visibilité actuelle des livrables :</span>
                <button>Publique</button>
              </div>-->
            <div class="file-list">
              <?php if (empty($documentsExp)) { ?>
                <div class="doc-sidebar-empty">Aucun document associé à cette expérimentation pour le moment.</div>
              <?php } else { ?>
                <?php foreach ($documentsExp as $doc) {
                  $docExt    = doc_get_extension($doc);
                  $docMeta   = doc_get_extension_meta($docExt);
                  $docExists = doc_file_exists($doc);
                  $docSize   = doc_get_size_label($doc);
                ?>
                  <div class="file-row">
                    <span class="doc-ext-badge" style="background: <?= htmlspecialchars($docMeta['bg'], ENT_QUOTES, 'UTF-8') ?>; color: <?= htmlspecialchars($docMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                      <?= htmlspecialchars($docMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <a class="file-copy doc-row-main" href="#doc-detail-<?= (int) $doc['id_doc'] ?>">
                      <strong><?= htmlspecialchars((string) ($doc['nom_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                      <small><?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($docSize, ENT_QUOTES, 'UTF-8') ?></small>
                    </a>
                    <?php if ($docExists) { ?>
                      <a class="doc-row-dl" href="ECFicheExp.php?id_exp=<?= $docIdExp ?>&amp;download_doc=<?= (int) $doc['id_doc'] ?>">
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
              <!--<div class="file-row">
                  <span class="fa fa-regular" aria-hidden="true"></span>
                  <div class="file-copy">
                    <strong>Protocole_Ergonomique_v2.pdf</strong>
                    <small>Ajouté le 10 Septembre 2026 • 2.4 Mo</small>
                  </div>
                  <button><span class="fa" aria-hidden="true"></span> Télécharger</button>
                </div>

                <div class="file-row">
                  <span class="fa fa-regular" aria-hidden="true"></span>
                  <div class="file-copy">
                    <strong>Notice_Information_RGPD_Participant.docx</strong>
                    <small>Ajouté le 02 Septembre 2026 • 512 Ko</small>
                  </div>
                  <button><span class="fa" aria-hidden="true"></span> Télécharger</button>
                </div>-->

            </div>
            <a href="ECListePart.php?id_exp=<?= $_GET['id_exp'] ?>"
              style="color: inherit; text-decoration: none;"><button class="participants-button">
                Voir la liste des Participants
              </button></a>
          </aside>
        </div>
      </main>

      <footer>
        <span class="fa" aria-hidden="true"></span>
        <strong>Le Mans Université</strong>
        <span>• EC - Fiche détaillée expérimentation</span>
      </footer>
    </div>
  </div>

  <!-- Pop-up principal : Gestion des documents (2 onglets purs CSS) -->
  <section class="doc-modal" id="doc-modal" role="dialog" aria-modal="true" aria-labelledby="doc-modal-title">
    <a class="doc-modal-backdrop" href="ECFicheExp.php?id_exp=<?= $docIdExp ?>#doc-section" aria-label="Fermer"></a>
    <div class="doc-modal-card">
      <div class="doc-modal-header">
        <div>
          <p class="doc-eyebrow">Documents &amp; livrables</p>
          <h2 id="doc-modal-title">Gérer les documents</h2>
        </div>
        <a class="doc-modal-close" href="ECFicheExp.php?id_exp=<?= $docIdExp ?>#doc-section" aria-label="Fermer">×</a>
      </div>

      <input class="doc-tab-radio" type="radio" name="doc_modal_tab" id="doc-tab-list" <?= $docOpenAddTab ? '' : 'checked' ?> />
      <input class="doc-tab-radio" type="radio" name="doc_modal_tab" id="doc-tab-add" <?= $docOpenAddTab ? 'checked' : '' ?> />

      <nav class="doc-tabs-bar" aria-label="Onglets de gestion des documents">
        <label class="doc-tab-label" for="doc-tab-list">
          Liste des documents
          <span class="doc-tab-count"><?= count($documentsExp) ?></span>
        </label>
        <label class="doc-tab-label" for="doc-tab-add">+ Ajouter un document</label>
      </nav>

      <div class="doc-modal-body">
        <?php if ($docFeedback !== null) { ?>
          <div class="doc-alert doc-alert--<?= htmlspecialchars($docFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
            <span><?= htmlspecialchars($docFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
            <a class="doc-alert-close" href="ECFicheExp.php?id_exp=<?= $docIdExp ?>#doc-modal" aria-label="Fermer le message">×</a>
          </div>
        <?php } ?>

        <!-- Onglet 1 : Liste des documents -->
        <div class="doc-panel doc-panel-list">
          <?php if (empty($documentsExp)) { ?>
            <div class="doc-empty-state">
              <p>Aucun document n’est encore enregistré pour cette expérimentation.</p>
              <label class="doc-btn-primary" for="doc-tab-add">Ajouter un premier document</label>
            </div>
          <?php } else { ?>
            <div class="doc-list">
              <?php foreach ($documentsExp as $doc) {
                $docExt  = doc_get_extension($doc);
                $docMeta = doc_get_extension_meta($docExt);
                $docSize = doc_get_size_label($doc);
                $docDesc = trim((string) ($doc['desc_doc'] ?? ''));
              ?>
                <a class="doc-list-item" href="#doc-detail-<?= (int) $doc['id_doc'] ?>">
                  <span class="doc-ext-badge" style="background: <?= htmlspecialchars($docMeta['bg'], ENT_QUOTES, 'UTF-8') ?>; color: <?= htmlspecialchars($docMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                    <?= htmlspecialchars($docMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                  <span class="doc-list-copy">
                    <strong><?= htmlspecialchars((string) ($doc['nom_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                    <small><?= htmlspecialchars((string) ($doc['type_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($docSize, ENT_QUOTES, 'UTF-8') ?></small>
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
          <form class="doc-upload-form" method="POST" action="ECFicheExp.php?id_exp=<?= $docIdExp ?>" enctype="multipart/form-data">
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
        </div>
      </div>
    </div>
  </section>

  <!-- Sous-modales : Détails de chaque document + confirmation de suppression -->
  <?php foreach ($documentsExp as $doc) {
    $docId     = (int) $doc['id_doc'];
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
                <a class="doc-btn-primary" href="ECFicheExp.php?id_exp=<?= $docIdExp ?>&amp;download_doc=<?= $docId ?>">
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

          <form method="POST" action="ECFicheExp.php?id_exp=<?= $docIdExp ?>">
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
</body>

</html>