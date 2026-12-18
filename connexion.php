<?php
/* =========================================================
   Financity — connexion.php
   L'email utilisé est gardé dans un cookie (fin_email)
   pour pré-remplir le formulaire la prochaine fois.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';
$email = pref('fin_email');
$remember = $email !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    if (login_blocked($email)) {
        $error = 'Trop d\'essais ratés. Attends ' . LOGIN_WINDOW_MIN . ' minutes avant de réessayer.';
    } else {
        $user = db_one('SELECT id, password_hash FROM users WHERE email = ?', 's', [$email]);
        // même temps de calcul si l'email n'existe pas (sinon on devinerait quels comptes existent)
        $hash = $user ? $user['password_hash'] : '$2y$10$6yk77NJg8ab8WqOGhkSSD.EQXFW1OZp8nWMpa3syhtR4kZ2C8m4We';
        $ok = password_verify($password, $hash) && $user;
        // même message si l'email ou le mot de passe est faux : on ne dit pas lequel
        if (!$ok) {
            login_failed($email);
            $error = 'Email ou mot de passe incorrect.';
        }
    }
    if (!$error) {
        login_succeeded($email);
        // le réglage de sécurité de PHP a été renforcé depuis la création du mot de passe : on refait le hash
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        login_user($user['id']);
        if ($remember) {
            set_pref('fin_email', $email);     // ajout / modification du cookie
        } else {
            delete_pref('fin_email');          // suppression du cookie
        }
        redirect('index.php');
    }
}

$page_title = 'Connexion';
$here = 'connexion.php';
require __DIR__ . '/includes/header.php';
?>
<section class="card glass form-card">
  <h1>Connexion</h1>
  <p class="muted">Content de te revoir 👋</p>

  <?php if ($error): ?>
    <div class="flash error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Email
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
    </label>
    <label>Mot de passe
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <label class="switch">
      <input type="checkbox" name="remember" value="1" <?= $remember ? 'checked' : '' ?>><span class="track"></span>
      Se souvenir de mon email
    </label>
    <button class="btn primary">Se connecter</button>
  </form>
  <p class="muted center"><a href="mot-de-passe-oublie.php">Mot de passe oublié ?</a></p>
  <p class="muted center">Pas encore de compte ? <a href="inscription.php">Créer un compte</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
