<?php
/* =========================================================
   Financity — admin/index.php
   Accueil de l'administration (réservé au rôle "admin").
   ========================================================= */

require_once __DIR__ . '/../includes/auth.php';

require_admin();

// ---------- Mode maintenance : activer / désactiver ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'maintenance') {
    csrf_check();
    $on = ($_POST['etat'] ?? '') === 'on';
    if (maintenance_set($on)) {
        flash($on ? 'Mode maintenance activé : les visiteurs voient la page « Maintenance ».' : 'Mode maintenance désactivé : le site est de nouveau ouvert à tous.');
    } else {
        flash("Impossible d'écrire le fichier maintenance.flag (droits du dossier). Par SSH : touch maintenance.flag pour activer, rm maintenance.flag pour désactiver.", 'error');
    }
    redirect('index.php');
}

// ---------- Accès Plongeon (assistant Mac de l'admin) : créer ou révoquer la clé ----------
// On ne garde que l'empreinte de la clé : elle s'affiche une seule fois, ici.
$nouvelle_cle = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'plongeon') {
    csrf_check();
    $admin_id = (int) current_user()['id'];
    db_exec("DELETE FROM settings WHERE user_id = ? AND name = '_plongeon'", 'i', [$admin_id]);
    if (($_POST['etat'] ?? '') === 'creer') {
        $nouvelle_cle = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        db_exec("INSERT INTO settings (user_id, name, value) VALUES (?, '_plongeon', ?)", 'is', [$admin_id, hash('sha256', $nouvelle_cle)]);
    } else {
        flash('Clé Plongeon révoquée : Plongeon ne peut plus lire ton budget.');
        redirect('index.php');
    }
}
$cle_plongeon = (bool) db_one("SELECT 1 AS ok FROM settings WHERE user_id = ? AND name = '_plongeon'", 'i', [(int) current_user()['id']]);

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
  <div class="period-text"><h1>Administration</h1><p id="insight">Seuls les comptes avec le rôle « admin » voient cette page.
    Version du site : <a href="../nouveautes.php"><?= e(FIN_VERSION) ?></a> · PHP <?= e(PHP_VERSION) ?></p></div>
</section>

<section class="card glass gap-below maintenance-admin">
  <div class="card-head">
    <h2>🛠️ Mode maintenance</h2>
    <span class="chip status <?= maintenance_on() ? 'warn' : 'ok' ?>"><?= maintenance_on() ? 'Activé' : 'Désactivé' ?></span>
  </div>
  <p class="muted gap-below">Pendant une mise à jour, les visiteurs voient une page « Maintenance » au lieu du site.
    Toi (admin), tu continues de voir le site pour tout vérifier avant de rouvrir.</p>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="maintenance">
    <?php if (maintenance_on()): ?>
      <input type="hidden" name="etat" value="off">
      <button class="btn primary">Rouvrir le site</button>
    <?php else: ?>
      <input type="hidden" name="etat" value="on">
      <button class="btn danger">Passer en maintenance</button>
    <?php endif; ?>
  </form>
</section>

<section class="card glass gap-below">
  <div class="card-head">
    <h2>🐦 Accès Plongeon</h2>
    <span class="chip status <?= $cle_plongeon ? 'ok' : 'warn' ?>"><?= $cle_plongeon ? 'Clé active' : 'Aucune clé' ?></span>
  </div>
  <?php if ($nouvelle_cle): ?>
    <p class="gap-below">Copie cette clé maintenant, puis dis à Plongeon « connecte Financity » et colle-la dans la fenêtre qui s'ouvre.
      Elle ne sera plus jamais affichée.</p>
    <p class="gap-below"><code style="user-select: all; word-break: break-all"><?= e($nouvelle_cle) ?></code></p>
  <?php else: ?>
    <p class="muted gap-below">Ton assistant Mac lit ton budget et peut ajouter une opération. La clé ne sert qu'à ton compte administrateur.</p>
  <?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="plongeon">
    <button class="btn primary" name="etat" value="creer"><?= $cle_plongeon ? 'Remplacer la clé' : 'Créer une clé' ?></button>
    <?php if ($cle_plongeon): ?><button class="btn danger" name="etat" value="revoquer">Révoquer</button><?php endif; ?>
  </form>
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
