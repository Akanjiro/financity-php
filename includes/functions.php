<?php
/* =========================================================
   Financity — includes/functions.php
   Outils utilisés sur toutes les pages :
   session, en-têtes de sécurité, CSRF, échappement,
   cookies de préférences, dates, catégories et étiquettes.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/version.php';

// ---------- En-têtes de sécurité ----------
// - DENY : le site ne peut pas être affiché dans une iframe d'un autre site (clickjacking)
// - nosniff : le navigateur ne devine pas le type d'un fichier
// - same-origin : l'adresse des pages n'est pas envoyée aux autres sites
// - Content-Security-Policy (v1.3.0) : le navigateur n'exécute QUE nos fichiers JavaScript
//   (et le seul script écrit dans index.php, grâce à son « nonce », un code aléatoire
//   différent à chaque page). Même si un pirate arrivait à glisser un <script> dans une page,
//   il serait bloqué. La page ne peut envoyer des données qu'à notre propre site.
// - Permissions-Policy : pas de caméra, micro, position... (le site n'en a pas besoin)

// Code aléatoire de la page, à mettre sur un <script> écrit dans la page : <script nonce="...">
function csp_nonce()
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

if (!headers_sent()) {
    header_remove('X-Powered-By'); // ne pas annoncer la version de PHP aux curieux
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; "
         . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; "
         . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    // en HTTPS : le navigateur refusera ensuite de revenir en HTTP (pendant 6 mois)
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=15552000');
    }
}

// ---------- Compression (v1.2.0) ----------
// Les pages sont envoyées compressées (gzip) : le tableau de bord, qui contient toutes
// les opérations, pèse 5 à 10 fois moins lourd à télécharger sur téléphone.
if (!headers_sent() && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
    ini_set('zlib.output_compression', '1');
}

// ---------- Adresses bizarres ----------
// "index.php/admin" ou "connexion.php/x/y" : le serveur ouvre quand même index.php, mais
// le navigateur cherche alors le CSS dans "index.php/admin/assets/..." et la page s'affiche
// sans style. On renvoie vers la vraie adresse.
if (!empty($_SERVER['PATH_INFO']) && substr($_SERVER['SCRIPT_NAME'] ?? '', -4) === '.php') {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: ' . $_SERVER['SCRIPT_NAME'] . ($query !== '' ? '?' . $query : ''), true, 301);
    exit;
}

// ---------- Session ----------
// Le cookie de session n'est pas lisible en JavaScript (httponly)
if (session_status() === PHP_SESSION_NONE) {
    // strict_mode : un identifiant de session inventé (ou volé puis effacé) est refusé ;
    // only_cookies : jamais d'identifiant de session dans l'adresse de la page
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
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
        'secure' => !empty($_SERVER['HTTPS']),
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
    if (is_string($url) && preg_match('#^(admin/)?[a-z_-]+\.php(\?[A-Za-z0-9_=&%.+\-]*)?$#', $url)) {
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

// ---------- Vérifications des comptes ----------
// Utilisées par l'inscription, « Mon compte » et la réinitialisation du mot de passe.
function check_username($username)
{
    return preg_match('/^[A-Za-z0-9_]{3,30}$/', $username) ? '' : "Nom d'utilisateur : 3 à 30 lettres, chiffres ou _.";
}

function check_email($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 190 ? '' : 'Adresse email invalide.';
}

// $names : pseudo et email du compte, à ne pas utiliser comme mot de passe
function check_new_password($password, $confirm, $names = [])
{
    if (strlen($password) < 8) {
        return 'Mot de passe : 8 caractères minimum.';
    }
    // les premiers essayés par les pirates (minuscules, sans les chiffres ni symboles de la fin)
    $low = mb_strtolower($password);
    $base = preg_replace('/[^a-z]+$/', '', $low);
    $common = ['password', 'passw', 'motdepasse', 'azerty', 'azertyuiop', 'qwerty', 'qwertyuiop', 'financity', 'bonjour',
               'soleil', 'doudou', 'loulou', 'chouchou', 'marseille', 'iloveyou', 'jetaime', 'admin', 'administrateur', 'guyane', 'cayenne'];
    if (in_array($base, $common, true) || preg_match('/^(.)\1+$/u', $low) || strpos('01234567890123456789', $low) !== false
        || strpos('98765432109876543210', $low) !== false) {
        return 'Ce mot de passe est trop facile à deviner. Essaie plutôt 3 ou 4 mots au hasard.';
    }
    foreach ($names as $name) {
        $name = mb_strtolower((string) $name);
        if ($name !== '' && ($low === $name || $base === $name || $base === strtok($name, '@'))) {
            return 'Ton mot de passe ne doit pas être ton nom d\'utilisateur ou ton email.';
        }
    }
    if ($password !== $confirm) {
        return 'Les deux mots de passe ne sont pas identiques.';
    }
    return '';
}

// Adresse du site pour les liens envoyés par mail (ex : http://localhost:8888/financity-php/)
// SITE_URL dans config.php si défini, sinon déduite de la page en cours.
function site_url()
{
    if (defined('SITE_URL') && SITE_URL !== '') {
        return rtrim(SITE_URL, '/') . '/';
    }
    $scheme = !empty($_SERVER['HTTPS']) ? 'https' : 'http';
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $dir = preg_replace('#/admin$#', '', $dir); // depuis une page d'admin : racine du site
    return $scheme . '://' . $host . $dir . '/';
}

// ---------- Catégories et étiquettes ----------
// Lues une seule fois par page (v1.2.0) ; $refresh = true après une modification
function get_categories($refresh = false)
{
    static $list = null;
    if ($list === null || $refresh) {
        $list = db_all('SELECT * FROM categories ORDER BY type DESC, position, name');
    }
    return $list;
}

function get_tags($refresh = false)
{
    static $list = null;
    if ($list === null || $refresh) {
        $list = db_all('SELECT * FROM tags ORDER BY name');
    }
    return $list;
}

// ---------- Tables ajoutées par une mise à jour ----------
// Vrai si la table existe (install.php relancé après la mise à jour)
function table_ready($name)
{
    static $ready = [];
    if (!isset($ready[$name])) {
        // SHOW TABLES est bien plus rapide que information_schema chez les hébergeurs mutualisés
        $ready[$name] = (bool) mysqli_num_rows(mysqli_query(db(), "SHOW TABLES LIKE '" . mysqli_real_escape_string(db(), $name) . "'"));
    }
    return $ready[$name];
}

// Arrête la page avec un message clair si la table manque encore
function require_table($name)
{
    if (!table_ready($name)) {
        http_response_code(503);
        exit('Cette page a besoin d\'une mise à jour de la base de données : un administrateur doit relancer install.php.');
    }
}

// Étoiles pleines / vides : 4 -> ★★★★☆
function stars($rating)
{
    $rating = max(0, min(5, (int) round($rating)));
    return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
}
