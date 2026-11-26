<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/chrono.php';

$user = exiger_admin();
$titre = 'Installer l\'appli';
$page = 'installer.php';
require __DIR__ . '/_header.php';
?>
<h1>Installer l'appli</h1>
<p class="sub">Chrono Route s'installe sur le téléphone comme une vraie application.</p>

<div class="form-card">
  <h2>Sur Android (Chrome)</h2>
  <ol class="footnote" style="text-align:left;">
    <li>Ouvrez Chrono Route dans Chrome.</li>
    <li>Touchez les trois points en haut à droite.</li>
    <li>Choisissez « Ajouter à l'écran d'accueil » ou « Installer l'application ».</li>
    <li>Confirmez : l'icône Chrono Route apparaît.</li>
  </ol>

  <h2 style="margin-top:18px;">Sur iPhone (Safari)</h2>
  <ol class="footnote" style="text-align:left;">
    <li>Ouvrez Chrono Route dans Safari.</li>
    <li>Touchez le bouton de partage.</li>
    <li>Choisissez « Sur l'écran d'accueil ».</li>
    <li>Confirmez avec « Ajouter ».</li>
  </ol>

  <p class="footnote">L'appli se met à jour toute seule, sans passer par un store.</p>
  <p class="notice"><strong>Rappel aux conducteurs :</strong> l'application s'utilise à l'arrêt uniquement, jamais en conduisant.</p>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
