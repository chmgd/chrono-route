<?php
require_once __DIR__ . '/includes/db.php';

deconnecter_utilisateur();
header('Location: login.php');
exit;
