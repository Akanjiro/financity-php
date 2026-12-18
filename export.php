<?php
/* =========================================================
   Financity — export.php
   « Exporter mes données » : télécharge toutes les opérations
   du compte connecté dans un fichier CSV (Excel, Numbers...).
   Ce fichier se réimporte tel quel dans importer.php : c'est
   aussi la sauvegarde du site (voir includes/backup.php).
   RGPD : droit d'accès et à la portabilité des données.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/backup.php';

$user = require_login();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="financity-' . $user['username'] . '-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');
echo backup_csv((int) $user['id']);
