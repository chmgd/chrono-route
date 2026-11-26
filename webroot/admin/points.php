<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Points';
$page = 'points.php';

$erreur = '';
$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();
$depot_id = (int)($_GET['depot'] ?? ($_POST['depot_id'] ?? 0));
if ($depot_id <= 0 && !empty($depots)) {
    $depot_id = (int)$depots[0]['id'];
}

function coord_ou_null($v, float $min, float $max): ?float {
    $v = trim((string)$v);
    if ($v === '') {
        return null;
    }
    $v = str_replace(',', '.', $v);
    if (!is_numeric($v)) {
        return null;
    }
    $f = (float)$v;
    return ($f >= $min && $f <= $max) ? $f : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $types = ['depot', 'terminus', 'station', 'autre'];

    if ($action === 'ajouter' || $action === 'modifier') {
        $id = (int)($_POST['id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        $type = $_POST['type'] ?? 'autre';
        $adresse = trim($_POST['adresse'] ?? '');
        $lat = coord_ou_null($_POST['lat'] ?? null, -90, 90);
        $lng = coord_ou_null($_POST['lng'] ?? null, -180, 180);

        if ($nom === '') {
            $erreur = 'Le nom du point est obligatoire.';
        } elseif (!in_array($type, $types, true)) {
            $erreur = 'Type de point invalide.';
        } elseif ($depot_id <= 0) {
            $erreur = 'Choisissez un dépôt.';
        } else {
            if ($action === 'ajouter') {
                $st = db()->prepare(
                    'INSERT INTO points (depot_id, nom, type, adresse, lat, lng)
                     VALUES (:d, :n, :t, :a, :lat, :lng)'
                );
                $st->execute([
                    ':d' => $depot_id, ':n' => $nom, ':t' => $type,
                    ':a' => $adresse === '' ? null : $adresse, ':lat' => $lat, ':lng' => $lng,
                ]);
            } else {
                $st = db()->prepare(
                    'UPDATE points SET nom = :n, type = :t, adresse = :a, lat = :lat, lng = :lng
                     WHERE id = :id AND depot_id = :d'
                );
                $st->execute([
                    ':n' => $nom, ':t' => $type, ':a' => $adresse === '' ? null : $adresse,
                    ':lat' => $lat, ':lng' => $lng, ':id' => $id, ':d' => $depot_id,
                ]);
            }
            header('Location: points.php?depot=' . $depot_id . '&ok=1');
            exit;
        }
    } elseif ($action === 'basculer') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = db()->prepare('UPDATE points SET actif = 1 - actif WHERE id = :id');
            $st->execute([':id' => $id]);
        }
        header('Location: points.php?depot=' . $depot_id . '&ok=1');
        exit;
    }
}

$points = [];
if ($depot_id > 0) {
    $st = db()->prepare(
        'SELECT p.*,
            (SELECT COUNT(*) FROM routes r WHERE r.point_depart_id = p.id OR r.point_arrivee_id = p.id) AS nb_usages
         FROM points p WHERE p.depot_id = :d ORDER BY p.type, p.nom'
    );
    $st->execute([':d' => $depot_id]);
    $points = $st->fetchAll();
}

$edit = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM points WHERE id = :id AND depot_id = :d');
    $st->execute([':id' => (int)$_GET['edit'], ':d' => $depot_id]);
    $edit = $st->fetch() ?: null;
}

require __DIR__ . '/_header.php';
?>
<h1>Points</h1>
<p class="sub">Dépôts, terminus, stations : les lieux entre lesquels les trajets sont mesurés.</p>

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

<div class="form-card">
  <h2><?= $edit ? 'Modifier ' . h($edit['nom']) : 'Ajouter un point' ?></h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $edit ? 'modifier' : 'ajouter' ?>">
    <input type="hidden" name="depot_id" value="<?= $depot_id ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <label>Nom
        <input type="text" name="nom" required maxlength="150" value="<?= h($edit['nom'] ?? '') ?>" placeholder="Ex. Terminus Ligne 3">
      </label>
      <label>Type
        <select name="type">
          <?php foreach (['depot', 'terminus', 'station', 'autre'] as $t): ?>
            <option value="<?= $t ?>" <?= ($edit['type'] ?? '') === $t ? 'selected' : '' ?>>
              <?= h(libelle_type_point($t)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="full">Adresse (facultative)
        <input type="text" name="adresse" maxlength="255" value="<?= h($edit['adresse'] ?? '') ?>">
      </label>
      <label>Latitude (facultative)
        <input type="text" name="lat" inputmode="decimal" value="<?= h($edit['lat'] ?? '') ?>">
      </label>
      <label>Longitude (facultative)
        <input type="text" name="lng" inputmode="decimal" value="<?= h($edit['lng'] ?? '') ?>">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit"><?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
      <?php if ($edit): ?><a class="btn small ghost" href="points.php?depot=<?= $depot_id ?>">Annuler</a><?php endif; ?>
    </div>
  </form>
</div>

<?php if (empty($points)): ?>
  <div class="empty">Aucun point pour ce dépôt.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Nom</th>
          <th>Type</th>
          <th>Adresse</th>
          <th class="num">Usages</th>
          <th>État</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($points as $p): ?>
        <tr class="<?= $p['actif'] ? '' : 'inactive' ?>">
          <td><?= h($p['nom']) ?></td>
          <td><span class="badge neutral"><?= h(libelle_type_point($p['type'])) ?></span></td>
          <td><?= h($p['adresse'] ?? '') ?></td>
          <td class="num"><?= (int)$p['nb_usages'] ?></td>
          <td><?= $p['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          <td>
            <div class="row-actions">
              <a class="btn small ghost" href="points.php?depot=<?= $depot_id ?>&edit=<?= (int)$p['id'] ?>">Modifier</a>
              <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="basculer">
                <input type="hidden" name="depot_id" value="<?= $depot_id ?>">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button class="btn small ghost" type="submit"><?= $p['actif'] ? 'Désactiver' : 'Activer' ?></button>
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
