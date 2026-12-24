<?php
/* =========================================================
   Financity — includes/import.php
   Lecture des relevés bancaires, quel que soit la banque :
   - CSV : séparateur, colonnes, format de date et virgule
     décimale sont DEVINÉS, puis l'utilisateur peut corriger
     chaque choix dans l'aperçu (importer.php) ;
   - OFX (format "Money" proposé par presque toutes les banques) ;
   - QIF (ancien format "Quicken").
   Tout est écrit à la main, en fonctions (pas d'objet, pas de librairie).

   Chaque format donne la même chose : une liste de lignes "brutes"
   [ 'date' => '03/11/2026', 'amount' => '-12,50', 'label' => 'CB CARREFOUR' ]
   que imp_operations() transforme en vraies opérations.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/functions.php';

const IMP_MAX_BYTES = 2000000; // 2 Mo
const IMP_MAX_ROWS = 3000;     // opérations par import

/* ---------- Réglages possibles (listes déroulantes de l'aperçu) ---------- */

function imp_separators()
{
    return [';' => 'Point-virgule ( ; )', ',' => 'Virgule ( , )', "\t" => 'Tabulation', '|' => 'Barre ( | )'];
}

// Format de la date : l'ordre jour / mois / année. Le séparateur (/ - . espace) est reconnu tout seul.
function imp_date_formats()
{
    return [
        'dmY' => 'Jour / mois / année (31/12/2026)',
        'Ymd' => 'Année - mois - jour (2026-12-31)',
        'mdY' => 'Mois / jour / année (12/31/2026, américain)',
        'compact' => 'AAAAMMJJ (20261231)',
    ];
}

function imp_decimals()
{
    return [',' => 'Virgule (12,50)', '.' => 'Point (12.50)'];
}

// Rôle de chaque colonne d'un CSV
function imp_roles()
{
    return [
        '' => '— Ignorer —',
        'date' => 'Date',
        'label' => 'Libellé',
        'label2' => 'Libellé (complément)',
        'amount' => 'Montant (+ / −)',
        'debit' => 'Débit (dépense)',
        'credit' => 'Crédit (revenu)',
    ];
}

/* ---------- Texte du fichier ---------- */

// Tout en UTF-8 : beaucoup de banques françaises exportent encore en Windows-1252 (accents cassés sinon)
function imp_to_utf8($text)
{
    if (substr($text, 0, 3) === "\xEF\xBB\xBF") {
        $text = substr($text, 3); // BOM d'Excel
    }
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
    return str_replace(["\r\n", "\r"], "\n", $text);
}

// Quel format ? On regarde le contenu, pas seulement l'extension du fichier
function imp_kind($text)
{
    if (preg_match('/OFXHEADER|<OFX>/i', substr($text, 0, 3000))) {
        return 'ofx';
    }
    if (preg_match('/^!Type:/mi', substr($text, 0, 500))) {
        return 'qif';
    }
    return 'csv';
}

