<?php
/* =========================================================
   Financity — inscription.php
   Création d'un compte + mail de bienvenue automatique.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

if (current_user()) {
    redirect('index.php');
}

$errors = [];
$form = ['username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form['username'] = trim($_POST['username'] ?? '');
    $form['email'] = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    // v1.3.0 : 5 comptes par heure maximum depuis une même adresse IP (contre les robots),
    // et un champ « site web » invisible : un humain le laisse vide, un robot le remplit
    if (($_POST['site_web'] ?? '') !== '') {
        http_response_code(400);
        exit;
    }
    $errors = array_values(array_filter([
        throttle_blocked('inscription', 5, 60) ? 'Trop de comptes créés depuis cette connexion. Réessaie dans une heure.' : '',
        check_username($form['username']),
        check_email($form['email']),
        check_new_password($password, $confirm, [$form['username'], $form['email']]),
        empty($_POST['rgpd']) ? 'Tu dois accepter la politique de confidentialité pour créer un compte.' : '',
    ]));
    if (!$errors && db_one('SELECT id FROM users WHERE username = ? OR email = ?', 'ss', [$form['username'], $form['email']])) {
        $errors[] = "Ce nom d'utilisateur ou cet email est déjà utilisé.";
    }

    if (!$errors) {
        // le mot de passe n'est jamais stocké en clair : seulement son "hash"
        $created = db_try('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)',
            'sss', [$form['username'], $form['email'], password_hash($password, PASSWORD_DEFAULT)]);
        if (!$created) {
            $errors[] = "Ce nom d'utilisateur ou cet email est déjà utilisé.";
        }
    }
    if (!$errors) {
        $new_id = db_last_id(); // à lire tout de suite, avant toute autre requête INSERT
        throttle_hit('inscription');
        login_user($new_id);
        set_pref('fin_email', $form['email']);

        if (mail_welcome($form)) {
            flash('Bienvenue ! Un mail de confirmation t\'a été envoyé.');
        } else {
            flash('Bienvenue ! Ton compte est créé.');
        }
        redirect('index.php');
    }
}

$page_title = 'Créer un compte';
$here = 'inscription.php';
require __DIR__ . '/includes/header.php';
?>
<section class="card glass form-card">
  <h1>Créer un compte</h1>
  <p class="muted">Gratuit, et tes données restent à toi.</p>

  <?php foreach ($errors as $err): ?>
    <div class="flash error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Nom d'utilisateur
      <input type="text" name="username" value="<?= e($form['username']) ?>" required maxlength="30" autocomplete="username">
    </label>
    <label>Email
      <input type="email" name="email" value="<?= e($form['email']) ?>" required autocomplete="email">
    </label>
    <label>Mot de passe (8 caractères minimum)
      <input type="password" name="password" required minlength="8" autocomplete="new-password">
    </label>
    <label>Confirmer le mot de passe
      <input type="password" name="confirm" required minlength="8" autocomplete="new-password">
    </label>
    <label class="check">
      <input type="checkbox" name="rgpd" value="1" required>
      <span>J'accepte la <a href="confidentialite.php" target="_blank">politique de confidentialité</a>.</span>
    </label>
    <!-- piège à robots : caché aux humains (voir plus haut) -->
    <input type="text" name="site_web" value="" tabindex="-1" autocomplete="off" aria-hidden="true" class="hp-field">
    <button class="btn primary">Créer mon compte</button>
  </form>
  <p class="muted center">Déjà inscrit ? <a href="connexion.php">Se connecter</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
