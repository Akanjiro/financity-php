<?php
/* =========================================================
   Financity — includes/icons.php
   Icônes des catégories, dessinées en SVG (traits simples).
   Pourquoi pas des emojis ? Chaque navigateur / téléphone
   dessine les emojis à sa façon (et certains ne les ont pas) :
   un SVG s'affiche pareil partout et prend la couleur du texte.
   Le JavaScript du tableau de bord reçoit ces mêmes icônes
   (window.FINANCITY.categories[...].icon).
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

// Traits de chaque icône (dessin sur une grille de 24 x 24)
function icon_paths()
{
    return [
        'loyer' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        'nourriture' => '<path d="M7 3v18"/><path d="M4.5 3v5a2.5 2.5 0 0 0 5 0V3"/><path d="M17 21V3c-2 1-3.2 3.5-3.2 7v3H17"/>',
        'abonnements' => '<rect x="3" y="4.5" width="18" height="12.5" rx="2.5"/><path d="M8 21h8"/><path d="M10.5 8.3v5l4-2.5z"/>',
        'transports' => '<rect x="5" y="3" width="14" height="15" rx="3"/><path d="M5 11h14"/><path d="M8 18v2.5M16 18v2.5"/><path d="M8.5 14.5h.01M15.5 14.5h.01"/>',
        'investissement' => '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'etudes' => '<path d="M12 6.5C10 5 7 4.5 3.5 4.5v13c3.5 0 6.5.5 8.5 2 2-1.5 5-2 8.5-2v-13c-3.5 0-6.5.5-8.5 2z"/><path d="M12 6.5V19.5"/>',
        'sante' => '<path d="M10.5 20.5a5 5 0 0 1-7-7l6-6a5 5 0 0 1 7 7z"/><path d="m8.5 8.5 7 7"/>',
        'loisirs' => '<rect x="2.5" y="6.5" width="19" height="11" rx="4"/><path d="M7.5 10v4M5.5 12h4"/><path d="M15.5 11h.01M18 13.5h.01"/>',
        'shopping' => '<path d="M5 8h14l-1.2 12.5H6.2z"/><path d="M9 10.5V6.5a3 3 0 0 1 6 0v4"/>',
        'imprevus' => '<path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9.5v4M12 17h.01"/>',
        'autres' => '<path d="m12 2.8 8 4.5v9.4l-8 4.5-8-4.5V7.3z"/><path d="m4 7.3 8 4.5 8-4.5M12 11.8v9.4"/>',
        'bourse' => '<path d="m2 9 10-5 10 5-10 5z"/><path d="M6 11v5c2.5 2.2 9.5 2.2 12 0v-5"/><path d="M22 9v5"/>',
        'salaire' => '<rect x="3" y="7" width="18" height="13" rx="2.5"/><path d="M9 7V5.5A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5V7"/><path d="M3 13h18"/>',
        'revenus' => '<path d="M19 7V5.5A1.5 1.5 0 0 0 17.5 4H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6"/><path d="M16.5 14h.01"/>',
        // dossier « Outils » de la barre du haut
        'outils' => '<rect x="3" y="7.5" width="18" height="12.5" rx="2.5"/><path d="M9 7.5V5.5A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5v2"/><path d="M3 12.5h18"/><path d="M9.5 11v3M14.5 11v3"/>',
        'avis' => '<path d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/>',
        'meteo' => '<path d="M7.5 19a4 4 0 0 1-.6-7.96A5.5 5.5 0 0 1 17.4 9.6 3.5 3.5 0 0 1 17 19z"/><path d="M15 4.5V3M19.5 6l1-1M21 10h1.5"/>',
        'importer' => '<path d="M12 3.5v11"/><path d="m7.5 10 4.5 4.5 4.5-4.5"/><path d="M4 16v2.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V16"/>',
        'exporter' => '<path d="M12 14.5v-11"/><path d="m7.5 8 4.5-4.5L16.5 8"/><path d="M4 16v2.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V16"/>',
        'nouveautes' => '<path d="M12 3v3M12 18v3M3 12h3M18 12h3"/><path d="m5.6 5.6 2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/>',
        'admin' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5l-5.6 5.6a1.8 1.8 0 0 0 2.5 2.5l5.6-5.6a4 4 0 0 0 5-5.4l-2.4 2.4-2.1-.4-.4-2.1z"/>',
        // icônes « techniques »
        'cadenas' => '<rect x="5" y="11" width="14" height="10" rx="2.5"/><path d="M8 11V7.5a4 4 0 0 1 8 0V11"/>',
        'etiquette' => '<path d="M3 12V4.5A1.5 1.5 0 0 1 4.5 3H12l9 9-9 9z"/><path d="M7.5 7.5h.01"/>',
    ];
}

// Une icône complète, prête à mettre dans la page.
// Une catégorie créée par l'admin sans icône prévue reçoit l'icône « étiquette ».
function icon_svg($name)
{
    $paths = icon_paths();
    $inner = $paths[$name] ?? $paths['etiquette'];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}
