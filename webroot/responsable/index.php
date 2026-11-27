<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_responsable();
$titre = 'Tableau de bord';
$page = 'index.php';

$depots = depots_pour_utilisateur((int)$user['id']);

$depot = null;
if (!empty($depots)) {
    $depot_id = (int)($_GET['depot'] ?? $depots[0]['id']);
    foreach ($depots as $d) {
        if ((int)$d['id'] === $depot_id) {
            $depot = $d;
            break;
        }
    }
    if ($depot === null) {
        $depot = $depots[0];
        $depot_id = (int)$depot['id'];
    }
} else {
    $depot_id = 0;
}

$date_from = trim($_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days')));
$date_to = trim($_GET['date_to'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
    $date_from = date('Y-m-d', strtotime('-30 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    $date_to = date('Y-m-d');
}
$route_id = (int)($_GET['route_id'] ?? 0);
$user_id = (int)($_GET['user_id'] ?? 0);

$routes = [];
$conducteurs = [];
if ($depot_id > 0) {
    $st = db()->prepare('SELECT * FROM routes WHERE depot_id = :d ORDER BY libelle');
    $st->execute([':d' => $depot_id]);
    $routes = $st->fetchAll();

    $st = db()->prepare(
        "SELECT u.* FROM users u
         JOIN user_depots ud ON ud.user_id = u.id
         WHERE ud.depot_id = :d AND u.role IN ('admin','conducteur')
         ORDER BY u.prenom"
    );
    $st->execute([':d' => $depot_id]);
    $conducteurs = $st->fetchAll();
}

if ($route_id > 0 && !in_array($route_id, array_map('intval', array_column($routes, 'id')), true)) {
    $route_id = 0;
}
if ($user_id > 0 && !in_array($user_id, array_map('intval', array_column($conducteurs, 'id')), true)) {
    $user_id = 0;
}

$stats = $depot_id > 0
    ? statistiques([
        'depot_id' => $depot_id,
        'route_id' => $route_id,
        'user_id' => $user_id,
        'date_from' => $date_from,
        'date_to' => $date_to,
    ])
    : ['global' => ['nb' => 0, 'total' => 0, 'moyenne' => 0, 'mediane' => 0, 'min' => 0, 'max' => 0],
       'trajets' => [], 'conducteurs' => [], 'lignes' => []];

require __DIR__ . '/_header.php';
?>
<h1>Tableau de bord</h1>
<?php if ($depot === null): ?>
  <p class="notice">Aucun dépôt ne vous est attribué. Contactez l'administrateur.</p>
<?php else: ?>
  <p class="sub">Statistiques du dépôt <?= h($depot['nom']) ?>.</p>

  <div class="form-card">
    <form method="get">
      <div class="form-grid">
        <label>Dépôt
          <select name="depot" onchange="this.form.submit()">
            <?php foreach ($depots as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $depot_id === (int)$d['id'] ? 'selected' : '' ?>>
                <?= h($d['nom']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Conducteur
          <select name="user_id">
            <option value="0">Tous les conducteurs</option>
            <?php foreach ($conducteurs as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $user_id === (int)$c['id'] ? 'selected' : '' ?>>
                <?= h($c['prenom']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Trajet
          <select name="route_id">
            <option value="0">Tous les trajets</option>
            <?php foreach ($routes as $r): ?>
              <option value="<?= (int)$r['id'] ?>" <?= $route_id === (int)$r['id'] ? 'selected' : '' ?>>
                <?= h($r['libelle']) ?>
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

    <p class="footnote">Les secondes sont masquées dans les tableaux. La médiane résiste mieux aux trajets exceptionnels que la moyenne.</p>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
