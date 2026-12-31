<?php
require_once("../controller/ECController.php");
require_once("../model/RetribModel.php");

$retribIdExp = retrib_get_current_exp_id();
retrib_handle_export_csv($retribIdExp);
retrib_handle_post($retribIdExp);

$retribParticipants  = ($retribIdExp > 0) ? get_participants_from_exp($retribIdExp) : [];
$retributionsExp     = retrib_get_by_exp($retribIdExp);
$retribActiveExp     = array_values(array_filter($retributionsExp, static function (array $r): bool {
    return (int) ($r['actif_retrib'] ?? 0) === 1;
}));
$retribStatsById     = retrib_get_code_stats_by_exp($retribIdExp);
$retribCodesById     = retrib_get_codes_by_exp($retribIdExp);
$retribAttribsByUtil = retrib_get_attributions_by_util($retribIdExp);
$retribFeedback      = retrib_get_feedback();
$retribCsrfToken     = retrib_get_csrf_token();
$retribTypes         = retrib_get_allowed_types();
$retribDevises       = retrib_get_allowed_currencies();
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Gestion des participants — Le Mans Université" />
  <title>Gestion des participants</title>
  <link rel="stylesheet" href="../style/ECListePart.css" />
  <link rel="stylesheet" href="../style/ECheader.css" />
  <link rel="stylesheet" href="../style/Retrib.css" />
</head>

