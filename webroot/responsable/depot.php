<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_responsable();
$titre = 'Dépôt';
$page = 'depot.php';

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

$points = [];
$routes = [];
$conducteurs = [];
$destinataires = [];
if ($depot_id > 0) {
    $st = db()->prepare('SELECT * FROM points WHERE depot_id = :d ORDER BY type, nom');
    $st->execute([':d' => $depot_id]);
    $points = $st->fetchAll();

    $st = db()->prepare(
        'SELECT r.*, pd.nom AS depart_nom, pa.nom AS arrivee_nom
         FROM routes r
         JOIN points pd ON pd.id = r.point_depart_id
         JOIN points pa ON pa.id = r.point_arrivee_id
         WHERE r.depot_id = :d
         ORDER BY r.libelle'
    );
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

    $st = db()->prepare('SELECT * FROM recipients WHERE depot_id = :d ORDER BY nom');
    $st->execute([':d' => $depot_id]);
    $destinataires = $st->fetchAll();
}

require __DIR__ . '/_header.php';
?>
<h1>Dépôt</h1>
<?php if ($depot === null): ?>
  <p class="notice">Aucun dépôt ne vous est attribué. Contactez l'administrateur.</p>
<?php else: ?>
  <p class="sub">Informations du dépôt <?= h($depot['nom']) ?>.</p>

  <?php if (count($depots) > 1): ?>
  <form method="get" class="form-card">
    <label>Dépôt
      <select name="depot" onchange="this.form.submit()">
        <?php foreach ($depots as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $depot_id === (int)$d['id'] ? 'selected' : '' ?>>
            <?= h($d['nom']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
  </form>
  <?php endif; ?>

  <div class="stat-grid">
    <div class="stat-cell"><div class="lbl">Points</div><div class="val"><?= count($points) ?></div></div>
    <div class="stat-cell"><div class="lbl">Trajets</div><div class="val"><?= count($routes) ?></div></div>
    <div class="stat-cell"><div class="lbl">Conducteurs</div><div class="val"><?= count($conducteurs) ?></div></div>
    <div class="stat-cell"><div class="lbl">Destinataires</div><div class="val"><?= count($destinataires) ?></div></div>
  </div>

  <h2 class="section-title">Points</h2>
  <?php if (empty($points)): ?>
    <div class="empty">Aucun point.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Nom</th><th>Type</th><th>État</th></tr></thead>
        <tbody>
          <?php foreach ($points as $p): ?>
          <tr class="<?= $p['actif'] ? '' : 'inactive' ?>">
            <td><?= h($p['nom']) ?></td>
            <td><span class="badge neutral"><?= h(libelle_type_point($p['type'])) ?></span></td>
            <td><?= $p['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <h2 class="section-title">Trajets</h2>
  <?php if (empty($routes)): ?>
    <div class="empty">Aucun trajet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Libellé</th><th>Parcours</th><th>État</th></tr></thead>
        <tbody>
          <?php foreach ($routes as $r): ?>
          <tr class="<?= $r['actif'] ? '' : 'inactive' ?>">
            <td><?= h($r['libelle']) ?></td>
            <td><span class="muted"><?= h($r['depart_nom']) ?> vers <?= h($r['arrivee_nom']) ?></span></td>
            <td><?= $r['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <h2 class="section-title">Conducteurs</h2>
  <?php if (empty($conducteurs)): ?>
    <div class="empty">Aucun conducteur rattaché.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Prénom</th><th>Identifiant</th><th>État</th></tr></thead>
        <tbody>
          <?php foreach ($conducteurs as $c): ?>
          <tr class="<?= $c['active'] ? '' : 'inactive' ?>">
            <td><?= h($c['prenom']) ?></td>
            <td><?= h($c['identifiant']) ?></td>
            <td><?= $c['active'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <h2 class="section-title">Destinataires</h2>
  <?php if (empty($destinataires)): ?>
    <div class="empty">Aucun destinataire.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Nom</th><th>Email</th><th>État</th></tr></thead>
        <tbody>
          <?php foreach ($destinataires as $c): ?>
          <tr class="<?= $c['actif'] ? '' : 'inactive' ?>">
            <td><?= h($c['nom']) ?></td>
            <td><?= h($c['email']) ?></td>
            <td><?= $c['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <p class="footnote">Les codes des conducteurs ne sont jamais affichés. Les corrections de trajets sont réservées aux conducteurs et à l'administrateur technique.</p>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
