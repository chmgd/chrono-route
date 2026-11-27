<?php
// Logique métier de Chrono Route : trajets, comptes rendus, statistiques.
require_once __DIR__ . '/db.php';

const JOURS_FR = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
                 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

// ------------------------------------------------------------
// Mise en forme
// ------------------------------------------------------------

function format_duree(int $secondes, bool $avecSecondes = true): string {
    if ($secondes < 0) {
        $secondes = 0;
    }
    $h = intdiv($secondes, 3600);
    $m = intdiv($secondes % 3600, 60);
    $s = $secondes % 60;
    $morceaux = [];
    if ($h > 0) {
        $morceaux[] = $h . ' h';
    }
    if ($m > 0 || $h > 0) {
        $morceaux[] = str_pad((string)$m, 2, '0', STR_PAD_LEFT) . ' min';
    }
    if ($avecSecondes || count($morceaux) === 0) {
        $morceaux[] = str_pad((string)$s, 2, '0', STR_PAD_LEFT) . ' s';
    }
    return implode(' ', $morceaux);
}

function format_datetime_fr(string $mysql): string {
    try {
        $dt = new DateTime($mysql, new DateTimeZone('Europe/Paris'));
    } catch (Exception $e) {
        return $mysql;
    }
    return JOURS_FR[(int)$dt->format('w')] . ' ' . (int)$dt->format('j') . ' '
        . MOIS_FR[(int)$dt->format('n') - 1] . ' ' . $dt->format('Y')
        . ' à ' . $dt->format('H:i');
}

function format_date_fr(string $mysql): string {
    try {
        $dt = new DateTime($mysql, new DateTimeZone('Europe/Paris'));
    } catch (Exception $e) {
        return $mysql;
    }
    return (int)$dt->format('j') . ' ' . MOIS_FR[(int)$dt->format('n') - 1] . ' ' . $dt->format('Y');
}

function format_heure(string $mysql): string {
    try {
        $dt = new DateTime($mysql, new DateTimeZone('Europe/Paris'));
    } catch (Exception $e) {
        return '';
    }
    return $dt->format('H:i');
}

// ------------------------------------------------------------
// Lectures
// ------------------------------------------------------------

function depots_pour_utilisateur(int $user_id): array {
    $st = db()->prepare(
        'SELECT d.* FROM depots d
         JOIN user_depots ud ON ud.depot_id = d.id
         WHERE ud.user_id = :u
         ORDER BY d.nom'
    );
    $st->execute([':u' => $user_id]);
    return $st->fetchAll();
}

// Ne garde que des identifiants de dépôts existants.
function selection_depots($brut): array {
    $tous = array_map('intval', db()->query('SELECT id FROM depots')->fetchAll(PDO::FETCH_COLUMN));
    if (!is_array($brut)) {
        return [];
    }
    return array_values(array_intersect($tous, array_map('intval', $brut)));
}

function trajets_pour_utilisateur(array $user): array {
    $st = db()->prepare(
        'SELECT r.*, pd.nom AS depart_nom, pa.nom AS arrivee_nom, d.nom AS depot_nom
         FROM routes r
         JOIN points pd ON pd.id = r.point_depart_id
         JOIN points pa ON pa.id = r.point_arrivee_id
         JOIN depots d ON d.id = r.depot_id AND d.actif = 1
         JOIN user_depots ud ON ud.depot_id = r.depot_id AND ud.user_id = :u
         WHERE r.actif = 1
         ORDER BY d.nom, r.libelle'
    );
    $st->execute([':u' => (int)$user['id']]);
    return $st->fetchAll();
}

