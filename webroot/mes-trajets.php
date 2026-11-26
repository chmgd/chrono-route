<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/chrono.php';

$user = exiger_utilisateur_chrono();
$trajets = trajets_du_conducteur((int)$user['id'], 200);

$total = 0;
foreach ($trajets as $t) {
    $total += (int)$t['duration_s'];
}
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
            <th>Compte rendu</th>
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
            <td><?= badge_mail($t['mail_status']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
