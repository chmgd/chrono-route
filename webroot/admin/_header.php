<?php
// Entête commune des pages d'administration.
// Attend : $titre (chaîne), $page (nom de fichier pour l'onglet actif), $user.
$nav = [
    'index.php' => 'Tableau de bord',
    'depots.php' => 'Dépôts',
    'conducteurs.php' => 'Conducteurs',
    'responsables.php' => 'Responsables',
    'points.php' => 'Points',
    'trajets.php' => 'Trajets',
    'trajets-effectues.php' => 'Trajets effectués',
    'destinataires.php' => 'Destinataires',
    'statistiques.php' => 'Statistiques',
    'recap.php' => 'Récapitulatif',
    'technique.php' => 'Technique',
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
  <div class="brand">Chrono Route <span class="who">administration</span></div>
  <div class="header-actions">
    <a class="logout" href="../index.php">Écran conducteur</a>
    <a class="logout" href="mon-compte.php">Mon compte</a>
    <a class="logout" href="installer.php">Installer l'appli</a>
    <a class="logout" href="../deconnexion.php">Déconnexion</a>
  </div>
</header>
<nav class="admin-nav">
  <?php foreach ($nav as $fichier => $label): ?>
    <a href="<?= h($fichier) ?>" class="<?= $page === $fichier ? 'on' : '' ?>"><?= h($label) ?></a>
  <?php endforeach; ?>
</nav>
<main class="page">
