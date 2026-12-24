<?php
/* =========================================================
   Financity — includes/mail.php
   Envoi de mail automatique via SMTP, écrit à la main
   (sans librairie) : on ouvre une connexion au serveur SMTP
   et on lui envoie les commandes du protocole une par une.
   EHLO -> STARTTLS -> AUTH LOGIN -> MAIL FROM -> RCPT TO -> DATA -> QUIT
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/functions.php';

// Lit la réponse du serveur (elle peut tenir sur plusieurs lignes)
// et vérifie que le code (ex : 250) est celui attendu.
function smtp_expect($socket, $code)
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (stream_get_meta_data($socket)['timed_out']) {
            break;
        }
        // "250-..." = il reste des lignes, "250 ..." = dernière ligne
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }
    if ((int) substr($response, 0, 3) !== $code) {
        error_log('[Financity] SMTP : attendu ' . $code . ', reçu : ' . trim($response));
        return false;
    }
    return true;
}

function smtp_command($socket, $command, $code)
{
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $code);
}

/*
  Envoie un mail texte. Renvoie true si le serveur l'a accepté.
  En cas de problème, on renvoie false sans bloquer le site.
*/
function send_mail($to, $subject, $body)
{
    if (SMTP_HOST === '') {
        error_log('[Financity] Mail non envoyé (SMTP non configuré) à ' . $to . ' : ' . $subject);
        return false;
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $host = (SMTP_SECURE === 'ssl' ? 'ssl://' : '') . SMTP_HOST;
    // 5 s maximum pour se connecter, puis 5 s maximum par réponse du serveur :
    // si le SMTP répond mal, l'inscription n'attend pas une minute
    $socket = @fsockopen($host, SMTP_PORT, $errno, $errstr, 5);
    if (!$socket) {
        error_log("[Financity] SMTP : connexion impossible ($errstr)");
        return false;
    }
    stream_set_timeout($socket, 5);

    $me = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $ok = smtp_expect($socket, 220) && smtp_command($socket, "EHLO $me", 250);

    // passage en connexion chiffrée
    if ($ok && SMTP_SECURE === 'tls') {
        $ok = smtp_command($socket, 'STARTTLS', 220)
            && stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
            && smtp_command($socket, "EHLO $me", 250);
    }

    // identification
    if ($ok && SMTP_USER !== '') {
        $ok = smtp_command($socket, 'AUTH LOGIN', 334)
            && smtp_command($socket, base64_encode(SMTP_USER), 334)
            && smtp_command($socket, base64_encode(SMTP_PASS), 235);
    }

    $ok = $ok
        && smtp_command($socket, 'MAIL FROM:<' . MAIL_FROM . '>', 250)
        && smtp_command($socket, 'RCPT TO:<' . $to . '>', 250)
        && smtp_command($socket, 'DATA', 354);

    if ($ok) {
        // les accents dans le sujet et le nom doivent être encodés
        $headers = [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode(MAIL_FROM_NAME) . '?= <' . MAIL_FROM . '>',
            'To: <' . $to . '>',
            // sujet long (titre d'un signalement) : coupé en plusieurs morceaux encodés, comme le veut la norme
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n"),
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $me . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        // texte encodé en base64, en lignes de 76 caractères : pas de ligne trop longue
        // (un signalement d'un seul paragraphe peut dépasser la limite de 998 caractères par ligne)
        // et jamais de ligne commençant par "." (qui signale la fin du mail au serveur)
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = chunk_split(base64_encode(str_replace("\n", "\r\n", $body)), 76, "\r\n");

        fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . $body . ".\r\n");
        $ok = smtp_expect($socket, 250);
    }

    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return $ok;
}

// ---------- Mails automatiques du site ----------

function mail_welcome($user)
{
    $body = "Bonjour {$user['username']},\n\n"
          . "Ton compte Financity est créé. Tu peux dès maintenant ajouter tes revenus, "
          . "tes dépenses et tes opérations mensuelles (loyer, bourse, abonnements...).\n\n"
          . "Bonne gestion !\n"
          . "L'équipe Financity";
    return send_mail($user['email'], 'Bienvenue sur Financity 💸', $body);
}

// Lien de réinitialisation du mot de passe (valable 1 heure, une seule fois)
function mail_reset($user, $link)
{
    $body = "Bonjour {$user['username']},\n\n"
          . "Tu as demandé à changer ton mot de passe Financity.\n"
          . "Clique sur ce lien (valable 1 heure, une seule fois) :\n\n"
          . $link . "\n\n"
          . "Si ce n'était pas toi, ignore ce mail : ton mot de passe ne change pas.\n\n"
          . "L'équipe Financity";
    return send_mail($user['email'], 'Réinitialiser ton mot de passe Financity', $body);
}

// Prévient que le mot de passe vient de changer (si ce n'était pas lui, il le saura)
function mail_password_changed($user)
{
    $body = "Bonjour {$user['username']},\n\n"
          . "Le mot de passe de ton compte Financity vient d'être modifié.\n"
          . "Si ce n'était pas toi, utilise « Mot de passe oublié » sur la page de connexion pour le changer tout de suite.\n\n"
          . "L'équipe Financity";
    return send_mail($user['email'], 'Ton mot de passe Financity a été modifié', $body);
}

// Envoyé à l'ANCIENNE adresse : si le compte a été volé, son propriétaire le sait
function mail_email_changed($user, $new_email)
{
    // la nouvelle adresse est à moitié cachée : m***@exemple.fr
    $hidden = mb_substr($new_email, 0, 1) . '***' . strrchr($new_email, '@');
    $body = "Bonjour {$user['username']},\n\n"
          . "L'email de ton compte Financity vient d'être remplacé par $hidden.\n"
          . "Si ce n'était pas toi, réponds vite à ce mail.\n\n"
          . "L'équipe Financity";
    return send_mail($user['email'], 'L\'email de ton compte Financity a changé', $body);
}

function mail_goodbye($user)
{
    $body = "Bonjour {$user['username']},\n\n"
          . "Ton compte Financity et toutes tes opérations ont bien été supprimés.\n"
          . "Si ce n'était pas toi, réponds à ce mail.\n\n"
          . "L'équipe Financity";
    return send_mail($user['email'], 'Ton compte Financity a été supprimé', $body);
}

// ---------- Weather report ----------

// Nouveau signalement : envoyé à REPORT_EMAIL (config.php) si elle est remplie,
// sinon à chaque administrateur
function mail_report_new($id, $user, $report)
{
    $body = "Nouveau signalement #$id de {$user['username']} :\n\n"
          . $report['title'] . "\n"
          . str_repeat('-', 40) . "\n"
          . $report['description'] . "\n\n"
          . 'À gérer ici : ' . site_url() . "admin/weather-report.php\n";
    $subject = "⛈️ Weather report #$id : " . $report['title'];
    if (defined('REPORT_EMAIL') && filter_var(REPORT_EMAIL, FILTER_VALIDATE_EMAIL)) {
        send_mail(REPORT_EMAIL, $subject, $body);
        return;
    }
    foreach (db_all("SELECT email FROM users WHERE role = 'admin'") as $admin) {
        send_mail($admin['email'], $subject, $body);
    }
}

// L'admin a répondu ou changé le statut : prévient l'auteur du signalement
function mail_report_update($report, $status_label)
{
    $body = "Bonjour {$report['username']},\n\n"
          . "Ton signalement « {$report['title']} » est maintenant : $status_label.\n\n"
          . ($report['admin_reply'] !== '' ? "Réponse de l'équipe :\n{$report['admin_reply']}\n\n" : '')
          . 'Retrouve tous tes signalements ici : ' . site_url() . "weather-report.php\n\n"
          . "Merci pour ton aide !\nL'équipe Financity";
    return send_mail($report['email'], 'Weather report : ton signalement a été mis à jour', $body);
}
