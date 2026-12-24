<?php
/* =========================================================
   Financity — includes/backup.php
   Sauvegarde de ses données (depuis la version 1.1.0) :
   - export.php écrit toutes les opérations dans un fichier CSV
     (lisible dans Excel / Numbers, séparateur « ; ») ;
   - importer.php reconnaît ce fichier et le RESTAURE à l'identique
     (catégorie, étiquettes, « Chaque mois / année », date de fin,
     opération masquée). Il accepte aussi les anciennes sauvegardes
     JSON (versions avant 1.1.0), avec les objectifs et les réglages.
   Chaque opération garde son identifiant : restaurer deux fois
   le même fichier ne crée jamais de doublon.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/data.php';

// Colonnes du fichier, dans l'ordre (la 1re ligne du CSV)
function backup_columns()
{
    return ['Date', 'Type', 'Libellé', 'Montant', 'Catégorie', 'Étiquettes', 'Répétition', 'Fin', 'Masquée', 'Identifiant'];
}

// Minuscules sans accents ni espaces autour : pour reconnaître un nom tapé à la main
function backup_norm($text)
{
    $text = mb_strtolower(trim((string) $text), 'UTF-8');
    return strtr($text, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c']);
}

/* ---------- Export ---------- */

// Le fichier CSV de toutes les opérations de l'utilisateur
function backup_csv($user_id)
{
    $cat_names = [];
    foreach (get_categories() as $c) {
        $cat_names[$c['slug']] = $c['name'];
    }
    $tag_names = [];
    foreach (get_tags() as $t) {
        $tag_names[(int) $t['id']] = $t['name'];
    }
    $repeat = [0 => '', 1 => 'Chaque mois', 12 => 'Chaque année'];

    $out = fopen('php://temp', 'r+');
    fwrite($out, "\xEF\xBB\xBF"); // BOM : Excel lit alors bien les accents
    fputcsv($out, backup_columns(), ';', '"', '');
    foreach (get_user_data($user_id)['transactions'] as $t) {
        $tags = array_map(function ($id) use ($tag_names) {
            return $tag_names[$id] ?? '';
        }, $t['tags']);
        fputcsv($out, [
            date('d/m/Y', strtotime($t['date'])),
            $t['type'] === 'income' ? 'Revenu' : 'Dépense',
            backup_cell($t['label']),
            // dépense en négatif, comme sur un relevé de banque ; virgule décimale pour Excel en français
            number_format($t['type'] === 'income' ? $t['amount'] : -$t['amount'], 2, ',', ''),
            $cat_names[$t['category']] ?? $t['category'],
            implode(', ', array_filter($tags)),
            $repeat[$t['recurring'] ? $t['every'] : 0],
            isset($t['endDate']) ? date('d/m/Y', strtotime($t['endDate'])) : '',
            empty($t['hidden']) ? '' : 'Oui',
            $t['id'],
        ], ';', '"', '');
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return $csv;
}

// Un libellé qui commence par = + - @ serait lu comme une formule par Excel
// (« injection CSV ») : on le fait précéder d'une apostrophe, qu'Excel n'affiche pas.
function backup_cell($text)
{
    return preg_match('/^[=+\-@\t\r]/', (string) $text) ? "'" . $text : (string) $text;
}

/* ---------- Reconnaître une sauvegarde ---------- */

// Vrai pour une liste [a, b, c] (array_is_list n'existe qu'à partir de PHP 8.1)
function backup_is_list($value)
{
    return is_array($value) && array_keys($value) === range(0, count($value) - 1);
}

// 'csv' (export Financity), 'json' (ancienne sauvegarde) ou '' (autre fichier : relevé bancaire)
function backup_kind($text)
{
    $first = backup_norm(strtok($text, "\n"));
    $expected = backup_norm(implode(';', backup_columns()));
    if (str_replace('"', '', $first) === $expected) {
        return 'csv';
    }
    $start = ltrim($text);
    if ($start !== '' && ($start[0] === '{' || $start[0] === '[')) {
        $data = json_decode($text, true);
        if (is_array($data) && (isset($data['transactions']) || isset($data['operations']) || backup_is_list($data))) {
            return 'json';
        }
    }
    return '';
}

/* ---------- Lecture ---------- */

// "18/12/2026" ou "2026-12-18" -> "2026-12-18" (ou '' si invalide)
function backup_date($text)
{
    $text = trim((string) $text);
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $m)) {
        $text = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    return valid_date($text) ? $text : '';
}

