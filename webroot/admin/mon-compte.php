<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Mon compte';
$page = 'mon-compte.php';

$erreur = '';
$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();
$mes_depots = depots_pour_utilisateur((int)$user['id']);
$selection = array_map('intval', array_column($mes_depots, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'code';

    if ($action === 'depot') {
        $selection = selection_depots($_POST['depot_ids'] ?? []);
        try {
            db()->beginTransaction();
            $st = db()->prepare('DELETE FROM user_depots WHERE user_id = :u');
            $st->execute([':u' => (int)$user['id']]);
            $st = db()->prepare('INSERT INTO user_depots (user_id, depot_id) VALUES (:u, :d)');
            foreach ($selection as $depot_id) {
                $st->execute([':u' => (int)$user['id'], ':d' => $depot_id]);
            }
            db()->commit();
            header('Location: mon-compte.php?ok=depot');
            exit;
        } catch (Exception $e) {
            db()->rollBack();
            $erreur = 'L\'enregistrement des dépôts a échoué.';
        }
    } else {
        $actuel = trim($_POST['code_actuel'] ?? '');
        $nouveau = trim($_POST['code_nouveau'] ?? '');
        $confirme = trim($_POST['code_confirme'] ?? '');

        if (!code_valide($actuel) || !code_valide($nouveau) || !code_valide($confirme)) {
            $erreur = 'Les codes doivent contenir exactement 6 chiffres.';
        } elseif (!password_verify($actuel, $user['code_hash'])) {
            $erreur = 'Le code actuel est incorrect.';
        } elseif ($nouveau !== $confirme) {
            $erreur = 'Les deux nouveaux codes ne correspondent pas.';
        } elseif ($nouveau === $actuel) {
            $erreur = 'Le nouveau code doit être différent de l\'ancien.';
        } else {
            $st = db()->prepare('UPDATE users SET code_hash = :c WHERE id = :id');
            $st->execute([':c' => password_hash($nouveau, PASSWORD_DEFAULT), ':id' => (int)$user['id']]);
            header('Location: mon-compte.php?ok=code');
            exit;
        }
    }
}

require __DIR__ . '/_header.php';
?>
<h1>Mon compte</h1>
<p class="sub">Votre identifiant, votre dépôt et la modification de votre code personnel.</p>

<?php if (isset($_GET['ok'])): ?>
  <p class="ok"><?= ($_GET['ok'] ?? '') === 'depot' ? 'Dépôts enregistrés.' : 'Code modifié.' ?></p>
<?php endif; ?>
<?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

<div class="form-card">
  <h2>Identifiant</h2>
  <p><strong style="font-size:1.3rem;letter-spacing:.08em;"><?= h($user['identifiant']) ?></strong></p>
  <p class="footnote" style="text-align:left;">L'identifiant ne se modifie pas depuis cette page.</p>
</div>

<div class="form-card">
  <h2>Dépôts pour le chrono</h2>
  <p class="footnote" style="text-align:left;">Un administrateur rattaché à un ou plusieurs dépôts peut utiliser l'écran conducteur et enregistrer des trajets.</p>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="depot">
    <div style="color:var(--muted);font-size:.9rem;margin:6px 0;">Dépôts (aucun, un ou plusieurs)</div>
    <div style="display:flex;flex-wrap:wrap;gap:10px;">
      <?php foreach ($depots as $d): ?>
        <label style="display:flex;align-items:center;gap:6px;margin:0;color:var(--fg);">
          <input type="checkbox" name="depot_ids[]" value="<?= (int)$d['id'] ?>" style="width:auto;margin:0;"
                 <?= in_array((int)$d['id'], $selection, true) ? 'checked' : '' ?>>
          <?= h($d['nom']) ?><?= $d['actif'] ? '' : ' (inactif)' ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Enregistrer les dépôts</button>
    </div>
  </form>
</div>

<div class="form-card">
  <h2>Changer mon code</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="code">
    <div class="form-grid">
      <label>Code actuel (6 chiffres)
        <input type="password" name="code_actuel" required inputmode="numeric" pattern="[0-9]{6}"
               maxlength="6" autocomplete="current-password">
      </label>
      <div></div>
      <label>Nouveau code (6 chiffres)
        <input type="password" name="code_nouveau" required inputmode="numeric" pattern="[0-9]{6}"
               maxlength="6" autocomplete="new-password">
      </label>
      <label>Confirmer le nouveau code
        <input type="password" name="code_confirme" required inputmode="numeric" pattern="[0-9]{6}"
               maxlength="6" autocomplete="new-password">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Changer le code</button>
    </div>
  </form>
  <p class="footnote" style="text-align:left;">Choisissez un code que vous n'avez jamais écrit dans une conversation.</p>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
