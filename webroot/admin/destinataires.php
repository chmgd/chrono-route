<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Destinataires';
$page = 'destinataires.php';

$erreur = '';
$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();
$depot_id = (int)($_GET['depot'] ?? ($_POST['depot_id'] ?? 0));
if ($depot_id <= 0 && !empty($depots)) {
    $depot_id = (int)$depots[0]['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'ajouter' || $action === 'modifier') {
        $id = (int)($_POST['id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        if ($depot_id <= 0) {
            $erreur = 'Choisissez un dépôt.';
        } elseif ($nom === '' || $email === '') {
            $erreur = 'Le nom et l\'adresse email sont obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Adresse email invalide.';
        } else {
            if ($action === 'ajouter') {
                $st = db()->prepare('INSERT INTO recipients (depot_id, nom, email) VALUES (:d, :n, :e)');
                $st->execute([':d' => $depot_id, ':n' => $nom, ':e' => $email]);
            } else {
                $st = db()->prepare(
                    'UPDATE recipients SET nom = :n, email = :e WHERE id = :id AND depot_id = :d'
                );
                $st->execute([':n' => $nom, ':e' => $email, ':id' => $id, ':d' => $depot_id]);
            }
            header('Location: destinataires.php?depot=' . $depot_id . '&ok=1');
            exit;
        }
    } elseif ($action === 'basculer') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = db()->prepare('UPDATE recipients SET actif = 1 - actif WHERE id = :id');
            $st->execute([':id' => $id]);
        }
        header('Location: destinataires.php?depot=' . $depot_id . '&ok=1');
        exit;
    }
}

$destinataires = [];
if ($depot_id > 0) {
    $st = db()->prepare('SELECT * FROM recipients WHERE depot_id = :d ORDER BY nom');
    $st->execute([':d' => $depot_id]);
    $destinataires = $st->fetchAll();
}

$edit = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM recipients WHERE id = :id AND depot_id = :d');
    $st->execute([':id' => (int)$_GET['edit'], ':d' => $depot_id]);
    $edit = $st->fetch() ?: null;
}

require __DIR__ . '/_header.php';
?>
<h1>Destinataires</h1>
<p class="sub">Chaque trajet terminé envoie un compte rendu à tous les destinataires actifs du dépôt.</p>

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
  <h2><?= $edit ? 'Modifier ' . h($edit['nom']) : 'Ajouter un destinataire' ?></h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $edit ? 'modifier' : 'ajouter' ?>">
    <input type="hidden" name="depot_id" value="<?= $depot_id ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <label>Nom
        <input type="text" name="nom" required maxlength="150" value="<?= h($edit['nom'] ?? '') ?>"
               placeholder="Ex. Responsable de dépôt">
      </label>
      <label>Adresse email
        <input type="email" name="email" required value="<?= h($edit['email'] ?? '') ?>">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit"><?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
      <?php if ($edit): ?><a class="btn small ghost" href="destinataires.php?depot=<?= $depot_id ?>">Annuler</a><?php endif; ?>
    </div>
  </form>
</div>

<?php if (empty($destinataires)): ?>
  <div class="empty">Aucun destinataire pour ce dépôt : les comptes rendus ne partiront pas.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Nom</th>
          <th>Email</th>
          <th>État</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($destinataires as $c): ?>
        <tr class="<?= $c['actif'] ? '' : 'inactive' ?>">
          <td><?= h($c['nom']) ?></td>
          <td><?= h($c['email']) ?></td>
          <td><?= $c['actif'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          <td>
            <div class="row-actions">
              <a class="btn small ghost" href="destinataires.php?depot=<?= $depot_id ?>&edit=<?= (int)$c['id'] ?>">Modifier</a>
              <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="basculer">
                <input type="hidden" name="depot_id" value="<?= $depot_id ?>">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn small ghost" type="submit"><?= $c['actif'] ? 'Désactiver' : 'Activer' ?></button>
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
