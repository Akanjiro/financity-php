<?php
/* =========================================================
   Financity — includes/db.php
   Connexion à MySQL avec mysqli en mode PROCÉDURAL
   (pas d'objet : mysqli_connect, mysqli_prepare...).
   Toutes les requêtes passent par des requêtes préparées :
   les valeurs ne sont jamais collées dans le SQL,
   donc pas d'injection SQL possible.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

if (!file_exists(__DIR__ . '/../config.php')) {
    http_response_code(500);
    exit('Configuration manquante : copie config.example.php en config.php puis lance install.php.');
}
require_once __DIR__ . '/../config.php';

// En ligne (DEBUG à false) : aucune erreur PHP n'est affichée au visiteur
// (elle pourrait montrer des chemins ou des requêtes), elles vont dans les logs.
ini_set('display_errors', (defined('DEBUG') && DEBUG) ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// on gère les erreurs nous-mêmes (valeurs de retour) au lieu des exceptions
mysqli_report(MYSQLI_REPORT_OFF);

// Arrête la page proprement : message simple pour le visiteur, détail dans les logs
function db_fail($message)
{
    error_log('[Financity] ' . $message);
    http_response_code(500);
    $text = (defined('DEBUG') && DEBUG) ? 'Erreur base de données : ' . $message : 'Une erreur est survenue. Réessaie dans un instant.';
    // api.php attend toujours du JSON (le JavaScript du tableau de bord le lit)
    if (defined('FIN_API')) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['erreur' => $text], JSON_UNESCAPED_UNICODE));
    }
    exit(htmlspecialchars($text));
}

// Port MySQL : 3306 en général, 8889 avec MAMP
function db_port()
{
    return defined('DB_PORT') ? (int) DB_PORT : 3306;
}

// Renvoie la connexion (ouverte une seule fois par page)
function db()
{
    static $link = null;
    if ($link === null) {
        $link = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, db_port());
        if (!$link) {
            db_fail('Connexion impossible : ' . mysqli_connect_error());
        }
        mysqli_set_charset($link, 'utf8mb4');
    }
    return $link;
}

/*
  Exécute une requête préparée.
  $types : une lettre par paramètre (i = entier, d = décimal, s = texte)
  Exemple : db_run('DELETE FROM tags WHERE id = ?', 'i', [$id]);

  Optimisation (v1.2.0) : chaque requête n'est préparée qu'UNE fois par page,
  puis réutilisée. Un import de 1000 opérations fait 1 préparation au lieu de 1000.
*/
function db_stmt($sql)
{
    static $cache = [];
    if (!isset($cache[$sql])) {
        $stmt = mysqli_prepare(db(), $sql);
        if (!$stmt) {
            db_fail(mysqli_error(db()) . ' — ' . $sql);
        }
        $cache[$sql] = $stmt;
    }
    return $cache[$sql];
}

function db_run($sql, $types = '', $params = [])
{
    $stmt = db_stmt($sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (!mysqli_stmt_execute($stmt)) {
        db_fail(mysqli_stmt_error($stmt) . ' — ' . $sql);
    }
    return $stmt;
}

// Toutes les lignes, sous forme de tableaux associatifs
function db_all($sql, $types = '', $params = [])
{
    $stmt = db_run($sql, $types, $params);
    $result = mysqli_stmt_get_result($stmt);
    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
    return $rows;
}

// Une seule ligne (ou null si rien trouvé)
function db_one($sql, $types = '', $params = [])
{
    $rows = db_all($sql, $types, $params);
    return $rows ? $rows[0] : null;
}

// Comme db_exec, mais renvoie false au lieu d'arrêter la page si MySQL refuse
// (ex : email déjà pris, détecté par la contrainte UNIQUE)
function db_try($sql, $types = '', $params = [])
{
    $stmt = mysqli_prepare(db(), $sql);
    if (!$stmt) {
        db_fail(mysqli_error(db()) . ' — ' . $sql);
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

// INSERT / UPDATE / DELETE : renvoie le nombre de lignes touchées
function db_exec($sql, $types = '', $params = [])
{
    return mysqli_stmt_affected_rows(db_run($sql, $types, $params));
}

// id de la dernière ligne ajoutée
function db_last_id()
{
    return mysqli_insert_id(db());
}