<body>
  <div class="app-shell">
    <?php
    $_POST['trait'] = '2';
    include '../model/ECheaderModel.php';
    ?>

    <section class="page-heading">
      <a class="back-link" href="ECFicheExp.php?id_exp=<?= $retribIdExp ?>">
        <span class="fa" aria-hidden="true"></span> Retour à l’expérimentation
      </a>
      <h1><span class="fa" aria-hidden="true"></span> Gestion des participants</h1>
      <p>Modifiez les restrictions et rétributions des participants et gérez les codes de subvention.</p>
    </section>

    <main class="dashboard">
      <div class="lists-toolbar">
        <div></div>
        <h2><img src="../assets/img/Profil.svg" alt="" />Inscrits</h2>
      </div>

      <?php if (count($retribParticipants) === 0) { ?>
        <p class="empty-list">Aucun participant inscrit à cette expérimentation.</p>
      <?php } else { ?>
        <p><?= count($retribParticipants) ?> Participant(s)</p>
        <div class="participant-grid participant-grid--single">
          <section class="participant-column">
            <h2><img src="../assets/img/Profil.svg" alt="" />Inscrits</h2>
            <div class="table-head registered">
              <span>Nom</span><span>Prénom</span><span>Rétribution</span>
            </div>
            <div class="participant-list">
              <?php foreach ($retribParticipants as $part) {
                $pId      = (int) $part['id_util'];
                $pNom     = (string) ($part['nom_util'] ?? '');
                $pPrenom  = (string) ($part['prenom_util'] ?? '');
                $pAttribs = $retribAttribsByUtil[$pId] ?? [];
                $pPaid    = count($pAttribs) > 0;
              ?>
                <article class="participant-row registered">
                  <div class="participant-data">
                    <strong><?= htmlspecialchars($pNom, ENT_QUOTES, 'UTF-8') ?></strong>
                    <span><?= htmlspecialchars($pPrenom, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="retrib-part-status">
                      <?php if ($pPaid) { ?>
                        <span class="retrib-part-badge retrib-part-badge--paid">
                          Rétribué (<?= count($pAttribs) ?>)
                        </span>
                      <?php } else { ?>
                        <span class="retrib-part-badge retrib-part-badge--none">Non rétribué</span>
                      <?php } ?>
                    </span>
                  </div>
                  <div class="row-actions">
                    <button class="action-button orange" type="button">Voir le profil<img src="../assets/img/arrow.svg" alt="" /></button>
                    <a class="action-button green" href="#retrib-pay-<?= $pId ?>">
                      <?= $pPaid ? 'Rétributions (' . count($pAttribs) . ')' : 'Rétribuer' ?>
                      <img src="../assets/img/<?= $pPaid ? 'check.svg' : 'ticket.svg' ?>" alt="" />
                    </a>
                    <button class="action-button red" type="button">Retirer<img src="../assets/img/Cross.svg" alt="" /></button>
                  </div>
                </article>
              <?php } ?>
            </div>
          </section>
        </div>
      <?php } ?>

      <div class="settings-grid retrib-settings-grid" id="retrib-section">
        <section class="panel reward-panel">
          <div class="panel-heading dark-rule">
            <h2><img src="../assets/img/Wallet.svg" alt="" />Gestion des rétributions &amp; subventions</h2>
            <div class="retrib-heading-actions">
              <a class="action-button navy" href="#retrib-add">
                <img src="../assets/img/Plus.svg" alt="" /> Ajouter un moyen
              </a>
            </div>
          </div>

          <?php if ($retribFeedback !== null && $retribFeedback['ctx'] === '') { ?>
            <div class="retrib-alert retrib-alert--<?= htmlspecialchars($retribFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
              <span><?= htmlspecialchars($retribFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
              <a class="retrib-alert-close" href="ECListePart.php?id_exp=<?= $retribIdExp ?>#retrib-section" aria-label="Fermer">×</a>
            </div>
          <?php } ?>

          <?php if (empty($retributionsExp)) { ?>
            <div class="retrib-empty-box">
              <p>Aucun moyen de rétribution ou de subvention n’est encore configuré pour cette expérimentation.</p>
              <a class="retrib-btn-primary" href="#retrib-add">+ Ajouter un premier moyen (Amazon, LimeSurvey, virement…)</a>
            </div>
          <?php } else { ?>
            <div class="retrib-cards">
              <?php foreach ($retributionsExp as $r) {
                $rId         = (int) $r['id_retrib'];
                $rActif      = (int) ($r['actif_retrib'] ?? 0) === 1;
                $rUseCode    = (int) ($r['utilise_code'] ?? 0) === 1;
                $rNbAttribs  = (int) ($r['nb_attributions'] ?? 0);
                $rStats      = $retribStatsById[$rId] ?? ['total' => 0, 'dispo' => 0, 'attribue' => 0, 'revoque' => 0];
                $rPlateforme = trim((string) ($r['plateforme_retrib'] ?? ''));
                $rUrl        = (string) ($r['url_retrib'] ?? '');
                $rDesc       = trim((string) ($r['desc_retrib'] ?? ''));
                $rMontantTxt = retrib_format_amount($r['montant_retrib']) . ' ' . (string) $r['devise_retrib'];
              ?>
                <article class="retrib-card <?= $rActif ? '' : 'retrib-card--inactive' ?>">
                  <div class="retrib-card-grid">
                    <div class="retrib-cell">
                      <span class="retrib-label">Montant</span>
                      <strong><?= htmlspecialchars($rMontantTxt, ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>

                    <div class="retrib-cell">
                      <span class="retrib-label">Type</span>
                      <strong><?= htmlspecialchars((string) $r['type_retrib'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>

                    <div class="retrib-cell">
                      <span class="retrib-label">Plateforme / site</span>
                      <strong><?= $rPlateforme !== '' ? htmlspecialchars($rPlateforme, ENT_QUOTES, 'UTF-8') : '—' ?></strong>
                      <?php if (retrib_is_safe_url($rUrl)) { ?>
                        <a class="retrib-link" href="<?= htmlspecialchars($rUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                          <?= htmlspecialchars($rUrl, ENT_QUOTES, 'UTF-8') ?>
                        </a>
                      <?php } ?>
                    </div>

                    <div class="retrib-cell">
                      <span class="retrib-label">Stock de codes</span>
                      <?php if ($rUseCode) { ?>
                        <span class="retrib-badge <?= $rStats['dispo'] > 0 ? 'retrib-badge--dispo' : 'retrib-badge--empty' ?>">
                          <?= $rStats['dispo'] ?> dispo / <?= $rStats['total'] ?> total
                        </span>
                      <?php } else { ?>
                        <span class="retrib-badge retrib-badge--inactive">Sans code</span>
                      <?php } ?>
                    </div>

                    <div class="retrib-cell">
                      <span class="retrib-label">Statut</span>
                      <span class="retrib-badge <?= $rActif ? 'retrib-badge--active' : 'retrib-badge--inactive' ?>">
                        <?= $rActif ? 'Actif' : 'Inactif' ?>
                      </span>
                    </div>
                  </div>

                  <?php if ($rDesc !== '') { ?>
                    <p class="retrib-card-desc"><?= nl2br(htmlspecialchars($rDesc, ENT_QUOTES, 'UTF-8')) ?></p>
                  <?php } ?>

                  <div class="retrib-card-footer">
                    <span class="retrib-hint"><?= $rNbAttribs ?> attribution(s) effectuée(s)</span>
                    <div class="retrib-actions-group">
                      <?php if ($rUseCode) { ?>
                        <a class="retrib-btn-navy retrib-btn-sm" href="#retrib-codes-<?= $rId ?>">
                          Gérer les codes (<?= $rStats['dispo'] ?> dispo)
                        </a>
                      <?php } ?>
                      <a class="retrib-btn-secondary retrib-btn-sm" href="#retrib-edit-<?= $rId ?>">Modifier</a>
                      <form class="retrib-inline-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
                        <input type="hidden" name="retrib_action" value="toggle_retrib" />
                        <input type="hidden" name="id_retrib" value="<?= $rId ?>" />
                        <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                        <button class="retrib-btn-secondary retrib-btn-sm" type="submit">
                          <?= $rActif ? 'Désactiver' : 'Réactiver' ?>
                        </button>
                      </form>
                      <?php if ($rNbAttribs === 0) { ?>
                        <a class="retrib-btn-danger retrib-btn-sm" href="#retrib-delete-<?= $rId ?>">Supprimer</a>
                      <?php } ?>
                    </div>
                  </div>
                </article>
              <?php } ?>
            </div>
          <?php } ?>
        </section>
      </div>
    </main>

    <footer>
      <span class="fa" aria-hidden="true"></span>
      <strong>Le Mans Université</strong>
      <span>• Liste des participants</span>
    </footer>
  </div>

  <!-- Modale : Ajouter un moyen de rétribution / subvention -->
  <section class="retrib-modal" id="retrib-add" role="dialog" aria-modal="true" aria-labelledby="retrib-add-title">
    <a class="retrib-modal-backdrop" href="#retrib-section" aria-label="Fermer"></a>
    <article class="retrib-modal-card">
      <div class="retrib-modal-header">
        <div>
          <p class="retrib-eyebrow">Expérimentation #<?= $retribIdExp ?></p>
          <h2 id="retrib-add-title">Ajouter un moyen de rétribution</h2>
        </div>
        <a class="retrib-modal-close" href="#retrib-section" aria-label="Fermer">×</a>
      </div>

      <div class="retrib-modal-body">
        <?php if ($retribFeedback !== null && $retribFeedback['ctx'] === 'add') { ?>
          <div class="retrib-alert retrib-alert--<?= htmlspecialchars($retribFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
            <span><?= htmlspecialchars($retribFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
            <a class="retrib-alert-close" href="ECListePart.php?id_exp=<?= $retribIdExp ?>#retrib-add" aria-label="Fermer">×</a>
          </div>
        <?php } ?>

        <form class="retrib-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
          <input type="hidden" name="retrib_action" value="create_retrib" />
          <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />

          <div class="retrib-form-row">
            <label class="retrib-field">
              <span>Montant</span>
              <input type="text" inputmode="decimal" name="montant_retrib" required placeholder="Ex. : 10 ou 12,50" />
            </label>

            <label class="retrib-field">
              <span>Devise / unité</span>
              <select name="devise_retrib">
                <?php foreach ($retribDevises as $dev) { ?>
                  <option value="<?= htmlspecialchars($dev, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dev, ENT_QUOTES, 'UTF-8') ?></option>
                <?php } ?>
              </select>
            </label>
          </div>

          <div class="retrib-form-row">
            <label class="retrib-field">
              <span>Autre devise (si « Autre » choisi)</span>
              <input type="text" name="devise_custom" maxlength="10" placeholder="Ex. : pts" />
            </label>

            <label class="retrib-field">
              <span>Type de subvention / rétribution</span>
              <select name="type_retrib" required>
                <?php foreach ($retribTypes as $tOpt) { ?>
                  <option value="<?= htmlspecialchars($tOpt, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tOpt, ENT_QUOTES, 'UTF-8') ?></option>
                <?php } ?>
              </select>
            </label>
          </div>

          <div class="retrib-form-row">
            <label class="retrib-field">
              <span>Plateforme / site commerçant</span>
              <input type="text" name="plateforme_retrib" maxlength="100" placeholder="Ex. : LimeSurvey, Amazon, Illicado…" />
            </label>

            <label class="retrib-field">
              <span>URL (optionnelle)</span>
              <input type="text" name="url_retrib" maxlength="255" placeholder="Ex. : https://www.amazon.fr/" />
            </label>
          </div>

          <label class="retrib-field">
            <span>Description / instructions (optionnelle)</span>
            <textarea name="desc_retrib" maxlength="500" placeholder="Ex. : Jeton à saisir en fin de questionnaire LimeSurvey, valable jusqu'au…"></textarea>
          </label>

          <label class="retrib-checkbox">
            <input type="checkbox" name="utilise_code" value="1" checked />
            <span>
              <strong>Ce moyen utilise des codes / jetons uniques</strong> (ex. : cartes cadeaux Amazon, tokens LimeSurvey).<br />
              Décochez pour un paiement direct (virement bancaire, chèque, espèces).
            </span>
          </label>

          <div class="retrib-form-actions">
            <a class="retrib-btn-secondary" href="#retrib-section">Annuler</a>
            <button class="retrib-btn-primary" type="submit">Ajouter le moyen</button>
          </div>
        </form>
      </div>
    </article>
  </section>

  <!-- Modales par moyen : Modifier, Supprimer et Gérer/Créer les codes -->
  <?php foreach ($retributionsExp as $r) {
    $rId          = (int) $r['id_retrib'];
    $rActif       = (int) ($r['actif_retrib'] ?? 0) === 1;
    $rUseCode     = (int) ($r['utilise_code'] ?? 0) === 1;
    $rDevise      = (string) ($r['devise_retrib'] ?? '€');
    $rDevInList   = in_array($rDevise, $retribDevises, true) && $rDevise !== 'Autre';
    $rPlateforme  = (string) ($r['plateforme_retrib'] ?? '');
    $rTitle       = retrib_format_amount($r['montant_retrib']) . ' ' . $rDevise . ' — ' . (string) $r['type_retrib'] . ($rPlateforme !== '' ? ' (' . $rPlateforme . ')' : '');
    $rCodes       = $retribCodesById[$rId] ?? [];
    $rStats       = $retribStatsById[$rId] ?? ['total' => 0, 'dispo' => 0, 'attribue' => 0, 'revoque' => 0];
    $rOpenCreate  = ($retribFeedback !== null && $retribFeedback['ctx'] === 'codes_' . $rId && in_array((string) ($_GET['retrib_err'] ?? ''), ['bad_qty', 'empty_codes'], true)) || empty($rCodes);
  ?>
    <section class="retrib-modal" id="retrib-edit-<?= $rId ?>" role="dialog" aria-modal="true" aria-labelledby="retrib-edit-title-<?= $rId ?>">
      <a class="retrib-modal-backdrop" href="#retrib-section" aria-label="Fermer"></a>
      <article class="retrib-modal-card">
        <div class="retrib-modal-header">
          <div>
            <p class="retrib-eyebrow">Modification</p>
            <h2 id="retrib-edit-title-<?= $rId ?>">Modifier le moyen #<?= $rId ?></h2>
          </div>
          <a class="retrib-modal-close" href="#retrib-section" aria-label="Fermer">×</a>
        </div>

        <div class="retrib-modal-body">
          <?php if ($retribFeedback !== null && $retribFeedback['ctx'] === 'edit_' . $rId) { ?>
            <div class="retrib-alert retrib-alert--<?= htmlspecialchars($retribFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
              <span><?= htmlspecialchars($retribFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
              <a class="retrib-alert-close" href="ECListePart.php?id_exp=<?= $retribIdExp ?>#retrib-edit-<?= $rId ?>" aria-label="Fermer">×</a>
            </div>
          <?php } ?>

          <form class="retrib-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
            <input type="hidden" name="retrib_action" value="update_retrib" />
            <input type="hidden" name="id_retrib" value="<?= $rId ?>" />
            <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />

            <div class="retrib-form-row">
              <label class="retrib-field">
                <span>Montant</span>
                <input type="text" inputmode="decimal" name="montant_retrib" required value="<?= htmlspecialchars(retrib_format_amount($r['montant_retrib']), ENT_QUOTES, 'UTF-8') ?>" />
              </label>

              <label class="retrib-field">
                <span>Devise / unité</span>
                <select name="devise_retrib">
                  <?php foreach ($retribDevises as $dev) {
                    $sel = ($rDevInList && $dev === $rDevise) || (!$rDevInList && $dev === 'Autre');
                  ?>
                    <option value="<?= htmlspecialchars($dev, ENT_QUOTES, 'UTF-8') ?>" <?= $sel ? 'selected' : '' ?>>
                      <?= htmlspecialchars($dev, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php } ?>
                </select>
              </label>
            </div>

            <div class="retrib-form-row">
              <label class="retrib-field">
                <span>Autre devise (si « Autre » choisi)</span>
                <input type="text" name="devise_custom" maxlength="10" value="<?= $rDevInList ? '' : htmlspecialchars($rDevise, ENT_QUOTES, 'UTF-8') ?>" />
              </label>

              <label class="retrib-field">
                <span>Type</span>
                <select name="type_retrib" required>
                  <?php foreach ($retribTypes as $tOpt) { ?>
                    <option value="<?= htmlspecialchars($tOpt, ENT_QUOTES, 'UTF-8') ?>" <?= $tOpt === $r['type_retrib'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($tOpt, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php } ?>
                </select>
              </label>
            </div>

            <div class="retrib-form-row">
              <label class="retrib-field">
                <span>Plateforme / site commerçant</span>
                <input type="text" name="plateforme_retrib" maxlength="100" value="<?= htmlspecialchars($rPlateforme, ENT_QUOTES, 'UTF-8') ?>" />
              </label>

              <label class="retrib-field">
                <span>URL (optionnelle)</span>
                <input type="text" name="url_retrib" maxlength="255" value="<?= htmlspecialchars((string) ($r['url_retrib'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
              </label>
            </div>

            <label class="retrib-field">
              <span>Description / instructions</span>
              <textarea name="desc_retrib" maxlength="500"><?= htmlspecialchars((string) ($r['desc_retrib'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
            </label>

            <label class="retrib-checkbox">
              <input type="checkbox" name="utilise_code" value="1" <?= $rUseCode ? 'checked' : '' ?> />
              <span><strong>Ce moyen utilise des codes / jetons uniques</strong> (ex. : Amazon, LimeSurvey).</span>
            </label>

            <label class="retrib-checkbox">
              <input type="checkbox" name="actif_retrib" value="1" <?= $rActif ? 'checked' : '' ?> />
              <span><strong>Moyen actif</strong> (proposé lors de la rétribution d’un participant).</span>
            </label>

            <div class="retrib-form-actions">
              <a class="retrib-btn-secondary" href="#retrib-section">Annuler</a>
              <button class="retrib-btn-primary" type="submit">Enregistrer les modifications</button>
            </div>
          </form>
        </div>
      </article>
    </section>

    <?php if ((int) ($r['nb_attributions'] ?? 0) === 0) { ?>
      <section class="retrib-modal" id="retrib-delete-<?= $rId ?>" role="dialog" aria-modal="true" aria-labelledby="retrib-del-title-<?= $rId ?>">
        <a class="retrib-modal-backdrop" href="#retrib-section" aria-label="Annuler"></a>
        <article class="retrib-modal-card retrib-modal-card--sm">
          <div class="retrib-modal-header">
            <div>
              <p class="retrib-eyebrow">Suppression</p>
              <h2 id="retrib-del-title-<?= $rId ?>">Confirmer la suppression</h2>
            </div>
            <a class="retrib-modal-close" href="#retrib-section" aria-label="Annuler">×</a>
          </div>
          <div class="retrib-modal-body">
            <p class="retrib-confirm-copy">
              Supprimer définitivement <strong><?= htmlspecialchars($rTitle, ENT_QUOTES, 'UTF-8') ?></strong>
              <?php if ($rStats['total'] > 0) { ?>
                ainsi que ses <strong><?= $rStats['total'] ?> code(s) non attribué(s)</strong>
              <?php } ?>
              ? Cette action est irréversible.
            </p>
            <form method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
              <input type="hidden" name="retrib_action" value="delete_retrib" />
              <input type="hidden" name="id_retrib" value="<?= $rId ?>" />
              <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />
              <div class="retrib-form-actions">
                <a class="retrib-btn-secondary" href="#retrib-section">Annuler</a>
                <button class="retrib-btn-danger-solid" type="submit">Supprimer</button>
              </div>
            </form>
          </div>
        </article>
      </section>
    <?php } ?>

    <?php if ($rUseCode) { ?>
      <section class="retrib-modal" id="retrib-codes-<?= $rId ?>" role="dialog" aria-modal="true" aria-labelledby="retrib-codes-title-<?= $rId ?>">
        <a class="retrib-modal-backdrop" href="#retrib-section" aria-label="Fermer"></a>
        <article class="retrib-modal-card retrib-modal-card--wide">
          <div class="retrib-modal-header">
            <div>
              <p class="retrib-eyebrow">Stock de codes / jetons</p>
              <h2 id="retrib-codes-title-<?= $rId ?>"><?= htmlspecialchars($rTitle, ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <a class="retrib-modal-close" href="#retrib-section" aria-label="Fermer">×</a>
          </div>

          <input class="retrib-tab-radio retrib-tab-radio-stock" type="radio" name="retrib_ctab_<?= $rId ?>" id="retrib-ctab-stock-<?= $rId ?>" <?= $rOpenCreate ? '' : 'checked' ?> />
          <input class="retrib-tab-radio retrib-tab-radio-create" type="radio" name="retrib_ctab_<?= $rId ?>" id="retrib-ctab-create-<?= $rId ?>" <?= $rOpenCreate ? 'checked' : '' ?> />

          <nav class="retrib-tabs-bar" aria-label="Onglets de gestion des codes">
            <label class="retrib-tab-label retrib-tab-label-stock" for="retrib-ctab-stock-<?= $rId ?>">
              Stock de codes <span class="retrib-tab-count"><?= $rStats['dispo'] ?> / <?= $rStats['total'] ?></span>
            </label>
            <label class="retrib-tab-label retrib-tab-label-create" for="retrib-ctab-create-<?= $rId ?>">
              + Créer / Importer des codes
            </label>
          </nav>

          <div class="retrib-modal-body">
            <?php if ($retribFeedback !== null && $retribFeedback['ctx'] === 'codes_' . $rId) { ?>
              <div class="retrib-alert retrib-alert--<?= htmlspecialchars($retribFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
                <span><?= htmlspecialchars($retribFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
                <a class="retrib-alert-close" href="ECListePart.php?id_exp=<?= $retribIdExp ?>#retrib-codes-<?= $rId ?>" aria-label="Fermer">×</a>
              </div>
            <?php } ?>

            <div class="retrib-panel retrib-panel-stock">
              <div class="retrib-codes-toolbar">
                <span class="retrib-hint">
                  <strong><?= $rStats['dispo'] ?></strong> disponible(s) •
                  <strong><?= $rStats['attribue'] ?></strong> attribué(s)
                  (cliquez sur un code pour le sélectionner puis Ctrl+C)
                </span>
                <?php if (!empty($rCodes)) { ?>
                  <a class="retrib-btn-navy retrib-btn-sm" href="ECListePart.php?id_exp=<?= $retribIdExp ?>&amp;export_codes=<?= $rId ?>">
                    Exporter CSV (LimeSurvey)
                  </a>
                <?php } ?>
              </div>

              <?php if (empty($rCodes)) { ?>
                <div class="retrib-empty-box">
                  <p>Aucun code enregistré pour ce moyen.</p>
                  <label class="retrib-btn-primary" for="retrib-ctab-create-<?= $rId ?>">Générer ou importer des codes</label>
                </div>
              <?php } else { ?>
                <div class="retrib-table-wrap">
                  <table class="retrib-table">
                    <thead>
                      <tr>
                        <th>Code / jeton</th>
                        <th>Statut</th>
                        <th>Attribué à</th>
                        <th>Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($rCodes as $c) {
                        $cId     = (int) $c['id_code'];
                        $cStatut = (string) $c['statut_code'];
                        $cPart   = trim((string) ($c['prenom_util'] ?? '') . ' ' . (string) ($c['nom_util'] ?? ''));
                      ?>
                        <tr>
                          <td><code class="retrib-code-pill"><?= htmlspecialchars((string) $c['valeur_code'], ENT_QUOTES, 'UTF-8') ?></code></td>
                          <td>
                            <?php if ($cStatut === 'disponible') { ?>
                              <span class="retrib-badge retrib-badge--dispo">Disponible</span>
                            <?php } elseif ($cStatut === 'attribue') { ?>
                              <span class="retrib-badge retrib-badge--attribue">Attribué</span>
                            <?php } else { ?>
                              <span class="retrib-badge retrib-badge--revoque">Révoqué</span>
                            <?php } ?>
                          </td>
                          <td><?= $cPart !== '' ? htmlspecialchars($cPart, ENT_QUOTES, 'UTF-8') : '—' ?></td>
                          <td>
                            <?php if ($cStatut === 'disponible') { ?>
                              <form class="retrib-inline-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
                                <input type="hidden" name="retrib_action" value="delete_code" />
                                <input type="hidden" name="id_retrib" value="<?= $rId ?>" />
                                <input type="hidden" name="id_code" value="<?= $cId ?>" />
                                <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                                <button class="retrib-btn-danger retrib-btn-sm" type="submit">Supprimer</button>
                              </form>
                            <?php } else { ?>
                              <span class="retrib-hint">Verrouillé</span>
                            <?php } ?>
                          </td>
                        </tr>
                      <?php } ?>
                    </tbody>
                  </table>
                </div>
              <?php } ?>
            </div>

            <div class="retrib-panel retrib-panel-create">
              <div class="retrib-subcard">
                <h3>1. Générer automatiquement des codes uniques</h3>
                <p class="retrib-subcard-desc">
                  Idéal pour créer des jetons internes ou un lot de tokens à exporter en CSV puis importer dans LimeSurvey.
                </p>
                <form class="retrib-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
                  <input type="hidden" name="retrib_action" value="generate_codes" />
                  <input type="hidden" name="id_retrib" value="<?= $rId ?>" />
                  <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />

                  <div class="retrib-form-row--3">
                    <label class="retrib-field">
                      <span>Quantité (1 à 200)</span>
                      <input type="number" name="code_qty" min="1" max="200" value="10" required />
                    </label>
                    <label class="retrib-field">
                      <span>Préfixe (optionnel)</span>
                      <input type="text" name="code_prefix" maxlength="30" value="EXP<?= $retribIdExp ?>-" placeholder="Ex. : LS-EXP9-" />
                    </label>
                    <label class="retrib-field">
                      <span>Longueur aléatoire</span>
                      <select name="code_len">
                        <option value="6">6 caractères</option>
                        <option value="8" selected>8 caractères</option>
                        <option value="10">10 caractères</option>
                        <option value="12">12 caractères</option>
                      </select>
                    </label>
                  </div>

                  <div class="retrib-form-actions">
                    <button class="retrib-btn-primary" type="submit">Générer et ajouter au stock</button>
                  </div>
                </form>
              </div>

              <div class="retrib-subcard">
                <h3>2. Importer des codes existants (Amazon, Illicado, export LimeSurvey…)</h3>
                <p class="retrib-subcard-desc">
                  Collez un code par ligne (ou séparés par virgule / point-virgule). Les doublons déjà présents sont automatiquement ignorés.
                </p>
                <form class="retrib-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
                  <input type="hidden" name="retrib_action" value="import_codes" />
                  <input type="hidden" name="id_retrib" value="<?= $rId ?>" />
                  <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />

                  <label class="retrib-field">
                    <span>Liste de codes</span>
                    <textarea name="codes_list" required placeholder="AMZ-ABCD-1234&#10;AMZ-EFGH-5678&#10;LS-TOKEN-9012"></textarea>
                  </label>

                  <div class="retrib-form-actions">
                    <button class="retrib-btn-navy" type="submit">Importer ces codes</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </article>
      </section>
    <?php } ?>
  <?php } ?>

  <!-- Modales par participant : Rétribuer & consulter les codes attribués -->
  <?php foreach ($retribParticipants as $part) {
    $pId      = (int) $part['id_util'];
    $pFull    = trim((string) ($part['prenom_util'] ?? '') . ' ' . (string) ($part['nom_util'] ?? ''));
    $pAttribs = $retribAttribsByUtil[$pId] ?? [];
  ?>
    <section class="retrib-modal" id="retrib-pay-<?= $pId ?>" role="dialog" aria-modal="true" aria-labelledby="retrib-pay-title-<?= $pId ?>">
      <a class="retrib-modal-backdrop" href="#retrib-section" aria-label="Fermer"></a>
      <article class="retrib-modal-card">
        <div class="retrib-modal-header">
          <div>
            <p class="retrib-eyebrow">Rétribution participant</p>
            <h2 id="retrib-pay-title-<?= $pId ?>"><?= htmlspecialchars($pFull, ENT_QUOTES, 'UTF-8') ?></h2>
          </div>
          <a class="retrib-modal-close" href="#retrib-section" aria-label="Fermer">×</a>
        </div>

        <div class="retrib-modal-body">
          <?php if ($retribFeedback !== null && $retribFeedback['ctx'] === 'pay_' . $pId) { ?>
            <div class="retrib-alert retrib-alert--<?= htmlspecialchars($retribFeedback['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
              <span><?= htmlspecialchars($retribFeedback['text'], ENT_QUOTES, 'UTF-8') ?></span>
              <a class="retrib-alert-close" href="ECListePart.php?id_exp=<?= $retribIdExp ?>#retrib-pay-<?= $pId ?>" aria-label="Fermer">×</a>
            </div>
          <?php } ?>

          <?php if (!empty($pAttribs)) { ?>
            <div class="retrib-subcard">
              <h3>Rétributions déjà attribuées</h3>
              <div class="retrib-history-list">
                <?php foreach ($pAttribs as $a) {
                  $aId     = (int) $a['id_attrib'];
                  $aStatut = (string) $a['statut_attrib'];
                  $aDate   = !empty($a['date_attrib']) ? (new DateTimeImmutable($a['date_attrib']))->format('d/m/Y H:i') : '';
                  $aLabel  = retrib_format_amount($a['montant_attrib']) . ' ' . (string) $a['devise_attrib'] . ' — ' . (string) $a['type_retrib'] . (!empty($a['plateforme_retrib']) ? ' (' . (string) $a['plateforme_retrib'] . ')' : '');
                ?>
                  <div class="retrib-history-item">
                    <div class="retrib-history-info">
                      <strong><?= htmlspecialchars($aLabel, ENT_QUOTES, 'UTF-8') ?></strong>
                      <?php if (!empty($a['valeur_code'])) { ?>
                        <span>Code : <code class="retrib-code-pill"><?= htmlspecialchars((string) $a['valeur_code'], ENT_QUOTES, 'UTF-8') ?></code></span>
                      <?php } ?>
                      <span class="retrib-hint">
                        <?= htmlspecialchars($aDate, ENT_QUOTES, 'UTF-8') ?>
                        <?= !empty($a['note_attrib']) ? ' • ' . htmlspecialchars((string) $a['note_attrib'], ENT_QUOTES, 'UTF-8') : '' ?>
                      </span>
                    </div>
                    <div>
                      <?php if ($aStatut === 'remis') { ?>
                        <span class="retrib-badge retrib-badge--remis">Remis</span>
                      <?php } else { ?>
                        <form class="retrib-inline-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
                          <input type="hidden" name="retrib_action" value="mark_remis" />
                          <input type="hidden" name="id_attrib" value="<?= $aId ?>" />
                          <input type="hidden" name="id_util" value="<?= $pId ?>" />
                          <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                          <button class="retrib-btn-success retrib-btn-sm" type="submit">Marquer remis</button>
                        </form>
                      <?php } ?>
                    </div>
                  </div>
                <?php } ?>
              </div>
            </div>
          <?php } ?>

          <div class="retrib-subcard">
            <h3>Attribuer une nouvelle rétribution</h3>
            <?php if (empty($retribActiveExp)) { ?>
              <p class="retrib-subcard-desc">
                Aucun moyen actif n’est encore configuré pour cette expérimentation.
              </p>
              <a class="retrib-btn-primary" href="#retrib-add">+ Ajouter un moyen de rétribution</a>
            <?php } else { ?>
              <form class="retrib-form" method="POST" action="ECListePart.php?id_exp=<?= $retribIdExp ?>">
                <input type="hidden" name="retrib_action" value="assign_retrib" />
                <input type="hidden" name="id_util" value="<?= $pId ?>" />
                <input type="hidden" name="retrib_csrf_token" value="<?= htmlspecialchars($retribCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />

                <label class="retrib-field">
                  <span>Moyen de rétribution</span>
                  <select name="id_retrib" required>
                    <option value="">-- Choisir un moyen --</option>
                    <?php foreach ($retribActiveExp as $ar) {
                      $arId      = (int) $ar['id_retrib'];
                      $arUseCode = (int) ($ar['utilise_code'] ?? 0) === 1;
                      $arStats   = $retribStatsById[$arId] ?? ['dispo' => 0];
                      $arLabel   = retrib_format_amount($ar['montant_retrib']) . ' ' . (string) $ar['devise_retrib'] . ' — ' . (string) $ar['type_retrib'];
                      if (!empty($ar['plateforme_retrib'])) {
                        $arLabel .= ' (' . (string) $ar['plateforme_retrib'] . ')';
                      }
                      $arLabel .= $arUseCode ? ' [' . $arStats['dispo'] . ' code(s) dispo]' : ' [sans code]';
                    ?>
                      <option value="<?= $arId ?>"><?= htmlspecialchars($arLabel, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php } ?>
                  </select>
                </label>

                <label class="retrib-field">
                  <span>Code spécifique en stock (optionnel)</span>
                  <select name="id_code">
                    <option value="0">— Attribution automatique du premier code disponible —</option>
                    <?php foreach ($retribActiveExp as $ar) {
                      if ((int) ($ar['utilise_code'] ?? 0) !== 1) {
                        continue;
                      }
                      $arId = (int) $ar['id_retrib'];
                      $dispoCodes = array_filter($retribCodesById[$arId] ?? [], static function (array $c): bool {
                        return $c['statut_code'] === 'disponible';
                      });
                      if (empty($dispoCodes)) {
                        continue;
                      }
                      $grpLabel = retrib_format_amount($ar['montant_retrib']) . ' ' . (string) $ar['devise_retrib'] . ' — ' . ($ar['plateforme_retrib'] ?: $ar['type_retrib']);
                    ?>
                      <optgroup label="<?= htmlspecialchars($grpLabel, ENT_QUOTES, 'UTF-8') ?>">
                        <?php foreach ($dispoCodes as $dc) { ?>
                          <option value="<?= (int) $dc['id_code'] ?>"><?= htmlspecialchars((string) $dc['valeur_code'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php } ?>
                      </optgroup>
                    <?php } ?>
                  </select>
                </label>

                <label class="retrib-field">
                  <span>Ou saisir un code à la volée (optionnel)</span>
                  <input type="text" name="manual_code" maxlength="100" placeholder="Ex. : AMZ-XXXX-YYYY (utilisé en priorité si rempli)" />
                  <small class="retrib-hint">Si le moyen utilise des codes et que ces deux champs sont laissés par défaut, le système pioche automatiquement le premier code disponible.</small>
                </label>

                <label class="retrib-field">
                  <span>Note interne (optionnelle)</span>
                  <input type="text" name="note_attrib" maxlength="255" placeholder="Ex. : Envoyé par e-mail après la session du 12/04" />
                </label>

                <div class="retrib-form-actions">
                  <a class="retrib-btn-secondary" href="#retrib-section">Fermer</a>
                  <button class="retrib-btn-success" type="submit">Confirmer l’attribution</button>
                </div>
              </form>
            <?php } ?>
          </div>
        </div>
      </article>
    </section>
  <?php } ?>
</body>

</html>