function trajet_conduisible(array $user, int $route_id): ?array {
    $st = db()->prepare(
        'SELECT r.*, pd.nom AS depart_nom, pa.nom AS arrivee_nom, d.nom AS depot_nom
         FROM routes r
         JOIN points pd ON pd.id = r.point_depart_id
         JOIN points pa ON pa.id = r.point_arrivee_id
         JOIN depots d ON d.id = r.depot_id
         JOIN user_depots ud ON ud.depot_id = r.depot_id AND ud.user_id = :u
         WHERE r.id = :id'
    );
    $st->execute([':id' => $route_id, ':u' => (int)$user['id']]);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function destinataires_depot(int $depot_id): array {
    $st = db()->prepare(
        'SELECT * FROM recipients WHERE depot_id = :d AND actif = 1 ORDER BY nom'
    );
    $st->execute([':d' => $depot_id]);
    return $st->fetchAll();
}

function trajets_du_conducteur(int $user_id, int $limite = 100): array {
    $st = db()->prepare(
        'SELECT t.*, r.libelle AS trajet, pd.nom AS depart_nom, pa.nom AS arrivee_nom,
                d.nom AS depot_nom
         FROM trips t
         JOIN routes r ON r.id = t.route_id
         JOIN points pd ON pd.id = r.point_depart_id
         JOIN points pa ON pa.id = r.point_arrivee_id
         JOIN depots d ON d.id = r.depot_id
         WHERE t.user_id = :u AND t.deleted_at IS NULL
         ORDER BY t.started_at DESC
         LIMIT ' . (int)$limite
    );
    $st->execute([':u' => $user_id]);
    return $st->fetchAll();
}

// ------------------------------------------------------------
// Correction par le conducteur de ses propres trajets
// ------------------------------------------------------------

function trajet_du_conducteur(int $user_id, int $trip_id): ?array {
    $st = db()->prepare(
        'SELECT t.*, r.libelle AS trajet, r.depot_id, d.nom AS depot_nom
         FROM trips t
         JOIN routes r ON r.id = t.route_id
         JOIN depots d ON d.id = r.depot_id
         WHERE t.id = :id AND t.user_id = :u AND t.deleted_at IS NULL'
    );
    $st->execute([':id' => $trip_id, ':u' => $user_id]);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function routes_pour_utilisateur(int $user_id): array {
    $st = db()->prepare(
        'SELECT r.*, d.nom AS depot_nom
         FROM routes r
         JOIN depots d ON d.id = r.depot_id
         JOIN user_depots ud ON ud.depot_id = r.depot_id AND ud.user_id = :u
         WHERE d.actif = 1
         ORDER BY d.nom, r.libelle'
    );
    $st->execute([':u' => $user_id]);
    return $st->fetchAll();
}

function modifier_trajet_conducteur(array $user, int $id, array $data): array {
    if (trajet_du_conducteur((int)$user['id'], $id) === null) {
        return ['ok' => false, 'erreur' => 'Trajet introuvable.'];
    }

    $route_id = (int)($data['route_id'] ?? 0);
    if (trajet_conduisible($user, $route_id) === null) {
        return ['ok' => false, 'erreur' => 'Trajet non autorisé.'];
    }

    $debut = date_iso_vers_paris((string)($data['started_at'] ?? ''));
    $fin = date_iso_vers_paris((string)($data['ended_at'] ?? ''));
    if ($debut === null || $fin === null) {
        return ['ok' => false, 'erreur' => 'Horodatage invalide.'];
    }
    $duree = $fin->getTimestamp() - $debut->getTimestamp();
    if ($duree <= 0 || $duree > 86400) {
        return ['ok' => false, 'erreur' => 'Durée incohérente.'];
    }
    if ($fin->getTimestamp() > time() + 600) {
        return ['ok' => false, 'erreur' => 'Horodatage dans le futur.'];
    }

    $commentaire = trim((string)($data['commentaire'] ?? ''));
    if (mb_strlen($commentaire) > 2000) {
        $commentaire = mb_substr($commentaire, 0, 2000);
    }

    $st = db()->prepare(
        'UPDATE trips SET route_id = :r, started_at = :s, ended_at = :e,
                duration_s = :d, commentaire = :c
         WHERE id = :id AND user_id = :u AND deleted_at IS NULL'
    );
    $st->execute([
        ':r' => $route_id,
        ':s' => $debut->format('Y-m-d H:i:s'),
        ':e' => $fin->format('Y-m-d H:i:s'),
        ':d' => $duree,
        ':c' => $commentaire === '' ? null : $commentaire,
        ':id' => $id,
        ':u' => (int)$user['id'],
    ]);
    return ['ok' => true, 'erreur' => ''];
}

function supprimer_trajet_conducteur(array $user, int $id): bool {
    $st = db()->prepare(
        'UPDATE trips SET deleted_at = NOW()
         WHERE id = :id AND user_id = :u AND deleted_at IS NULL'
    );
    $st->execute([':id' => $id, ':u' => (int)$user['id']]);
    return $st->rowCount() > 0;
}

// ------------------------------------------------------------
// Trajets effectués (administration)
// ------------------------------------------------------------

function trajet_par_id(int $id): ?array {
    $st = db()->prepare(
        'SELECT t.*, r.libelle AS trajet, r.depot_id, d.nom AS depot_nom,
                u.prenom AS conducteur, u.identifiant
         FROM trips t
         JOIN routes r ON r.id = t.route_id
         JOIN depots d ON d.id = r.depot_id
         JOIN users u ON u.id = t.user_id
         WHERE t.id = :id AND t.deleted_at IS NULL'
    );
    $st->execute([':id' => $id]);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function trajets_effectues(array $filtres, int $limite = 200): array {
    $where = ['t.deleted_at IS NULL'];
    $params = [];
    if (!empty($filtres['depot_id'])) {
        $where[] = 'd.id = :depot';
        $params[':depot'] = (int)$filtres['depot_id'];
    }
    if (!empty($filtres['user_id'])) {
        $where[] = 'u.id = :user';
        $params[':user'] = (int)$filtres['user_id'];
    }
    if (!empty($filtres['route_id'])) {
        $where[] = 'r.id = :route';
        $params[':route'] = (int)$filtres['route_id'];
    }
    if (!empty($filtres['date_from'])) {
        $where[] = 't.started_at >= :du';
        $params[':du'] = $filtres['date_from'] . ' 00:00:00';
    }
    if (!empty($filtres['date_to'])) {
        $where[] = 't.started_at <= :au';
        $params[':au'] = $filtres['date_to'] . ' 23:59:59';
    }
    $sql = 'SELECT t.*, r.libelle AS trajet, d.nom AS depot_nom,
                   u.prenom AS conducteur, u.identifiant
            FROM trips t
            JOIN routes r ON r.id = t.route_id
            JOIN depots d ON d.id = r.depot_id
            JOIN users u ON u.id = t.user_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY t.started_at DESC';
    if ($limite > 0) {
        $sql .= ' LIMIT ' . (int)$limite;
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function modifier_trajet(int $id, array $data): array {
    if (trajet_par_id($id) === null) {
        return ['ok' => false, 'erreur' => 'Trajet introuvable.'];
    }
    $user_id = (int)($data['user_id'] ?? 0);
    $route_id = (int)($data['route_id'] ?? 0);

    $st = db()->prepare("SELECT COUNT(*) FROM users WHERE id = :id AND role IN ('admin','conducteur')");
    $st->execute([':id' => $user_id]);
    if ((int)$st->fetchColumn() === 0) {
        return ['ok' => false, 'erreur' => 'Conducteur inconnu.'];
    }

    $st = db()->prepare('SELECT COUNT(*) FROM routes WHERE id = :id');
    $st->execute([':id' => $route_id]);
    if ((int)$st->fetchColumn() === 0) {
        return ['ok' => false, 'erreur' => 'Trajet inconnu.'];
    }

    $debut = date_iso_vers_paris((string)($data['started_at'] ?? ''));
    $fin = date_iso_vers_paris((string)($data['ended_at'] ?? ''));
    if ($debut === null || $fin === null) {
        return ['ok' => false, 'erreur' => 'Horodatage invalide.'];
    }
    $duree = $fin->getTimestamp() - $debut->getTimestamp();
    if ($duree <= 0 || $duree > 86400) {
        return ['ok' => false, 'erreur' => 'Durée incohérente.'];
    }
    if ($fin->getTimestamp() > time() + 600) {
        return ['ok' => false, 'erreur' => 'Horodatage dans le futur.'];
    }

    $commentaire = trim((string)($data['commentaire'] ?? ''));
    if (mb_strlen($commentaire) > 2000) {
        $commentaire = mb_substr($commentaire, 0, 2000);
    }

    $st = db()->prepare(
        'UPDATE trips SET user_id = :u, route_id = :r, started_at = :s, ended_at = :e,
                duration_s = :d, commentaire = :c
         WHERE id = :id AND deleted_at IS NULL'
    );
    $st->execute([
        ':u' => $user_id,
        ':r' => $route_id,
        ':s' => $debut->format('Y-m-d H:i:s'),
        ':e' => $fin->format('Y-m-d H:i:s'),
        ':d' => $duree,
        ':c' => $commentaire === '' ? null : $commentaire,
        ':id' => $id,
    ]);
    return ['ok' => true, 'erreur' => ''];
}

function supprimer_trajet(int $id): bool {
    $st = db()->prepare('UPDATE trips SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL');
    $st->execute([':id' => $id]);
    return $st->rowCount() > 0;
}

// ------------------------------------------------------------
// Enregistrement d'un trajet
// ------------------------------------------------------------

function uuid_valide(string $v): bool {
    return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v);
}

function coordonnee_valide($v, float $min, float $max): ?float {
    if ($v === null || $v === '') {
        return null;
    }
    if (!is_numeric($v)) {
        return null;
    }
    $f = (float)$v;
    return ($f >= $min && $f <= $max) ? $f : null;
}

function date_iso_vers_paris(string $iso): ?DateTimeImmutable {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})?$/', $iso)) {
        return null;
    }
    try {
        $dt = new DateTimeImmutable($iso);
    } catch (Exception $e) {
        return null;
    }
    return $dt->setTimezone(new DateTimeZone('Europe/Paris'));
}

// Enregistre un trajet et envoie le compte rendu. Idempotent sur client_uuid.
// Retourne ['ok' => bool, 'id' => int, 'mail_status' => string, 'erreur' => string]
function enregistrer_trajet(array $user, array $data): array {
    $uuid = strtolower(trim((string)($data['client_uuid'] ?? '')));
    if (!uuid_valide($uuid)) {
        return ['ok' => false, 'erreur' => 'Identifiant de trajet invalide.', 'id' => 0, 'mail_status' => ''];
    }

    $st = db()->prepare('SELECT id, mail_status FROM trips WHERE client_uuid = :u');
    $st->execute([':u' => $uuid]);
    $existant = $st->fetch();
    if ($existant !== false) {
        return ['ok' => true, 'id' => (int)$existant['id'],
                'mail_status' => (string)$existant['mail_status'], 'erreur' => ''];
    }

    $route_id = (int)($data['route_id'] ?? 0);
    $route = trajet_conduisible($user, $route_id);
    if ($route === null) {
        return ['ok' => false, 'erreur' => 'Trajet inconnu pour ce dépôt.', 'id' => 0, 'mail_status' => ''];
    }

    $debut = date_iso_vers_paris((string)($data['started_at'] ?? ''));
    $fin = date_iso_vers_paris((string)($data['ended_at'] ?? ''));
    if ($debut === null || $fin === null) {
        return ['ok' => false, 'erreur' => 'Horodatage invalide.', 'id' => 0, 'mail_status' => ''];
    }
    $duree = $fin->getTimestamp() - $debut->getTimestamp();
    if ($duree <= 0 || $duree > 86400) {
        return ['ok' => false, 'erreur' => 'Durée incohérente.', 'id' => 0, 'mail_status' => ''];
    }
    if ($fin->getTimestamp() > time() + 600) {
        return ['ok' => false, 'erreur' => 'Horodatage dans le futur.', 'id' => 0, 'mail_status' => ''];
    }

    $commentaire = trim((string)($data['commentaire'] ?? ''));
    if (mb_strlen($commentaire) > 2000) {
        $commentaire = mb_substr($commentaire, 0, 2000);
    }

    $start_lat = coordonnee_valide($data['start_lat'] ?? null, -90, 90);
    $start_lng = coordonnee_valide($data['start_lng'] ?? null, -180, 180);
    $end_lat = coordonnee_valide($data['end_lat'] ?? null, -90, 90);
    $end_lng = coordonnee_valide($data['end_lng'] ?? null, -180, 180);

    $ins = db()->prepare(
        'INSERT INTO trips
         (client_uuid, user_id, route_id, started_at, ended_at, duration_s,
          start_lat, start_lng, end_lat, end_lng, commentaire)
         VALUES (:uuid, :user, :route, :debut, :fin, :duree,
                 :slat, :slng, :elat, :elng, :comm)'
    );
    $ins->execute([
        ':uuid' => $uuid,
        ':user' => (int)$user['id'],
        ':route' => $route_id,
        ':debut' => $debut->format('Y-m-d H:i:s'),
        ':fin' => $fin->format('Y-m-d H:i:s'),
        ':duree' => $duree,
        ':slat' => $start_lat,
        ':slng' => $start_lng,
        ':elat' => $end_lat,
        ':elng' => $end_lng,
        ':comm' => $commentaire === '' ? null : $commentaire,
    ]);
    $trip_id = (int)db()->lastInsertId();

    // Pas de mail par trajet : le récapitulatif périodique est envoyé séparément.
    return ['ok' => true, 'id' => $trip_id, 'mail_status' => '', 'erreur' => ''];
}

// ------------------------------------------------------------
// Envoi du compte rendu
// ------------------------------------------------------------

function libelle_type_point(string $type): string {
    $noms = ['depot' => 'Dépôt', 'terminus' => 'Terminus', 'station' => 'Station', 'autre' => 'Autre'];
    return $noms[$type] ?? $type;
}

function badge_mail(?string $statut): string {
    if ($statut === 'envoye') {
        return '<span class="badge good">Envoyé</span>';
    }
    if ($statut === 'echec') {
        return '<span class="badge bad">Échec mail</span>';
    }
    if ($statut === 'sans_destinataire') {
        return '<span class="badge warn">Sans destinataire</span>';
    }
    return '<span class="badge">En attente</span>';
}

function envoyer_compte_rendu(int $trip_id): string {
    $st = db()->prepare(
        'SELECT t.*, r.libelle AS trajet, r.point_depart_id, r.point_arrivee_id,
                pd.nom AS depart_nom, pd.type AS depart_type,
                pa.nom AS arrivee_nom, pa.type AS arrivee_type,
                u.prenom AS conducteur, d.id AS depot_id, d.nom AS depot_nom
         FROM trips t
         JOIN routes r ON r.id = t.route_id
         JOIN points pd ON pd.id = r.point_depart_id
         JOIN points pa ON pa.id = r.point_arrivee_id
         JOIN users u ON u.id = t.user_id
         JOIN depots d ON d.id = r.depot_id
         WHERE t.id = :id'
    );
    $st->execute([':id' => $trip_id]);
    $t = $st->fetch();
    if ($t === false) {
        return 'echec';
    }

    $destinataires = destinataires_depot((int)$t['depot_id']);
    if (empty($destinataires)) {
        maj_statut_mail($trip_id, 'sans_destinataire');
        return 'sans_destinataire';
    }

    $adresses = [];
    foreach ($destinataires as $d) {
        if (filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $adresses[] = $d['email'];
        }
    }
    if (empty($adresses)) {
        maj_statut_mail($trip_id, 'sans_destinataire');
        return 'sans_destinataire';
    }

    $sujet = 'Chrono Route - ' . $t['conducteur'] . ' - ' . $t['trajet']
        . ' - ' . format_duree((int)$t['duration_s'], false);

    $lignes = [
        'Compte rendu de trajet',
        '',
        'Conducteur : ' . $t['conducteur'],
        'Dépôt : ' . $t['depot_nom'],
        'Trajet : ' . $t['trajet'],
        'Départ : ' . format_datetime_fr($t['started_at']),
        'Arrivée : ' . format_datetime_fr($t['ended_at']),
        'Durée : ' . format_duree((int)$t['duration_s']),
        '',
        'Position de départ : ' . position_texte($t['start_lat'], $t['start_lng']),
        "Position d'arrivée : " . position_texte($t['end_lat'], $t['end_lng']),
    ];
    if (!empty($t['commentaire'])) {
        $lignes[] = '';
        $lignes[] = 'Commentaire : ' . $t['commentaire'];
    }
    $lignes[] = '';
    $lignes[] = "Rappel : l'application s'utilise à l'arrêt uniquement, jamais en conduisant.";
    $lignes[] = 'Envoyé automatiquement par Chrono Route.';
    $corps = implode("\r\n", $lignes);

    $expediteur = defined('MAIL_FROM') ? MAIL_FROM : 'no-reply@localhost';
    $nom_expediteur = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Chrono Route';
    $entetes = [
        'From: ' . mb_encode_mimeheader($nom_expediteur, 'UTF-8') . ' <' . $expediteur . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Mailer: Chrono Route',
    ];

    $mode = defined('MAIL_MODE') ? MAIL_MODE : 'mail';
    if ($mode === 'log') {
        $journal = defined('MAIL_LOG') ? MAIL_LOG : sys_get_temp_dir() . '/chrono-mail.log';
        $bloc = '=== ' . date('Y-m-d H:i:s') . " ===\r\n"
            . 'À : ' . implode(', ', $adresses) . "\r\n"
            . 'Sujet : ' . $sujet . "\r\n\r\n" . $corps . "\r\n\r\n";
        @file_put_contents($journal, $bloc, FILE_APPEND);
        $ok = true;
    } else {
        $ok = function_exists('mail')
            && @mail(implode(', ', $adresses), mb_encode_mimeheader($sujet, 'UTF-8'), $corps, implode("\r\n", $entetes));
    }

    if ($ok) {
        maj_statut_mail($trip_id, 'envoye');
        return 'envoye';
    }
    maj_statut_mail($trip_id, 'echec');
    return 'echec';
}

function position_texte($lat, $lng): string {
    if ($lat === null || $lng === null) {
        return 'non disponible';
    }
    return number_format((float)$lat, 5, '.', '') . ', ' . number_format((float)$lng, 5, '.', '');
}

function maj_statut_mail(int $trip_id, string $statut): void {
    if ($statut === 'envoye') {
        $st = db()->prepare('UPDATE trips SET mail_status = :s, mail_sent_at = NOW() WHERE id = :id');
        $st->execute([':s' => $statut, ':id' => $trip_id]);
        return;
    }
    $st = db()->prepare('UPDATE trips SET mail_status = :s WHERE id = :id');
    $st->execute([':s' => $statut, ':id' => $trip_id]);
}

// ------------------------------------------------------------
// Récapitulatif par dépôt
// ------------------------------------------------------------

function recap_depot(int $depot_id, string $date_from, string $date_to): array {
    $st = db()->prepare('SELECT * FROM depots WHERE id = :id');
    $st->execute([':id' => $depot_id]);
    $depot = $st->fetch();
    if ($depot === false) {
        return ['ok' => false, 'erreur' => 'Dépôt inconnu.'];
    }

    return [
        'ok' => true,
        'depot' => $depot,
        'destinataires' => destinataires_depot($depot_id),
        'stats' => statistiques([
            'depot_id' => $depot_id,
            'date_from' => $date_from,
            'date_to' => $date_to,
        ]),
        'lignes' => trajets_effectues([
            'depot_id' => $depot_id,
            'date_from' => $date_from,
            'date_to' => $date_to,
        ], 0),
        'date_from' => $date_from,
        'date_to' => $date_to,
    ];
}

function construire_csv_trajets(array $lignes): string {
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, [
        'Date', 'Départ', 'Arrivée', 'Durée (s)', 'Durée',
        'Conducteur', 'Identifiant', 'Trajet', 'Dépôt', 'Commentaire',
    ], ';', '"', '\\');
    foreach ($lignes as $t) {
        fputcsv($fh, [
            substr((string)$t['started_at'], 0, 10),
            $t['started_at'],
            $t['ended_at'],
            (int)$t['duration_s'],
            format_duree((int)$t['duration_s']),
            $t['conducteur'],
            $t['identifiant'],
            $t['trajet'],
            $t['depot_nom'],
            $t['commentaire'] ?? '',
        ], ';', '"', '\\');
    }
    rewind($fh);
    $csv = stream_get_contents($fh);
    fclose($fh);
    return $csv;
}

