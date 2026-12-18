<?php
/* =========================================================
   Financity — mot-de-passe-oublie.php
   Étape 1 du "mot de passe oublié" : on tape son email,
   le site envoie par mail (SMTP) un lien valable 1 heure.

   Sécurité :
   - même message que le compte existe ou non (on ne révèle pas qui est inscrit)
   - le jeton du lien est aléatoire (random_bytes) ; la base ne garde
     que son empreinte SHA-256 : même avec la base, on ne peut pas s'en servir
   - 3 demandes maximum par heure et par compte, 10 par heure depuis une même adresse IP
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

if (current_user()) {
    redirect('compte.php');
}

const RESET_MAX_PER_HOUR = 3;

$email = pref('fin_email');
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $user = check_email($email) === '' ? db_one('SELECT id, username, email FROM users WHERE email = ?', 's', [$email]) : null;

    // v1.3.0 : limite par adresse IP (sinon on pourrait inonder de mails toutes les adresses connues)
    $ip_ok = !throttle_blocked('mot-de-passe', 10, 60);
    throttle_hit('mot-de-passe');
    if ($user && $ip_ok) {
        db_exec('DELETE FROM password_resets WHERE expires_at < NOW()');
        $recent = db_one('SELECT COUNT(*) AS n FROM password_resets WHERE user_id = ?', 'i', [$user['id']])['n'];
        if ($recent < RESET_MAX_PER_HOUR) {
            $token = bin2hex(random_bytes(32)); // 64 caractères, impossible à deviner
            db_exec('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)',
                'is', [$user['id'], hash('sha256', $token)]);
            mail_reset($user, site_url() . 'reinitialiser.php?jeton=' . $token);
        }
    }
    $sent = true; // même réponse dans tous les cas
}

$page_title = 'Mot de passe oublié';
$here = 'mot-de-passe-oublie.php';
require __DIR__ . '/includes/header.php';
?>
<section class="card glass form-card">
  <h1>Mot de passe oublié</h1>
  <?php if ($sent): ?>
    <div class="flash">Si un compte existe avec cette adresse, un mail avec un lien vient d'être envoyé.
      Le lien marche pendant 1 heure. Pense à regarder dans les spams.</div>
    <p class="muted center"><a href="connexion.php">Retour à la connexion</a></p>
  <?php else: ?>
    <p class="muted">Tape l'email de ton compte : tu vas recevoir un lien pour choisir un nouveau mot de passe.</p>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>Email
        <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
      </label>
      <button class="btn primary">Envoyer le lien</button>
    </form>
    <p class="muted center"><a href="connexion.php">Retour à la connexion</a></p>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
