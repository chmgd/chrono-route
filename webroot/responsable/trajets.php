<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_responsable();
$titre = 'Trajets';
$page = 'trajets.php';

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

$date_from = trim($_GET['date_from'] ?? '');
$date_to = trim($_GET['date_to'] ?? '');
if ($date_from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
    $date_from = '';
}
if ($date_to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    $date_to = '';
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

$filtres_trajets = [
    'depot_id' => $depot_id,
    'route_id' => $route_id,
    'user_id' => $user_id,
    'date_from' => $date_from,
    'date_to' => $date_to,
];
$trajets = $depot_id > 0 ? trajets_effectues($filtres_trajets) : [];

if (isset($_GET['csv'])) {
    $lignes_csv = $depot_id > 0 ? trajets_effectues($filtres_trajets, 0) : [];
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="trajets-depot-' . $depot_id . '-' . date('Ymd') . '.csv"');
    echo construire_csv_trajets($lignes_csv);
    exit;
}

$lien_csv = 'trajets.php?' . http_build_query([
    'depot' => $depot_id,
    'user_id' => $user_id,
    'route_id' => $route_id,
    'date_from' => $date_from,
    'date_to' => $date_to,
    'csv' => 1,
]);

require __DIR__ . '/_header.php';
?>
<h1>Trajets</h1>
<?php if ($depot === null): ?>
  <p class="notice">Aucun dépôt ne vous est attribué. Contactez l'administrateur.</p>
<?php else: ?>
  <p class="sub">Trajets du dépôt <?= h($depot['nom']) ?>, en lecture seule.</p>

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
        <a class="btn small ghost" href="<?= h($lien_csv) ?>">Télécharger le CSV</a>
      </div>
    </form>
  </div>

  <?php if (empty($trajets)): ?>
    <div class="empty">Aucun trajet avec ces filtres.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Conducteur</th>
            <th>Trajet</th>
            <th class="num">Durée</th>
            <th>Commentaire</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($trajets as $t): ?>
          <tr>
            <td>
              <?= h(format_datetime_fr($t['started_at'])) ?><br>
              <span class="muted"><?= h(format_heure($t['started_at'])) ?> - <?= h(format_heure($t['ended_at'])) ?></span>
            </td>
            <td><?= h($t['conducteur']) ?></td>
            <td><?= h($t['trajet']) ?><br><span class="muted"><?= h($t['depot_nom']) ?></span></td>
            <td class="num"><?= h(format_duree((int)$t['duration_s'], false)) ?></td>
            <td><?= h($t['commentaire'] ?? '') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
