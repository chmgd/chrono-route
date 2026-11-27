<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Technique';
$page = 'technique.php';

$mysql_version = (string)db()->query('SELECT VERSION()')->fetchColumn();
$taille_mo = (float)db()->query(
    'SELECT COALESCE(ROUND(SUM(data_length + index_length) / 1024 / 1024, 2), 0)
     FROM information_schema.tables WHERE table_schema = DATABASE()'
)->fetchColumn();

$compteurs = [
    'admin' => (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn(),
    'responsable' => (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'responsable'")->fetchColumn(),
    'conducteur' => (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'conducteur'")->fetchColumn(),
    'depots' => (int)db()->query('SELECT COUNT(*) FROM depots')->fetchColumn(),
    'points' => (int)db()->query('SELECT COUNT(*) FROM points')->fetchColumn(),
    'routes' => (int)db()->query('SELECT COUNT(*) FROM routes')->fetchColumn(),
    'recipients' => (int)db()->query('SELECT COUNT(*) FROM recipients')->fetchColumn(),
    'trips' => (int)db()->query('SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL')->fetchColumn(),
    'trips_supprimes' => (int)db()->query('SELECT COUNT(*) FROM trips WHERE deleted_at IS NOT NULL')->fetchColumn(),
];

$par_depot = db()->query(
    'SELECT d.nom,
        (SELECT COUNT(*) FROM points p WHERE p.depot_id = d.id) AS points,
        (SELECT COUNT(*) FROM routes r WHERE r.depot_id = d.id) AS routes,
        (SELECT COUNT(*) FROM trips t JOIN routes r ON r.id = t.route_id
          WHERE r.depot_id = d.id AND t.deleted_at IS NULL) AS trips
     FROM depots d ORDER BY d.nom'
)->fetchAll();

$config_path = defined('CONFIG_PATH') ? CONFIG_PATH : '';
$config_perms = ($config_path !== '' && is_file($config_path))
    ? substr(sprintf('%o', fileperms($config_path)), -4)
    : 'inconnu';

$backups = [];
if (defined('BACKUP_DIR') && is_dir(BACKUP_DIR)) {
    $fichiers = glob(rtrim(BACKUP_DIR, '/') . '/*.sql.gz') ?: [];
    usort($fichiers, function ($a, $b) { return filemtime($b) <=> filemtime($a); });
    foreach (array_slice($fichiers, 0, 10) as $f) {
        $backups[] = [
            'nom' => basename($f),
            'taille' => filesize($f),
            'date' => date('d/m/Y H:i', filemtime($f)),
        ];
    }
}

$espace_libre = @disk_free_space(__DIR__);
$espace_total = @disk_total_space(__DIR__);

$format_octets = function (float $octets): string {
    if ($octets >= 1073741824) {
        return number_format($octets / 1073741824, 1, ',', ' ') . ' Go';
    }
    if ($octets >= 1048576) {
        return number_format($octets / 1048576, 1, ',', ' ') . ' Mo';
    }
    return number_format($octets / 1024, 1, ',', ' ') . ' Ko';
};

require __DIR__ . '/_header.php';
?>
<h1>Technique</h1>
<p class="sub">Diagnostic de l'application et de la base. Lecture seule.</p>

<div class="stat-grid">
  <div class="stat-cell"><div class="lbl">PHP</div><div class="val" style="font-size:1rem;"><?= h(PHP_VERSION) ?></div></div>
  <div class="stat-cell"><div class="lbl">MySQL</div><div class="val" style="font-size:1rem;"><?= h($mysql_version) ?></div></div>
  <div class="stat-cell"><div class="lbl">Base</div><div class="val" style="font-size:1rem;"><?= h($taille_mo) ?> Mo</div></div>
  <div class="stat-cell"><div class="lbl">Fuseau</div><div class="val" style="font-size:1rem;"><?= h(date_default_timezone_get()) ?></div></div>
</div>

<div class="form-card">
  <h2>Comptes et données</h2>
  <div class="stat-grid">
    <div class="stat-cell"><div class="lbl">Admins</div><div class="val"><?= $compteurs['admin'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Responsables</div><div class="val"><?= $compteurs['responsable'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Conducteurs</div><div class="val"><?= $compteurs['conducteur'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Dépôts</div><div class="val"><?= $compteurs['depots'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Points</div><div class="val"><?= $compteurs['points'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Trajets</div><div class="val"><?= $compteurs['routes'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Destinataires</div><div class="val"><?= $compteurs['recipients'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Mesures</div><div class="val"><?= $compteurs['trips'] ?></div></div>
    <div class="stat-cell"><div class="lbl">Mesures supprimées</div><div class="val"><?= $compteurs['trips_supprimes'] ?></div></div>
  </div>
</div>

<div class="form-card">
  <h2>Par dépôt</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Dépôt</th><th class="num">Points</th><th class="num">Trajets</th><th class="num">Mesures</th></tr></thead>
      <tbody>
        <?php foreach ($par_depot as $d): ?>
        <tr>
          <td><?= h($d['nom']) ?></td>
          <td class="num"><?= (int)$d['points'] ?></td>
          <td class="num"><?= (int)$d['routes'] ?></td>
          <td class="num"><?= (int)$d['trips'] ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="form-card">
  <h2>Serveur et configuration</h2>
  <div class="table-wrap">
    <table>
      <tbody>
        <tr><td>Serveur web</td><td><?= h($_SERVER['SERVER_SOFTWARE'] ?? 'inconnu') ?></td></tr>
        <tr><td>Interface PHP</td><td><?= h(PHP_SAPI) ?></td></tr>
        <tr><td>Base de données</td><td><?= h(defined('DB_NAME') ? DB_NAME : 'inconnue') ?></td></tr>
        <tr><td>Fichier de configuration</td><td><?= h($config_path !== '' ? $config_path : 'inconnu') ?> (<?= h($config_perms) ?>)</td></tr>
        <tr><td>Mode d'envoi des mails</td><td><?= h(defined('MAIL_MODE') ? MAIL_MODE : 'inconnu') ?></td></tr>
        <tr><td>Expéditeur</td><td><?= h(defined('MAIL_FROM') ? MAIL_FROM : 'inconnu') ?></td></tr>
        <tr><td>Journal des mails</td><td><?= h(defined('MAIL_LOG') ? MAIL_LOG : 'inconnu') ?></td></tr>
        <tr><td>Espace disque</td><td>
          <?php if ($espace_libre !== false && $espace_total !== false): ?>
            <?= h($format_octets((float)$espace_libre)) ?> libres sur <?= h($format_octets((float)$espace_total)) ?>
          <?php else: ?>
            indisponible
          <?php endif; ?>
        </td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="form-card">
  <h2>Dernières sauvegardes</h2>
  <?php if (!defined('BACKUP_DIR')): ?>
    <p class="footnote" style="text-align:left;">Dossier de sauvegardes non configuré.</p>
  <?php elseif (empty($backups)): ?>
    <p class="footnote" style="text-align:left;">Aucune sauvegarde trouvée dans <?= h(BACKUP_DIR) ?>.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Fichier</th><th class="num">Taille</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($backups as $b): ?>
          <tr>
            <td><?= h($b['nom']) ?></td>
            <td class="num"><?= h($format_octets((float)$b['taille'])) ?></td>
            <td><?= h($b['date']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<p class="footnote">Page réservée à l'administrateur technique. Aucun mot de passe ni contenu de configuration n'est affiché.</p>
<?php require __DIR__ . '/_footer.php'; ?>
