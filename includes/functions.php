<?php
/* =========================================================
   Financity — includes/functions.php
   Outils utilisés sur toutes les pages :
   session, en-têtes de sécurité, CSRF, échappement,
   cookies de préférences, dates, catégories et étiquettes.
   ========================================================= */

require_once __DIR__ . '/db.php';

// ---------- En-têtes de sécurité ----------
// - DENY : le site ne peut pas être affiché dans une iframe d'un autre site (clickjacking)
// - nosniff : le navigateur ne devine pas le type d'un fichier
// - same-origin : l'adresse des pages n'est pas envoyée aux autres sites
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

// ---------- Session ----------
// Le cookie de session n'est pas lisible en JavaScript (httponly)
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// ---------- Affichage ----------
// À utiliser pour TOUT texte affiché : empêche l'injection de HTML / JS (XSS)
function e($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// 1234.5 -> "1 234,50 €"
function euros($amount)
{
    return number_format((float) $amount, 2, ',', ' ') . ' €';
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

// Petit message affiché une seule fois sur la page suivante
function flash($message, $type = 'ok')
{
    $_SESSION['flash'][] = ['message' => $message, 'type' => $type];
}

function get_flashes()
{
    $list = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $list;
}

// ---------- Protection CSRF ----------
// Chaque formulaire envoie un jeton secret : un autre site ne peut pas
// faire soumettre un formulaire à notre place.
function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
        || !isset($_POST['csrf'])
        || !hash_equals(csrf_token(), (string) $_POST['csrf'])) {
        http_response_code(400);
        exit('Requête invalide (formulaire expiré). Recharge la page et réessaie.');
    }
}

// ---------- Cookies de préférences ----------
// Liste des cookies du site, leurs valeurs possibles et leur valeur par défaut.
// Un cookie avec une valeur inconnue est ignoré (on ne fait jamais confiance au navigateur).
function pref_list()
{
    return [
        'fin_theme'   => ['label' => 'Thème', 'values' => ['dark', 'light'], 'default' => 'dark'],
        'fin_discret' => ['label' => 'Mode discret', 'values' => ['0', '1'], 'default' => '0'],
        'fin_vue'     => ['label' => 'Vue par défaut', 'values' => ['jour', 'mois', 'annee'], 'default' => 'mois'],
        'fin_email'   => ['label' => 'Dernier email de connexion', 'values' => null, 'default' => ''],
    ];
}

function pref($name)
{
    $list = pref_list();
    $value = $_COOKIE[$name] ?? null;
    if ($value === null) {
        return $list[$name]['default'];
    }
    if ($list[$name]['values'] !== null && !in_array($value, $list[$name]['values'], true)) {
        return $list[$name]['default'];
    }
    return $value;
}

// Ajout ou modification d'un cookie (gardé 1 an).
// Thème, mode discret et vue sont aussi changés par script.js (boutons du tableau de bord),
// donc lisibles en JavaScript ; l'email, lui, ne l'est pas (httponly).
function set_pref($name, $value)
{
    setcookie($name, $value, [
        'expires' => time() + 365 * 24 * 3600,
        'path' => '/',
        'httponly' => $name === 'fin_email',
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$name] = $value;
}

// Suppression : on renvoie le cookie avec une date déjà passée
function delete_pref($name)
{
    setcookie($name, '', ['expires' => time() - 3600, 'path' => '/', 'samesite' => 'Lax']);
    unset($_COOKIE[$name]);
}

// Adresse de retour après une action : seulement une page du site (pas de redirection vers l'extérieur)
function safe_return($url, $default = 'index.php')
{
    if (is_string($url) && preg_match('#^(admin/)?[a-z_]+\.php(\?[A-Za-z0-9_=&%.+\-]*)?$#', $url)) {
        return $url;
    }
    return $default;
}

// ---------- Dates ----------
function month_name($m)
{
    $names = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
              'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $names[$m - 1];
}

// "2026-12-10" valide ?
function valid_date($date)
{
    if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

// "10 décembre 2026"
function date_fr($date)
{
    $t = strtotime($date);
    return date('j', $t) . ' ' . month_name((int) date('n', $t)) . ' ' . date('Y', $t);
}

// ---------- Catégories et étiquettes ----------
function get_categories()
{
    return db_all('SELECT * FROM categories ORDER BY type DESC, position, name');
}

function get_tags()
{
    return db_all('SELECT * FROM tags ORDER BY name');
}
