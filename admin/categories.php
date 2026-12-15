<?php
/* =========================================================
   Financity — admin/categories.php
   CRUD de la table "categories" (réservé aux admins).
   Une catégorie déjà utilisée par des opérations ne peut pas
   être supprimée (clé étrangère ON DELETE RESTRICT).
   ========================================================= */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

require_admin();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    $emoji = trim($_POST['emoji'] ?? '');
    $color = $_POST['color'] ?? '';
    $type = $_POST['type'] ?? '';
    $position = (int) ($_POST['position'] ?? 0);

    if ($action === 'create' || $action === 'update') {
        if ($name === '' || mb_strlen($name) > 50) {
            $errors[] = 'Nom obligatoire (50 caractères max).';
        }
        // pas de < > " : le nom et l'emoji s'affichent dans le tableau de bord de tout le monde
        if (preg_match('/[<>"]/', $name . $emoji)) {
            $errors[] = 'Le nom et l\'emoji ne peuvent pas contenir < > ou ".';
        }
        if (!preg_match('/^[a-z0-9_]{2,30}$/', $slug)) {
            $errors[] = 'Code : 2 à 30 lettres minuscules, chiffres ou _ (ex : nourriture).';
        }
        if ($emoji === '' || mb_strlen($emoji) > 4) {
            $errors[] = 'Emoji obligatoire.';
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors[] = 'Couleur invalide.';
        }
        if (!in_array($type, ['income', 'expense'], true)) {
            $errors[] = 'Type invalide.';
        }
        // changer dépense <-> revenu retournerait toutes les opérations déjà faites dans cette catégorie
        if ($action === 'update' && !$errors) {
            $old = db_one('SELECT type, (SELECT COUNT(*) FROM transactions WHERE category_id = c.id) AS nb FROM categories c WHERE id = ?', 'i', [$id]);
            if ($old && $old['type'] !== $type && $old['nb'] > 0) {
                $errors[] = "Impossible de changer le type : {$old['nb']} opération(s) utilisent déjà cette catégorie.";
            }
        }
        if (db_one('SELECT id FROM categories WHERE slug = ? AND id <> ?', 'si', [$slug, $id])) {
            $errors[] = 'Ce code est déjà utilisé.';
        }
        if (!$errors) {
            if ($action === 'create') {
                db_exec('INSERT INTO categories (slug, name, emoji, color, type, position) VALUES (?, ?, ?, ?, ?, ?)',
                    'sssssi', [$slug, $name, $emoji, $color, $type, $position]);
                flash("Catégorie « $name » créée.");
            } else {
                db_exec('UPDATE categories SET slug = ?, name = ?, emoji = ?, color = ?, type = ?, position = ? WHERE id = ?',
                    'sssssii', [$slug, $name, $emoji, $color, $type, $position, $id]);
                flash("Catégorie « $name » modifiée.");
            }
            redirect('categories.php');
        }
    } elseif ($action === 'delete') {
        $used = db_one('SELECT COUNT(*) AS n FROM transactions WHERE category_id = ?', 'i', [$id])['n'];
        if ($used > 0) {
            flash("Impossible : cette catégorie est utilisée par $used opération(s).", 'error');
        } else {
            db_exec('DELETE FROM categories WHERE id = ?', 'i', [$id]);
            flash('Catégorie supprimée.');
        }
        redirect('categories.php');
    }
}

$categories = db_all('SELECT c.*, COUNT(t.id) AS nb FROM categories c LEFT JOIN transactions t ON t.category_id = c.id
                      GROUP BY c.id ORDER BY c.type DESC, c.position, c.name');
$edit = isset($_GET['edit']) ? db_one('SELECT * FROM categories WHERE id = ?', 'i', [(int) $_GET['edit']]) : null;
$form = $edit ?? ['id' => 0, 'slug' => $_POST['slug'] ?? '', 'name' => $_POST['name'] ?? '', 'emoji' => $_POST['emoji'] ?? '',
                  'color' => $_POST['color'] ?? '#0a84ff', 'type' => $_POST['type'] ?? 'expense', 'position' => $_POST['position'] ?? count($categories)];

$root = '../';
$page_title = 'Catégories';
$here = 'admin/categories.php';
require __DIR__ . '/../includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour">‹</a>
  <div class="period-text"><h1>Catégories</h1></div>
</section>

<section class="grid">
  <article class="card glass">
    <table class="table">
      <tr><th class="hide-xs"></th><th>Nom</th><th class="hide-sm">Code</th><th>Type</th><th class="hide-sm">Opérations</th><th></th></tr>
      <?php foreach ($categories as $c): ?>
        <tr>
          <td class="hide-xs"><span class="tx-icon small" style="background:<?= e($c['color']) ?>33;color:<?= e($c['color']) ?>"><?= icon_svg($c['slug']) ?></span></td>
          <td><strong><?= e($c['name']) ?></strong></td>
          <td class="muted hide-sm"><?= e($c['slug']) ?></td>
          <td><?= $c['type'] === 'income' ? 'Revenu' : 'Dépense' ?></td>
          <td class="hide-sm"><?= (int) $c['nb'] ?></td>
          <td class="actions">
            <a class="pill-btn small" href="?edit=<?= (int) $c['id'] ?>">Modifier</a>
            <form method="post" class="inline" data-confirm="Supprimer la catégorie <?= e($c['name']) ?> ?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <button class="tx-del" title="Supprimer">✕</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </article>

  <article class="card glass">
    <div class="card-head"><h2><?= $edit ? 'Modifier ' . e($edit['name']) : 'Nouvelle catégorie' ?></h2>
      <?php if ($edit): ?><a class="pill-btn small" href="categories.php">Annuler</a><?php endif; ?></div>
    <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
      <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
      <label>Nom <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="50"></label>
      <label>Code (unique) <input type="text" name="slug" value="<?= e($form['slug']) ?>" required pattern="[a-z0-9_]{2,30}"></label>
      <div class="fields">
        <label>Emoji (de secours, gardé dans l'export) <input type="text" name="emoji" value="<?= e($form['emoji']) ?>" required maxlength="4"></label>
        <p class="muted small-text">Le site affiche une icône dessinée (pareille sur tous les navigateurs) choisie d'après le code :
          <?= e(implode(', ', array_diff(array_keys(icon_paths()), ['cadenas', 'etiquette']))) ?>. Un autre code reçoit l'icône « étiquette ».</p>
        <label>Couleur <input type="color" name="color" value="<?= e($form['color']) ?>"></label>
        <label>Ordre <input type="number" name="position" value="<?= (int) $form['position'] ?>"></label>
      </div>
      <label>Type
        <select name="type">
          <option value="expense" <?= $form['type'] === 'expense' ? 'selected' : '' ?>>Dépense</option>
          <option value="income" <?= $form['type'] === 'income' ? 'selected' : '' ?>>Revenu</option>
        </select>
      </label>
      <button class="btn primary"><?= $edit ? 'Enregistrer' : 'Créer' ?></button>
    </form>
  </article>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
