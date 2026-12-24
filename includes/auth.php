<?php
/* =========================================================
   Financity — includes/auth.php
   Comptes utilisateurs : connexion, protection des pages,
   accès réservé aux administrateurs.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/functions.php';

// Utilisateur connecté (relu en base à chaque page : si un admin
// change son rôle ou supprime le compte, c'est pris en compte tout de suite)
function current_user()
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $user = db_one('SELECT id, username, email, role, created_at, password_hash FROM users WHERE id = ?', 'i', [$_SESSION['user_id']]);
            if ($user) {
                // v1.3.0 : si le mot de passe a changé depuis la connexion (sur un autre appareil,
                // ou par « mot de passe oublié »), cette session n'est plus valable
                $print = session_print($user['password_hash']);
                unset($user['password_hash']); // le hash ne sort jamais de cette fonction
                if (!isset($_SESSION['pw'])) {
                    $_SESSION['pw'] = $print; // session ouverte avant la v1.3.0
                } elseif (!hash_equals($_SESSION['pw'], $print)) {
                    $user = null;
                }
            }
            if (!$user) {
                unset($_SESSION['user_id'], $_SESSION['pw']); // compte supprimé ou mot de passe changé entre-temps
            }
        }
    }
    return $user;
}

function is_admin()
{
    $user = current_user();
    return $user && $user['role'] === 'admin';
}

// Empreinte du mot de passe gardée dans la session (jamais le hash lui-même)
function session_print($password_hash)
{
    return substr(hash('sha256', 'session|' . $password_hash), 0, 32);
}

function login_user($user_id)
{
    session_regenerate_id(true); // nouvel identifiant de session : évite le vol de session
    $_SESSION['user_id'] = (int) $user_id;
    $row = db_one('SELECT password_hash FROM users WHERE id = ?', 'i', [$user_id]);
    $_SESSION['pw'] = session_print($row['password_hash'] ?? '');
}

function logout_user()
{
    $_SESSION = [];
    // on efface aussi le cookie de session dans le navigateur
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $p['path'], 'domain' => $p['domain'],
        'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
}

// ---------- Limite d'essais de connexion (contre les attaques par force brute) ----------
// En 15 minutes : 5 échecs pour un même email depuis une même adresse IP, 20 depuis une même adresse IP
// (tous emails confondus), ou 40 pour un même email depuis partout = blocage 15 minutes.
// Avant, 5 échecs suffisaient à bloquer un email partout : n'importe qui pouvait empêcher
// quelqu'un de se connecter en tapant 5 mauvais mots de passe à sa place.
const LOGIN_MAX_EMAIL = 5;
const LOGIN_MAX_EMAIL_PARTOUT = 40;
const LOGIN_MAX_IP = 20;
const LOGIN_WINDOW_MIN = 15;

function client_ip()
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

// La table login_attempts est créée par install.php : si elle manque
// (install.php pas relancé après la mise à jour), on ne bloque rien au lieu de planter.
function login_limit_ready()
{
    return table_ready('login_attempts');
}

function login_blocked($email)
{
    if (!login_limit_ready()) {
        return false;
    }
    $row = db_one("SELECT
            SUM(email = ?) AS by_email,
            SUM(email = ? AND ip = ?) AS by_both,
            SUM(ip = ? AND email NOT LIKE '~%') AS by_ip
        FROM login_attempts
        WHERE attempted_at > NOW() - INTERVAL " . LOGIN_WINDOW_MIN . " MINUTE AND (email = ? OR ip = ?)",
        'ssssss', [$email, $email, client_ip(), client_ip(), $email, client_ip()]);
    return (int) $row['by_both'] >= LOGIN_MAX_EMAIL
        || (int) $row['by_email'] >= LOGIN_MAX_EMAIL_PARTOUT
        || (int) $row['by_ip'] >= LOGIN_MAX_IP;
}

function login_failed($email)
{
    if (!login_limit_ready()) {
        return;
    }
    db_exec('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', 'ss', [mb_substr($email, 0, 190), client_ip()]);
    // ménage : on ne garde pas les vieux essais
    db_exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}

// ---------- Limite pour d'autres actions (v1.3.0) ----------
// Même table que les essais de connexion, avec un nom d'action qui commence par « ~ »
// (ce ne peut pas être un email). Ex : 5 inscriptions par heure depuis une même adresse IP.
function throttle_blocked($action, $max, $minutes)
{
    if (!login_limit_ready()) {
        return false;
    }
    $row = db_one('SELECT COUNT(*) AS n FROM login_attempts
                   WHERE email = ? AND ip = ? AND attempted_at > NOW() - INTERVAL ' . (int) $minutes . ' MINUTE',
        'ss', ['~' . $action, client_ip()]);
    return (int) $row['n'] >= $max;
}

function throttle_hit($action)
{
    if (login_limit_ready()) {
        db_exec('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', 'ss', ['~' . $action, client_ip()]);
    }
}

function login_succeeded($email)
{
    if (!login_limit_ready()) {
        return;
    }
    db_exec('DELETE FROM login_attempts WHERE email = ?', 's', [$email]);
}

// Redemande le mot de passe avant une action sensible (changer d'email ou de mot de passe, supprimer le compte).
// 10 erreurs par heure maximum, comptées par compte : une session laissée ouverte sur un PC partagé
// ne permet pas de deviner le mot de passe. Renvoie '' si c'est bon, sinon le message d'erreur.
function check_current_password($user, $password)
{
    $action = '~verif-' . (int) $user['id'];
    if (login_limit_ready()) {
        $row = db_one('SELECT COUNT(*) AS n FROM login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL 1 HOUR', 's', [$action]);
        if ((int) $row['n'] >= 10) {
            return 'Trop d\'essais ratés. Réessaie dans une heure.';
        }
    }
    $row = db_one('SELECT password_hash FROM users WHERE id = ?', 'i', [$user['id']]);
    if ($row && is_string($password) && password_verify($password, $row['password_hash'])) {
        return '';
    }
    throttle_hit(substr($action, 1));
    return 'Mot de passe actuel incorrect.';
}

// À mettre en haut des pages réservées aux membres
// $root = chemin vers la racine du site ('' ou '../' depuis admin/)
function require_login($root = '')
{
    if (!current_user()) {
        flash('Connecte-toi pour accéder à cette page.', 'error');
        redirect($root . 'connexion.php');
    }
    return current_user();
}

// À mettre en haut des pages d'administration
function require_admin($root = '../')
{
    $user = require_login($root);
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Accès refusé : cette page est réservée aux administrateurs.');
    }
    return $user;
}

// ---------- Mode maintenance ----------
// Pendant une mise à jour, les visiteurs voient la page « Maintenance » (voir includes/maintenance.php)
require_once __DIR__ . '/maintenance.php';
maintenance_gate(current_user());
