<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Statistiques';
$page = 'statistiques.php';

$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();

$filtres = [
    'depot_id' => (int)($_GET['depot_id'] ?? 0),
    'route_id' => (int)($_GET['route_id'] ?? 0),
    'user_id' => (int)($_GET['user_id'] ?? 0),
    'date_from' => trim($_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'))),
    'date_to' => trim($_GET['date_to'] ?? date('Y-m-d')),
];

foreach (['date_from', 'date_to'] as $cle_date) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtres[$cle_date])) {
        $filtres[$cle_date] = date('Y-m-d');
    }
}

$routes = [];
if ($filtres['depot_id'] > 0) {
    $st = db()->prepare('SELECT * FROM routes WHERE depot_id = :d ORDER BY libelle');
    $st->execute([':d' => $filtres['depot_id']]);
    $routes = $st->fetchAll();
} else {
    $routes = db()->query(
        'SELECT r.*, d.nom AS depot_nom FROM routes r JOIN depots d ON d.id = r.depot_id ORDER BY d.nom, r.libelle'
    )->fetchAll();
}

if ($filtres['depot_id'] > 0) {
    $st = db()->prepare(
        "SELECT u.* FROM users u
         JOIN user_depots ud ON ud.user_id = u.id
         WHERE ud.depot_id = :d AND u.role IN ('admin','conducteur')
         ORDER BY u.prenom"
    );
    $st->execute([':d' => $filtres['depot_id']]);
    $conducteurs = $st->fetchAll();
} else {
    $conducteurs = db()->query(
        "SELECT u.* FROM users u
         WHERE u.role IN ('admin','conducteur')
           AND EXISTS (SELECT 1 FROM user_depots ud WHERE ud.user_id = u.id)
         ORDER BY u.prenom"
    )->fetchAll();
}

$stats = statistiques($filtres);

require __DIR__ . '/_header.php';
?>
<h1>Statistiques</h1>
<p class="sub">Durées mesurées par trajet et par conducteur, sur la période choisie.</p>

<div class="form-card">
  <form method="get">
    <div class="form-grid">
      <label>Dépôt
        <select name="depot_id" onchange="this.form.submit()">
          <option value="0">Tous les dépôts</option>
          <?php foreach ($depots as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $filtres['depot_id'] === (int)$d['id'] ? 'selected' : '' ?>>
              <?= h($d['nom']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Trajet
        <select name="route_id">
          <option value="0">Tous les trajets</option>
          <?php foreach ($routes as $r): ?>
            <option value="<?= (int)$r['id'] ?>" <?= $filtres['route_id'] === (int)$r['id'] ? 'selected' : '' ?>>
              <?= h($r['libelle']) ?><?= isset($r['depot_nom']) ? ' - ' . h($r['depot_nom']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Conducteur
        <select name="user_id">
          <option value="0">Tous les conducteurs</option>
          <?php foreach ($conducteurs as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $filtres['user_id'] === (int)$c['id'] ? 'selected' : '' ?>>
              <?= h($c['prenom']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <div></div>
      <label>Du
        <input type="date" name="date_from" value="<?= h($filtres['date_from']) ?>">
      </label>
      <label>Au
        <input type="date" name="date_to" value="<?= h($filtres['date_to']) ?>">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Afficher</button>
    </div>
  </form>
</div>

<?php if ((int)$stats['global']['nb'] === 0): ?>
  <div class="empty">Aucun trajet sur cette période et ces filtres.</div>
<?php else: ?>

<div class="stat-grid">
  <div class="stat-cell"><div class="lbl">Trajets</div><div class="val"><?= (int)$stats['global']['nb'] ?></div></div>
  <div class="stat-cell"><div class="lbl">Temps cumulé</div><div class="val"><?= h(format_duree((int)$stats['global']['total'], false)) ?></div></div>
  <div class="stat-cell"><div class="lbl">Durée moyenne</div><div class="val"><?= h(format_duree((int)round($stats['global']['moyenne']), false)) ?></div></div>
  <div class="stat-cell"><div class="lbl">Durée médiane</div><div class="val"><?= h(format_duree((int)round($stats['global']['mediane']), false)) ?></div></div>
  <div class="stat-cell"><div class="lbl">Minimum</div><div class="val"><?= h(format_duree((int)$stats['global']['min'], false)) ?></div></div>
  <div class="stat-cell"><div class="lbl">Maximum</div><div class="val"><?= h(format_duree((int)$stats['global']['max'], false)) ?></div></div>
</div>

<h2 class="section-title">Par trajet</h2>
<div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>Trajet</th>
        <th>Dépôt</th>
        <th class="num">Mesures</th>
        <th class="num">Moyenne</th>
        <th class="num">Médiane</th>
        <th class="num">Min</th>
        <th class="num">Max</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($stats['trajets'] as $l): ?>
      <tr>
        <td><?= h($l['trajet']) ?></td>
        <td><?= h($l['depot']) ?></td>
        <td class="num"><?= (int)$l['nb'] ?></td>
        <td class="num"><?= h(format_duree((int)round($l['moyenne']), false)) ?></td>
        <td class="num"><?= h(format_duree((int)round($l['mediane']), false)) ?></td>
        <td class="num"><?= h(format_duree((int)$l['min'], false)) ?></td>
        <td class="num"><?= h(format_duree((int)$l['max'], false)) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<h2 class="section-title">Par conducteur</h2>
<div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>Conducteur</th>
        <th class="num">Mesures</th>
        <th class="num">Moyenne</th>
        <th class="num">Médiane</th>
        <th class="num">Min</th>
        <th class="num">Max</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($stats['conducteurs'] as $l): ?>
      <tr>
        <td><?= h($l['conducteur']) ?></td>
        <td class="num"><?= (int)$l['nb'] ?></td>
        <td class="num"><?= h(format_duree((int)round($l['moyenne']), false)) ?></td>
        <td class="num"><?= h(format_duree((int)round($l['mediane']), false)) ?></td>
        <td class="num"><?= h(format_duree((int)$l['min'], false)) ?></td>
        <td class="num"><?= h(format_duree((int)$l['max'], false)) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php endif; ?>

<p class="footnote">Les secondes sont masquées dans les tableaux pour la lisibilité. La médiane est la valeur du milieu : elle résiste mieux aux trajets exceptionnels que la moyenne.</p>
<?php require __DIR__ . '/_footer.php'; ?>