// Minuscules sans accents, pour comparer des textes
function imp_norm($text)
{
    $text = mb_strtolower(trim((string) $text), 'UTF-8');
    return strtr($text, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
}

/* ---------- Montants et dates ---------- */

// "-1 234,56 €" -> -1234.56 (ou null si ce n'est pas un montant)
function imp_amount($raw, $dec)
{
    $s = trim((string) $raw);
    if ($s === '') {
        return null;
    }
    $negative = false;
    if (preg_match('/^\((.*)\)$/', $s, $m)) { // (12,50) = négatif en comptabilité
        $s = $m[1];
        $negative = true;
    }
    // espaces (y compris insécables), symboles et codes de devise
    $s = preg_replace('/[\s\x{00A0}\x{202F}€$£\']|EUR|USD|GBP/iu', '', $s);
    if (substr($s, -1) === '-') { // "12,50-"
        $s = '-' . substr($s, 0, -1);
    }
    $s = ltrim($s, '+');
    if ($dec === ',') {
        $s = str_replace(['.', ','], ['', '.'], $s);
    } else {
        $s = str_replace(',', '', $s);
    }
    if (!preg_match('/^-?\d+(\.\d+)?$/', $s)) {
        return null;
    }
    $value = round((float) $s, 2);
    return $negative ? -$value : $value;
}

// Devine le séparateur décimal d'une liste de montants
function imp_guess_decimal($values)
{
    $comma = 0;
    $dot = 0;
    foreach ($values as $v) {
        $v = trim((string) $v);
        if (preg_match('/\d,\d{1,2}\s*(€|EUR)?\)?-?$/u', $v)) {
            $comma++;
        } elseif (preg_match('/\d\.\d{1,2}\s*(€|EUR)?\)?-?$/u', $v)) {
            $dot++;
        }
    }
    return $comma > $dot ? ',' : '.';
}

// "31/12/2026" + "dmY" -> "2026-12-31" (ou null)
function imp_date($raw, $format)
{
    $s = trim((string) $raw);
    // séparateur : / - . ou espace (et ' pour l'année dans les fichiers QIF : 25/12'26) ; année sur 4 ou 2 chiffres
    $sep = '[\/\-. ]';
    $patterns = [
        'dmY' => ["/^(\\d{1,2})$sep(\\d{1,2})[\\/\\-. '](\\d{4}|\\d{2})(?!\\d)/", 3, 2, 1],
        'mdY' => ["/^(\\d{1,2})$sep(\\d{1,2})[\\/\\-. '](\\d{4}|\\d{2})(?!\\d)/", 3, 1, 2],
        'Ymd' => ["/^(\\d{4})$sep(\\d{1,2})$sep(\\d{1,2})(?!\\d)/", 1, 2, 3],
        'compact' => ['/^(\d{4})(\d{2})(\d{2})/', 1, 2, 3],
    ];
    if (!isset($patterns[$format]) || !preg_match($patterns[$format][0], $s, $m)) {
        return null;
    }
    $year = (int) $m[$patterns[$format][1]];
    $month = (int) $m[$patterns[$format][2]];
    $day = (int) $m[$patterns[$format][3]];
    if ($year < 100) {
        $year += 2000;
    }
    if (!checkdate($month, $day, $year) || $year < 1990 || $year > (int) date('Y') + 1) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

// Le format qui lit le plus de dates gagne (à égalité : le format français)
function imp_guess_date_format($values)
{
    $best = 'dmY';
    $best_score = 0;
    foreach (array_keys(imp_date_formats()) as $format) {
        $score = 0;
        foreach ($values as $v) {
            if (imp_date($v, $format)) {
                $score++;
            }
        }
        if ($score > $best_score) {
            $best = $format;
            $best_score = $score;
        }
    }
    return $best;
}

/* ---------- CSV ---------- */

// Découpe le CSV en lignes de cellules (fgetcsv gère les guillemets et les retours à la ligne dans une cellule)
function imp_csv_rows($text, $sep, $limit = IMP_MAX_ROWS + 1)
{
    $handle = fopen('php://memory', 'r+');
    fwrite($handle, $text);
    rewind($handle);
    $rows = [];
    while (count($rows) < $limit && ($row = fgetcsv($handle, 0, $sep, '"', '')) !== false) {
        if ($row === [null] || trim(implode('', $row)) === '') {
            continue; // ligne vide
        }
        $rows[] = array_map('trim', $row);
    }
    fclose($handle);
    return $rows;
}

// Le bon séparateur donne le même nombre de colonnes (au moins 2) sur presque toutes les lignes
function imp_guess_separator($text)
{
    $best = ';';
    $best_score = 0;
    foreach (array_keys(imp_separators()) as $sep) {
        $rows = imp_csv_rows($text, $sep, 30);
        $counts = array_count_values(array_map('count', $rows));
        arsort($counts);
        $cols = (int) key($counts);
        if ($cols < 2) {
            continue;
        }
        $score = current($counts) * 10 + $cols; // lignes régulières d'abord, puis nombre de colonnes
        if ($score > $best_score) {
            $best = $sep;
            $best_score = $score;
        }
    }
    return $best;
}

// Mots qui trahissent le rôle d'une colonne dans la ligne d'en-tête
function imp_role_from_header($name)
{
    $n = imp_norm($name);
    if ($n === '') {
        return '';
    }
    if (preg_match('/solde|balance|frais|fee|devise|currency|state|etat|statut|categor|type|produit|product|compte|account|reference|ref\b|cheque/', $n)) {
        return 'ignore';
    }
    if (strpos($n, 'date') !== false || $n === 'jour') {
        return 'date';
    }
    if (preg_match('/debit|sortie|depense|withdraw|paid out/', $n)) {
        return 'debit';
    }
    if (preg_match('/credit|entree|recette|deposit|paid in/', $n)) {
        return 'credit';
    }
    if (preg_match('/montant|amount|somme|valeur|value|eur/', $n)) {
        return 'amount';
    }
    if (preg_match('/libelle|description|label|intitule|beneficiaire|payee|nature|detail|memo|operation|commentaire|name|nom|tiers|merchant|commercant/', $n)) {
        return 'label';
    }
    return '';
}

// Réglages devinés pour un CSV : séparateur, en-tête, colonnes, date, décimales
// $sep : séparateur imposé par l'utilisateur (sinon on le devine aussi)
function imp_guess_csv($text, $sep = null)
{
    $sep = $sep ?? imp_guess_separator($text);
    $rows = imp_csv_rows($text, $sep, 60);
    $ncols = $rows ? max(array_map('count', $rows)) : 0;

    // Certaines banques mettent quelques lignes avant le tableau (n° de compte, solde...).
    // La ligne d'en-tête est celle qui annonce une date ET un montant ou un libellé.
    $skip = 0;
    $header = false;
    foreach (array_slice($rows, 0, 20) as $k => $row) {
        $roles = array_map('imp_role_from_header', $row);
        if (in_array('date', $roles, true) && array_intersect(['amount', 'debit', 'credit', 'label'], $roles)) {
            $skip = $k;
            $header = true;
            break;
        }
    }
    // pas d'en-tête reconnu : les données commencent à la 1re ligne qui contient une date
    if (!$header) {
        foreach (array_slice($rows, 0, 20) as $k => $row) {
            foreach ($row as $cell) {
                if (imp_date($cell, imp_guess_date_format([$cell]))) {
                    $skip = $k;
                    break 2;
                }
            }
        }
    }
    $rows = array_slice($rows, $skip);
    $data = array_slice($rows, $header ? 1 : 0);

    // valeurs de chaque colonne
    $columns = [];
    for ($i = 0; $i < $ncols; $i++) {
        $columns[$i] = array_values(array_filter(array_map(function ($r) use ($i) {
            return $r[$i] ?? '';
        }, $data), 'strlen'));
    }

    // a) par le nom des colonnes
    $cols = array_fill(0, $ncols, '');
    $taken = [];
    if ($header) {
        foreach ($rows[0] as $i => $name) {
            $role = imp_role_from_header($name);
            if ($role === 'label' && isset($taken['label'])) {
                $role = isset($taken['label2']) ? '' : 'label2';
            }
            if ($role !== '' && $role !== 'ignore' && !isset($taken[$role])) {
                $cols[$i] = $role;
                $taken[$role] = $i;
            } elseif ($role === 'ignore') {
                $cols[$i] = 'ignore';
            }
        }
    }

    // b) par le contenu, pour ce qui manque encore
    $ratio = function ($values, $test) {
        if (!$values) {
            return 0;
        }
        $ok = 0;
        foreach ($values as $v) {
            if ($test($v)) {
                $ok++;
            }
        }
        return $ok / count($values);
    };
    if (!isset($taken['date'])) {
        foreach ($columns as $i => $values) {
            $f = imp_guess_date_format($values);
            if ($cols[$i] === '' && $ratio($values, function ($v) use ($f) { return imp_date($v, $f) !== null; }) >= .8) {
                $cols[$i] = 'date';
                $taken['date'] = $i;
                break;
            }
        }
    }
    if (!isset($taken['amount']) && !isset($taken['debit']) && !isset($taken['credit'])) {
        foreach ($columns as $i => $values) {
            $d = imp_guess_decimal($values);
            if ($cols[$i] === '' && $ratio($values, function ($v) use ($d) { return imp_amount($v, $d) !== null; }) >= .8) {
                $cols[$i] = 'amount';
                $taken['amount'] = $i;
                break;
            }
        }
    }
    if (!isset($taken['label'])) {
        $best = -1;
        $best_len = 0;
        foreach ($columns as $i => $values) {
            if ($cols[$i] !== '' || !$values) {
                continue;
            }
            $len = array_sum(array_map('mb_strlen', $values)) / count($values);
            if ($len > $best_len && $ratio($values, function ($v) { return imp_amount($v, ',') === null; }) >= .8) {
                $best = $i;
                $best_len = $len;
            }
        }
        if ($best >= 0) {
            $cols[$best] = 'label';
        }
    }
    $cols = array_map(function ($role) {
        return $role === 'ignore' ? '' : $role;
    }, $cols);

    $date_col = array_search('date', $cols, true);
    $date_values = $date_col !== false ? $columns[$date_col] : [];
    $amount_values = [];
    foreach ($cols as $i => $role) {
        if (in_array($role, ['amount', 'debit', 'credit'], true)) {
            $amount_values = array_merge($amount_values, $columns[$i]);
        }
    }

    return [
        'sep' => $sep,
        'skip' => $skip,
        'header' => $header,
        'cols' => $cols,
        'date' => imp_guess_date_format($date_values),
        'dec' => imp_guess_decimal($amount_values),
        'invert' => false,
        'monthly' => true,
    ];
}

// Lignes brutes d'un CSV selon les réglages choisis
function imp_csv_raw($text, $cfg)
{
    $rows = array_slice(imp_csv_rows($text, $cfg['sep'], IMP_MAX_ROWS + 30), $cfg['skip'] ?? 0);
    // colonne "État" (Revolut...) : les paiements annulés ou refusés ne sont pas de vraies opérations
    $state = false;
    if ($cfg['header'] && $rows) {
        foreach ($rows[0] as $i => $name) {
            if (preg_match('/^(state|status|etat|statut)$/', imp_norm($name))) {
                $state = $i;
            }
        }
        array_shift($rows);
    }
    $raw = [];
    foreach ($rows as $row) {
        if ($state !== false && preg_match('/revert|declin|fail|cancel|annul|refus|rejet/i', $row[$state] ?? '')) {
            continue;
        }
        $r = ['date' => '', 'label' => [], 'amount' => null, 'debit' => '', 'credit' => ''];
        foreach ($cfg['cols'] as $i => $role) {
            $cell = $row[$i] ?? '';
            if ($role === 'label' || $role === 'label2') {
                if ($cell !== '') {
                    $r['label'][] = $cell;
                }
            } elseif ($role === 'amount') {
                $r['amount'] = $cell;
            } elseif ($role !== '') {
                $r[$role] = $cell;
            }
        }
        $r['label'] = implode(' — ', $r['label']);
        $raw[] = $r;
    }
    return $raw;
}

/* ---------- OFX ---------- */

// Valeur d'une balise OFX : <TRNAMT>-12.50 (la balise fermante est souvent absente)
function imp_ofx_field($block, $tag)
{
    if (preg_match('/<' . $tag . '>\s*([^<\n]*)/i', $block, $m)) {
        return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }
    return '';
}

function imp_ofx_raw($text)
{
    $raw = [];
    $blocks = preg_split('/<STMTTRN>/i', $text);
    array_shift($blocks); // ce qui précède la 1re opération
    foreach ($blocks as $block) {
        $block = preg_split('/<\/STMTTRN>/i', $block)[0];
        $name = imp_ofx_field($block, 'NAME');
        $memo = imp_ofx_field($block, 'MEMO');
        $label = $name;
        if ($memo !== '' && stripos($name, $memo) === false) {
            $label = $name === '' ? $memo : $name . ' — ' . $memo;
        }
        $raw[] = [
            'date' => imp_ofx_field($block, 'DTPOSTED'),
            'amount' => str_replace(',', '.', imp_ofx_field($block, 'TRNAMT')), // en OFX, la virgule est toujours décimale
            'label' => $label,
            'fitid' => imp_ofx_field($block, 'FITID'), // identifiant unique donné par la banque
        ];
    }
    return $raw;
}

/* ---------- QIF ---------- */

// Une opération par bloc terminé par "^" : D = date, T = montant, P = bénéficiaire, M = note
function imp_qif_raw($text)
{
    $raw = [];
    $r = ['date' => '', 'amount' => '', 'label' => ''];
    $memo = '';
    foreach (explode("\n", $text) as $line) {
        $code = substr($line, 0, 1);
        $value = trim(substr($line, 1));
        if ($code === 'D') {
            $r['date'] = $value;
        } elseif ($code === 'T' || $code === 'U') {
            $r['amount'] = $value;
        } elseif ($code === 'P') {
            $r['label'] = $value;
        } elseif ($code === 'M') {
            $memo = $value;
        } elseif ($code === '^') {
            if ($r['label'] === '') {
                $r['label'] = $memo;
            }
            if ($r['date'] !== '') {
                $raw[] = $r;
            }
            $r = ['date' => '', 'amount' => '', 'label' => ''];
            $memo = '';
        }
    }
    return $raw;
}

/* ---------- Commun aux 3 formats ---------- */

// Lignes brutes du fichier, selon son format
function imp_raw($import, $cfg)
{
    if ($import['kind'] === 'ofx') {
        return imp_ofx_raw($import['text']);
    }
    if ($import['kind'] === 'qif') {
        return imp_qif_raw($import['text']);
    }
    return imp_csv_raw($import['text'], $cfg);
}

// Réglages devinés pour un fichier
function imp_guess($import)
{
    if ($import['kind'] === 'csv') {
        return imp_guess_csv($import['text']);
    }
    $raw = imp_raw($import, []);
    return [
        'sep' => ';', 'skip' => 0, 'header' => false, 'cols' => [],
        'date' => $import['kind'] === 'ofx' ? 'compact' : imp_guess_date_format(array_column($raw, 'date')),
        'dec' => $import['kind'] === 'ofx' ? '.' : imp_guess_decimal(array_column($raw, 'amount')),
        'invert' => false,
        'monthly' => true,
    ];
}

// "Empreinte" d'un type de fichier : sert à retrouver les réglages de la dernière fois
function imp_signature($import)
{
    if ($import['kind'] !== 'csv') {
        return sha1($import['kind']);
    }
    $first = strtok($import['text'], "\n");
    return sha1('csv|' . imp_norm(preg_replace('/\d/', '', (string) $first)));
}

// Vérifie les réglages envoyés par le formulaire (on ne fait jamais confiance au navigateur)
function imp_clean_cfg($post, $ncols)
{
    $cfg = [
        'sep' => array_key_exists($post['sep'] ?? '', imp_separators()) ? $post['sep'] : ';',
        'skip' => max(0, min(19, (int) ($post['skip'] ?? 0))),
        'header' => !empty($post['header']),
        'cols' => [],
        'date' => array_key_exists($post['date'] ?? '', imp_date_formats()) ? $post['date'] : 'dmY',
        'dec' => array_key_exists($post['dec'] ?? '', imp_decimals()) ? $post['dec'] : ',',
        'invert' => !empty($post['invert']),
        'monthly' => !empty($post['monthly']),
    ];
    $roles = imp_roles();
    for ($i = 0; $i < min($ncols, 60); $i++) {
        $role = $post['cols'][$i] ?? '';
        $cfg['cols'][$i] = is_string($role) && array_key_exists($role, $roles) ? $role : '';
    }
    return $cfg;
}

// Ce qui manque pour pouvoir importer un CSV (message d'aide), ou '' si tout va bien
function imp_missing($import, $cfg)
{
    if ($import['kind'] !== 'csv') {
        return '';
    }
    if (!in_array('date', $cfg['cols'], true)) {
        return 'Choisis la colonne qui contient la date.';
    }
    if (!array_intersect(['amount', 'debit', 'credit'], $cfg['cols'])) {
        return 'Choisis la colonne du montant (ou les colonnes Débit et Crédit).';
    }
    return '';
}

// Libellé simplifié pour reconnaître un commerçant : "CB CARREFOUR 12/11 X1234" -> "cb carrefour x"
function imp_label_key($label)
{
    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]/', ' ', imp_norm($label))));
}

// Mot-clé reconnu dans le libellé : ['slug' => catégorie, 'word' => mot trouvé], ou null
// ("OPENAI *CHATGPT SUBSCR" et "OpenAI" donnent le même mot : openai)
function imp_match($label, $type)
{
    $l = ' ' . imp_label_key($label) . ' ';
    // virement entre personnes ("Virement à Claude Martin") : pas de devinette par mot-clé
    if (preg_match('/^ (vir|virement|to|transfer|paiement envoye|payment from|from|de) /', $l)) {
        return null;
    }
    $words = $type === 'income' ? [
        'bourse' => ['crous', 'bourse'],
        'salaire' => ['salaire', 'paie', 'paye', 'remuneration', 'payroll', 'salary'],
    ] : [
        'nourriture' => ['uber eats', 'ubereats', 'deliveroo', 'just eat', 'carrefour', 'leclerc', 'auchan', 'lidl', 'aldi',
            'super u', 'hyper u', 'intermarche', 'monoprix', 'franprix', 'casino', 'netto', 'picard', 'mcdo', 'mc donald',
            'mcdonald', 'burger', 'kfc', 'boulangerie', 'restaurant', 'resto', 'pizza', 'sushi', 'starbucks', 'crous'],
        'transports' => ['sncf', 'ratp', 'navigo', 'uber', 'bolt', 'blablacar', 'air france', 'air caraibes', 'corsair',
            'total', 'esso', 'shell', 'bp ', 'carburant', 'essence', 'station', 'peage', 'parking', 'bus', 'tram', 'lime'],
        'abonnements' => ['netflix', 'spotify', 'deezer', 'disney', 'prime video', 'amazon prime', 'canal', 'youtube',
            'apple com', 'icloud', 'google one', 'google storage', 'free mobile', 'orange', 'sfr', 'bouygues', 'red by', 'sosh',
            'abonnement', 'basic fit', 'fitness', 'openai', 'chatgpt', 'claude', 'anthropic', 'mistral', 'perplexity', 'midjourney',
            'notion', 'adobe', 'microsoft', 'office', 'canva', 'github', 'dropbox', 'playstation plus', 'game pass', 'crunchyroll',
            'paramount', 'audible', 'kindle', 'duolingo', 'nordvpn', 'proton', 'twitch', 'patreon', 'discord', 'snapchat'],
        'loyer' => ['loyer', 'bailleur', 'foncia', 'nexity', 'residence'],
        'sante' => ['pharmacie', 'pharma', 'medecin', 'docteur', 'dentiste', 'doctolib', 'mutuelle', 'hopital', 'clinique', 'opticien'],
        'etudes' => ['universite', 'fac ', 'librairie', 'gibert', 'papeterie', 'cours', 'scolarite', 'cvec'],
        'investissement' => ['trade republic', 'degiro', 'etoro', 'bourse direct', 'pea', 'livret', 'epargne', 'crypto', 'binance', 'coinbase'],
        'loisirs' => ['cinema', 'ugc', 'pathe', 'gaumont', 'steam', 'playstation', 'nintendo', 'xbox', 'concert', 'fnac spectacle', 'bar ', 'bowling'],
        'shopping' => ['amazon', 'zara', 'h m', 'fnac', 'darty', 'decathlon', 'ikea', 'shein', 'primark', 'kiabi', 'cdiscount', 'action', 'sephora'],
    ];
    foreach ($words as $slug => $list) {
        foreach ($list as $word) {
            if (strpos($l, ' ' . $word) !== false) {
                return ['slug' => $slug, 'word' => $word];
            }
        }
    }
    return null;
}

// Catégorie devinée par mots-clés (slug), ou '' si on ne sait pas
function imp_guess_slug($label, $type)
{
    $m = imp_match($label, $type);
    return $m ? $m['slug'] : '';
}

// Virement entre personnes, change de devise, rechargement... (jamais "Chaque mois" automatiquement)
function imp_is_transfer($label)
{
    $l = ' ' . imp_label_key($label) . ' ';
    return (bool) preg_match('/^ (vir|virt|virement|transfer|transfert|to|from|de|a|paiement envoye|payment from|payment to|envoye|envoi|recu|money added|top up|rechargement|change|exchange|echange) /', $l);
}

// Sens attendu d'après le libellé : -1 = dépense, 1 = revenu, 0 = on ne sait pas
// ("To Riley" ou "Netflix" sont des dépenses, "Virement de Vanessa" ou "Remboursement" des revenus)
function imp_sign_hint($label)
{
    $l = ' ' . imp_label_key($label) . ' ';
    // "Paiement envoyé par Marie" (Revolut) : c'est Marie qui paie, donc un revenu
    if (preg_match('/^ (paiement envoye par|paiement recu|payment received|envoye par) /', $l)) {
        return 1;
    }
    if (preg_match('/^ (to|virement a|virement vers|vir a|vir sepa emis|paiement envoye|payment to|envoye a|envoi a|change en|exchange to|prlv|prelevement|cb|carte|retrait|withdrawal|atm) /', $l)) {
        return -1;
    }
    if (preg_match('/^ (from|virement de|vir de|vir sepa recu|payment from|recu de|remboursement|refund|top up|rechargement|money added|salaire|cashback) /', $l)) {
        return 1;
    }
    $expense = imp_guess_slug($label, 'expense');
    $income = imp_guess_slug($label, 'income');
    if ($expense !== '' && $income === '') {
        return -1;
    }
    if ($income !== '' && $expense === '') {
        return 1;
    }
    return 0;
}

/*
  Transforme les lignes brutes en opérations prêtes à enregistrer, et dit pour chacune
  si elle est nouvelle ou déjà là :
   - "deja"    : déjà importée (même identifiant d'import) -> jamais réimportée
   - "doublon" : une opération du même jour, même montant et même sens existe déjà
   - "mensuel" : correspond à une opération "Chaque mois" déjà enregistrée
   - "nouveau" : à importer
*/
function imp_operations($import, $cfg, $user_id)
{
    $raw = imp_raw($import, $cfg);
    $result = ['ops' => [], 'ignored' => 0, 'too_many' => count($raw) > IMP_MAX_ROWS,
               'signs' => ['agree' => 0, 'disagree' => 0, 'examples' => []]];
    $raw = array_slice($raw, 0, IMP_MAX_ROWS);

    // catégories : slug -> [id, type]
    $cats = [];
    foreach (get_categories() as $c) {
        $cats[$c['slug']] = ['id' => (int) $c['id'], 'type' => $c['type'], 'name' => $c['name'], 'emoji' => $c['emoji']];
    }
    $by_id = [];
    foreach ($cats as $slug => $c) {
        $by_id[$c['id']] = $slug;
    }
    $default = ['expense' => isset($cats['autres']) ? 'autres' : '', 'income' => isset($cats['revenus']) ? 'revenus' : ''];
    foreach ($cats as $slug => $c) {
        if ($default[$c['type']] === '') {
            $default[$c['type']] = $slug;
        }
    }

    // ce que l'utilisateur a déjà
    $uids = [];
    $same = [];      // "date|montant|sens" -> nombre
    $monthly = [];   // opérations "Chaque mois"
    $known = [];     // libellé simplifié -> catégorie déjà choisie par l'utilisateur
    $rows = db_all('SELECT t.uid, t.label, t.amount, t.date, t.recurring, t.end_date, t.category_id, c.type
                    FROM transactions t JOIN categories c ON c.id = t.category_id WHERE t.user_id = ? ORDER BY t.date',
        'i', [$user_id]);
    foreach ($rows as $r) {
        $uids[$r['uid']] = true;
        $key = $r['date'] . '|' . number_format((float) $r['amount'], 2, '.', '') . '|' . $r['type'];
        $same[$key] = ($same[$key] ?? 0) + 1;
        if ($r['recurring']) {
            $monthly[] = $r;
        }
        $known[imp_label_key($r['label'])] = $by_id[(int) $r['category_id']] ?? null;
    }

    $seen = []; // opérations identiques dans le même fichier (2 cafés le même jour)
    foreach ($raw as $r) {
        $date = imp_date($r['date'], $cfg['date']);
        if (isset($r['amount']) && $r['amount'] !== null && $r['amount'] !== '') {
            $amount = imp_amount($r['amount'], $cfg['dec']);
        } else {
            $debit = imp_amount($r['debit'] ?? '', $cfg['dec']);
            $credit = imp_amount($r['credit'] ?? '', $cfg['dec']);
            $amount = ($debit === null && $credit === null) ? null : abs((float) $credit) - abs((float) $debit);
        }
        if (!$date || $amount === null || abs($amount) < 0.01 || abs($amount) > 10000000) {
            $result['ignored']++; // ligne de total, ligne vide, solde...
            continue;
        }
        if ($cfg['invert']) {
            $amount = -$amount;
        }
        $type = $amount < 0 ? 'expense' : 'income';
        $value = round(abs($amount), 2);
        $label = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $r['label'])), 0, 100);
        if ($label === '') {
            $label = $type === 'income' ? 'Revenu importé' : 'Dépense importée';
        }

        // le sens lu colle-t-il au libellé ? (sert à repérer des signes inversés)
        $hint = imp_sign_hint($label);
        if ($hint !== 0) {
            if (($hint < 0) === ($type === 'expense')) {
                $result['signs']['agree']++;
            } else {
                $result['signs']['disagree']++;
                $example = $label . ' (' . ($type === 'income' ? '+' : '−') . euros($value) . ')';
                if (count($result['signs']['examples']) < 3 && !in_array($example, $result['signs']['examples'], true)) {
                    $result['signs']['examples'][] = $example;
                }
            }
        }

        // identifiant d'import : le même fichier réimporté donne les mêmes identifiants
        if (!empty($r['fitid'])) {
            $uid = 'ofx' . substr(sha1($r['fitid'] . '|' . $date . '|' . $value), 0, 37);
        } else {
            $base = $date . '|' . $value . '|' . $type . '|' . imp_norm($label);
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $uid = 'imp' . substr(sha1($base . '|' . $seen[$base]), 0, 37);
        }

        // catégorie : celle déjà choisie pour ce libellé, sinon mots-clés, sinon "Autres"
        $slug = $known[imp_label_key($label)] ?? null;
        if (!$slug || !isset($cats[$slug]) || $cats[$slug]['type'] !== $type) {
            $slug = imp_guess_slug($label, $type);
        }
        if ($slug === '' || !isset($cats[$slug]) || $cats[$slug]['type'] !== $type) {
            $slug = $default[$type] !== '' ? $default[$type] : (string) key($cats);
        }

        // déjà là ?
        $status = 'nouveau';
        $key = $date . '|' . number_format($value, 2, '.', '') . '|' . $type;
        if (isset($uids[$uid])) {
            $status = 'deja';
        } elseif (!empty($same[$key])) {
            $status = 'doublon';
            $same[$key]--;
        } else {
            foreach ($monthly as $m) {
                $day_gap = abs((int) substr($m['date'], 8, 2) - (int) substr($date, 8, 2));
                $same_amount = abs((float) $m['amount'] - $value) < 0.01 && ($day_gap <= 3 || $day_gap >= 27);
                // même libellé, montant proche (abonnement payé en dollars : le prix en euros bouge un peu)
                $same_label = imp_label_key($m['label']) === imp_label_key($label) && abs((float) $m['amount'] - $value) <= 0.2 * $value;
                // opération « Chaque année » (recurring = 12) : seulement le même mois
                $right_month = (int) $m['recurring'] !== 12 || substr($m['date'], 5, 2) === substr($date, 5, 2);
                if ($m['type'] === $type && $right_month && $date >= $m['date'] && (!$m['end_date'] || $date <= $m['end_date'])
                    && ($same_amount || $same_label)) {
                    $status = 'mensuel';
                    break;
                }
            }
        }

        $result['ops'][] = [
            'uid' => $uid, 'date' => $date, 'label' => $label, 'amount' => $value, 'type' => $type,
            'category' => $slug, 'category_id' => $cats[$slug]['id'] ?? 0, 'status' => $status, 'recurring' => 0,
        ];
    }

    imp_find_monthly($result['ops'], $cfg['monthly'] ?? true);
    return $result;
}

