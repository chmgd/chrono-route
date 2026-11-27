<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Récapitulatif';
$page = 'recap.php';

$message = '';
$erreur = '';
$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();

$depot_id = (int)($_POST['depot'] ?? $_GET['depot'] ?? 0);
if ($depot_id <= 0 && !empty($depots)) {
    $depot_id = (int)$depots[0]['id'];
}
$depot_ok = false;
foreach ($depots as $d) {
    if ((int)$d['id'] === $depot_id) {
        $depot_ok = true;
        break;
    }
}
if (!$depot_ok) {
    $depot_id = !empty($depots) ? (int)$depots[0]['id'] : 0;
}

$tz = new DateTimeZone('Europe/Paris');
$debut_semaine = new DateTimeImmutable('monday this week', $tz);
$date_from = trim($_POST['date_from'] ?? $_GET['date_from'] ?? $debut_semaine->modify('-7 days')->format('Y-m-d'));
$date_to = trim($_POST['date_to'] ?? $_GET['date_to'] ?? $debut_semaine->modify('-1 day')->format('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
    $date_from = $debut_semaine->modify('-7 days')->format('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    $date_to = $debut_semaine->modify('-1 day')->format('Y-m-d');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'envoyer') {
        $resultat = envoyer_recap_depot(
            $depot_id,
            $date_from,
            $date_to,
            isset($_POST['joindre_csv'])
        );
        if ($resultat['ok']) {
            $message = $resultat['message'];
        } else {
            $erreur = $resultat['message'];
        }
    }
}

if (isset($_GET['csv'])) {
    $recap = recap_depot($depot_id, $date_from, $date_to);
    if (!$recap['ok']) {
        http_response_code(404);
        exit('Dépôt inconnu.');
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="recap-depot-' . $depot_id . '-' . $date_from . '-' . $date_to . '.csv"');
    echo construire_csv_trajets($recap['lignes']);
    exit;
}

$recap = $depot_id > 0 ? recap_depot($depot_id, $date_from, $date_to) : ['ok' => false];
$stats = $recap['ok'] ? $recap['stats'] : null;
$destinataires = $recap['ok'] ? $recap['destinataires'] : [];
$lien_csv = 'recap.php?' . http_build_query([
    'depot' => $depot_id,
    'date_from' => $date_from,
    'date_to' => $date_to,
    'csv' => 1,
]);

require __DIR__ . '/_header.php';
?>
<h1>Récapitulatif</h1>
<p class="sub">Aperçu et envoi du récapitulatif d'un dépôt aux destinataires actifs.</p>

<?php if ($message): ?><p class="ok"><?= h($message) ?></p><?php endif; ?>
<?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

<?php if (empty($depots)): ?>
  <p class="notice">Créez d'abord un dépôt dans <a href="depots.php">Dépôts</a>.</p>
<?php else: ?>

<div class="form-card">
  <form method="get">
    <div class="form-grid">
      <label>Dépôt
        <select name="depot">
          <?php foreach ($depots as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $depot_id === (int)$d['id'] ? 'selected' : '' ?>>
              <?= h($d['nom']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <div></div>
      <label>Du
        <input type="date" name="date_from" value="<?= h($date_from) ?>">
      </label>
      <label>Au
        <input type="date" name="date_to" value="<?= h($date_to) ?>">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Afficher</button>
      <a class="btn small ghost" href="<?= h($lien_csv) ?>">Télécharger le CSV</a>
    </div>
  </form>
</div>

<?php if ($stats === null): ?>
  <div class="empty">Dépôt introuvable.</div>
<?php else: ?>
  <div class="stat-grid">
    <div class="stat-cell"><div class="lbl">Trajets</div><div class="val"><?= (int)$stats['global']['nb'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Temps cumulé</div><div class="val"><?= h(format_duree((int)$stats['global']['total'], false)) ?></div></div>
    <div class="stat-cell"><div class="lbl">Durée moyenne</div><div class="val"><?= h(format_duree((int)round($stats['global']['moyenne']), false)) ?></div></div>
    <div class="stat-cell"><div class="lbl">Durée médiane</div><div class="val"><?= h(format_duree((int)round($stats['global']['mediane']), false)) ?></div></div>
  </div>

  <div class="form-card">
    <h2>Destinataires</h2>
    <?php if (empty($destinataires)): ?>
      <p class="notice">Aucun destinataire actif pour ce dépôt : l'envoi échouera. Ajoutez-en dans <a href="destinataires.php?depot=<?= $depot_id ?>">Destinataires</a>.</p>
    <?php else: ?>
      <ul class="footnote" style="text-align:left;padding-left:18px;">
        <?php foreach ($destinataires as $d): ?>
          <li><?= h($d['nom']) ?> : <?= h($d['email']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="envoyer">
      <input type="hidden" name="depot" value="<?= $depot_id ?>">
      <input type="hidden" name="date_from" value="<?= h($date_from) ?>">
      <input type="hidden" name="date_to" value="<?= h($date_to) ?>">
      <label style="display:flex;align-items:center;gap:8px;margin-top:6px;">
        <input type="checkbox" name="joindre_csv" value="1" style="width:auto;margin:0;" checked>
        Joindre le CSV détaillé
      </label>
      <div class="form-actions">
        <button class="btn primary small" type="submit" <?= empty($destinataires) ? 'disabled' : '' ?>>
          Envoyer maintenant
        </button>
      </div>
    </form>
    <p class="footnote" style="text-align:left;">L'envoi part aux destinataires actifs du dépôt. La tâche hebdomadaire envoie le même récapitulatif le lundi matin pour la semaine précédente.</p>
  </div>

  <?php if ((int)$stats['global']['nb'] > 0): ?>
    <h2 class="section-title">Par conducteur</h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Conducteur</th><th class="num">Mesures</th><th class="num">Moyenne</th></tr></thead>
        <tbody>
          <?php foreach ($stats['conducteurs'] as $l): ?>
          <tr>
            <td><?= h($l['conducteur']) ?></td>
            <td class="num"><?= (int)$l['nb'] ?></td>
            <td class="num"><?= h(format_duree((int)round($l['moyenne']), false)) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h2 class="section-title">Par trajet</h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Trajet</th><th class="num">Mesures</th><th class="num">Moyenne</th></tr></thead>
        <tbody>
          <?php foreach ($stats['trajets'] as $l): ?>
          <tr>
            <td><?= h($l['trajet']) ?></td>
            <td class="num"><?= (int)$l['nb'] ?></td>
            <td class="num"><?= h(format_duree((int)round($l['moyenne']), false)) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="empty">Aucun trajet sur cette période. L'envoi reste possible, avec un récapitulatif à zéro.</div>
  <?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
