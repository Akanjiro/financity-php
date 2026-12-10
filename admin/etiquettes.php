<?php
/* =========================================================
   Financity — admin/etiquettes.php
   CRUD de la table "tags" (réservé aux admins).
   Supprimer une étiquette l'enlève de toutes les opérations
   (ON DELETE CASCADE sur la table de liaison transaction_tag).
   ========================================================= */

require_once __DIR__ . '/../includes/auth.php';

require_admin();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $color = $_POST['color'] ?? '';

    if ($action === 'create' || $action === 'update') {
        if (preg_match('/[<>"]/', $name)) {
            $errors[] = 'Le nom ne peut pas contenir < > ou ".';
        }
        if ($name === '' || mb_strlen($name) > 30) {
            $errors[] = 'Nom obligatoire (30 caractères max).';
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors[] = 'Couleur invalide.';
        }
        if (db_one('SELECT id FROM tags WHERE name = ? AND id <> ?', 'si', [$name, $id])) {
            $errors[] = 'Cette étiquette existe déjà.';
        }
        if (!$errors) {
            if ($action === 'create') {
                db_exec('INSERT INTO tags (name, color) VALUES (?, ?)', 'ss', [$name, $color]);
                flash("Étiquette « $name » créée.");
            } else {
                db_exec('UPDATE tags SET name = ?, color = ? WHERE id = ?', 'ssi', [$name, $color, $id]);
                flash("Étiquette « $name » modifiée.");
            }
            redirect('etiquettes.php');
        }
    } elseif ($action === 'delete') {
        db_exec('DELETE FROM tags WHERE id = ?', 'i', [$id]);
        flash('Étiquette supprimée.');
        redirect('etiquettes.php');
    }
}

// nombre d'opérations par étiquette, grâce à la table de liaison
$tags = db_all('SELECT g.*, COUNT(tt.transaction_id) AS nb FROM tags g
                LEFT JOIN transaction_tag tt ON tt.tag_id = g.id GROUP BY g.id ORDER BY g.name');
$edit = isset($_GET['edit']) ? db_one('SELECT * FROM tags WHERE id = ?', 'i', [(int) $_GET['edit']]) : null;
$form = $edit ?? ['id' => 0, 'name' => $_POST['name'] ?? '', 'color' => $_POST['color'] ?? '#0a84ff'];

$root = '../';
$page_title = 'Étiquettes';
$here = 'admin/etiquettes.php';
require __DIR__ . '/../includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour">‹</a>
  <div class="period-text"><h1>Étiquettes</h1></div>
</section>

<section class="grid">
  <article class="card glass">
    <table class="table">
      <tr><th>Étiquette</th><th>Opérations</th><th></th></tr>
      <?php foreach ($tags as $t): ?>
        <tr>
          <td><em class="tag" style="--c:<?= e($t['color']) ?>"><?= e($t['name']) ?></em></td>
          <td><?= (int) $t['nb'] ?></td>
          <td class="actions">
            <a class="pill-btn small" href="?edit=<?= (int) $t['id'] ?>">Modifier</a>
            <form method="post" class="inline" data-confirm="Supprimer l'étiquette <?= e($t['name']) ?> de toutes les opérations ?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
              <button class="tx-del" title="Supprimer">✕</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </article>

  <article class="card glass">
    <div class="card-head"><h2><?= $edit ? 'Modifier ' . e($edit['name']) : 'Nouvelle étiquette' ?></h2>
      <?php if ($edit): ?><a class="pill-btn small" href="etiquettes.php">Annuler</a><?php endif; ?></div>
    <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
      <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
      <label>Nom <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="30"></label>
      <label>Couleur <input type="color" name="color" value="<?= e($form['color']) ?>"></label>
      <button class="btn primary"><?= $edit ? 'Enregistrer' : 'Créer' ?></button>
    </form>
  </article>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
