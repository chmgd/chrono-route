<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Trajets effectués';
$page = 'trajets-effectues.php';

$erreur = '';
$edit = null;

$depots = db()->query('SELECT * FROM depots ORDER BY nom')->fetchAll();
$tous_users = db()->query(
    "SELECT * FROM users WHERE role IN ('admin','conducteur') ORDER BY prenom"
)->fetchAll();

$filtres = [
    'depot_id' => (int)($_GET['depot_id'] ?? 0),
    'user_id' => (int)($_GET['user_id'] ?? 0),
    'route_id' => (int)($_GET['route_id'] ?? 0),
    'date_from' => trim($_GET['date_from'] ?? ''),
    'date_to' => trim($_GET['date_to'] ?? ''),
];
foreach (['date_from', 'date_to'] as $cle_date) {
    if ($filtres[$cle_date] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtres[$cle_date])) {
        $filtres[$cle_date] = '';
    }
}

if ($filtres['depot_id'] > 0) {
    $st = db()->prepare('SELECT * FROM routes WHERE depot_id = :d ORDER BY libelle');
    $st->execute([':d' => $filtres['depot_id']]);
    $routes_filtre = $st->fetchAll();
} else {
    $routes_filtre = db()->query(
        'SELECT r.*, d.nom AS depot_nom FROM routes r JOIN depots d ON d.id = r.depot_id
         ORDER BY d.nom, r.libelle'
    )->fetchAll();
}

$toutes_routes = db()->query(
    'SELECT r.*, d.nom AS depot_nom FROM routes r JOIN depots d ON d.id = r.depot_id
     ORDER BY d.nom, r.libelle'
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'modifier') {
        $resultat = modifier_trajet($id, $_POST);
        if ($resultat['ok']) {
            header('Location: trajets-effectues.php?ok=modifie');
            exit;
        }
        $erreur = $resultat['erreur'];
        $edit = [
            'id' => $id,
            'user_id' => (int)($_POST['user_id'] ?? 0),
            'route_id' => (int)($_POST['route_id'] ?? 0),
            'started_at' => (string)($_POST['started_at'] ?? ''),
            'ended_at' => (string)($_POST['ended_at'] ?? ''),
            'commentaire' => trim($_POST['commentaire'] ?? ''),
        ];
    } elseif ($action === 'supprimer') {
        if (supprimer_trajet($id)) {
            header('Location: trajets-effectues.php?ok=supprime');
            exit;
        }
        $erreur = 'Trajet introuvable.';
    }
}

if ($edit === null && !empty($_GET['edit'])) {
    $edit = trajet_par_id((int)$_GET['edit']);
    if ($edit === null) {
        $erreur = 'Trajet introuvable.';
    }
}

$trajets = trajets_effectues($filtres);

$valeur_datetime = function ($valeur) {
    $valeur = (string)$valeur;
    return str_replace(' ', 'T', $valeur);
};

require __DIR__ . '/_header.php';
?>
<h1>Trajets effectués</h1>
<p class="sub">Corriger ou retirer une mesure déjà enregistrée. Aucun mail n'est envoyé par trajet.</p>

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
      <label>Conducteur
        <select name="user_id" required>
          <?php foreach ($tous_users as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= (int)$edit['user_id'] === (int)$c['id'] ? 'selected' : '' ?>>
              <?= h($c['prenom']) ?> (<?= h($c['identifiant']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Trajet
        <select name="route_id" required>
          <?php $depot_courant = null; foreach ($toutes_routes as $r): ?>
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
      <a class="btn small ghost" href="trajets-effectues.php">Annuler</a>
    </div>
    <p class="footnote" style="text-align:left;">La durée est recalculée à partir du départ et de l'arrivée. Aucun mail n'est envoyé.</p>
  </form>
</div>
<?php endif; ?>

<div class="form-card">
  <h2>Filtrer</h2>
  <form method="get">
    <div class="form-grid">
      <label>Dépôt
        <select name="depot_id">
          <option value="0">Tous les dépôts</option>
          <?php foreach ($depots as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $filtres['depot_id'] === (int)$d['id'] ? 'selected' : '' ?>>
              <?= h($d['nom']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Conducteur
        <select name="user_id">
          <option value="0">Tous les conducteurs</option>
          <?php foreach ($tous_users as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $filtres['user_id'] === (int)$c['id'] ? 'selected' : '' ?>>
              <?= h($c['prenom']) ?> (<?= h($c['identifiant']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Trajet
        <select name="route_id">
          <option value="0">Tous les trajets</option>
          <?php foreach ($routes_filtre as $r): ?>
            <option value="<?= (int)$r['id'] ?>" <?= $filtres['route_id'] === (int)$r['id'] ? 'selected' : '' ?>>
              <?= h($r['libelle']) ?><?= isset($r['depot_nom']) ? ' - ' . h($r['depot_nom']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <div></div>
      <label>Du
        <input type="date" name="date_from" value="<?= h($filtres['date_from']) ?>">
      </label>
      <label>Au
        <input type="date" name="date_to" value="<?= h($filtres['date_to']) ?>">
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary small" type="submit">Afficher</button>
    </div>
  </form>
</div>

<?php if (empty($trajets)): ?>
  <div class="empty">Aucun trajet effectué avec ces filtres.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Conducteur</th>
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
          <td><?= h($t['conducteur']) ?><br><span class="muted"><?= h($t['identifiant']) ?></span></td>
          <td><?= h($t['trajet']) ?><br><span class="muted"><?= h($t['depot_nom']) ?></span></td>
          <td class="num"><?= h(format_duree((int)$t['duration_s'], false)) ?></td>
          <td>
            <div class="row-actions">
              <a class="btn small ghost" href="trajets-effectues.php?edit=<?= (int)$t['id'] ?>">Modifier</a>
              <form method="post" class="inline-form" onsubmit="return confirm('Supprimer ce trajet ? Il disparaîtra des listes et des statistiques.');">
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

<p class="footnote">La suppression est logique : le trajet disparaît des listes et des statistiques, mais reste conservé en base. Aucun mail n'est envoyé lors d'une modification ou d'une suppression.</p>
<?php require __DIR__ . '/_footer.php'; ?>
