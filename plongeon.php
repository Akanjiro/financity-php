<?php
/* =========================================================
   Financity — plongeon.php
   Accès privé pour Plongeon, l'assistant Mac de l'administrateur.
   Ce n'est pas une fonctionnalité du site : aucun lien n'y mène,
   et seule une clé créée dans Administration l'ouvre.

   GET  plongeon.php                -> les données du compte (lecture)
   POST plongeon.php {"action": "ajouter", "operation": {...}}
                                    -> ajoute UNE opération
   POST plongeon.php {"action": "supprimer", "id": "plg_..."}
                                    -> supprime une opération ajoutée par Plongeon
                                       (et seulement celles-là, dans les 7 jours)

   Sécurité :
   - en-tête « Authorization: Bearer <clé> » ; en base on ne garde que
     l'empreinte (SHA-256) de la clé, dans le réglage « _plongeon » ;
   - 10 clés fausses en 15 minutes depuis la même adresse -> bloqué ;
   - HTTPS obligatoire en ligne, aucune réponse lisible par un autre site (pas de CORS) ;
   - pendant la maintenance, les modifications sont refusées.
   ========================================================= */

define('FIN_API', true); // les erreurs de base de données répondront en JSON
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function plongeon_reply($code, $data)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// en ligne, jamais en HTTP : la clé passerait en clair
if (!(defined('DEBUG') && DEBUG) && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off')) {
    plongeon_reply(403, ['erreur' => 'HTTPS obligatoire']);
}
if (throttle_blocked('plongeon', 10, 15)) {
    plongeon_reply(429, ['erreur' => 'Trop de clés fausses, réessaie dans 15 minutes']);
}

// ---------- Qui appelle ? ----------
$header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (!preg_match('/^Bearer ([A-Za-z0-9_\-]{30,100})$/', $header, $m)) {
    throttle_hit('plongeon');
    plongeon_reply(401, ['erreur' => 'Clé manquante']);
}
$row = db_one("SELECT s.user_id FROM settings s JOIN users u ON u.id = s.user_id
               WHERE s.name = '_plongeon' AND s.value = ? AND u.role = 'admin'", 's', [hash('sha256', $m[1])]);
if (!$row) {
    throttle_hit('plongeon');
    plongeon_reply(401, ['erreur' => 'Clé inconnue ou révoquée']);
}
$uid = (int) $row['user_id'];

// ---------- Lecture ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $data = get_user_data($uid);
    $categories = [];
    foreach (get_categories() as $c) {
        $categories[$c['slug']] = ['name' => $c['name'], 'type' => $c['type']];
    }
    plongeon_reply(200, $data + ['categories' => $categories, 'version' => FIN_VERSION]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    plongeon_reply(405, ['erreur' => 'Méthode non autorisée']);
}
if (maintenance_on()) {
    plongeon_reply(503, ['erreur' => 'Financity est en maintenance']);
}

$body = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($body)) {
    plongeon_reply(400, ['erreur' => 'Données invalides']);
}

// ---------- Ajouter une opération ----------
if (($body['action'] ?? '') === 'ajouter') {
    $op = is_array($body['operation'] ?? null) ? $body['operation'] : [];
    $op['id'] = 'plg_' . bin2hex(random_bytes(8)); // toujours choisi ici : Plongeon ne peut pas écraser une autre opération
    $op['recurring'] = false;                        // une opération simple, jamais un abonnement
    unset($op['tags'], $op['hidden'], $op['endDate']);
    $category_ids = [];
    foreach (get_categories() as $c) {
        $category_ids[$c['slug']] = (int) $c['id'];
    }
    if (!isset($category_ids[$op['category'] ?? ''])) {
        plongeon_reply(400, ['erreur' => 'Catégorie inconnue']);
    }
    $clean = clean_transaction($op, $category_ids, []);
    if (!$clean || $clean['amount'] > 5000) {
        plongeon_reply(400, ['erreur' => 'Opération refusée (montant ou date invalide)']);
    }
    save_transaction($uid, $clean);
    plongeon_reply(200, ['ok' => true, 'id' => $op['id']]);
}

// ---------- Annuler une opération ajoutée par Plongeon ----------
if (($body['action'] ?? '') === 'supprimer') {
    $id = (string) ($body['id'] ?? '');
    if (!preg_match('/^plg_[0-9a-f]{16}$/', $id)) {
        plongeon_reply(400, ['erreur' => 'Seules les opérations ajoutées par Plongeon peuvent être annulées']);
    }
    $found = db_one('SELECT id FROM transactions WHERE user_id = ? AND uid = ? AND created_at > NOW() - INTERVAL 7 DAY', 'is', [$uid, $id]);
    if (!$found) {
        plongeon_reply(404, ['erreur' => 'Opération introuvable']);
    }
    delete_transaction($uid, $id);
    plongeon_reply(200, ['ok' => true]);
}

plongeon_reply(400, ['erreur' => 'Action inconnue']);
