<?php
/* =========================================================
   Financity — export.php
   RGPD (droit d'accès et à la portabilité) : télécharge
   toutes les données du compte connecté dans un fichier JSON.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';

$user = require_login();

// noms des étiquettes (dans les opérations, elles sont rangées par numéro)
$tag_names = [];
foreach (get_tags() as $t) {
    $tag_names[(int) $t['id']] = $t['name'];
}

$data = get_user_data($user['id']);
foreach ($data['transactions'] as $i => $tx) {
    $data['transactions'][$i]['tags'] = array_map(function ($id) use ($tag_names) {
        return $tag_names[$id] ?? $id;
    }, $tx['tags']);
}

$export = [
    'exporte_le' => date('c'),
    'compte' => [
        'nom_utilisateur' => $user['username'],
        'email' => $user['email'],
        'role' => $user['role'],
        'inscrit_le' => $user['created_at'],
    ],
    'operations' => $data['transactions'],
    'objectifs' => $data['goals'],
    'reglages' => $data['settings'],
];
if (table_ready('reviews')) {
    $export['avis'] = db_one('SELECT rating AS note, comment AS commentaire, created_at AS publie_le, updated_at AS modifie_le
                              FROM reviews WHERE user_id = ?', 'i', [$user['id']]);
}
if (table_ready('reports')) {
    $export['signalements'] = db_all('SELECT id, kind AS type, page, title AS titre, description, user_agent AS navigateur,
                                             status AS statut, admin_reply AS reponse, created_at AS envoye_le
                                      FROM reports WHERE user_id = ? ORDER BY id', 'i', [$user['id']]);
}

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="financity-' . $user['username'] . '-' . date('Y-m-d') . '.json"');
header('Cache-Control: no-store');
echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
