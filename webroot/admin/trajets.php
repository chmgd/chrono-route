<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Trajets';
$page = 'trajets.php';

$erreur = '';
$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();
$depot_id = (int)($_GET['depot'] ?? ($_POST['depot_id'] ?? 0));
if ($depot_id <= 0 && !empty($depots)) {
    $depot_id = (int)$depots[0]['id'];
}

$points = [];
if ($depot_id > 0) {
    $st = db()->prepare('SELECT * FROM points WHERE depot_id = :d ORDER BY type, nom');
    $st->execute([':d' => $depot_id]);
    $points = $st->fetchAll();
}

function point_du_depot(int $point_id, int $depot_id): ?array {
    $st = db()->prepare('SELECT * FROM points WHERE id = :id AND depot_id = :d');
    $st->execute([':id' => $point_id, ':d' => $depot_id]);
    $p = $st->fetch();
    return $p === false ? null : $p;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'ajouter' || $action === 'modifier') {
        $id = (int)($_POST['id'] ?? 0);
        $libelle = trim($_POST['libelle'] ?? '');
        $depart_id = (int)($_POST['point_depart_id'] ?? 0);
        $arrivee_id = (int)($_POST['point_arrivee_id'] ?? 0);
        $depart = point_du_depot($depart_id, $depot_id);
        $arrivee = point_du_depot($arrivee_id, $depot_id);

        if ($depot_id <= 0) {
            $erreur = 'Choisissez un dépôt.';
        } elseif ($depart === null || $arrivee === null) {
            $erreur = 'Les deux points doivent appartenir au dépôt choisi.';
        } elseif ($depart_id === $arrivee_id) {
            $erreur = 'Le départ et l\'arrivée doivent être différents.';
        } else {
            if ($libelle === '') {
                $libelle = $depart['nom'] . ' vers ' . $arrivee['nom'];
            }
            if ($action === 'ajouter') {
                $st = db()->prepare(
                    'INSERT INTO routes (depot_id, libelle, point_depart_id, point_arrivee_id)
                     VALUES (:d, :l, :pd, :pa)'
                );
                $st->execute([':d' => $depot_id, ':l' => $libelle, ':pd' => $depart_id, ':pa' => $arrivee_id]);
            } else {
                $st = db()->prepare(
                    'UPDATE routes SET libelle = :l, point_depart_id = :pd, point_arrivee_id = :pa
                     WHERE id = :id AND depot_id = :d'
                );
                $st->execute([':l' => $libelle, ':pd' => $depart_id, ':pa' => $arrivee_id,
                              ':id' => $id, ':d' => $depot_id]);
            }
            header('Location: trajets.php?depot=' . $depot_id . '&ok=1');
            exit;
        }
    } elseif ($action === 'basculer') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = db()->prepare('UPDATE routes SET actif = 1 - actif WHERE id = :id');
            $st->execute([':id' => $id]);
        }
        header('Location: trajets.php?depot=' . $depot_id . '&ok=1');
        exit;
    }
}

$routes = [];
if ($depot_id > 0) {
    $st = db()->prepare(
        'SELECT r.*, pd.nom AS depart_nom, pd.type AS depart_type,
                pa.nom AS arrivee_nom, pa.type AS arrivee_type,
                (SELECT COUNT(*) FROM trips t WHERE t.route_id = r.id) AS nb_trajets
         FROM routes r
         JOIN points pd ON pd.id = r.point_depart_id
         JOIN points pa ON pa.id = r.point_arrivee_id
         WHERE r.depot_id = :d
         ORDER BY r.libelle'
    );
    $st->execute([':d' => $depot_id]);
    $routes = $st->fetchAll();
}

$edit = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM routes WHERE id = :id AND depot_id = :d');
    $st->execute([':id' => (int)$_GET['edit'], ':d' => $depot_id]);
    $edit = $st->fetch() ?: null;
}

require __DIR__ . '/_header.php';
?>
<h1>Trajets</h1>
<p class="sub">Un trajet relie un point de départ à un point d'arrivée. C'est la liste que voit le conducteur.</p>

<?php if (isset($_GET['ok'])): ?><p class="ok">Enregistré.</p><?php endif; ?>
<?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

<?php if (empty($depots)): ?>
  <p class="notice">Créez d'abord un dépôt dans <a href="depots.php">Dépôts</a>.</p>
<?php else: ?>

<form method="get" class="form-card">
  <h2>Dépôt</h2>
  <label>Choisir le dépôt
    <select name="depot" onchange="this.form.submit()">
      <?php foreach ($depots as $d): ?>
        <option value="<?= (int)$d['id'] ?>" <?= $depot_id === (int)$d['id'] ? 'selected' : '' ?>>
          <?= h($d['nom']) ?><?= $d['actif'] ? '' : ' (inactif)' ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
</form>

<?php if (count($points) < 2): ?>
  <p class="notice">Ce dépôt a besoin d'au moins deux points. Ajoutez-les dans <a href="points.php?depot=<?= $depot_id ?>">Points</a>.</p>
<?php else: ?>

<div class="form-card">
  <h2><?= $edit ? 'Modifier le trajet' : 'Ajouter un trajet' ?></h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $edit ? 'modifier' : 'ajouter' ?>">
    <input type="hidden" name="depot_id" value="<?= $depot_id ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <label>Point de départ
        <select name="point_depart_id" required>
          <option value="">Choisir</option>
          <?php foreach ($points as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($edit['point_depart_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
              <?= h($p['nom']) ?> (<?= h(libelle_type_point($p['type'])) ?>)<?= $p['actif'] ? '' : ' - inactif' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Point d'arrivée
        <select name="point_arrivee_id" required>
          <option value="">Choisir</option>
          <?php foreach ($points as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($edit['point_arrivee_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
              <?= h($p['nom']) ?> (<?= h(libelle_type_point($p['type'])) ?>)<?= $p['actif'] ? '' : ' - inactif' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="full">Libellé (facultatif, rempli automatiquement)
        <input type="text" name="libelle" maxlength="160" value="<?= h($edit['libelle'] ?? '') ?>"
               placeholder="Ex. Terminus Ligne 3 vers dépôt">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit"><?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
      <?php if ($edit): ?><a class="btn small ghost" href="trajets.php?depot=<?= $depot_id ?>">Annuler</a><?php endif; ?>
    </div>
  </form>
</div>

<?php endif; ?>

<?php if (empty($routes)): ?>
  <div class="empty">Aucun trajet pour ce dépôt.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Libellé</th>
          <th>Parcours</th>
          <th class="num">Mesures</th>
          <th>État</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($routes as $r): ?>
        <tr class="<?= $r['actif'] ? '' : 'inactive' ?>">
          <td><?= h($r['libelle']) ?></td>
          <td><span class="muted"><?= h($r['depart_nom']) ?> vers <?= h($r['arrivee_nom']) ?></span></td>
          <td class="num"><?= (int)$r['nb_trajets'] ?></td>
          <td><?= $r['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          <td>
            <div class="row-actions">
              <a class="btn small ghost" href="trajets.php?depot=<?= $depot_id ?>&edit=<?= (int)$r['id'] ?>">Modifier</a>
              <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="basculer">
                <input type="hidden" name="depot_id" value="<?= $depot_id ?>">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn small ghost" type="submit"><?= $r['actif'] ? 'Désactiver' : 'Activer' ?></button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
