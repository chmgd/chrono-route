<?php
// Entête commune de l'espace responsable de dépôt.
// Attend : $titre, $page, $user.
$nav = [
    'index.php' => 'Tableau de bord',
    'trajets.php' => 'Trajets',
    'depot.php' => 'Dépôt',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($titre) ?> - Chrono Route</title>
<link rel="manifest" href="../manifest.json">
<link rel="apple-touch-icon" href="../assets/icon-192.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<header>
  <div class="brand">Chrono Route <span class="who">responsable</span></div>
  <div class="header-actions">
    <span class="who"><?= h($user['prenom']) ?></span>
    <a class="logout" href="../deconnexion.php">Déconnexion</a>
  </div>
</header>
<nav class="admin-nav">
  <?php foreach ($nav as $fichier => $label): ?>
    <a href="<?= h($fichier) ?>" class="<?= $page === $fichier ? 'on' : '' ?>"><?= h($label) ?></a>
  <?php endforeach; ?>
</nav>
<main class="page">
