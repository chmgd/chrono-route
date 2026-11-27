<?php
// Modèle de configuration pour Chrono Route.
// À copier en config.php dans un dossier config-chrono/ placé à côté du dossier
// public (hors webroot), puis à compléter. Permissions recommandées : 600.
// Ne jamais versionner le fichier config.php réel.

define('DB_HOST', 'localhost');
define('DB_NAME', 'chrono_route');
define('DB_USER', 'chrono_route');
define('DB_PASS', 'MOT_DE_PASSE_ICI');

// Mettre à true en production, derrière HTTPS.
define('SESSION_SECURE', true);

// Envoi des comptes rendus.
// 'mail' utilise la fonction mail() du serveur ; 'log' écrit dans MAIL_LOG (test).
define('MAIL_MODE', 'mail');
define('MAIL_LOG', sys_get_temp_dir() . '/chrono-mail.log');
define('MAIL_FROM', 'no-reply@exemple.fr');
define('MAIL_FROM_NAME', 'Chrono Route');

// Dossier des sauvegardes, affiché dans la page Technique.
define('BACKUP_DIR', '/home/USER/backups/APP');