function envoyer_recap_depot(int $depot_id, string $date_from, string $date_to, bool $avec_csv = true): array {
    $recap = recap_depot($depot_id, $date_from, $date_to);
    if (!$recap['ok']) {
        return ['ok' => false, 'message' => $recap['erreur'], 'destinataires' => 0];
    }

    $depot = $recap['depot'];
    $adresses = [];
    foreach ($recap['destinataires'] as $d) {
        if (filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $adresses[] = $d['email'];
        }
    }
    if (empty($adresses)) {
        return ['ok' => false, 'message' => 'Aucun destinataire actif pour ce dépôt.', 'destinataires' => 0];
    }

    $stats = $recap['stats'];
    $periode = 'du ' . format_date_fr($date_from . ' 00:00:00') . ' au ' . format_date_fr($date_to . ' 00:00:00');
    $sujet = 'Chrono Route - Récapitulatif ' . $depot['nom'] . ' - ' . $periode;

    $lignes = [
        'Récapitulatif des trajets',
        '',
        'Dépôt : ' . $depot['nom'],
        'Période : ' . $periode,
        '',
        'Nombre de trajets : ' . (int)$stats['global']['nb'],
        'Temps cumulé : ' . format_duree((int)$stats['global']['total'], false),
        'Durée moyenne : ' . format_duree((int)round($stats['global']['moyenne']), false),
        'Durée médiane : ' . format_duree((int)round($stats['global']['mediane']), false),
        'Minimum : ' . format_duree((int)$stats['global']['min'], false),
        'Maximum : ' . format_duree((int)$stats['global']['max'], false),
        '',
    ];

    if (!empty($stats['conducteurs'])) {
        $lignes[] = 'Par conducteur :';
        foreach ($stats['conducteurs'] as $c) {
            $lignes[] = '- ' . $c['conducteur'] . ' : ' . (int)$c['nb'] . ' trajet(s), moyenne '
                . format_duree((int)round($c['moyenne']), false);
        }
        $lignes[] = '';
    }

    if (!empty($stats['trajets'])) {
        $lignes[] = 'Par trajet :';
        foreach ($stats['trajets'] as $t) {
            $lignes[] = '- ' . $t['trajet'] . ' : ' . (int)$t['nb'] . ' mesure(s), moyenne '
                . format_duree((int)round($t['moyenne']), false);
        }
        $lignes[] = '';
    }

    if ($avec_csv) {
        $lignes[] = 'Le détail des trajets est joint en CSV.';
    }
    $lignes[] = 'Envoyé automatiquement par Chrono Route.';
    $texte = implode("\r\n", $lignes);

    $csv = $avec_csv ? construire_csv_trajets($recap['lignes']) : '';
    $nom_fichier = 'recap-depot-' . $depot_id . '-' . $date_from . '-' . $date_to . '.csv';
    $mode = defined('MAIL_MODE') ? MAIL_MODE : 'mail';

    if ($mode === 'log') {
        $journal = defined('MAIL_LOG') ? MAIL_LOG : sys_get_temp_dir() . '/chrono-mail.log';
        $bloc = '=== ' . date('Y-m-d H:i:s') . " ===\r\n"
            . 'À : ' . implode(', ', $adresses) . "\r\n"
            . 'Sujet : ' . $sujet . "\r\n\r\n" . $texte . "\r\n"
            . ($avec_csv ? "\r\n[CSV joint : " . $nom_fichier . ' (' . strlen($csv) . " octets)]\r\n" : '')
            . "\r\n";
        @file_put_contents($journal, $bloc, FILE_APPEND);
        return ['ok' => true, 'message' => 'Récapitulatif écrit dans le journal (mode test).',
                'destinataires' => count($adresses)];
    }

    $expediteur = defined('MAIL_FROM') ? MAIL_FROM : 'no-reply@localhost';
    $nom_expediteur = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Chrono Route';
    $boundary = '=_chrono_' . bin2hex(random_bytes(8));
    $entetes = [
        'From: ' . mb_encode_mimeheader($nom_expediteur, 'UTF-8') . ' <' . $expediteur . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
        'X-Mailer: Chrono Route',
    ];
    $corps = '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $texte . "\r\n";
    if ($avec_csv) {
        $corps .= '--' . $boundary . "\r\n"
            . 'Content-Type: text/csv; charset=UTF-8; name="' . $nom_fichier . "\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . 'Content-Disposition: attachment; filename="' . $nom_fichier . "\"\r\n\r\n"
            . chunk_split(base64_encode($csv), 76, "\r\n")
            . "\r\n";
    }
    $corps .= '--' . $boundary . "--\r\n";

    $ok = function_exists('mail') && @mail(
        implode(', ', $adresses),
        mb_encode_mimeheader($sujet, 'UTF-8'),
        $corps,
        implode("\r\n", $entetes)
    );

    return [
        'ok' => $ok,
        'message' => $ok
            ? 'Récapitulatif envoyé à ' . count($adresses) . ' destinataire(s).'
            : 'L\'envoi du récapitulatif a échoué.',
        'destinataires' => count($adresses),
    ];
}

