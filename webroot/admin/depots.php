<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Dépôts';
$page = 'depots.php';

$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'ajouter') {
        $nom = trim($_POST['nom'] ?? '');
        if ($nom === '') {
            $erreur = 'Le nom du dépôt est obligatoire.';
        } else {
            $st = db()->prepare('SELECT COUNT(*) FROM depots WHERE LOWER(nom) = LOWER(:n)');
            $st->execute([':n' => $nom]);
            if ((int)$st->fetchColumn() > 0) {
                $erreur = 'Ce dépôt existe déjà.';
            } else {
                try {
                    db()->beginTransaction();
                    $st = db()->prepare('INSERT INTO depots (nom) VALUES (:n)');
                    $st->execute([':n' => $nom]);
                    $nouveau_depot = (int)db()->lastInsertId();

                    $nom_point = 'Dépôt ' . $nom;
                    $st = db()->prepare('SELECT COUNT(*) FROM points WHERE depot_id = :d AND nom = :n');
                    $st->execute([':d' => $nouveau_depot, ':n' => $nom_point]);
                    if ((int)$st->fetchColumn() === 0) {
                        $st = db()->prepare(
                            "INSERT INTO points (depot_id, nom, type) VALUES (:d, :n, 'depot')"
                        );
                        $st->execute([':d' => $nouveau_depot, ':n' => $nom_point]);
                    }
                    db()->commit();
                    header('Location: depots.php?ok=1');
                    exit;
                } catch (Exception $e) {
                    db()->rollBack();
                    $erreur = 'La création du dépôt a échoué.';
                }
            }
        }
    } elseif ($action === 'renommer') {
        $id = (int)($_POST['id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        if ($id > 0 && $nom !== '') {
            $st = db()->prepare('SELECT nom FROM depots WHERE id = :id');
            $st->execute([':id' => $id]);
            $ancien_nom = (string)$st->fetchColumn();

            $st = db()->prepare('UPDATE depots SET nom = :n WHERE id = :id');
            $st->execute([':n' => $nom, ':id' => $id]);

            // Le point automatique suit le renommage s'il porte encore le nom d'origine.
            if ($ancien_nom !== '' && $ancien_nom !== $nom) {
                $st = db()->prepare(
                    "UPDATE points SET nom = :nouveau
                     WHERE depot_id = :d AND type = 'depot' AND nom = :ancien"
                );
                $st->execute([
                    ':nouveau' => 'Dépôt ' . $nom,
                    ':d' => $id,
                    ':ancien' => 'Dépôt ' . $ancien_nom,
                ]);
            }
        }
        header('Location: depots.php?ok=1');
        exit;
    } elseif ($action === 'basculer') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = db()->prepare('UPDATE depots SET actif = 1 - actif WHERE id = :id');
            $st->execute([':id' => $id]);
        }
        header('Location: depots.php?ok=1');
        exit;
    }
}

$depots = db()->query(
    'SELECT d.*,
        (SELECT COUNT(*) FROM points p WHERE p.depot_id = d.id AND p.actif = 1) AS nb_points,
        (SELECT COUNT(*) FROM routes r WHERE r.depot_id = d.id AND r.actif = 1) AS nb_trajets,
        (SELECT COUNT(*) FROM recipients c WHERE c.depot_id = d.id AND c.actif = 1) AS nb_destinataires,
        (SELECT COUNT(DISTINCT u.id) FROM user_depots ud
           JOIN users u ON u.id = ud.user_id
           WHERE ud.depot_id = d.id AND u.role = \'conducteur\' AND u.active = 1) AS nb_conducteurs
     FROM depots d
     ORDER BY d.nom'
)->fetchAll();

require __DIR__ . '/_header.php';
?>
<h1>Dépôts</h1>
<p class="sub">Un dépôt regroupe ses points, ses trajets, ses conducteurs et ses destinataires.</p>

<?php if (isset($_GET['ok'])): ?><p class="ok">Enregistré.</p><?php endif; ?>
<?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

<div class="form-card">
  <h2>Ajouter un dépôt</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="ajouter">
    <div class="form-grid">
      <label class="full">Nom du dépôt
        <input type="text" name="nom" required maxlength="150" placeholder="Ex. Dépôt de Tours">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Ajouter</button>
    </div>
  </form>
</div>

<?php if (empty($depots)): ?>
  <div class="empty">Aucun dépôt pour l'instant.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Nom</th>
          <th class="num">Points</th>
          <th class="num">Trajets</th>
          <th class="num">Conducteurs</th>
          <th class="num">Destinataires</th>
          <th>État</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($depots as $d): ?>
        <tr class="<?= $d['actif'] ? '' : 'inactive' ?>">
          <td>
            <form method="post" class="row-actions">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="renommer">
              <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
              <input type="text" name="nom" value="<?= h($d['nom']) ?>" required maxlength="150" style="width:180px;">
              <button class="btn small" type="submit">Renommer</button>
            </form>
          </td>
          <td class="num"><?= (int)$d['nb_points'] ?></td>
          <td class="num"><?= (int)$d['nb_trajets'] ?></td>
          <td class="num"><?= (int)$d['nb_conducteurs'] ?></td>
          <td class="num"><?= (int)$d['nb_destinataires'] ?></td>
          <td><?= $d['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          <td>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="basculer">
              <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
              <button class="btn small ghost" type="submit"><?= $d['actif'] ? 'Désactiver' : 'Activer' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<p class="footnote">Aucune suppression n'est proposée : un dépôt se désactive, ce qui conserve l'historique des trajets.</p>
<?php require __DIR__ . '/_footer.php'; ?>
