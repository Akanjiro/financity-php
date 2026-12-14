<?php
/* =========================================================
   Financity — avis.php
   « Donner son avis » : une note sur 5 étoiles + un commentaire.
   - tout le monde voit la moyenne, le nombre de votes et les avis ;
   - un membre connecté a UN avis (clé unique sur user_id),
     qu'il peut modifier ou supprimer ;
   - un admin peut supprimer n'importe quel avis (modération).
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';

require_table('reviews');
$user = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $user = require_login();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $rating = (int) ($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        if ($rating < 1 || $rating > 5) {
            $errors[] = 'Choisis une note de 1 à 5 étoiles.';
        }
        if (mb_strlen($comment) > 1000) {
            $errors[] = 'Commentaire : 1000 caractères maximum.';
        }
        $mine_before = db_one('SELECT id FROM reviews WHERE user_id = ?', 'i', [$user['id']]);
        if (!$errors) {
            // un seul avis par personne : s'il existe déjà, on le modifie
            db_exec('INSERT INTO reviews (user_id, rating, comment) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), updated_at = CURRENT_TIMESTAMP',
                'iis', [$user['id'], $rating, $comment]);
            flash($mine_before ? 'Ton avis a été modifié.' : 'Merci pour ton avis !');
            redirect('avis.php');
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if (is_admin()) {
            db_exec('DELETE FROM reviews WHERE id = ?', 'i', [$id]);
        } else {
            // "user_id = ?" : on ne peut supprimer que le sien
            db_exec('DELETE FROM reviews WHERE id = ? AND user_id = ?', 'ii', [$id, $user['id']]);
        }
        flash('Avis supprimé.');
        redirect('avis.php');
    }
}

// ---------- Moyenne, nombre de votes, répartition ----------
$summary = db_one('SELECT COUNT(*) AS n, AVG(rating) AS avg FROM reviews');
$count = (int) $summary['n'];
$average = $count ? (float) $summary['avg'] : 0;
$by_star = array_fill(1, 5, 0);
foreach (db_all('SELECT rating, COUNT(*) AS n FROM reviews GROUP BY rating') as $row) {
    $by_star[(int) $row['rating']] = (int) $row['n'];
}

$reviews = db_all('SELECT r.*, u.username FROM reviews r JOIN users u ON u.id = r.user_id ORDER BY r.updated_at DESC LIMIT 200');
$mine = $user ? db_one('SELECT * FROM reviews WHERE user_id = ?', 'i', [$user['id']]) : null;
// avec un avis déjà publié : on l'affiche, et le formulaire s'ouvre avec le bouton « Modifier mon avis »
$editing = !$mine || isset($_GET['modifier']) || $errors;
$form = [
    'rating' => (int) ($_POST['rating'] ?? ($mine['rating'] ?? 0)),
    'comment' => $_POST['comment'] ?? ($mine['comment'] ?? ''),
];

$page_title = 'Donner son avis';
$here = 'avis.php';
require __DIR__ . '/includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour">‹</a>
  <div class="period-text"><h1>Donner son avis</h1><p id="insight">Qu'est-ce que tu penses de Financity ?</p></div>
</section>

<section class="grid even">
  <article class="card glass rating-card">
    <div class="rating-big">
      <strong><?= $count ? number_format($average, 1, ',', '') : '–' ?></strong>
      <span class="stars" aria-label="<?= number_format($average, 1, ',', '') ?> sur 5"><?= stars($average) ?></span>
      <span class="muted"><?= $count ?> vote<?= $count > 1 ? 's' : '' ?></span>
    </div>
    <ul class="rating-bars">
      <?php for ($s = 5; $s >= 1; $s--): $pct = $count ? round($by_star[$s] * 100 / $count) : 0; ?>
        <li><span><?= $s ?> ★</span><i><b style="width:<?= (int) $pct ?>%"></b></i><span class="muted"><?= $by_star[$s] ?></span></li>
      <?php endfor; ?>
    </ul>
  </article>

  <article class="card glass">
    <?php if (!$user): ?>
      <div class="card-head"><h2>Ton avis</h2></div>
      <p class="muted"><a class="link" href="connexion.php">Connecte-toi</a> pour noter Financity.</p>
    <?php else: ?>
      <?php if (!$editing): ?>
        <div class="card-head"><h2>Ton avis</h2><span class="muted"><?= e(date_fr($mine['updated_at'])) ?></span></div>
        <span class="stars big" aria-label="<?= (int) $mine['rating'] ?> sur 5"><?= stars($mine['rating']) ?></span>
        <p class="my-comment"><?= $mine['comment'] !== '' ? nl2br(e($mine['comment'])) : '<span class="muted">Pas de commentaire.</span>' ?></p>
        <div class="review-actions">
          <a class="btn primary" href="avis.php?modifier=1#mon-avis">✏️ Modifier mon avis</a>
          <form method="post" class="inline" data-confirm="Supprimer ton avis ?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int) $mine['id'] ?>">
            <button class="btn ghost danger-text">Supprimer</button>
          </form>
        </div>
      <?php else: ?>
      <div class="card-head" id="mon-avis"><h2><?= $mine ? 'Modifier mon avis' : 'Ton avis' ?></h2></div>
      <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
      <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <!-- 5 boutons radio : les étoiles sont dessinées en CSS (de droite à gauche pour l'effet de survol) -->
        <fieldset class="star-pick" aria-label="Note sur 5">
          <?php for ($s = 5; $s >= 1; $s--): ?>
            <input type="radio" name="rating" id="star<?= $s ?>" value="<?= $s ?>" <?= $form['rating'] === $s ? 'checked' : '' ?> required>
            <label class="star" for="star<?= $s ?>" title="<?= $s ?> étoile<?= $s > 1 ? 's' : '' ?>">★</label>
          <?php endfor; ?>
        </fieldset>
        <label>Commentaire (facultatif)
          <textarea name="comment" rows="4" maxlength="1000" placeholder="Ce que tu aimes, ce qui manque…"><?= e($form['comment']) ?></textarea>
        </label>
        <div class="sheet-actions">
          <?php if ($mine): ?><a class="btn ghost" href="avis.php">Annuler</a><?php endif; ?>
          <button class="btn primary"><?= $mine ? 'Enregistrer les modifications' : 'Publier mon avis' ?></button>
        </div>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </article>
</section>

<section class="card glass">
  <div class="card-head"><h2>Les avis</h2><span class="muted"><?= $count ?> au total</span></div>
  <?php if (!$reviews): ?>
    <p class="muted">Aucun avis pour l'instant. Sois le premier !</p>
  <?php endif; ?>
  <ul class="review-list">
    <?php foreach ($reviews as $r): ?>
      <li class="review">
        <div class="review-head">
          <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['username'], 0, 1))) ?></span>
          <div>
            <strong><?= e($r['username']) ?></strong>
            <small class="muted"><?= e(date_fr($r['updated_at'])) ?><?= $r['updated_at'] !== $r['created_at'] ? ' · modifié' : '' ?></small>
          </div>
          <span class="stars small" aria-label="<?= (int) $r['rating'] ?> sur 5"><?= stars($r['rating']) ?></span>
          <?php if ($user && (int) $r['user_id'] === (int) $user['id']): ?>
            <a class="pill-btn small" href="avis.php?modifier=1#mon-avis">Modifier</a>
          <?php endif; ?>
          <?php if (is_admin()): ?>
            <form method="post" class="inline" data-confirm="Supprimer l'avis de <?= e($r['username']) ?> ?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="tx-del" title="Supprimer (modération)">✕</button>
            </form>
          <?php endif; ?>
        </div>
        <?php if ($r['comment'] !== ''): ?><p><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