/*
  Opérations mensuelles ("Chaque mois") :
  - un abonnement ou un loyer (catégorie devinée) payé au moins 2 mois de suite ;
  - ou la même opération (même libellé, montant à 10 % près) au moins 3 mois de suite.
  ET elle doit être encore active : payée dans les 40 derniers jours du relevé.
  Un abonnement résilié (Netflix il y a 3 ans) reste donc une suite d'opérations normales,
  et ne revient pas tout seul dans les mois suivants.
  Les virements entre personnes ne deviennent jamais "Chaque mois" tout seuls.

  "De suite" = chaque paiement tombe 20 à 45 jours après le précédent : un abonnement
  payé le 31 octobre puis le 1er décembre compte, et un 2e paiement dans le même mois
  (crédit API OpenAI, achat in-app) reste une opération normale au lieu de tout bloquer.
  Le prix peut bouger un peu d'un mois à l'autre (abonnement payé en dollars).

  Les paiements passés restent des opérations normales (l'historique garde les vrais montants)
  et seul le DERNIER est coché "Chaque mois" : il revient tout seul les mois suivants,
  au prix actuel.
*/
function imp_find_monthly(&$ops, $auto)
{
    if (!$auto || !$ops) {
        return;
    }
    $file_end = max(array_column($ops, 'date'));
    // relevé trop ancien : impossible de savoir ce qui continue aujourd'hui
    if ($file_end < date('Y-m-d', strtotime('-60 days'))) {
        return;
    }
    $still_paid = date('Y-m-d', strtotime($file_end . ' -40 days'));

    // regroupe les paiements d'un même commerçant
    $groups = [];
    foreach ($ops as $i => $op) {
        if (imp_is_transfer($op['label']) && $op['category'] !== 'loyer') {
            continue;
        }
        $match = imp_match($op['label'], $op['type']);
        $merchant = $match && in_array($match['slug'], ['abonnements', 'loyer'], true) ? $match['word'] : imp_label_key($op['label']);
        $groups[$op['type'] . '|' . $merchant][] = $i;
    }
    $day = function ($date) {
        return (int) floor(strtotime($date . ' 12:00:00') / 86400);
    };

    foreach ($groups as $list) {
        // du plus récent au plus ancien
        usort($list, function ($a, $b) use ($ops) {
            return strcmp($ops[$b]['date'], $ops[$a]['date']);
        });
        $first = $ops[$list[0]];
        $subscription = $first['type'] === 'expense' && in_array($first['category'], ['abonnements', 'loyer'], true);
        // courses, transports, shopping... : même montant par hasard, pas un abonnement
        if (in_array($first['category'], ['nourriture', 'transports', 'shopping', 'loisirs', 'imprevus'], true)) {
            continue;
        }
        $tolerance = $subscription ? .2 : .1;

        // la plus longue chaîne de paiements mensuels qui finit par un paiement récent
        $best = [];
        foreach ($list as $start) {
            if ($ops[$start]['date'] < $still_paid) {
                break;
            }
            $run = [$start];
            $cur = $start;
            while (true) {
                $next = null;
                foreach ($list as $i) {
                    $gap = $day($ops[$cur]['date']) - $day($ops[$i]['date']);
                    $diff = abs($ops[$i]['amount'] - $ops[$cur]['amount']);
                    if ($gap < 20 || $gap > 45 || $diff > $tolerance * $ops[$cur]['amount']) {
                        continue;
                    }
                    // plusieurs candidats : le montant le plus proche
                    if ($next === null || $diff < abs($ops[$next]['amount'] - $ops[$cur]['amount'])) {
                        $next = $i;
                    }
                }
                if ($next === null) {
                    break;
                }
                $run[] = $next;
                $cur = $next;
            }
            if (count($run) > count($best)) {
                $best = $run;
            }
        }
        if (count($best) < ($subscription ? 2 : 3)) {
            continue;
        }
        // le dernier paiement devient "Chaque mois" (s'il n'est pas déjà dans Financity)
        if ($ops[$best[0]]['status'] === 'nouveau') {
            $ops[$best[0]]['recurring'] = 1;
        }
    }
}

