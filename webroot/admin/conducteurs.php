<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Conducteurs';
$page = 'conducteurs.php';

$erreur = '';
$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'ajouter') {
        $prenom = trim($_POST['prenom'] ?? '');
        $identifiant = trim($_POST['identifiant'] ?? '');
        $code = trim($_POST['code'] ?? '');
        $selection = selection_depots($_POST['depot_ids'] ?? []);

        $st = db()->prepare('SELECT COUNT(*) FROM users WHERE identifiant = :i');
        $st->execute([':i' => $identifiant]);
        $deja = (int)$st->fetchColumn() > 0;

        if ($prenom === '') {
            $erreur = 'Le prénom est obligatoire.';
        } elseif (!identifiant_valide($identifiant)) {
            $erreur = 'L\'identifiant doit contenir exactement 5 chiffres.';
        } elseif ($deja) {
            $erreur = 'Cet identifiant est déjà utilisé.';
        } elseif (!code_valide($code)) {
            $erreur = 'Le code doit contenir exactement 6 chiffres.';
        } elseif (empty($selection)) {
            $erreur = 'Choisissez au moins un dépôt.';
        } else {
            try {
                db()->beginTransaction();
                $st = db()->prepare(
                    "INSERT INTO users (identifiant, code_hash, prenom, role)
                     VALUES (:i, :c, :p, 'conducteur')"
                );
                $st->execute([
                    ':i' => $identifiant,
                    ':c' => password_hash($code, PASSWORD_DEFAULT),
                    ':p' => $prenom,
                ]);
                $nouvel_id = (int)db()->lastInsertId();
                $st = db()->prepare('INSERT INTO user_depots (user_id, depot_id) VALUES (:u, :d)');
                foreach ($selection as $depot_id) {
                    $st->execute([':u' => $nouvel_id, ':d' => $depot_id]);
                }
                db()->commit();
                header('Location: conducteurs.php?ok=1');
                exit;
            } catch (Exception $e) {
                db()->rollBack();
                $erreur = 'La création du conducteur a échoué.';
            }
        }
    } elseif ($action === 'modifier') {
        $id = (int)($_POST['id'] ?? 0);
        $prenom = trim($_POST['prenom'] ?? '');
        $identifiant = trim($_POST['identifiant'] ?? '');
        $active = isset($_POST['active']) ? 1 : 0;
        $code = trim($_POST['code'] ?? '');
        $selection = selection_depots($_POST['depot_ids'] ?? []);

        $st = db()->prepare('SELECT COUNT(*) FROM users WHERE identifiant = :i AND id <> :id');
        $st->execute([':i' => $identifiant, ':id' => $id]);
        $deja = (int)$st->fetchColumn() > 0;

        if ($id <= 0 || $prenom === '') {
            $erreur = 'Le prénom est obligatoire.';
        } elseif (!identifiant_valide($identifiant)) {
            $erreur = 'L\'identifiant doit contenir exactement 5 chiffres.';
        } elseif ($deja) {
            $erreur = 'Cet identifiant est déjà utilisé.';
        } elseif ($code !== '' && !code_valide($code)) {
            $erreur = 'Le nouveau code doit contenir exactement 6 chiffres.';
        } elseif (empty($selection)) {
            $erreur = 'Choisissez au moins un dépôt.';
        } else {
            try {
                db()->beginTransaction();
                if ($code !== '') {
                    $st = db()->prepare(
                        "UPDATE users SET prenom = :n, identifiant = :i, active = :a,
                         code_hash = :c WHERE id = :id AND role = 'conducteur'"
                    );
                    $st->execute([
                        ':n' => $prenom, ':i' => $identifiant, ':a' => $active,
                        ':c' => password_hash($code, PASSWORD_DEFAULT), ':id' => $id,
                    ]);
                } else {
                    $st = db()->prepare(
                        "UPDATE users SET prenom = :n, identifiant = :i, active = :a
                         WHERE id = :id AND role = 'conducteur'"
                    );
                    $st->execute([
                        ':n' => $prenom, ':i' => $identifiant, ':a' => $active, ':id' => $id,
                    ]);
                }
                $st = db()->prepare('DELETE FROM user_depots WHERE user_id = :u');
                $st->execute([':u' => $id]);
                $st = db()->prepare('INSERT INTO user_depots (user_id, depot_id) VALUES (:u, :d)');
                foreach ($selection as $depot_id) {
                    $st->execute([':u' => $id, ':d' => $depot_id]);
                }
                db()->commit();
                header('Location: conducteurs.php?ok=1');
                exit;
            } catch (Exception $e) {
                db()->rollBack();
                $erreur = 'La modification du conducteur a échoué.';
            }
        }
    } elseif ($action === 'basculer') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = db()->prepare("UPDATE users SET active = 1 - active WHERE id = :id AND role = 'conducteur'");
            $st->execute([':id' => $id]);
        }
        header('Location: conducteurs.php?ok=1');
        exit;
    }
}

$conducteurs = db()->query(
    "SELECT u.*,
        (SELECT COUNT(*) FROM trips t WHERE t.user_id = u.id AND t.deleted_at IS NULL) AS nb_trajets,
        (SELECT GROUP_CONCAT(d.nom ORDER BY d.nom SEPARATOR ', ')
         FROM user_depots ud JOIN depots d ON d.id = ud.depot_id
         WHERE ud.user_id = u.id) AS depots_noms
     FROM users u
     WHERE u.role = 'conducteur'
     ORDER BY u.prenom"
)->fetchAll();

