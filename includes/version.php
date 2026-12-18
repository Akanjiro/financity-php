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

const FIN_VERSION = '1.4.0';

function fin_versions()
{
    return [
        ['1.4.0', '2026-12-18', 'Installable comme une appli', [
            'Financity s\'installe sur l\'écran d\'accueil du téléphone (Safari : Partager → Sur l\'écran d\'accueil ; Chrome : Installer l\'appli), avec sa propre icône, en plein écran.',
            'Le CSS, le JavaScript et les icônes restent sur l\'appareil : les pages s\'ouvrent plus vite. Tes données, elles, viennent toujours du serveur.',
            'Après une mise à jour, le tableau de bord annonce la nouvelle version une fois, avec un lien vers cette page.',
            'Numéro de version en bas de chaque page et dans Administration ; page « Nouveautés » dans le dossier Outils.',
        ]],
        ['1.3.0', '2026-12-18', 'Plus sûr', [
            'Politique de sécurité du contenu (CSP) : le navigateur refuse tout JavaScript qui ne vient pas du site, même si quelqu\'un réussissait à en glisser un dans une page.',
            'Changer son mot de passe (ou le réinitialiser) déconnecte tous ses autres appareils.',
            'Inscription : 5 comptes par heure maximum depuis une même connexion, et un piège invisible pour les robots.',
            'Mot de passe oublié : 10 demandes par heure maximum depuis une même connexion, en plus de la limite par compte.',
            'Mots de passe re-chiffrés automatiquement à la connexion si PHP propose un chiffrement plus solide.',
            'Sessions plus strictes (identifiant inventé refusé, jamais dans l\'adresse), version de PHP cachée, caméra / micro / position bloqués, isolation des fenêtres (COOP / CORP).',
            'api.php : 5 000 éléments maximum par envoi.',
        ]],
        ['1.2.0', '2026-12-18', 'Plus rapide', [
            'Tableau de bord jusqu\'à 10 fois plus rapide sur une année chargée (300 ms -> 30 ms pour 3 000 opérations), 2 fois plus rapide sur un jour ou un mois.',
            'Les calculs (totaux, courbe, reste à vivre, simulateur) sont gardés en mémoire au lieu d\'être refaits 15 fois à chaque affichage.',
            'Les opérations « Chaque mois » ne sont plus recalculées depuis l\'an 2000 pour le simulateur.',
            'La liste des opérations s\'affiche par paquets de 60 : les suivantes arrivent quand on fait défiler.',
            'Pages envoyées compressées (gzip) : le tableau de bord pèse environ 10 fois moins lourd à télécharger.',
            'JavaScript chargé sans bloquer l\'affichage de la page (defer).',
            'Base de données : une requête au lieu de deux pour enregistrer une opération, étiquettes enregistrées en une fois, requêtes préparées réutilisées (imports plus rapides), catégories lues une seule fois par page.',
        ]],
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
