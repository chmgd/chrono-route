<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

header('Content-Type: application/json; charset=utf-8');

function repondre(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    repondre(405, ['ok' => false, 'erreur' => 'Méthode non autorisée.']);
}

$brut = file_get_contents('php://input');
$data = json_decode($brut, true);
if (!is_array($data)) {
    $data = $_POST;
}

$jeton = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf_token'] ?? '');
if ($jeton === '' || !hash_equals(csrf_token(), (string)$jeton)) {
    repondre(403, ['ok' => false, 'erreur' => 'Session expirée. Reconnectez-vous.']);
}

$user = current_user();
if ($user === null) {
    repondre(401, ['ok' => false, 'erreur' => 'Non connecté.']);
}
if (!in_array($user['role'], ['admin', 'conducteur'], true)) {
    repondre(403, ['ok' => false, 'erreur' => 'Compte non autorisé.']);
}

$resultat = enregistrer_trajet($user, $data);
if (!$resultat['ok']) {
    repondre(200, ['ok' => false, 'erreur' => $resultat['erreur']]);
}

repondre(200, [
    'ok' => true,
    'id' => $resultat['id'],
    'mail_status' => $resultat['mail_status'],
]);
