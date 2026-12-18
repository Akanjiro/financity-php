<?php
/* =========================================================
   Financity — admin/utilisateurs.php
   CRUD de la table "users" (réservé aux admins) :
   créer, lister, modifier (nom, email, rôle, mot de passe), supprimer.
   ========================================================= */

require_once __DIR__ . '/../includes/auth.php';

$me = require_admin();
$errors = [];

// Vérifie les champs ; $id = 0 pour une création
function check_user_form($id, $username, $email, $role, $password)
{
    $errors = [];
    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
        $errors[] = "Nom d'utilisateur : 3 à 30 lettres, chiffres ou _.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email invalide.';
    }
    if (!in_array($role, ['user', 'admin'], true)) {
        $errors[] = 'Rôle invalide.';
    }
    if (($id === 0 || $password !== '') && strlen($password) < 8) {
        $errors[] = 'Mot de passe : 8 caractères minimum.';
    }
    if (db_one('SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ?', 'ssi', [$username, $email, $id])) {
        $errors[] = "Ce nom d'utilisateur ou cet email est déjà pris.";
    }
    return $errors;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? 'user';
    $password = $_POST['password'] ?? '';

    if ($action === 'create') {
        $errors = check_user_form(0, $username, $email, $role, $password);
        if (!$errors) {
            db_exec('INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)',
                'ssss', [$username, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            flash("Utilisateur « $username » créé.");
            redirect('utilisateurs.php');
        }
    } elseif ($action === 'update') {
        $errors = check_user_form($id, $username, $email, $role, $password);
        if ($id === (int) $me['id'] && $role !== 'admin') {
            $errors[] = 'Tu ne peux pas retirer ton propre rôle admin.';
        }
        if (!$errors) {
            db_exec('UPDATE users SET username = ?, email = ?, role = ? WHERE id = ?', 'sssi', [$username, $email, $role, $id]);
            if ($password !== '') {
                db_exec('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($password, PASSWORD_DEFAULT), $id]);
                // ses autres sessions sont déconnectées (v1.3.0) ; si c'est le sien, on reste connecté ici
                if ($id === (int) $me['id']) {
                    login_user($id);
                }
            }
            flash("Utilisateur « $username » modifié.");
            redirect('utilisateurs.php');
        }
    } elseif ($action === 'delete') {
        if ($id === (int) $me['id']) {
            flash('Pour supprimer ton propre compte, passe par « Mon compte ».', 'error');
        } else {
            db_exec('DELETE FROM users WHERE id = ?', 'i', [$id]);
            flash('Utilisateur supprimé (avec ses opérations).');
        }
        redirect('utilisateurs.php');
    }
}

$users = db_all('SELECT u.*, COUNT(t.id) AS nb FROM users u LEFT JOIN transactions t ON t.user_id = u.id GROUP BY u.id ORDER BY u.created_at DESC');
$edit = isset($_GET['edit']) ? db_one('SELECT * FROM users WHERE id = ?', 'i', [(int) $_GET['edit']]) : null;
$form = $edit ?? ['id' => 0, 'username' => $_POST['username'] ?? '', 'email' => $_POST['email'] ?? '', 'role' => $_POST['role'] ?? 'user'];

$root = '../';
$page_title = 'Utilisateurs';
$here = 'admin/utilisateurs.php';
require __DIR__ . '/../includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour">‹</a>
  <div class="period-text"><h1>Utilisateurs</h1></div>
</section>

<section class="grid">
  <article class="card glass">
    <table class="table">
      <tr><th>Nom</th><th class="hide-sm">Email</th><th>Rôle</th><th class="hide-sm">Opérations</th><th class="hide-sm">Inscrit le</th><th></th></tr>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><strong><?= e($u['username']) ?></strong><small class="muted show-sm"><?= e($u['email']) ?></small></td>
          <td class="hide-sm"><?= e($u['email']) ?></td>
          <td><span class="badge <?= $u['role'] === 'admin' ? '' : 'light' ?>"><?= e($u['role']) ?></span></td>
          <td class="hide-sm"><?= (int) $u['nb'] ?></td>
          <td class="hide-sm"><?= e(date('d/m/Y', strtotime($u['created_at']))) ?></td>
          <td class="actions">
            <a class="pill-btn small" href="?edit=<?= (int) $u['id'] ?>">Modifier</a>
            <?php if ((int) $u['id'] !== (int) $me['id']): ?>
              <form method="post" class="inline" data-confirm="Supprimer <?= e($u['username']) ?> et toutes ses opérations ?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <button class="tx-del" title="Supprimer">✕</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </article>

  <article class="card glass">
    <div class="card-head"><h2><?= $edit ? 'Modifier ' . e($edit['username']) : 'Nouvel utilisateur' ?></h2>
      <?php if ($edit): ?><a class="pill-btn small" href="utilisateurs.php">Annuler</a><?php endif; ?></div>
    <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
      <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
      <label>Nom d'utilisateur <input type="text" name="username" value="<?= e($form['username']) ?>" required maxlength="30"></label>
      <label>Email <input type="email" name="email" value="<?= e($form['email']) ?>" required></label>
      <label>Rôle
        <select name="role">
          <option value="user" <?= $form['role'] === 'user' ? 'selected' : '' ?>>user</option>
          <option value="admin" <?= $form['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
        </select>
      </label>
      <label>Mot de passe <?= $edit ? '(laisser vide pour ne pas changer)' : '' ?>
        <input type="password" name="password" <?= $edit ? '' : 'required' ?> minlength="8" autocomplete="new-password">
      </label>
      <button class="btn primary"><?= $edit ? 'Enregistrer' : 'Créer' ?></button>
    </form>
  </article>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
