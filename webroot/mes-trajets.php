<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/chrono.php';

$user = exiger_utilisateur_chrono();
$erreur = '';
$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'modifier') {
        $resultat = modifier_trajet_conducteur($user, $id, $_POST);
        if ($resultat['ok']) {
            header('Location: mes-trajets.php?ok=modifie');
            exit;
        }
        $erreur = $resultat['erreur'];
        $edit = [
            'id' => $id,
            'route_id' => (int)($_POST['route_id'] ?? 0),
            'started_at' => (string)($_POST['started_at'] ?? ''),
            'ended_at' => (string)($_POST['ended_at'] ?? ''),
            'commentaire' => trim($_POST['commentaire'] ?? ''),
        ];
    } elseif ($action === 'supprimer') {
        if (supprimer_trajet_conducteur($user, $id)) {
            header('Location: mes-trajets.php?ok=supprime');
            exit;
        }
        $erreur = 'Trajet introuvable.';
    }
}

if ($edit === null && !empty($_GET['edit'])) {
    $edit = trajet_du_conducteur((int)$user['id'], (int)$_GET['edit']);
    if ($edit === null) {
        $erreur = 'Trajet introuvable.';
    }
}

$routes = routes_pour_utilisateur((int)$user['id']);
$trajets = trajets_du_conducteur((int)$user['id'], 200);

$total = 0;
foreach ($trajets as $t) {
    $total += (int)$t['duration_s'];
}

$valeur_datetime = function ($valeur) {
    return str_replace(' ', 'T', (string)$valeur);
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Mes trajets - Chrono Route</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header>
  <div class="brand">Chrono Route</div>
  <div class="header-actions">
    <?php if ($user['role'] === 'admin'): ?><a class="logout" href="admin/index.php">Administration</a><?php endif; ?>
    <a class="logout" href="index.php">Chrono</a>
    <a class="logout" href="mon-code.php">Mon code</a>
    <a class="logout" href="deconnexion.php">Déconnexion</a>
  </div>
</header>

<main class="page">
  <div class="page-head">
    <div>
      <h1>Mes trajets</h1>
      <p class="sub">Vos 200 derniers trajets enregistrés.</p>
    </div>
  </div>

  <p class="notice"><strong>Consultation à l'arrêt uniquement.</strong> Ne consultez pas l'application en conduisant.</p>

  <?php if (isset($_GET['ok'])): ?>
    <p class="ok"><?= ($_GET['ok'] ?? '') === 'supprime' ? 'Trajet supprimé.' : 'Trajet modifié.' ?></p>
  <?php endif; ?>
  <?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

  <?php if ($edit !== null): ?>
  <div class="form-card">
    <h2>Modifier le trajet</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="modifier">
      <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
      <div class="form-grid">
        <label class="full">Trajet
          <select name="route_id" required>
            <?php $depot_courant = null; foreach ($routes as $r): ?>
              <?php if ($r['depot_nom'] !== $depot_courant): ?>
                <?php if ($depot_courant !== null): ?></optgroup><?php endif; ?>
                <optgroup label="<?= h($r['depot_nom']) ?>">
                <?php $depot_courant = $r['depot_nom']; ?>
              <?php endif; ?>
              <option value="<?= (int)$r['id'] ?>" <?= (int)$edit['route_id'] === (int)$r['id'] ? 'selected' : '' ?>>
                <?= h($r['libelle']) ?>
              </option>
            <?php endforeach; ?>
            <?php if ($depot_courant !== null): ?></optgroup><?php endif; ?>
          </select>
        </label>
        <label>Départ
          <input type="datetime-local" name="started_at" step="1" required
                 value="<?= h($valeur_datetime($edit['started_at'])) ?>">
        </label>
        <label>Arrivée
          <input type="datetime-local" name="ended_at" step="1" required
                 value="<?= h($valeur_datetime($edit['ended_at'])) ?>">
        </label>
        <label class="full">Commentaire
          <textarea name="commentaire" maxlength="2000"><?= h($edit['commentaire'] ?? '') ?></textarea>
        </label>
      </div>
      <div class="form-actions">
        <button class="btn primary small" type="submit">Enregistrer</button>
        <a class="btn small ghost" href="mes-trajets.php">Annuler</a>
      </div>
      <p class="footnote" style="text-align:left;">La durée est recalculée à partir du départ et de l'arrivée. Aucun mail n'est envoyé.</p>
    </form>
  </div>
  <?php endif; ?>

  <?php if (empty($trajets)): ?>
    <div class="empty">Aucun trajet enregistré pour l'instant.</div>
  <?php else: ?>
    <div class="stat-grid">
      <div class="stat-cell"><div class="lbl">Trajets affichés</div><div class="val"><?= count($trajets) ?></div></div>
      <div class="stat-cell"><div class="lbl">Temps cumulé</div><div class="val"><?= h(format_duree($total, false)) ?></div></div>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Trajet</th>
            <th class="num">Durée</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($trajets as $t): ?>
          <tr>
            <td>
              <?= h(format_datetime_fr($t['started_at'])) ?><br>
              <span class="muted"><?= h(format_heure($t['started_at'])) ?> - <?= h(format_heure($t['ended_at'])) ?></span>
            </td>
            <td>
              <?= h($t['trajet']) ?><br>
              <span class="muted"><?= h($t['depot_nom']) ?> · <?= h($t['depart_nom']) ?> vers <?= h($t['arrivee_nom']) ?></span>
            </td>
            <td class="num"><?= h(format_duree((int)$t['duration_s'], false)) ?></td>
            <td>
              <div class="row-actions">
                <a class="btn small ghost" href="mes-trajets.php?edit=<?= (int)$t['id'] ?>">Modifier</a>
                <form method="post" class="inline-form" onsubmit="return confirm('Supprimer ce trajet ?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="supprimer">
                  <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                  <button class="btn small ghost" type="submit">Supprimer</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
