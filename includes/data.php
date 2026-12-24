<?php
/* =========================================================
   Financity — includes/data.php
   Lecture et enregistrement des données d'un utilisateur :
   opérations (+ étiquettes), objectifs, réglages.
   Utilisé par index.php (lecture) et api.php (écriture).
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/icons.php';

/* ---------- Lecture ---------- */

// Catégories au format attendu par le JavaScript (assets/js/) : { bourse: { name, emoji, color, type }, ... }
function categories_for_js()
{
    $list = [];
    foreach (get_categories() as $c) {
        // icon : dessin SVG fait par icons.php (pas d'emoji : ils changent d'un navigateur à l'autre)
        $list[$c['slug']] = ['name' => $c['name'], 'emoji' => $c['emoji'], 'icon' => icon_svg($c['slug']), 'color' => $c['color'], 'type' => $c['type']];
    }
    return $list;
}

function tags_for_js()
{
    $list = [];
    foreach (get_tags() as $t) {
        $list[] = ['id' => (int) $t['id'], 'name' => $t['name'], 'color' => $t['color']];
    }
    return $list;
}

// Toutes les données d'un utilisateur, au même format que la sauvegarde JSON du site
function get_user_data($user_id)
{
    // étiquettes de chaque opération (table de liaison transaction_tag)
    $tags = [];
    $rows = db_all('SELECT tt.transaction_id, tt.tag_id FROM transaction_tag tt
                    JOIN transactions t ON t.id = tt.transaction_id WHERE t.user_id = ?', 'i', [$user_id]);
    foreach ($rows as $r) {
        $tags[$r['transaction_id']][] = (int) $r['tag_id'];
    }

    $transactions = [];
    $rows = db_all('SELECT t.*, c.slug, c.type FROM transactions t JOIN categories c ON c.id = t.category_id
                    WHERE t.user_id = ? ORDER BY t.date', 'i', [$user_id]);
    foreach ($rows as $r) {
        $tx = [
            'id' => $r['uid'],
            'type' => $r['type'],
            'category' => $r['slug'],
            'label' => $r['label'],
            'amount' => (float) $r['amount'],
            'date' => $r['date'],
            'recurring' => (bool) $r['recurring'],
            // every : tous les combien de mois (colonne recurring : 0 = non, 1 = chaque mois, 12 = chaque année)
            'every' => (int) $r['recurring'] === 12 ? 12 : 1,
            'tags' => $tags[$r['id']] ?? [],
        ];
        if ($r['end_date']) {
            $tx['endDate'] = $r['end_date'];
        }
        if ($r['hidden']) {
            $tx['hidden'] = true;
        }
        $transactions[] = $tx;
    }

    $goals = [];
    foreach (db_all('SELECT * FROM goals WHERE user_id = ? ORDER BY id', 'i', [$user_id]) as $g) {
        $goals[] = ['id' => $g['uid'], 'emoji' => $g['emoji'], 'name' => $g['name'],
                    'target' => (float) $g['target'], 'saved' => (float) $g['saved'], 'monthly' => (float) $g['monthly']];
    }

    // réglages : stockés en texte JSON (pour garder nombres et vrai / faux)
    $settings = [];
    foreach (db_all('SELECT name, value FROM settings WHERE user_id = ?', 'i', [$user_id]) as $s) {
        if ($s['name'][0] === '_') {
            continue; // réglages internes (ex. « _plongeon ») : jamais envoyés à la page ni dans l'export
        }
        $settings[$s['name']] = json_decode($s['value']);
    }

    return ['transactions' => $transactions, 'goals' => $goals, 'settings' => (object) $settings];
}

/* ---------- Vérifications (on ne fait jamais confiance à ce qu'envoie le navigateur) ---------- */

function valid_uid($id)
{
    return is_string($id) && preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $id);
}

// Nettoie une opération reçue ; renvoie null si elle est invalide
function clean_transaction($t, $category_ids, $tag_ids)
{
    if (!is_array($t) || !valid_uid($t['id'] ?? null)) {
        return null;
    }
    $amount = round((float) ($t['amount'] ?? 0), 2);
    $date = $t['date'] ?? '';
    if ($amount <= 0 || $amount > 10000000 || !valid_date($date)) {
        return null;
    }
    $slug = $t['category'] ?? '';
    $category_id = $category_ids[$slug] ?? $category_ids['autres'] ?? reset($category_ids);
    $end = $t['endDate'] ?? null;
    $tags = [];
    foreach ((array) ($t['tags'] ?? []) as $tag) {
        if (in_array((int) $tag, $tag_ids, true)) {
            $tags[] = (int) $tag;
        }
    }
    return [
        'uid' => $t['id'],
        'category_id' => (int) $category_id,
        'label' => mb_substr(trim((string) ($t['label'] ?? '')), 0, 100),
        'amount' => $amount,
        'date' => $date,
        // 0 = pas répétée, 1 = chaque mois, 12 = chaque année
        'recurring' => empty($t['recurring']) ? 0 : ((int) ($t['every'] ?? 1) === 12 ? 12 : 1),
        'end_date' => valid_date($end) ? $end : null,
        'hidden' => empty($t['hidden']) ? 0 : 1,
        'tags' => array_values(array_unique($tags)),
    ];
}

function clean_goal($g)
{
    if (!is_array($g) || !valid_uid($g['id'] ?? null)) {
        return null;
    }
    $target = round((float) ($g['target'] ?? 0), 2);
    if ($target <= 0 || $target > 10000000) {
        return null;
    }
    return [
        'uid' => $g['id'],
        'emoji' => mb_substr((string) ($g['emoji'] ?? '🎯'), 0, 8),
        'name' => mb_substr(trim((string) ($g['name'] ?? '')), 0, 60),
        'target' => $target,
        'saved' => max(0, round((float) ($g['saved'] ?? 0), 2)),
        'monthly' => max(0, round((float) ($g['monthly'] ?? 0), 2)),
    ];
}

/* ---------- Écriture : un INSERT, UPDATE ou DELETE par élément ---------- */

// Plafond par compte : personne ne peut remplir la base (20 000 opérations = 10 par jour pendant 5 ans)
const MAX_OPERATIONS = 20000;
const MAX_OBJECTIFS = 200;

const ACCOUNT_FULL_TEXT = 'Ton compte est plein (20 000 opérations ou 200 objectifs maximum) : rien n\'a été ajouté.';

// À appeler après les ajouts, avant le commit : si c'est trop, on annule tout
function account_full($user_id)
{
    $row = db_one('SELECT (SELECT COUNT(*) FROM transactions WHERE user_id = ?) AS t, (SELECT COUNT(*) FROM goals WHERE user_id = ?) AS g', 'ii', [$user_id, $user_id]);
    return (int) $row['t'] > MAX_OPERATIONS || (int) $row['g'] > MAX_OBJECTIFS;
}

// Ajoute l'opération, ou la modifie si elle existe déjà (même identifiant).
// v1.2.0 : une seule requête (INSERT ... ON DUPLICATE KEY UPDATE, grâce à la clé unique user_id + uid)
// au lieu de SELECT puis INSERT ou UPDATE ; LAST_INSERT_ID(id) renvoie le numéro dans les deux cas.
function save_transaction($user_id, $t)
{
    db_exec('INSERT INTO transactions (user_id, uid, category_id, label, amount, date, recurring, end_date, hidden)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), category_id = VALUES(category_id), label = VALUES(label),
               amount = VALUES(amount), date = VALUES(date), recurring = VALUES(recurring),
               end_date = VALUES(end_date), hidden = VALUES(hidden)', 'isisdsisi',
        [$user_id, $t['uid'], $t['category_id'], $t['label'], $t['amount'], $t['date'], $t['recurring'], $t['end_date'], $t['hidden']]);
    $id = db_last_id();
    // étiquettes : une ligne par lien dans la table de liaison (toutes en une requête)
    db_exec('DELETE FROM transaction_tag WHERE transaction_id = ?', 'i', [$id]);
    if ($t['tags']) {
        $tags = array_map('intval', $t['tags']);
        db_exec('INSERT INTO transaction_tag (transaction_id, tag_id) VALUES ' . implode(', ', array_fill(0, count($tags), '(?, ?)')),
            str_repeat('ii', count($tags)), array_merge(...array_map(function ($tag) use ($id) {
                return [$id, $tag];
            }, $tags)));
    }
}

function delete_transaction($user_id, $uid)
{
    // "user_id = ?" : impossible de supprimer l'opération d'un autre utilisateur
    db_exec('DELETE FROM transactions WHERE user_id = ? AND uid = ?', 'is', [$user_id, $uid]);
}

function save_goal($user_id, $g)
{
    db_exec('INSERT INTO goals (user_id, uid, emoji, name, target, saved, monthly) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE emoji = VALUES(emoji), name = VALUES(name), target = VALUES(target),
               saved = VALUES(saved), monthly = VALUES(monthly)', 'isssddd',
        [$user_id, $g['uid'], $g['emoji'], $g['name'], $g['target'], $g['saved'], $g['monthly']]);
}

function delete_goal($user_id, $uid)
{
    db_exec('DELETE FROM goals WHERE user_id = ? AND uid = ?', 'is', [$user_id, $uid]);
}

// Réglages connus et leur type : tout autre nom est ignoré
// (sinon on pourrait remplir la table avec des milliers de faux réglages)
function settings_allowed()
{
    return ['hourly' => 'number', 'bourse10' => 'bool'];
}

function save_settings($user_id, $settings)
{
    $allowed = settings_allowed();
    foreach ($settings as $name => $value) {
        $type = $allowed[$name] ?? null;
        if ($type === 'number') {
            if (!is_int($value) && !is_float($value)) {
                continue;
            }
            $value = max(0, min(1000, round($value, 2)));
        } elseif ($type === 'bool') {
            if (!is_bool($value)) {
                continue;
            }
        } else {
            continue;
        }
        $json = json_encode($value);
        db_exec('INSERT INTO settings (user_id, name, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            'iss', [$user_id, $name, $json]);
    }
}
