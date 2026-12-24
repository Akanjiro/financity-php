<?php
/* =========================================================
   Financity — compte.php
   Mon compte : modifier son profil et son mot de passe,
   gérer ses cookies, supprimer son compte.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

$user = require_login();

$errors = ['profil' => [], 'mdp' => [], 'suppression' => []];
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // ---------- Modifier le profil (pseudo, email) ----------
    if ($action === 'profil') {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $errors['profil'] = array_values(array_filter([check_username($username), check_email($email)]));
        if (!$errors['profil'] && db_one('SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ?', 'ssi', [$username, $email, $user['id']])) {
            $errors['profil'][] = "Ce nom d'utilisateur ou cet email est déjà utilisé.";
        }
        // changer d'email = pouvoir recevoir le lien « mot de passe oublié » : il faut prouver que c'est bien toi
        $new_email = strcasecmp($email, $user['email']) !== 0;
        if (!$errors['profil'] && $new_email && ($msg = check_current_password($user, $_POST['password'] ?? ''))) {
            $errors['profil'][] = $msg === 'Mot de passe actuel incorrect.' ? 'Pour changer d\'email, tape ton mot de passe actuel.' : $msg;
        }
        if (!$errors['profil']) {
            if (!db_try('UPDATE users SET username = ?, email = ? WHERE id = ?', 'ssi', [$username, $email, $user['id']])) {
                $errors['profil'][] = "Ce nom d'utilisateur ou cet email est déjà utilisé.";
            } else {
                // le cookie "se souvenir de mon email" suit le nouvel email
                if (pref('fin_email') !== '' && pref('fin_email') === $user['email']) {
                    set_pref('fin_email', $email);
                }
                if ($new_email) {
                    db_exec('DELETE FROM password_resets WHERE user_id = ?', 'i', [$user['id']]); // liens envoyés à l'ancienne adresse annulés
                    mail_email_changed($user, $email); // prévient l'ancienne adresse
                }
                flash('Profil enregistré.');
                redirect('compte.php');
            }
        }
    }

    // ---------- Changer le mot de passe ----------
    if ($action === 'mdp') {
        $new = $_POST['new_password'] ?? '';
        if ($msg = check_current_password($user, $_POST['password'] ?? '')) {
            $errors['mdp'][] = $msg;
        } elseif ($msg = check_new_password($new, $_POST['confirm'] ?? '', [$user['username'], $user['email']])) {
            $errors['mdp'][] = $msg;
        } else {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            db_exec('DELETE FROM password_resets WHERE user_id = ?', 'i', [$user['id']]); // anciens liens annulés
            login_user($user['id']); // nouvel identifiant de session
            mail_password_changed($user);
            flash('Mot de passe modifié. Un mail de confirmation t\'a été envoyé.');
            redirect('compte.php');
        }
    }

    // ---------- Supprimer le compte ----------
    if ($action === 'suppression') {
        if ($msg = check_current_password($user, $_POST['password'] ?? '')) {
            $errors['suppression'][] = $msg . ' Le compte n\'a pas été supprimé.';
        } elseif ($user['role'] === 'admin' && db_one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin'")['n'] <= 1) {
            $errors['suppression'][] = 'Tu es le dernier administrateur : nomme un autre admin avant de supprimer ton compte.';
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
}

// valeurs affichées dans le formulaire de profil (celles tapées si erreur)
$form = $action === 'profil'
    ? ['username' => trim($_POST['username'] ?? ''), 'email' => trim($_POST['email'] ?? '')]
    : ['username' => $user['username'], 'email' => $user['email']];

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
    <p class="muted gap-below"><?= (int) $stats['n'] ?> opération(s) enregistrée(s)</p>
    <?php foreach ($errors['profil'] as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profil">
      <label>Nom d'utilisateur
        <input type="text" name="username" value="<?= e($form['username']) ?>" required maxlength="30" autocomplete="username">
      </label>
      <label>Email
        <input type="email" name="email" value="<?= e($form['email']) ?>" required maxlength="190" autocomplete="email">
      </label>
      <label>Mot de passe actuel (seulement si tu changes d'email)
        <input type="password" name="password" autocomplete="current-password">
      </label>
      <button class="btn primary">Enregistrer le profil</button>
    </form>

    <h2 class="sub-title">Mot de passe</h2>
    <?php foreach ($errors['mdp'] as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="mdp">
      <label>Mot de passe actuel
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <label>Nouveau mot de passe (8 caractères minimum)
        <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
      </label>
      <label>Confirmer le nouveau mot de passe
        <input type="password" name="confirm" required minlength="8" autocomplete="new-password">
      </label>
      <button class="btn primary">Changer le mot de passe</button>
    </form>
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
              <form method="post" action="preferences.php" class="inline" data-autosubmit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set">
                <input type="hidden" name="name" value="<?= e($name) ?>">
                <input type="hidden" name="retour" value="compte.php">
                <select name="value">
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

<section class="card glass">
  <div class="card-head"><h2>Mes données</h2></div>
  <p class="muted gap-below">Télécharge toutes tes opérations (catégories, étiquettes, « Chaque mois », dates de fin) dans un fichier CSV, lisible dans Excel ou Numbers.
    C'est aussi ta sauvegarde : <a href="importer.php">Importer</a> le restaure à l'identique. Ton profil est affiché plus haut sur cette page.</p>
  <a class="btn" href="export.php">Télécharger mes données</a>
</section>

<section class="card glass gap-below">
  <div class="card-head"><h2>Se déconnecter</h2></div>
  <p class="muted gap-below">Pense à te déconnecter sur un ordinateur partagé (bibliothèque, salle info).</p>
  <form method="post" action="deconnexion.php">
    <?= csrf_field() ?>
    <button class="btn">Se déconnecter</button>
  </form>
</section>

<section class="card glass danger-zone">
  <div class="card-head"><h2>Supprimer mon compte</h2></div>
  <p class="muted">Toutes tes opérations seront supprimées définitivement. Un mail de confirmation te sera envoyé.</p>
  <?php foreach ($errors['suppression'] as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" class="form row" data-confirm="Supprimer définitivement ton compte et toutes tes données ?">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="suppression">
    <input type="password" name="password" placeholder="Ton mot de passe" required autocomplete="current-password">
    <button class="btn danger">Supprimer mon compte</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
