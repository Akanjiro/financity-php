<?php
/* =========================================================
   Financity — includes/version.php
   Numéro de version du site et journal des nouveautés.

   Règle : MAJEURE.MINEURE.CORRECTIF
   - chaque optimisation ou nouvelle fonctionnalité : +1 au 2e chiffre (1.1.0 -> 1.2.0)
   - une simple correction de bug : +1 au 3e chiffre (1.2.0 -> 1.2.1)
   - une refonte complète : +1 au 1er chiffre (1.x -> 2.0.0)

   Le numéro sert aussi à forcer le navigateur à recharger le CSS et
   le JavaScript après une mise à jour (style.css?v=1.2.0).
   Il s'affiche en bas des pages, dans Administration et dans
   nouveautes.php (le journal ci-dessous, du plus récent au plus ancien).
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

const FIN_VERSION = '1.1.0';

function fin_versions()
{
    return [
        ['1.1.0', '2026-12-18', 'Export réimportable', [
            '« Exporter mes données » donne maintenant un fichier CSV (lisible dans Excel ou Numbers) au lieu d\'un fichier JSON.',
            '« Importer » reconnaît ce fichier et le restaure à l\'identique : catégories, étiquettes, « Chaque mois / année », dates de fin, opérations masquées.',
            'Les anciennes sauvegardes JSON sont toujours acceptées (avec les objectifs et les réglages).',
            'Restaurer deux fois le même fichier ne crée jamais de doublon.',
            'Un libellé qui commence par = + - @ ne peut pas devenir une formule dans Excel.',
        ]],
        ['1.0.0', '2026-12-15', 'Version de départ', [
            'Tableau de bord, comptes, administration, import de relevés bancaires, avis, Weather report, dossier Outils, mode maintenance.',
        ]],
    ];
}
