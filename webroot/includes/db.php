<?php
// Connexion à la base MySQL et fonctions communes.
// config.php est placé HORS du webroot (sécurité).
date_default_timezone_set('Europe/Paris');

// Le fichier de configuration vit hors du webroot. Deux emplacements possibles
// selon que l'appli est déployée dans un sous-dossier ou à la racine du sous-domaine.
$config_trouvee = false;
foreach ([
    __DIR__ . '/../../../config-chrono/config.php',
    __DIR__ . '/../../config-chrono/config.php',
] as $config_candidat) {
    if (is_file($config_candidat)) {
        require_once $config_candidat;
        if (!defined('CONFIG_PATH')) {
            define('CONFIG_PATH', $config_candidat);
        }
        $config_trouvee = true;
        break;
    }
}
if (!$config_trouvee) {
    http_response_code(500);
    exit('Configuration de l\'application introuvable.');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

// Échappement HTML court
function h($valeur): string {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}

// Vérifie l'interrupteur global d'urgence
function site_ouvert(): bool {
    $st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
    $st->execute([':c' => 'site_ouvert']);
    $v = $st->fetchColumn();
    return $v === null || $v === '1';
}

// Démarre la session utilisateur
function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('CHRONO_SESS');
        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 60, // 60 jours
            'path' => '/',
            'secure' => defined('SESSION_SECURE') ? SESSION_SECURE : true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// Récupère l'utilisateur connecté (via token de session en DB), ou null
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['token'])) {
        return null;
    }
    $hash = hash('sha256', $_SESSION['token']);
    $st = db()->prepare(
        'SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id
         WHERE s.token_hash = :t AND s.expires_at > NOW() AND u.active = 1'
    );
    $st->execute([':t' => $hash]);
    $user = $st->fetch();
    if ($user === false) {
        unset($_SESSION['token']);
        return null;
    }
    return $user;
}

// Crée une session de connexion pour un utilisateur
function connecter_utilisateur(array $user): void {
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $exp = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 60);
    $st = db()->prepare(
        'INSERT INTO sessions (user_id, token_hash, expires_at) VALUES (:u, :h, :e)'
    );
    $st->execute([':u' => $user['id'], ':h' => $hash, ':e' => $exp]);
    $_SESSION['token'] = $token;
    session_regenerate_id(true);
}

// Ferme la session courante
function deconnecter_utilisateur(): void {
    start_session();
    if (!empty($_SESSION['token'])) {
        $hash = hash('sha256', $_SESSION['token']);
        $st = db()->prepare('DELETE FROM sessions WHERE token_hash = :t');
        $st->execute([':t' => $hash]);
    }
    $_SESSION = [];
    session_destroy();
}

// ============================================================
// Protection CSRF : un jeton unique par session, exigé sur tout POST
// ============================================================

function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

// À appeler en début de traitement de chaque POST.
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $sent = $_POST['csrf_token'] ?? '';
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Session expirée ou requête invalide. Rechargez la page et réessayez.');
    }
}

// ============================================================
// Anti force-brute : verrouillage après 5 échecs sur 15 minutes (par IP)
// ============================================================

function identifiant_valide(string $valeur): bool {
    return preg_match('/^\d{5}$/', $valeur) === 1;
}

function code_valide(string $valeur): bool {
    return preg_match('/^\d{6}$/', $valeur) === 1;
}

function tenter_login_verrouille(string $ip): bool {
    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip = :i AND success = 0 AND attempted_at > NOW() - INTERVAL 15 MINUTE'
    );
    $st->execute([':i' => $ip]);
    return (int)$st->fetchColumn() >= 5;
}

// Verrouillage par compte : 10 échecs sur 15 minutes, même si l'IP change.
function tenter_login_verrouille_identifiant(string $identifiant): bool {
    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE identifiant = :id AND success = 0 AND attempted_at > NOW() - INTERVAL 15 MINUTE'
    );
    $st->execute([':id' => $identifiant]);
    return (int)$st->fetchColumn() >= 10;
}

function enregistrer_tentative(string $identifiant, string $ip, bool $success): void {
    $st = db()->prepare('INSERT INTO login_attempts (identifiant, ip, success) VALUES (:i,:ip,:s)');
    $st->execute([':i' => $identifiant, ':ip' => $ip, ':s' => $success ? 1 : 0]);
}

function nettoyer_tentatives(string $ip, string $identifiant): void {
    $st = db()->prepare('DELETE FROM login_attempts WHERE ip = :ip OR identifiant = :id');
    $st->execute([':ip' => $ip, ':id' => $identifiant]);
}

function adresse_ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

// ============================================================
// Contrôle d'accès
// ============================================================

// Page d'accueil selon le rôle, depuis la racine du site.
function accueil_role(string $role): string {
    if ($role === 'admin') {
        return 'admin/index.php';
    }
    if ($role === 'responsable') {
        return 'responsable/index.php';
    }
    return 'index.php';
}

function exiger_admin(): array {
    $u = current_user();
    if ($u === null) {
        header('Location: ../login.php');
        exit;
    }
    if ($u['role'] !== 'admin') {
        header('Location: ' . ($u['role'] === 'responsable' ? '../responsable/index.php' : '../index.php'));
        exit;
    }
    return $u;
}

function exiger_responsable(): array {
    $u = current_user();
    if ($u === null) {
        header('Location: ../login.php');
        exit;
    }
    if ($u['role'] !== 'responsable') {
        header('Location: ' . ($u['role'] === 'admin' ? '../admin/index.php' : '../index.php'));
        exit;
    }
    return $u;
}

// Écran chrono : accessible aux conducteurs et aux admins qui conduisent.
function exiger_utilisateur_chrono(): array {
    $u = current_user();
    if ($u === null) {
        header('Location: login.php');
        exit;
    }
    if ($u['role'] === 'responsable') {
        header('Location: responsable/index.php');
        exit;
    }
    return $u;
}
