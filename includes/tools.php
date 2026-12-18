<?php
/* =========================================================
   Financity — includes/tools.php
   Le dossier « Outils » de la barre du haut : un bouton qui ouvre
   un petit panneau en verre, comme un dossier d'applis sur téléphone.
   Utilisé par index.php (tableau de bord) et includes/header.php
   (les autres pages). Ouverture / fermeture : assets/js/outils.js
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/icons.php';

// Le bouton (à mettre dans .top-actions)
function tools_button()
{
    return '<button type="button" class="icon-btn tools-btn" id="toolsBtn" title="Outils" aria-label="Outils"'
         . ' aria-haspopup="true" aria-expanded="false" aria-controls="toolsPanel">' . icon_svg('outils') . '</button>';
}

// Le panneau (à mettre APRÈS la barre du haut, pour que son verre floute bien la page)
// $root : '' ou '../' depuis admin/
function tools_panel($root, $user)
{
    $apps = [
        ['avis', 'Avis', 'avis.php', '#ffb300'],
        ['meteo', 'Weather report', 'weather-report.php', '#0a84ff'],
        ['importer', 'Importer', 'importer.php', '#30d158'],
        ['exporter', 'Exporter', 'export.php', '#bf5af2'],
        ['nouveautes', 'Nouveautés', 'nouveautes.php', '#ff375f'],
    ];
    if ($user['role'] === 'admin') {
        $apps[] = ['admin', 'Administration', 'admin/index.php', '#ff9f0a'];
    }
    $html = '<div class="tools-panel glass" id="toolsPanel" role="menu" aria-label="Outils" hidden>'
          . '<p class="tools-title">Outils</p><div class="tools-grid">';
    foreach ($apps as $i => $a) {
        $html .= '<a class="tool-app" role="menuitem" href="' . e($root . $a[2]) . '" style="--c:' . e($a[3]) . ';--i:' . $i . '">'
               . '<span class="tool-icon">' . icon_svg($a[0]) . '</span><span class="tool-name">' . e($a[1]) . '</span></a>';
    }
    return $html . '</div></div>';
}
