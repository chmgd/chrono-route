<?php
require_once __DIR__ . '/includes/db.php';

start_session();
if (current_user() !== null) {
    $u = current_user();
    header('Location: ' . ($u['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
    exit;
}

$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $identifiant = trim($_POST['identifiant'] ?? '');
    $code = trim($_POST['code'] ?? '');
    $ip = adresse_ip();

    if (!identifiant_valide($identifiant) || !code_valide($code)) {
        $erreur = 'Identifiant ou code incorrect.';
    } elseif (tenter_login_verrouille($ip) || tenter_login_verrouille_identifiant($identifiant)) {
        $erreur = 'Trop de tentatives échouées. Réessayez dans 15 minutes.';
    } else {
        $st = db()->prepare('SELECT * FROM users WHERE identifiant = :i AND active = 1');
        $st->execute([':i' => $identifiant]);
        $user = $st->fetch();

        if ($user && password_verify($code, $user['code_hash'])) {
            connecter_utilisateur($user);
            nettoyer_tentatives($ip, $identifiant);
            header('Location: ' . ($user['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
            exit;
        }
        enregistrer_tentative($identifiant, $ip, false);
        $erreur = 'Identifiant ou code incorrect.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Connexion - Chrono Route</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Chrono Route</h1>
  <p class="sub">Identifiant Keolis et code personnel.</p>

  <?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    <label>Identifiant (5 chiffres)
      <input type="text" name="identifiant" required inputmode="numeric" pattern="[0-9]{5}"
             maxlength="5" autocomplete="username" placeholder="00000">
    </label>
    <label>Code personnel (6 chiffres)
      <input type="password" name="code" required inputmode="numeric" pattern="[0-9]{6}"
             maxlength="6" autocomplete="current-password" placeholder="000000">
    </label>
    <button class="btn primary" type="submit">Se connecter</button>
  </form>

  <p class="footnote">Les comptes sont créés par l'administrateur. Application à utiliser à l'arrêt, jamais en conduisant.</p>
</main>
</body>
</html>
