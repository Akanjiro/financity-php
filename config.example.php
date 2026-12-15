<?php
/* =========================================================
   Financity — config.example.php
   Copie ce fichier en "config.php" puis remplis-le.
   config.php n'est PAS envoyé sur Git (voir .gitignore) :
   il contient tes mots de passe.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

// ---------- Base de données MySQL ----------
// MAMP / MAMP PRO (Mac) : localhost (passe par le socket MySQL de MAMP), root / root
// XAMPP (Windows) : localhost, port 3306, root / (vide)
// AlwaysData (en ligne) : DB_HOST 'mysql-TONCOMPTE.alwaysdata.net', DB_USER 'TONCOMPTE'
//   (ou l'utilisateur créé dans le panneau), DB_NAME 'TONCOMPTE_financity' (base créée dans le panneau)
define('DB_HOST', 'localhost');
define('DB_PORT', 3306); // ignoré avec localhost ; utile seulement avec 127.0.0.1 (MAMP : 8889)
define('DB_USER', 'root');
define('DB_PASS', 'root');
define('DB_NAME', 'financity_php'); // créée automatiquement par install.php

// ---------- Envoi de mails (SMTP) ----------
// Exemple Gmail : smtp.gmail.com, port 587, 'tls',
// SMTP_USER = ton adresse, SMTP_PASS = un "mot de passe d'application".
// Exemple Brevo (conseillé en ligne, 300 mails/jour gratuits) : smtp-relay.brevo.com, port 587, 'tls',
// SMTP_USER et SMTP_PASS = l'identifiant et la clé SMTP de Brevo (menu SMTP & API),
// MAIL_FROM = une adresse validée dans Brevo (Expéditeurs).
// Laisse SMTP_HOST vide pour désactiver l'envoi (le site marche quand même).
define('SMTP_HOST', '');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls');     // 'tls' (port 587), 'ssl' (port 465) ou '' (aucun)
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('MAIL_FROM', 'no-reply@financity.local');
define('MAIL_FROM_NAME', 'Financity');

// Adresse qui reçoit les nouveaux signalements du Weather report.
// Laisse '' pour les envoyer aux comptes administrateurs.
define('REPORT_EMAIL', '');

// Adresse du site, pour le lien "mot de passe oublié" envoyé par mail.
// Laisse vide : elle est trouvée toute seule (ex : http://localhost:8888/financity-php/).
// En ligne, mets-la en entier : 'https://TONCOMPTE.alwaysdata.net/'
define('SITE_URL', '');

// ---------- Page "Confidentialité et mentions légales" ----------
// Obligatoire en France dès que le site est en ligne : qui publie le site et comment le contacter.
define('EDITEUR_NOM', 'Ton prénom et ton nom');
define('CONTACT_EMAIL', 'ton.adresse@exemple.fr');
define('HEBERGEUR', 'SARL alwaysdata, 91 rue du Faubourg Saint-Honoré, 75008 Paris, +33 1 84 16 23 49');

// ---------- Divers ----------
// true pendant le développement pour voir les erreurs détaillées, false en ligne
define('DEBUG', false);