// ------------------------------------------------------------
// Statistiques
// ------------------------------------------------------------

function mediane(array $valeurs): float {
    $n = count($valeurs);
    if ($n === 0) {
        return 0.0;
    }
    sort($valeurs);
    $milieu = intdiv($n, 2);
    if ($n % 2 === 1) {
        return (float)$valeurs[$milieu];
    }
    return ($valeurs[$milieu - 1] + $valeurs[$milieu]) / 2;
}

// Filtres : depot_id, route_id, user_id, date_from, date_to (Y-m-d)
function statistiques(array $filtres): array {
    $where = ['t.deleted_at IS NULL'];
    $params = [];
    if (!empty($filtres['depot_id'])) {
        $where[] = 'd.id = :depot';
        $params[':depot'] = (int)$filtres['depot_id'];
    }
    if (!empty($filtres['route_id'])) {
        $where[] = 'r.id = :route';
        $params[':route'] = (int)$filtres['route_id'];
    }
    if (!empty($filtres['user_id'])) {
        $where[] = 'u.id = :user';
        $params[':user'] = (int)$filtres['user_id'];
    }
    if (!empty($filtres['date_from'])) {
        $where[] = 't.started_at >= :du';
        $params[':du'] = $filtres['date_from'] . ' 00:00:00';
    }
    if (!empty($filtres['date_to'])) {
        $where[] = 't.started_at <= :au';
        $params[':au'] = $filtres['date_to'] . ' 23:59:59';
    }
    $sql = 'SELECT t.route_id, t.duration_s, t.started_at, t.mail_status,
                   r.libelle AS trajet, u.id AS user_id, u.prenom AS conducteur,
                   d.id AS depot_id, d.nom AS depot_nom
            FROM trips t
            JOIN routes r ON r.id = t.route_id
            JOIN users u ON u.id = t.user_id
            JOIN depots d ON d.id = r.depot_id';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY t.started_at DESC';
    $st = db()->prepare($sql);
    $st->execute($params);
    $lignes = $st->fetchAll();

    $global = ['nb' => count($lignes), 'total' => 0, 'moyenne' => 0.0,
               'mediane' => 0.0, 'min' => 0, 'max' => 0];
    $par_trajet = [];
    $par_conducteur = [];
    $durees = [];

    foreach ($lignes as $l) {
        $duree = (int)$l['duration_s'];
        $durees[] = $duree;
        $global['total'] += $duree;

        $cle = (int)$l['route_id'];
        if (!isset($par_trajet[$cle])) {
            $par_trajet[$cle] = ['trajet' => $l['trajet'], 'depot' => $l['depot_nom'],
                                 'durees' => []];
        }
        $par_trajet[$cle]['durees'][] = $duree;

        $clec = (int)$l['user_id'];
        if (!isset($par_conducteur[$clec])) {
            $par_conducteur[$clec] = ['conducteur' => $l['conducteur'], 'durees' => []];
        }
        $par_conducteur[$clec]['durees'][] = $duree;
    }

    if ($global['nb'] > 0) {
        $global['moyenne'] = $global['total'] / $global['nb'];
        $global['mediane'] = mediane($durees);
        $global['min'] = min($durees);
        $global['max'] = max($durees);
    }

    $resume = function (array $d) {
        $nb = count($d);
        return [
            'nb' => $nb,
            'moyenne' => $nb ? array_sum($d) / $nb : 0.0,
            'mediane' => mediane($d),
            'min' => $nb ? min($d) : 0,
            'max' => $nb ? max($d) : 0,
        ];
    };

    $trajets = [];
    foreach ($par_trajet as $ligne) {
        $trajets[] = array_merge(
            ['trajet' => $ligne['trajet'], 'depot' => $ligne['depot']],
            $resume($ligne['durees'])
        );
    }
    usort($trajets, function ($a, $b) { return $b['nb'] <=> $a['nb']; });

    $conducteurs = [];
    foreach ($par_conducteur as $ligne) {
        $conducteurs[] = array_merge(
            ['conducteur' => $ligne['conducteur']],
            $resume($ligne['durees'])
        );
    }
    usort($conducteurs, function ($a, $b) { return $b['nb'] <=> $a['nb']; });

    return ['global' => $global, 'trajets' => $trajets,
            'conducteurs' => $conducteurs, 'lignes' => $lignes];
}
