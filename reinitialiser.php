<?php
/* =========================================================
   Financity — reinitialiser.php
   Étape 2 du "mot de passe oublié" : la page ouverte depuis
   le lien du mail. On y choisit un nouveau mot de passe.
   Le lien ne sert qu'une fois et expire au bout d'1 heure.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

$token = (string) ($_POST['jeton'] ?? $_GET['jeton'] ?? '');
$reset = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    // on compare des empreintes : le jeton lui-même n'est jamais stocké
    $reset = db_one('SELECT r.id, u.id AS user_id, u.username, u.email
                     FROM password_resets r JOIN users u ON u.id = r.user_id
                     WHERE r.token_hash = ? AND r.expires_at > NOW()', 's', [hash('sha256', $token)]);
}

$errors = [];
if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $password = $_POST['password'] ?? '';
    if ($msg = check_new_password($password, $_POST['confirm'] ?? '', [$reset['username'], $reset['email']])) {
        $errors[] = $msg;
    } else {
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
        // le lien (et tous les autres liens de ce compte) ne servent plus
        db_exec('DELETE FROM password_resets WHERE user_id = ?', 'i', [$reset['user_id']]);
        // le compte n'est plus bloqué par d'anciens essais ratés
        login_succeeded($reset['email']);
        mail_password_changed($reset);
        flash('Mot de passe changé : tu peux te connecter.');
        redirect('connexion.php');
    }
}

$page_title = 'Nouveau mot de passe';
$here = 'connexion.php';
require __DIR__ . '/includes/header.php';
?>
<section class="card glass form-card">
  <h1>Nouveau mot de passe</h1>
  <?php if (!$reset): ?>
    <div class="flash error">Ce lien n'est plus valable (il a déjà servi, ou il a plus d'1 heure).</div>
    <p class="muted center"><a href="mot-de-passe-oublie.php">Demander un nouveau lien</a></p>
  <?php else: ?>
    <p class="muted">Compte : <strong><?= e($reset['username']) ?></strong></p>
    <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form" action="reinitialiser.php">
      <?= csrf_field() ?>
      <input type="hidden" name="jeton" value="<?= e($token) ?>">
      <label>Nouveau mot de passe (8 caractères minimum)
        <input type="password" name="password" required minlength="8" autocomplete="new-password">
      </label>
      <label>Confirmer le mot de passe
        <input type="password" name="confirm" required minlength="8" autocomplete="new-password">
      </label>
      <button class="btn primary">Changer le mot de passe</button>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
