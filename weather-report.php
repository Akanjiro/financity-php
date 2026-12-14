<?php
/* =========================================================
   Financity — weather-report.php
   « Weather report » : les membres signalent un problème
   (bug, affichage, lenteur, idée). Ils suivent ici l'état
   de leurs signalements et la réponse de l'admin, qui les
   gère depuis admin/weather-report.php.
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reports.php';
require_once __DIR__ . '/includes/mail.php';

$user = require_login();
require_table('reports');
$errors = [];
$form = ['kind' => 'bug', 'page' => 'tableau', 'title' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $form = [
            'kind' => $_POST['kind'] ?? '',
            'page' => $_POST['page'] ?? '',
            'title' => trim($_POST['title'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
        ];
        if (!array_key_exists($form['kind'], report_kinds())) {
            $errors[] = 'Choisis le type de problème.';
        }
        if (!array_key_exists($form['page'], report_pages())) {
            $errors[] = 'Choisis où ça se passe.';
        }
        if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 120) {
            $errors[] = 'Titre : 3 à 120 caractères.';
        }
        if (mb_strlen($form['description']) < 10 || mb_strlen($form['description']) > 3000) {
            $errors[] = 'Description : 10 à 3000 caractères.';
        }
        // anti-spam : 10 signalements par jour et par personne
        $today = db_one('SELECT COUNT(*) AS n FROM reports WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 DAY', 'i', [$user['id']]);
        if ((int) $today['n'] >= 10) {
            $errors[] = 'Tu as déjà envoyé 10 signalements aujourd\'hui. Merci, reviens demain !';
        }
        if (!$errors) {
            // navigateur et appareil : très utile pour reproduire un bug
            $agent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            db_exec('INSERT INTO reports (user_id, kind, page, title, description, user_agent) VALUES (?, ?, ?, ?, ?, ?)',
                'isssss', [$user['id'], $form['kind'], $form['page'], $form['title'], $form['description'], $agent]);
            mail_report_new(db_last_id(), $user, $form);
            flash('Signalement envoyé, merci ! Tu suivras son état ici.');
            redirect('weather-report.php');
        }
    } elseif ($action === 'delete') {
        // "user_id = ?" : on ne peut retirer que ses propres signalements
        db_exec('DELETE FROM reports WHERE id = ? AND user_id = ?', 'ii', [(int) ($_POST['id'] ?? 0), $user['id']]);
        flash('Signalement retiré.');
        redirect('weather-report.php');
    }
}

$mine = db_all('SELECT * FROM reports WHERE user_id = ? ORDER BY created_at DESC', 'i', [$user['id']]);

$page_title = 'Weather report';
$here = 'weather-report.php';
require __DIR__ . '/includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour">‹</a>
  <div class="period-text"><h1>🌦️ Weather report</h1><p id="insight">Un orage sur Financity ? Signale-le, on s'en occupe.</p></div>
</section>

<section class="grid even">
  <article class="card glass">
    <div class="card-head"><h2>Signaler un problème</h2></div>
    <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="chips kind-pick" role="radiogroup" aria-label="Type de problème">
        <?php foreach (report_kinds() as $k => $text): ?>
          <label class="chip"><input type="radio" name="kind" value="<?= e($k) ?>" <?= $form['kind'] === $k ? 'checked' : '' ?>><?= e($text) ?></label>
        <?php endforeach; ?>
      </div>
      <label>Où ?
        <select name="page">
          <?php foreach (report_pages() as $k => $text): ?>
            <option value="<?= e($k) ?>" <?= $form['page'] === $k ? 'selected' : '' ?>><?= e($text) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Titre
        <input type="text" name="title" value="<?= e($form['title']) ?>" required minlength="3" maxlength="120" placeholder="Ex : le graphique ne s'affiche pas">
      </label>
      <label>Que s'est-il passé ?
        <textarea name="description" rows="6" required minlength="10" maxlength="3000" placeholder="Ce que tu faisais, ce que tu attendais, ce qui s'est passé à la place…"><?= e($form['description']) ?></textarea>
      </label>
      <p class="muted small-text">Ton navigateur et ton appareil sont joints au signalement pour aider à reproduire le problème.</p>
      <button class="btn primary">Envoyer</button>
    </form>
  </article>

  <article class="card glass">
    <div class="card-head"><h2>Mes signalements</h2><span class="muted"><?= count($mine) ?></span></div>
    <p class="muted who-sees">🔒 Seuls toi et l'équipe de Financity voient tes signalements.
      <?php if (is_admin()): ?><a class="link" href="admin/weather-report.php">Voir ceux de tous les membres →</a><?php endif; ?></p>
    <?php if (!$mine): ?>
      <p class="muted">Ciel dégagé : aucun signalement pour l'instant ☀️</p>
    <?php endif; ?>
    <ul class="report-list">
      <?php foreach ($mine as $r): ?>
        <li class="report">
          <div class="report-head">
            <?= report_status_chip($r['status']) ?>
            <strong><?= e($r['title']) ?></strong>
            <form method="post" class="inline" data-confirm="Retirer ce signalement ?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="tx-del" title="Retirer">✕</button>
            </form>
          </div>
          <small class="muted">#<?= (int) $r['id'] ?> · <?= e(report_kinds()[$r['kind']] ?? $r['kind']) ?> · <?= e(report_pages()[$r['page']] ?? $r['page']) ?> · <?= e(date_fr($r['created_at'])) ?></small>
          <p><?= nl2br(e($r['description'])) ?></p>
          <?php if ($r['admin_reply'] !== null && $r['admin_reply'] !== ''): ?>
            <div class="reply"><strong>Réponse de l'équipe</strong><p><?= nl2br(e($r['admin_reply'])) ?></p></div>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </article>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
