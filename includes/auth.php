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
            $user = db_one('SELECT id, username, email, role, created_at FROM users WHERE id = ?', 'i', [$_SESSION['user_id']]);
            if (!$user) {
                unset($_SESSION['user_id']); // compte supprimé entre-temps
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

function login_user($user_id)
{
    session_regenerate_id(true); // nouvel identifiant de session : évite le vol de session
    $_SESSION['user_id'] = (int) $user_id;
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
// 5 échecs pour un même email, ou 20 depuis une même adresse IP, en 15 minutes = blocage 15 minutes.
const LOGIN_MAX_EMAIL = 5;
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
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) db_one("SHOW TABLES LIKE 'login_attempts'");
    }
    return $ready;
}

function login_blocked($email)
{
    if (!login_limit_ready()) {
        return false;
    }
    $row = db_one('SELECT
            SUM(email = ?) AS by_email,
            SUM(ip = ?) AS by_ip
        FROM login_attempts
        WHERE attempted_at > NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE AND (email = ? OR ip = ?)',
        'ssss', [$email, client_ip(), $email, client_ip()]);
    return (int) $row['by_email'] >= LOGIN_MAX_EMAIL || (int) $row['by_ip'] >= LOGIN_MAX_IP;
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

function login_succeeded($email)
{
    if (!login_limit_ready()) {
        return;
    }
    db_exec('DELETE FROM login_attempts WHERE email = ?', 's', [$email]);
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
