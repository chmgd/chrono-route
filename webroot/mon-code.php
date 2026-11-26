<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/chrono.php';

$user = exiger_utilisateur_chrono();

$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $actuel = trim($_POST['code_actuel'] ?? '');
    $nouveau = trim($_POST['code_nouveau'] ?? '');
    $confirme = trim($_POST['code_confirme'] ?? '');

    if (!code_valide($actuel) || !code_valide($nouveau) || !code_valide($confirme)) {
        $erreur = 'Les codes doivent contenir exactement 6 chiffres.';
    } elseif (!password_verify($actuel, $user['code_hash'])) {
        $erreur = 'Le code actuel est incorrect.';
    } elseif ($nouveau !== $confirme) {
        $erreur = 'Les deux nouveaux codes ne correspondent pas.';
    } elseif ($nouveau === $actuel) {
        $erreur = 'Le nouveau code doit être différent de l\'ancien.';
    } else {
        $st = db()->prepare('UPDATE users SET code_hash = :c WHERE id = :id');
        $st->execute([':c' => password_hash($nouveau, PASSWORD_DEFAULT), ':id' => (int)$user['id']]);
        header('Location: mon-code.php?ok=1');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Mon code - Chrono Route</title>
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
    <a class="logout" href="mes-trajets.php">Mes trajets</a>
    <a class="logout" href="deconnexion.php">Déconnexion</a>
  </div>
</header>

<main class="page">
  <h1>Mon code</h1>
  <p class="sub">Identifiant <?= h($user['identifiant']) ?>. Le code est attribué par l'administrateur et peut être changé ici.</p>

  <?php if (isset($_GET['ok'])): ?><p class="ok">Code modifié.</p><?php endif; ?>
  <?php if ($erreur): ?><p class="err"><?= h($erreur) ?></p><?php endif; ?>

  <div class="form-card">
    <form method="post">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label>Code actuel (6 chiffres)
          <input type="password" name="code_actuel" required inputmode="numeric" pattern="[0-9]{6}"
                 maxlength="6" autocomplete="current-password">
        </label>
        <div></div>
        <label>Nouveau code (6 chiffres)
          <input type="password" name="code_nouveau" required inputmode="numeric" pattern="[0-9]{6}"
                 maxlength="6" autocomplete="new-password">
        </label>
        <label>Confirmer le nouveau code
          <input type="password" name="code_confirme" required inputmode="numeric" pattern="[0-9]{6}"
                 maxlength="6" autocomplete="new-password">
        </label>
      </div>
      <div class="form-actions">
        <button class="btn primary small" type="submit">Changer le code</button>
      </div>
    </form>
  </div>

  <p class="notice"><strong>Utilisation à l'arrêt uniquement.</strong> Ne manipulez jamais l'application en conduisant.</p>
</main>
</body>
</html>