// Lit le fichier ; renvoie ['transactions' => [...], 'goals' => [...], 'settings' => [...], 'ignored' => n]
// Les opérations ont le même format que celles du tableau de bord (passées ensuite à clean_transaction).
function backup_parse($text, $kind)
{
    $result = ['transactions' => [], 'goals' => [], 'settings' => [], 'ignored' => 0];

    // catégories et étiquettes reconnues par leur nom OU leur code
    $cats = [];
    foreach (get_categories() as $c) {
        $cats[backup_norm($c['name'])] = $c['slug'];
        $cats[backup_norm($c['slug'])] = $c['slug'];
    }
    $tags = [];
    foreach (get_tags() as $t) {
        $tags[backup_norm($t['name'])] = (int) $t['id'];
        $tags[(string) $t['id']] = (int) $t['id'];
    }
    $tag_ids = function ($list) use ($tags) {
        $ids = [];
        foreach ($list as $name) {
            $key = is_int($name) ? (string) $name : backup_norm($name);
            if (isset($tags[$key])) {
                $ids[] = $tags[$key];
            }
        }
        return array_values(array_unique($ids));
    };

    if ($kind === 'csv') {
        $rows = backup_csv_rows($text);
        array_shift($rows); // ligne des titres
        foreach (array_slice($rows, 0, 20000) as $r) {
            $r = array_pad($r, 10, '');
            $date = backup_date($r[0]);
            $amount = (float) str_replace([' ', "\u{a0}", ','], ['', '', '.'], $r[3]);
            if ($date === '' || $amount == 0) {
                $result['ignored']++;
                continue;
            }
            $type = backup_norm($r[1]) === 'revenu' || ($r[1] === '' && $amount > 0) ? 'income' : 'expense';
            $repeat = backup_norm($r[6]);
            $label = (string) $r[2];
            if (strlen($label) > 1 && $label[0] === "'" && preg_match('/^[=+\-@]/', substr($label, 1))) {
                $label = substr($label, 1); // apostrophe ajoutée par backup_cell
            }
            $tx = [
                'id' => valid_uid(trim($r[9])) ? trim($r[9]) : 'bk' . bin2hex(random_bytes(8)),
                'type' => $type,
                'category' => $cats[backup_norm($r[4])] ?? '',
                'label' => $label,
                'amount' => abs($amount),
                'date' => $date,
                'recurring' => $repeat !== '' && $repeat !== 'non',
                'every' => strpos($repeat, 'ann') !== false ? 12 : 1,
                'tags' => $tag_ids(array_filter(array_map('trim', explode(',', $r[5])), 'strlen')),
                'hidden' => backup_norm($r[8]) === 'oui',
            ];
            $end = backup_date($r[7]);
            if ($end !== '') {
                $tx['endDate'] = $end;
            }
            $result['transactions'][] = $tx;
        }
        return $result;
    }

    // Ancienne sauvegarde JSON : celle du tableau de bord { transactions, goals, settings }
    // ou « Télécharger mes données » { operations, objectifs, reglages }
    $data = json_decode($text, true);
    $list = backup_is_list($data) ? $data : ($data['transactions'] ?? $data['operations'] ?? []);
    foreach (is_array($list) ? array_slice($list, 0, 20000) : [] as $t) {
        if (!is_array($t) || !valid_date($t['date'] ?? null) || !((float) ($t['amount'] ?? 0) > 0)) {
            $result['ignored']++;
            continue;
        }
        $t['id'] = valid_uid($t['id'] ?? null) ? $t['id'] : 'bk' . bin2hex(random_bytes(8));
        $t['category'] = $cats[backup_norm($t['category'] ?? '')] ?? '';
        $t['tags'] = $tag_ids(array_filter((array) ($t['tags'] ?? []), 'is_scalar'));
        $result['transactions'][] = $t;
    }
    if (!backup_is_list($data)) {
        foreach ((array) ($data['goals'] ?? $data['objectifs'] ?? []) as $g) {
            if (is_array($g)) {
                $result['goals'][] = $g;
            }
        }
        $settings = $data['settings'] ?? $data['reglages'] ?? [];
        $result['settings'] = is_array($settings) ? $settings : [];
    }
    return $result;
}

// Découpe un CSV « ; » (fgetcsv gère les guillemets et les retours à la ligne)
function backup_csv_rows($text)
{
    $rows = [];
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $text);
    rewind($handle);
    while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
        if ($row !== [null]) {
            $rows[] = $row;
        }
    }
    fclose($handle);
    return $rows;
}

/* ---------- Restauration ---------- */

// Combien sont nouvelles / déjà là (même identifiant)
function backup_counts($user_id, $parsed)
{
    $have = array_flip(array_column(db_all('SELECT uid FROM transactions WHERE user_id = ?', 'i', [$user_id]), 'uid'));
    $new = 0;
    foreach ($parsed['transactions'] as $t) {
        if (!isset($have[$t['id']])) {
            $new++;
        }
    }
    return ['new' => $new, 'existing' => count($parsed['transactions']) - $new];
}

// Enregistre tout (tout ou rien) ; renvoie le nombre d'opérations restaurées
function backup_restore($user_id, $parsed)
{
    $category_ids = [];
    foreach (get_categories() as $c) {
        $category_ids[$c['slug']] = (int) $c['id'];
    }
    $tag_ids = array_map('intval', array_column(get_tags(), 'id'));

    $count = 0;
    mysqli_begin_transaction(db());
    foreach ($parsed['transactions'] as $t) {
        // catégorie inconnue : celle par défaut du bon sens (revenu / dépense)
        if (!isset($category_ids[$t['category']])) {
            $t['category'] = ($t['type'] ?? '') === 'income' && isset($category_ids['revenus']) ? 'revenus' : 'autres';
        }
        $clean = clean_transaction($t, $category_ids, $tag_ids);
        if ($clean) {
            save_transaction($user_id, $clean);
            $count++;
        }
    }
    foreach ($parsed['goals'] as $g) {
        $clean = clean_goal($g);
        if ($clean) {
            save_goal($user_id, $clean);
        }
    }
    if ($parsed['settings']) {
        save_settings($user_id, $parsed['settings']);
    }
    if (account_full($user_id)) {
        mysqli_rollback(db());
        flash(ACCOUNT_FULL_TEXT, 'error');
        return 0;
    }
    mysqli_commit(db());
    return $count;
}
