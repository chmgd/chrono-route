<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Tableau de bord';
$page = 'index.php';

$compteurs = [
    'depots' => (int)db()->query('SELECT COUNT(*) FROM depots WHERE actif = 1')->fetchColumn(),
    'conducteurs' => (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'conducteur' AND active = 1")->fetchColumn(),
    'points' => (int)db()->query('SELECT COUNT(*) FROM points WHERE actif = 1')->fetchColumn(),
    'trajets' => (int)db()->query('SELECT COUNT(*) FROM routes WHERE actif = 1')->fetchColumn(),
    'destinataires' => (int)db()->query('SELECT COUNT(*) FROM recipients WHERE actif = 1')->fetchColumn(),
];

$st = db()->query(
    "SELECT COUNT(*) AS nb, COALESCE(SUM(duration_s),0) AS total
     FROM trips WHERE deleted_at IS NULL AND started_at >= NOW() - INTERVAL 7 DAY"
);
$semaine = $st->fetch();

$st = db()->query(
    "SELECT t.*, r.libelle AS trajet, u.prenom AS conducteur, d.nom AS depot
     FROM trips t
     JOIN routes r ON r.id = t.route_id
     JOIN users u ON u.id = t.user_id
     JOIN depots d ON d.id = r.depot_id
     WHERE t.deleted_at IS NULL
     ORDER BY t.started_at DESC
     LIMIT 10"
);
$recents = $st->fetchAll();

require __DIR__ . '/_header.php';
?>
<h1>Tableau de bord</h1>
<p class="sub">Vue d'ensemble de Chrono Route.</p>

<?php if ($compteurs['depots'] === 0): ?>
  <p class="notice">Aucun dépôt n'est encore créé. Commencez par <a href="depots.php">les dépôts</a>.</p>
<?php endif; ?>
<?php if ($compteurs['destinataires'] === 0): ?>
  <p class="notice">Aucun destinataire actif : les comptes rendus ne partiront pas. Ajoutez un destinataire par dépôt.</p>
<?php endif; ?>

<div class="stat-grid">
  <div class="stat-cell"><div class="lbl">Dépôts</div><div class="val"><?= $compteurs['depots'] ?></div></div>
  <div class="stat-cell"><div class="lbl">Conducteurs</div><div class="val"><?= $compteurs['conducteurs'] ?></div></div>
  <div class="stat-cell"><div class="lbl">Points</div><div class="val"><?= $compteurs['points'] ?></div></div>
  <div class="stat-cell"><div class="lbl">Trajets</div><div class="val"><?= $compteurs['trajets'] ?></div></div>
  <div class="stat-cell"><div class="lbl">Destinataires</div><div class="val"><?= $compteurs['destinataires'] ?></div></div>
</div>

<div class="stat-grid">
  <div class="stat-cell"><div class="lbl">Trajets sur 7 jours</div><div class="val"><?= (int)$semaine['nb'] ?></div></div>
  <div class="stat-cell"><div class="lbl">Temps cumulé sur 7 jours</div><div class="val"><?= h(format_duree((int)$semaine['total'])) ?></div></div>
</div>

<h2 class="section-title">Derniers trajets</h2>
<?php if (empty($recents)): ?>
  <div class="empty">Aucun trajet enregistré pour l'instant.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Conducteur</th>
          <th>Trajet</th>
          <th class="num">Durée</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recents as $t): ?>
        <tr>
          <td><?= h(format_datetime_fr($t['started_at'])) ?></td>
          <td><?= h($t['conducteur']) ?></td>
          <td><?= h($t['trajet']) ?><br><span class="muted"><?= h($t['depot']) ?></span></td>
          <td class="num"><?= h(format_duree((int)$t['duration_s'], false)) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<p class="footnote">Aucun mail n'est envoyé par trajet. Le récapitulatif par dépôt sera envoyé périodiquement aux destinataires.</p>
<?php require __DIR__ . '/_footer.php'; ?>
