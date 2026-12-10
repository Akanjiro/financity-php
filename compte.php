<?php
/* =========================================================
   Financity — compte.php
   Mon compte : infos, gestion des cookies, suppression du compte.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

$user = require_login();
$error = '';

// ---------- Suppression du compte ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $row = db_one('SELECT password_hash FROM users WHERE id = ?', 'i', [$user['id']]);
    if (!password_verify($_POST['password'] ?? '', $row['password_hash'])) {
        $error = 'Mot de passe incorrect : le compte n\'a pas été supprimé.';
    } elseif ($user['role'] === 'admin' && db_one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin'")['n'] <= 1) {
        $error = 'Tu es le dernier administrateur : nomme un autre admin avant de supprimer ton compte.';
    } else {
        // ON DELETE CASCADE : ses opérations et leurs étiquettes partent avec lui
        db_exec('DELETE FROM users WHERE id = ?', 'i', [$user['id']]);
        mail_goodbye($user);
        logout_user();
        session_start();
        delete_pref('fin_email');
        flash('Ton compte et toutes tes données ont été supprimés.');
        redirect('connexion.php');
    }
}

$stats = db_one('SELECT COUNT(*) AS n, MIN(date) AS first FROM transactions WHERE user_id = ?', 'i', [$user['id']]);

$page_title = 'Mon compte';
$here = 'compte.php';
require __DIR__ . '/includes/header.php';
?>
<section class="period">
  <div class="period-text"><h1>Mon compte</h1><p id="insight">Membre depuis le <?= e(date_fr($user['created_at'])) ?></p></div>
</section>

<section class="grid even">
  <article class="card glass">
    <div class="card-head"><h2>Profil</h2><?php if ($user['role'] === 'admin'): ?><span class="badge">Admin</span><?php endif; ?></div>
    <dl class="info">
      <dt>Nom d'utilisateur</dt><dd><?= e($user['username']) ?></dd>
      <dt>Email</dt><dd><?= e($user['email']) ?></dd>
      <dt>Opérations enregistrées</dt><dd><?= (int) $stats['n'] ?></dd>
    </dl>
  </article>

  <!-- Gestion des cookies : voir, modifier, supprimer -->
  <article class="card glass">
    <div class="card-head">
      <h2>Mes cookies</h2>
      <form method="post" action="preferences.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset">
        <input type="hidden" name="retour" value="compte.php">
        <button class="pill-btn small danger-text">Tout effacer</button>
      </form>
    </div>
    <table class="table">
      <?php foreach (pref_list() as $name => $p): ?>
        <tr>
          <td><strong><?= e($p['label']) ?></strong><br><small class="muted"><?= e($name) ?></small></td>
          <td>
            <?php if (!isset($_COOKIE[$name])): ?>
              <span class="muted">non défini</span>
            <?php elseif ($p['values'] === null): ?>
              <?= e($_COOKIE[$name]) ?>
            <?php endif; ?>
            <?php if ($p['values'] !== null): ?>
              <form method="post" action="preferences.php" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set">
                <input type="hidden" name="name" value="<?= e($name) ?>">
                <input type="hidden" name="retour" value="compte.php">
                <select name="value" onchange="this.form.submit()">
                  <?php foreach ($p['values'] as $v): ?>
                    <option value="<?= e($v) ?>" <?= pref($name) === $v ? 'selected' : '' ?>><?= e($v) ?></option>
                  <?php endforeach; ?>
                </select>
                <noscript><button class="pill-btn small">OK</button></noscript>
              </form>
            <?php endif; ?>
          </td>
          <td>
            <?php if (isset($_COOKIE[$name])): ?>
              <form method="post" action="preferences.php" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="name" value="<?= e($name) ?>">
                <input type="hidden" name="retour" value="compte.php">
                <button class="tx-del" title="Supprimer ce cookie">✕</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </article>
</section>

<section class="card glass danger-zone">
  <div class="card-head"><h2>Supprimer mon compte</h2></div>
  <p class="muted">Toutes tes opérations seront supprimées définitivement. Un mail de confirmation te sera envoyé.</p>
  <?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form row" data-confirm="Supprimer définitivement ton compte et toutes tes données ?">
    <?= csrf_field() ?>
    <input type="password" name="password" placeholder="Ton mot de passe" required autocomplete="current-password">
    <button class="btn danger">Supprimer mon compte</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
