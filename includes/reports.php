<?php
/* =========================================================
   Financity — includes/reports.php
   Listes du « Weather report » (types, pages, statuts),
   partagées par weather-report.php et admin/weather-report.php.
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/functions.php';

function report_kinds()
{
    return ['bug' => '🐛 Bug', 'affichage' => '🎨 Affichage', 'lenteur' => '🐢 Lenteur', 'idee' => '💡 Idée', 'autre' => '💬 Autre'];
}

function report_pages()
{
    return [
        'tableau' => 'Tableau de bord',
        'ajout' => "Fenêtre d'ajout d'une opération",
        'graphiques' => 'Graphiques',
        'objectifs' => 'Objectifs / reste à vivre',
        'import' => 'Import de relevé',
        'compte' => 'Mon compte',
        'connexion' => 'Connexion / inscription',
        'mobile' => 'Sur téléphone',
        'autre' => 'Ailleurs',
    ];
}

// Statuts, façon bulletin météo
function report_statuses()
{
    return [
        'nouveau' => ['⛈️ Nouveau', 'warn'],
        'en_cours' => ['🌦️ En cours', 'info'],
        'resolu' => ['☀️ Résolu', 'ok'],
        'classe' => ['🌫️ Classé', 'off'],
    ];
}

function report_status_chip($status)
{
    $s = report_statuses()[$status] ?? [$status, 'off'];
    return '<span class="chip status ' . e($s[1]) . '">' . e($s[0]) . '</span>';
}
