<?php
include("../controller/ECController.php");
$_POST['trait'] = '1';
$modelesProjet = doc_get_modeles_projet();
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Proposition d'un Nouveau Projet de Recherche - Le Mans Université</title>
  <link rel="stylesheet" href="../style/ECCreateExp.css?v=<?= filemtime(__DIR__ . '/../style/ECCreateExp.css') ?>" />
  <link rel="stylesheet" href="../style/ECheader.css?v=<?= filemtime(__DIR__ . '/../style/ECheader.css') ?>" />
  <link rel="stylesheet" href="../style/Doc.css?v=<?= filemtime(__DIR__ . '/../style/Doc.css') ?>" />
</head>

<body>
  <div class="app-shell">
    <?php
    $_POST['trait'] = '2';
    include '../model/ECheaderModel.php';

    ?>

    <section class="page-heading">
      <div class="page-heading-inner">
        <a href="ECDashboard.php" class="back-link">
          <span aria-hidden="true" class="fa-icon"></span>
          Retour aux projets
        </a>
        <h1>
          <span aria-hidden="true" class="fa-icon"></span>
          Proposition d'un Nouveau Projet de Recherche
        </h1>
      </div>
    </section>

    <section class="stepper" aria-label="Étapes du formulaire">
      <div class="step">
        <span>1</span>
        <strong>Étape 1 : Fiche &amp; Objectifs du Projet</strong>
      </div>
      <div class="step">
        <span>2</span>
        <strong>Étape 2 : Engagement RGPD &amp; Validation</strong>
      </div>
    </section>

    <main id="main" class="main-content">
      <div class="content-grid">
        <form class="experiment-form" method="POST">
          <section class="form-card first-card">
            <h2>
              <span aria-hidden="true" class="fa-icon"></span>
              Étape 1 : Création globale du projet
            </h2>

            <label class="field">
              <span>Nom du projet *</span>
              <input name="nom_proj" id="project-title" name="title" required
                placeholder="Ex: Étude ergonomique des casques VR en environnement pédagogique" />
            </label>

            <label class="field">
              <span>Description courte (résumé pour les catalogues/listes) *</span>
              <input name="desc_proj" name="summary" required
                placeholder="Résumé en 1 ou 2 phrases pour l’affichage synthétique dans l’application..." />
            </label>

            <!--<label class="field">
                <span>Description longue &amp; Objectifs scientifiques *</span>
                <textarea
                  name="description"
                  required
                  placeholder="Détaillez le contexte scientifique, la méthodologie générale et les objectifs visés pour ce projet..."
                ></textarea>
              </label>-->

            <div class="date-row">
              <!--<label class="field">
                  <span>Domaine de recherche *</span>
                  <select name="domain" required>
                    <option value="eiah" selected>
                      EIAH (Environnements Informatiques pour l'Apprentissage Humain)
                    </option>
                    <option value="ia">Intelligence artificielle</option>
                    <option value="interaction">Interaction humain-machine</option>
                  </select>
                </label>

                <label class="field">
                  <span>Visibilité des livrables / documents *</span>
                  <select name="visibility" required>
                    <option value="restricted" selected>Restreinte aux membres du projet</option>
                    <option value="public">Publique</option>
                    <option value="direction">Direction et gestionnaire uniquement</option>
                  </select>
                </label>-->

              <label class="field">
                <span>Estimation de fin de projet (Pour la Direction) *</span>
                <span class="date-control">
                  <input name="datefin_proj" required type="date" aria-label="Estimation de fin de projet" />
                </span>
              </label>


              <label class="field project-field">
                <span>Laboratoire associé *</span>
                <select name="id_lab" required>
                  <option value="" disabled selected>Choisir un laboratoire</option>
                  <?php foreach (get_labs() as $lab) { ?>
                    <option value="<?= (int) $lab['id_lab']; ?>"> <?php echo $lab['nom_lab']; ?></option>
                  <?php } ?>
                </select>
              </label>
            </div>

            <div class="modele-field-group">
              <label class="field">
                <span>Modèle de documents (optionnel)</span>
                <select name="id_modele">
                  <option value="" selected>Aucun modèle (Projet vierge)</option>
                  <?php foreach ($modelesProjet as $mod) { ?>
                    <option value="<?= (int) $mod['id_modele'] ?>">
                      <?= htmlspecialchars((string) $mod['nom_modele'], ENT_QUOTES, 'UTF-8') ?> (<?= count($mod['documents']) ?> doc<?= count($mod['documents']) > 1 ? 's' : '' ?>)
                    </option>
                  <?php } ?>
                </select>
              </label>
              <?php if (!empty($modelesProjet)) { ?>
                <a class="modele-preview-link" href="#modeles-modal">Aperçu des documents inclus dans les modèles →</a>
              <?php } ?>
            </div>
          </section>

          <section class="form-card rgpd-card">
            <h2>
              <span aria-hidden="true" class="fa-icon"></span>
              Étape 2 : Acceptation &amp; Conformité RGPD
            </h2>
            <p class="rgpd-intro">
              Conformément à la réglementation sur la protection des données personnelles, tout
              projet de recherche mené au sein du LIUM traitant des données de volontaires doit
              respecter les directives du comité d’éthique de Le Mans Université.
            </p>
            <label class="consent-box">
              <input name="consent" required type="checkbox" />
              <span>
                <strong>Engagement de l’Enseignant-Chercheur :</strong> Je certifie que les données
                collectées dans le cadre de ce projet feront l’objet d’une anonymisation stricte,
                conformément à la charte éthique et RGPD validée par le DPO de l’établissement.
              </span>
            </label>
          </section>

          <div class="form-actions">
            <button type="reset" class="cancel-button">Annuler</button>
            <button type="submit" class="submit-button">
              <span aria-hidden="true" class="fa-icon"></span>
              Soumettre le projet au gestionnaire
            </button>
          </div>
        </form>

        <aside class="info-panel" aria-label="Informations sur le workflow">
          <section class="workflow-card">
            <h3>
              <span aria-hidden="true" class="fa-icon"></span>
              Prochaine étape du workflow
            </h3>
            <p>
              Une fois ce projet créé, le <strong>gestionnaire du laboratoire</strong> recevra une
              notification pour :
            </p>
            <ul>
              <li>Réserver les salles et le matériel requis.</li>
              <li>Configurer le calendrier des plages de tests.</li>
              <li>Valider la publication des annonces aux participants.</li>
            </ul>
          </section>

          <section class="visibility-card">
            <h3>
              <span aria-hidden="true" class="fa-icon"></span>
              Visibilité des livrables
            </h3>
            <p>
              La visibilité choisie (privée ou publique) s’appliquera aux compte-rendus et publications
              associés au projet. Vous pourrez modifier ce paramètre à tout moment depuis la fiche
              projet.
            </p>
          </section>
        </aside>
      </div>
    </main>

    <footer>
      <span aria-hidden="true" class="fa-icon"></span>
      <strong>Le Mans Université</strong>
      <span>• Création de projet</span>
    </footer>
  </div>

  <?php if (!empty($modelesProjet)) { ?>
    <section class="doc-modal" id="modeles-modal" role="dialog" aria-modal="true" aria-labelledby="modeles-modal-title">
      <a class="doc-modal-backdrop" href="#main" aria-label="Fermer"></a>
      <div class="doc-modal-card">
        <div class="doc-modal-header">
          <div>
            <p class="doc-eyebrow">Bibliothèque de modèles</p>
            <h2 id="modeles-modal-title">Documents inclus par modèle</h2>
          </div>
          <a class="doc-modal-close" href="#main" aria-label="Fermer">×</a>
        </div>
        <div class="doc-modal-body">
          <div class="doc-list">
            <?php foreach ($modelesProjet as $mod) { ?>
              <article class="doc-modele-preview-card">
                <h3><?= htmlspecialchars((string) $mod['nom_modele'], ENT_QUOTES, 'UTF-8') ?></h3>
                <?php if (!empty($mod['desc_modele'])) { ?>
                  <p class="doc-modele-preview-desc"><?= htmlspecialchars((string) $mod['desc_modele'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php } ?>
                <?php if (empty($mod['documents'])) { ?>
                  <p class="doc-detail-muted">Aucun document type associé.</p>
                <?php } else { ?>
                  <ul class="doc-modele-doc-list">
                    <?php foreach ($mod['documents'] as $mDoc) {
                      $mExt = strtolower((string) pathinfo((string) ($mDoc['chemin_mod_doc'] ?? ''), PATHINFO_EXTENSION));
                      $mMeta = doc_get_extension_meta($mExt);
                    ?>
                      <li>
                        <span class="doc-ext-badge" style="background: <?= htmlspecialchars($mMeta['bg'], ENT_QUOTES, 'UTF-8') ?>; color: <?= htmlspecialchars($mMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
                          <?= htmlspecialchars($mMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <span class="doc-list-copy">
                          <strong><?= htmlspecialchars((string) ($mDoc['nom_mod_doc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                          <small><?= htmlspecialchars((string) ($mDoc['type_doc'] ?? 'Document'), ENT_QUOTES, 'UTF-8') ?><?= !empty($mDoc['desc_mod_doc']) ? ' • ' . htmlspecialchars((string) $mDoc['desc_mod_doc'], ENT_QUOTES, 'UTF-8') : '' ?></small>
                        </span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </article>
            <?php } ?>
          </div>
          <div class="doc-form-actions">
            <a class="doc-btn-secondary" href="#main">Fermer</a>
          </div>
        </div>
      </div>
    </section>
  <?php } ?>
</body>

</html>