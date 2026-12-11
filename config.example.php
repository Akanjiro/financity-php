<?php
/* =========================================================
   Financity — config.example.php
   Copie ce fichier en "config.php" puis remplis-le.
   config.php n'est PAS envoyé sur Git (voir .gitignore) :
   il contient tes mots de passe.
   ========================================================= */

// ---------- Base de données MySQL ----------
// MAMP / MAMP PRO (Mac) : localhost (passe par le socket MySQL de MAMP), root / root
// XAMPP (Windows) : localhost, port 3306, root / (vide)
define('DB_HOST', 'localhost');
define('DB_PORT', 3306); // ignoré avec localhost ; utile seulement avec 127.0.0.1 (MAMP : 8889)
define('DB_USER', 'root');
define('DB_PASS', 'root');
define('DB_NAME', 'financity_php'); // créée automatiquement par install.php

// ---------- Envoi de mails (SMTP) ----------
// Exemple Gmail : smtp.gmail.com, port 587, 'tls',
// SMTP_USER = ton adresse, SMTP_PASS = un "mot de passe d'application".
// Laisse SMTP_HOST vide pour désactiver l'envoi (le site marche quand même).
define('SMTP_HOST', '');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls');     // 'tls' (port 587), 'ssl' (port 465) ou '' (aucun)
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('MAIL_FROM', 'no-reply@financity.local');
define('MAIL_FROM_NAME', 'Financity');

// Adresse du site, pour le lien "mot de passe oublié" envoyé par mail.
// Laisse vide : elle est trouvée toute seule (ex : http://localhost:8888/financity-php/).
define('SITE_URL', '');

// ---------- Divers ----------
// true pendant le développement pour voir les erreurs détaillées, false en ligne
define('DEBUG', false);