$edit = null;
$selection = [];
if (!empty($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM users WHERE id = :id AND role = 'conducteur'");
    $st->execute([':id' => (int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
    if ($edit !== null) {
        $st = db()->prepare('SELECT depot_id FROM user_depots WHERE user_id = :u');
        $st->execute([':u' => (int)$edit['id']]);
        $selection = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erreur !== '') {
    $selection = selection_depots($_POST['depot_ids'] ?? []);
    if (($_POST['action'] ?? '') === 'modifier') {
        $edit = [
            'id' => (int)($_POST['id'] ?? 0),
            'prenom' => trim($_POST['prenom'] ?? ''),
            'identifiant' => trim($_POST['identifiant'] ?? ''),
            'active' => isset($_POST['active']) ? 1 : 0,
        ];
    }
}

require __DIR__ . '/_header.php';
?>
<h1>Conducteurs</h1>
<p class="sub">Chaque conducteur peut être rattaché à plusieurs dépôts. L'identifiant et le code sont fournis par l'administrateur.</p>

<?php if (isset($_GET['ok'])): ?><p class="ok">Enregistré.</p><?php endif; ?>
<?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

<?php if (empty($depots)): ?>
  <p class="notice">Créez d'abord un dépôt dans <a href="depots.php">Dépôts</a>.</p>
<?php else: ?>

<div class="form-card">
  <h2><?= $edit ? 'Modifier ' . h($edit['prenom']) : 'Ajouter un conducteur' ?></h2>
  <?php if ($edit): ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="modifier">
    <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
    <div class="form-grid">
      <label>Prénom
        <input type="text" name="prenom" required maxlength="100" value="<?= h($edit['prenom']) ?>">
      </label>
      <label>Identifiant Keolis (5 chiffres)
        <input type="text" name="identifiant" required inputmode="numeric" pattern="[0-9]{5}"
               maxlength="5" value="<?= h($edit['identifiant']) ?>">
      </label>
      <label>Nouveau code (facultatif, 6 chiffres)
        <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
               autocomplete="off" placeholder="Laisser vide pour ne pas changer">
      </label>
      <label class="full" style="display:flex;align-items:center;gap:8px;margin-top:4px;">
        <input type="checkbox" name="active" value="1" style="width:auto;margin:0;" <?= $edit['active'] ? 'checked' : '' ?>>
        Compte actif
      </label>
      <div class="full">
        <div style="color:var(--muted);font-size:.9rem;margin:6px 0;">Dépôts (au moins un)</div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;">
          <?php foreach ($depots as $d): ?>
            <label style="display:flex;align-items:center;gap:6px;margin:0;color:var(--fg);">
              <input type="checkbox" name="depot_ids[]" value="<?= (int)$d['id'] ?>" style="width:auto;margin:0;"
                     <?= in_array((int)$d['id'], $selection, true) ? 'checked' : '' ?>>
              <?= h($d['nom']) ?><?= $d['actif'] ? '' : ' (inactif)' ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Enregistrer</button>
      <a class="btn small ghost" href="conducteurs.php">Annuler</a>
    </div>
  </form>
  <?php else: ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="ajouter">
    <div class="form-grid">
      <label>Prénom
        <input type="text" name="prenom" required maxlength="100" value="<?= h($_POST['prenom'] ?? '') ?>">
      </label>
      <label>Identifiant Keolis (5 chiffres)
        <input type="text" name="identifiant" required inputmode="numeric" pattern="[0-9]{5}"
               maxlength="5" autocomplete="off" value="<?= h($_POST['identifiant'] ?? '') ?>">
      </label>
      <label>Code personnel (6 chiffres)
        <input type="text" name="code" required inputmode="numeric" pattern="[0-9]{6}"
               maxlength="6" autocomplete="off" placeholder="000000">
      </label>
      <div></div>
      <div class="full">
        <div style="color:var(--muted);font-size:.9rem;margin:6px 0;">Dépôts (au moins un)</div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;">
          <?php foreach ($depots as $d): ?>
            <label style="display:flex;align-items:center;gap:6px;margin:0;color:var(--fg);">
              <input type="checkbox" name="depot_ids[]" value="<?= (int)$d['id'] ?>" style="width:auto;margin:0;"
                     <?= in_array((int)$d['id'], $selection, true) ? 'checked' : '' ?>>
              <?= h($d['nom']) ?><?= $d['actif'] ? '' : ' (inactif)' ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Ajouter</button>
    </div>
  </form>
  <?php endif; ?>
  <p class="footnote" style="text-align:left;">Le conducteur ne crée pas son compte. Transmettez-lui son identifiant et son code.</p>
</div>

<?php endif; ?>

<?php if (empty($conducteurs)): ?>
  <div class="empty">Aucun conducteur enregistré.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Identifiant</th>
          <th>Prénom</th>
          <th>Dépôts</th>
          <th class="num">Trajets</th>
          <th>État</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($conducteurs as $c): ?>
        <tr class="<?= $c['active'] ? '' : 'inactive' ?>">
          <td><strong><?= h($c['identifiant']) ?></strong></td>
          <td><?= h($c['prenom']) ?></td>
          <td><?= h($c['depots_noms'] ?? 'Aucun dépôt') ?></td>
          <td class="num"><?= (int)$c['nb_trajets'] ?></td>
          <td><?= $c['active'] ? '<span class="badge good">Actif</span>' : '<span class="badge">Inactif</span>' ?></td>
          <td>
            <div class="row-actions">
              <a class="btn small ghost" href="conducteurs.php?edit=<?= (int)$c['id'] ?>">Modifier</a>
              <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="basculer">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn small ghost" type="submit"><?= $c['active'] ? 'Désactiver' : 'Activer' ?></button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
