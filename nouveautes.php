<?php
/* =========================================================
   Financity — nouveautes.php
   Journal des versions du site (liste dans includes/version.php).
   Page publique : tout le monde peut voir ce qui a changé.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';

$page_title = 'Nouveautés';
$here = 'nouveautes.php';
require __DIR__ . '/includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour à l'accueil">‹</a>
  <div class="period-text"><h1>Nouveautés</h1><p id="insight">Version actuelle : <?= e(FIN_VERSION) ?></p></div>
</section>

<?php foreach (fin_versions() as $i => $v): ?>
  <section class="card glass gap-below version-card" style="--d:<?= $i ?>">
    <div class="card-head">
      <h2>Version <?= e($v[0]) ?> · <?= e($v[2]) ?></h2>
      <span class="chip status <?= $v[0] === FIN_VERSION ? 'ok' : 'off' ?>"><?= $v[0] === FIN_VERSION ? 'Actuelle' : e(date_fr($v[1])) ?></span>
    </div>
    <?php if ($v[0] === FIN_VERSION): ?><p class="muted gap-below">Publiée le <?= e(date_fr($v[1])) ?></p><?php endif; ?>
    <ul class="help-list">
      <?php foreach ($v[3] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
