<?php
/* =========================================================
   Financity — preferences.php
   Toutes les actions qui AJOUTENT, MODIFIENT ou SUPPRIMENT
   les cookies de préférences :
     fin_theme   thème clair / sombre
     fin_discret mode discret (montants floutés)
     fin_vue     vue par défaut (jour / mois / année)
     fin_email   email retenu pour la connexion
   ========================================================= */

require_once __DIR__ . '/includes/functions.php';

csrf_check();
$action = $_POST['action'] ?? '';
$list = pref_list();

switch ($action) {
    case 'theme': // bascule clair <-> sombre
        set_pref('fin_theme', pref('fin_theme') === 'dark' ? 'light' : 'dark');
        break;

    case 'discret': // bascule du mode discret
        set_pref('fin_discret', pref('fin_discret') === '1' ? '0' : '1');
        break;

    case 'set': // modification d'un cookie depuis la page "Mon compte"
        $name = $_POST['name'] ?? '';
        $value = $_POST['value'] ?? '';
        if (isset($list[$name]) && $list[$name]['values'] !== null && in_array($value, $list[$name]['values'], true)) {
            set_pref($name, $value);
            flash('Préférence « ' . $list[$name]['label'] . ' » enregistrée.');
        }
        break;

    case 'delete': // suppression d'un cookie
        $name = $_POST['name'] ?? '';
        if (isset($list[$name])) {
            delete_pref($name);
            flash('Cookie « ' . $list[$name]['label'] . ' » supprimé.');
        }
        break;

    case 'reset': // suppression de tous les cookies de préférences
        foreach (array_keys($list) as $name) {
            delete_pref($name);
        }
        flash('Toutes tes préférences ont été effacées.');
        break;
}

redirect(safe_return($_POST['retour'] ?? ''));
