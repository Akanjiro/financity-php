<?php
/* =========================================================
   Financity — includes/maintenance.php
   Mode maintenance : pendant une mise à jour, les visiteurs
   voient une page « Maintenance » au lieu du site.
   - on l'active depuis Administration (ou en créant le fichier
     maintenance.flag à la racine du site, par SSH) ;
   - les administrateurs continuent de voir le site pour tester ;
   - la page de connexion reste ouverte (pour qu'un admin puisse entrer).
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

// Le mode est activé tant que ce fichier existe (il n'est pas envoyé sur Git : voir .gitignore)
const MAINTENANCE_FLAG = __DIR__ . '/../maintenance.flag';

function maintenance_on()
{
    return is_file(MAINTENANCE_FLAG);
}

// Active ou désactive ; renvoie false si PHP n'a pas le droit d'écrire dans le dossier du site
function maintenance_set($on)
{
    if ($on) {
        return maintenance_on() || @file_put_contents(MAINTENANCE_FLAG, date('c') . "\n") !== false;
    }
    return !maintenance_on() || @unlink(MAINTENANCE_FLAG);
}

// Appelée par includes/auth.php, donc sur toutes les pages et sur api.php
function maintenance_gate($user)
{
    if (!maintenance_on() || ($user && $user['role'] === 'admin')) {
        return;
    }
    if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['connexion.php', 'deconnexion.php', 'install.php'], true)) {
        return;
    }
    http_response_code(503);           // "service indisponible pour le moment"
    header('Retry-After: 600');        // les robots repasseront dans 10 minutes
    header('Cache-Control: no-store');

    // api.php : réponse en JSON (le tableau de bord affiche un message)
    if (defined('FIN_API')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erreur' => 'Maintenance en cours'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // chemin vers la racine du site (les pages d'admin sont un dossier plus bas)
    $root = preg_match('#/admin$#', dirname($_SERVER['SCRIPT_NAME'] ?? '')) ? '../' : '';
    $theme = pref('fin_theme');
    ?>
<!DOCTYPE html>
<html lang="fr" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <!-- la page se recharge toute seule chaque minute : le site revient dès la fin de la mise à jour -->
  <meta http-equiv="refresh" content="60">
  <title>Maintenance — Financity</title>
  <link rel="stylesheet" href="<?= $root ?>assets/css/style.css?v=<?= FIN_VERSION ?>">
  <link rel="stylesheet" href="<?= $root ?>assets/css/php.css?v=<?= FIN_VERSION ?>">
</head>
<body>
  <div class="bg">
    <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
    <span class="blob b4"></span><span class="blob b5"></span>
  </div>
  <main class="maintenance">
    <section class="card glass maintenance-card">
      <div class="maintenance-icon" aria-hidden="true">🛠️</div>
      <h1>Maintenance</h1>
      <p>Le site est en train d'être mis à jour ou certains bugs sont en train d'être corrigés.</p>
      <p>Merci de votre compréhension et de votre patience.</p>
      <a class="btn primary" href="">Réessayer</a>
    </section>
  </main>
</body>
</html>
<?php
    exit;
}
