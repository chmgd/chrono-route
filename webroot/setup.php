<?php
// Premier lancement : création du compte administrateur.
// Accessible uniquement tant qu'aucun compte n'existe.
require_once __DIR__ . '/includes/db.php';

start_session();

$nbComptes = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($nbComptes > 0) {
    header('Location: login.php');
    exit;
}

$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $prenom = trim($_POST['prenom'] ?? '');
    $identifiant = trim($_POST['identifiant'] ?? '');
    $code = trim($_POST['code'] ?? '');
    $code2 = trim($_POST['code2'] ?? '');

    if ($prenom === '') {
        $erreur = 'Le prénom est obligatoire.';
    } elseif (!identifiant_valide($identifiant)) {
        $erreur = 'L\'identifiant doit contenir exactement 5 chiffres.';
    } elseif (!code_valide($code)) {
        $erreur = 'Le code doit contenir exactement 6 chiffres.';
    } elseif ($code !== $code2) {
        $erreur = 'Les deux codes ne correspondent pas.';
    } else {
        $st = db()->prepare(
            "INSERT INTO users (identifiant, code_hash, prenom, role) VALUES (:i, :c, :p, 'admin')"
        );
        $st->execute([
            ':i' => $identifiant,
            ':c' => password_hash($code, PASSWORD_DEFAULT),
            ':p' => $prenom,
        ]);
        header('Location: login.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Première configuration - Chrono Route</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card" style="max-width:460px;">
  <h1>Première configuration</h1>
  <p class="sub">Créez le compte administrateur de Chrono Route. À faire une seule fois.</p>

  <?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    <label>Prénom
      <input type="text" name="prenom" required maxlength="100" value="<?= h($_POST['prenom'] ?? 'Christophe') ?>">
    </label>
    <label>Identifiant Keolis (5 chiffres)
      <input type="text" name="identifiant" required inputmode="numeric" pattern="[0-9]{5}"
             maxlength="5" value="<?= h($_POST['identifiant'] ?? '') ?>" placeholder="00000">
    </label>
    <label>Code personnel (6 chiffres)
      <input type="password" name="code" required inputmode="numeric" pattern="[0-9]{6}"
             maxlength="6" autocomplete="new-password" placeholder="000000">
    </label>
    <label>Confirmer le code
      <input type="password" name="code2" required inputmode="numeric" pattern="[0-9]{6}"
             maxlength="6" autocomplete="new-password" placeholder="000000">
    </label>
    <button class="btn primary" type="submit">Créer le compte</button>
  </form>

  <p class="footnote">Notez le code dans votre coffre Bitwarden : il n'est jamais affiché ni envoyé.</p>
</main>
</body>
</html>