// Enregistre les opérations choisies ; renvoie le nombre ajouté
function imp_save($user_id, $ops, $with_duplicates)
{
    $added = 0;
    mysqli_begin_transaction(db());
    foreach ($ops as $op) {
        $wanted = $op['status'] === 'nouveau' || ($with_duplicates && $op['status'] === 'doublon');
        if (!$wanted || !$op['category_id']) {
            continue;
        }
        // INSERT IGNORE + clé unique (user_id, uid) : jamais deux fois la même ligne
        $added += db_exec('INSERT IGNORE INTO transactions (user_id, uid, category_id, label, amount, date, recurring)
                           VALUES (?, ?, ?, ?, ?, ?, ?)', 'isisdsi',
            [$user_id, $op['uid'], $op['category_id'], $op['label'], $op['amount'], $op['date'], $op['recurring']]);
    }
    if (account_full($user_id)) {
        mysqli_rollback(db());
        flash(ACCOUNT_FULL_TEXT, 'error');
        return 0;
    }
    mysqli_commit(db());
    return $added;
}

/* ---------- Réglages mémorisés (table import_formats) ---------- */

function imp_saved_cfg($user_id, $signature)
{
    $row = db_one('SELECT settings FROM import_formats WHERE user_id = ? AND signature = ?', 'is', [$user_id, $signature]);
    $cfg = $row ? json_decode($row['settings'], true) : null;
    return is_array($cfg) ? $cfg : null;
}

function imp_remember_cfg($user_id, $signature, $cfg)
{
    db_exec('INSERT INTO import_formats (user_id, signature, settings) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_at = CURRENT_TIMESTAMP',
        'iss', [$user_id, $signature, json_encode($cfg)]);
}
