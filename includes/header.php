<?php
/* =========================================================
   Financity — includes/header.php
   Haut de page commun (inclus par chaque page).
   Variables à définir AVANT l'include :
     $root       chemin vers la racine ('' ou '../')
     $page_title titre de l'onglet
     $here       adresse de la page (pour y revenir après un changement de thème)
   ========================================================= */

// fichier à inclure, pas une page : ouvert directement dans le navigateur -> introuvable
if (get_included_files()[0] === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/tools.php';
$root = $root ?? '';
$here = $here ?? 'index.php';
$user = current_user();
$theme = pref('fin_theme');
$discret = pref('fin_discret') === '1';
?>
<!DOCTYPE html>
<html lang="fr" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($page_title ?? 'Financity') ?> — Financity</title>
  <link rel="stylesheet" href="<?= $root ?>assets/css/style.css?v=<?= FIN_VERSION ?>">
  <link rel="stylesheet" href="<?= $root ?>assets/css/php.css?v=<?= FIN_VERSION ?>">
  <link rel="manifest" href="<?= $root ?>manifest.json">
  <meta name="theme-color" content="#1c1c2e">
  <link rel="apple-touch-icon" href="<?= $root ?>assets/img/apple-touch-icon.png">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='10' fill='%231c1c2e'/%3E%3Ccircle cx='11' cy='11' r='3.5' fill='%23ff9f0a'/%3E%3Crect x='6' y='25' width='5.5' height='9' rx='1.2' fill='%235e5ce6'/%3E%3Crect x='13.5' y='20' width='5.5' height='14' rx='1.2' fill='%236e7cf5'/%3E%3Crect x='21' y='15' width='5.5' height='19' rx='1.2' fill='%230a84ff'/%3E%3Crect x='28.5' y='9' width='5.5' height='25' rx='1.2' fill='%2330b0f0'/%3E%3C/svg%3E">
</head>
<body class="<?= $discret ? 'privacy' : '' ?>">

  <!-- Fond animé : des bulles de couleur floues derrière le verre -->
  <div class="bg">
    <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
    <span class="blob b4"></span><span class="blob b5"></span>
  </div>

  <header class="topbar glass">
    <a class="brand" href="<?= $root ?>index.php">
      <svg class="logo" viewBox="0 0 40 40" aria-hidden="true">
        <rect width="40" height="40" rx="10" fill="#1c1c2e"/>
        <circle class="sun" cx="11" cy="11" r="3.5" fill="#ff9f0a"/>
        <rect class="bld" x="6"    y="25" width="5.5" height="9"  rx="1.2" fill="#5e5ce6"/>
        <rect class="bld" x="13.5" y="20" width="5.5" height="14" rx="1.2" fill="#6e7cf5"/>
        <rect class="bld" x="21"   y="15" width="5.5" height="19" rx="1.2" fill="#0a84ff"/>
        <rect class="bld" x="28.5" y="9"  width="5.5" height="25" rx="1.2" fill="#30b0f0"/>
      </svg>
      <span>Financity</span>
    </a>

    <div class="top-actions">
      <!-- Ces deux boutons modifient des cookies (voir preferences.php) -->
      <form method="post" action="<?= $root ?>preferences.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="discret">
        <input type="hidden" name="retour" value="<?= e($here) ?>">
        <button class="icon-btn" title="<?= $discret ? 'Afficher les montants' : 'Masquer les montants' ?>" aria-label="<?= $discret ? 'Afficher les montants' : 'Masquer les montants' ?>"><?= $discret ? '🙈' : '👁️' ?></button>
      </form>
      <form method="post" action="<?= $root ?>preferences.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="theme">
        <input type="hidden" name="retour" value="<?= e($here) ?>">
        <button class="icon-btn" title="Changer de thème" aria-label="Changer de thème"><?= $theme === 'dark' ? '☀️' : '🌙' ?></button>
      </form>
      <?php if ($user): ?>
        <?= tools_button() ?>
        <a class="icon-btn" href="<?= $root ?>compte.php" title="Mon compte" aria-label="Mon compte">👤</a>
        <form method="post" action="<?= $root ?>deconnexion.php">
          <?= csrf_field() ?>
          <button class="pill-btn" title="Se déconnecter">Déconnexion</button>
        </form>
      <?php else: ?>
        <a class="pill-btn" href="<?= $root ?>connexion.php">Connexion</a>
      <?php endif; ?>
    </div>
  </header>
  <?php if ($user): ?><?= tools_panel($root, $user) ?><?php endif; ?>

  <main>
    <?php if (maintenance_on()): ?>
    <div class="maintenance-banner" role="status">🛠️ <?= is_admin()
        ? 'Mode maintenance activé : les visiteurs voient la page « Maintenance ». Tu le désactives dans <a href="' . $root . 'admin/index.php">Administration</a>.'
        : 'Le site est en maintenance : seuls les administrateurs peuvent se connecter pour le moment.' ?></div>
  <?php endif; ?>
    <?php foreach (get_flashes() as $f): ?>
      <div class="flash <?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
