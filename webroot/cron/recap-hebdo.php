<?php
// Tâche hebdomadaire : récapitulatif de la semaine précédente pour chaque dépôt actif.
// À exécuter en ligne de commande uniquement. Accès web interdit par cron/.htaccess.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès interdit.');
}

require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/chrono.php';

$tz = new DateTimeZone('Europe/Paris');
$debut_semaine = new DateTimeImmutable('monday this week', $tz);
$date_from = $debut_semaine->modify('-7 days')->format('Y-m-d');
$date_to = $debut_semaine->modify('-1 day')->format('Y-m-d');

$depots = db()->query('SELECT * FROM depots WHERE actif = 1 ORDER BY nom')->fetchAll();
$lignes = [];
foreach ($depots as $d) {
    $resultat = envoyer_recap_depot((int)$d['id'], $date_from, $date_to, true);
    $lignes[] = date('Y-m-d H:i:s') . ' | ' . $d['nom'] . ' | '
        . ($resultat['ok'] ? 'OK' : 'ECHEC') . ' | ' . $resultat['message'];
}
echo implode(PHP_EOL, $lignes) . PHP_EOL;
