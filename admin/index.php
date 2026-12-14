<?php
/* =========================================================
   Financity — admin/index.php
   Accueil de l'administration (réservé au rôle "admin").
   ========================================================= */

require_once __DIR__ . '/../includes/auth.php';

require_admin();

$stats = [
    ['👤', 'Utilisateurs', db_one('SELECT COUNT(*) AS n FROM users')['n'], 'utilisateurs.php'],
    ['🗂️', 'Catégories', db_one('SELECT COUNT(*) AS n FROM categories')['n'], 'categories.php'],
    ['🏷️', 'Étiquettes', db_one('SELECT COUNT(*) AS n FROM tags')['n'], 'etiquettes.php'],
    ['💸', 'Opérations', db_one('SELECT COUNT(*) AS n FROM transactions')['n'], null],
    ['🎯', 'Objectifs', db_one('SELECT COUNT(*) AS n FROM goals')['n'], null],
];
// tables ajoutées par la mise à jour (si install.php a été relancé)
if (table_ready('reports')) {
    $stats[] = ['🌦️', 'Weather report à traiter', db_one("SELECT COUNT(*) AS n FROM reports WHERE status IN ('nouveau', 'en_cours')")['n'], 'weather-report.php'];
}
if (table_ready('reviews')) {
    $stats[] = ['⭐', 'Avis', db_one('SELECT COUNT(*) AS n FROM reviews')['n'], '../avis.php'];
}

$root = '../';
$page_title = 'Administration';
$here = 'admin/index.php';
require __DIR__ . '/../includes/header.php';
?>
<section class="period">
  <div class="period-text"><h1>Administration</h1><p id="insight">Seuls les comptes avec le rôle « admin » voient cette page.</p></div>
</section>

<section class="kpis">
  <?php foreach ($stats as $i => $s): ?>
    <?php if ($s[3]): ?><a class="card glass kpi" style="--d:<?= $i ?>" href="<?= $s[3] ?>"><?php else: ?><div class="card glass kpi" style="--d:<?= $i ?>"><?php endif; ?>
      <span class="kpi-label"><?= $s[0] ?> <?= $s[1] ?></span>
      <strong class="kpi-value"><?= (int) $s[2] ?></strong>
      <?php if ($s[3]): ?><span class="delta">Gérer →</span><?php endif; ?>
    <?= $s[3] ? '</a>' : '</div>' ?>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
