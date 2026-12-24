<?php
/* =========================================================
   Financity — api.php
   Le "pont" entre la page (assets/js/donnees.js) et la base MySQL.

   POST api.php avec du JSON :
   {
     "transactions": { "add": [...], "update": [...], "delete": ["id", ...] },
     "goals":        { "add": [...], "update": [...], "delete": ["id", ...] },
     "settings":     { "hourly": 10, ... }  ou null
   }
   Chaque élément devient un INSERT, un UPDATE ou un DELETE,
   toujours limité à l'utilisateur connecté.
   ========================================================= */

define('FIN_API', true); // les erreurs de base de données répondront en JSON
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';

header('Content-Type: application/json; charset=utf-8');

function reply($code, $data)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = current_user();
if (!$user) {
    reply(401, ['erreur' => 'Non connecté']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, ['erreur' => 'Méthode non autorisée']);
}
// jeton CSRF envoyé dans l'en-tête X-CSRF-Token
if (!hash_equals(csrf_token(), (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    reply(400, ['erreur' => 'Jeton invalide, recharge la page']);
}

$body = file_get_contents('php://input', false, null, 0, 2000000); // 2 Mo maximum
$data = json_decode($body, true);
if (!is_array($data)) {
    reply(400, ['erreur' => 'Données invalides']);
}

// listes de référence pour vérifier ce qui arrive
$category_ids = [];
foreach (get_categories() as $c) {
    $category_ids[$c['slug']] = (int) $c['id'];
}
$tag_ids = array_map('intval', array_column(get_tags(), 'id'));

$uid = (int) $user['id'];
$done = ['ajouts' => 0, 'modifications' => 0, 'suppressions' => 0, 'ignores' => 0];

// tout ou rien : si une requête échoue, rien n'est enregistré
mysqli_begin_transaction(db());

// une liste reçue doit être un tableau, sinon on l'ignore
function as_list($value)
{
    return is_array($value) ? array_slice($value, 0, 5000) : []; // 5000 éléments maximum par envoi
}

// ---------- Opérations ----------
$tx = as_list($data['transactions'] ?? []);
foreach (['add' => 'ajouts', 'update' => 'modifications'] as $key => $counter) {
    foreach (as_list($tx[$key] ?? []) as $item) {
        $clean = clean_transaction($item, $category_ids, $tag_ids);
        if ($clean) {
            save_transaction($uid, $clean);
            $done[$counter]++;
        } else {
            $done['ignores']++;
        }
    }
}
foreach (as_list($tx['delete'] ?? []) as $id) {
    if (valid_uid($id)) {
        delete_transaction($uid, $id);
        $done['suppressions']++;
    }
}

// ---------- Objectifs ----------
$goals = as_list($data['goals'] ?? []);
foreach (['add' => 'ajouts', 'update' => 'modifications'] as $key => $counter) {
    foreach (as_list($goals[$key] ?? []) as $item) {
        $clean = clean_goal($item);
        if ($clean) {
            save_goal($uid, $clean);
            $done[$counter]++;
        } else {
            $done['ignores']++;
        }
    }
}
foreach (as_list($goals['delete'] ?? []) as $id) {
    if (valid_uid($id)) {
        delete_goal($uid, $id);
        $done['suppressions']++;
    }
}

// ---------- Réglages ----------
if (isset($data['settings']) && is_array($data['settings'])) {
    save_settings($uid, $data['settings']);
}

// compte plein : on annule tout l'envoi
if (($done['ajouts'] || $done['modifications']) && account_full($uid)) {
    mysqli_rollback(db());
    reply(400, ['erreur' => ACCOUNT_FULL_TEXT]);
}

mysqli_commit(db());
reply(200, ['ok' => true] + $done);
