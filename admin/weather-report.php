<?php
/* =========================================================
   Financity — admin/weather-report.php
   Gestion des signalements (réservé aux admins) :
   lire, changer le statut, répondre (l'auteur est prévenu
   par mail), supprimer, et exporter en texte pour les corriger.
   ========================================================= */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports.php';
require_once __DIR__ . '/../includes/mail.php';

require_admin();
require_table('reports');

$statuses = report_statuses();
$filter = $_GET['statut'] ?? 'ouverts';
if ($filter !== 'ouverts' && $filter !== 'tous' && !isset($statuses[$filter])) {
    $filter = 'ouverts';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $back = 'weather-report.php?statut=' . urlencode($filter) . '#r' . $id;

    if ($action === 'update') {
        $status = $_POST['status'] ?? '';
        $reply = trim($_POST['reply'] ?? '');
        $old = db_one('SELECT r.*, u.username, u.email FROM reports r JOIN users u ON u.id = r.user_id WHERE r.id = ?', 'i', [$id]);
        if ($old && isset($statuses[$status]) && mb_strlen($reply) <= 3000) {
            db_exec('UPDATE reports SET status = ?, admin_reply = ? WHERE id = ?', 'ssi', [$status, $reply === '' ? null : $reply, $id]);
            $changed = $status !== $old['status'] || $reply !== (string) $old['admin_reply'];
            if ($changed && !empty($_POST['notify'])) {
                $old['admin_reply'] = $reply;
                mail_report_update($old, $statuses[$status][0]);
                flash('Signalement #' . $id . ' mis à jour, ' . $old['username'] . ' a été prévenu par mail.');
            } else {
                flash('Signalement #' . $id . ' mis à jour.');
            }
        } else {
            flash('Statut ou réponse invalide (3000 caractères maximum).', 'error');
        }
        redirect($back);
    } elseif ($action === 'delete') {
        db_exec('DELETE FROM reports WHERE id = ?', 'i', [$id]);
        flash('Signalement #' . $id . ' supprimé.');
        redirect('weather-report.php?statut=' . urlencode($filter));
    }
}

// ---------- Liste ----------
$sql = 'SELECT r.*, u.username FROM reports r JOIN users u ON u.id = r.user_id';
if ($filter === 'ouverts') {
    $reports = db_all($sql . " WHERE r.status IN ('nouveau', 'en_cours') ORDER BY r.created_at DESC");
} elseif ($filter === 'tous') {
    $reports = db_all($sql . ' ORDER BY r.created_at DESC');
} else {
    $reports = db_all($sql . ' WHERE r.status = ? ORDER BY r.created_at DESC', 's', [$filter]);
}

// ---------- Export texte : à copier-coller pour corriger les bugs ----------
if (isset($_GET['export'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="weather-report-' . date('Y-m-d') . '.txt"');
    echo "Financity — Weather report (" . count($reports) . " signalements, exportés le " . date('d/m/Y H:i') . ")\n\n";
    foreach ($reports as $r) {
        echo "## #{$r['id']} {$r['title']}\n"
           . 'Type : ' . (report_kinds()[$r['kind']] ?? $r['kind']) . ' · Où : ' . (report_pages()[$r['page']] ?? $r['page'])
           . ' · Statut : ' . ($statuses[$r['status']][0] ?? $r['status']) . "\n"
           . "Par {$r['username']} le " . date('d/m/Y H:i', strtotime($r['created_at'])) . "\n"
           . "Navigateur : {$r['user_agent']}\n\n"
           . $r['description'] . "\n"
           . ($r['admin_reply'] ? "\nRéponse : {$r['admin_reply']}\n" : '')
           . "\n";
    }
    exit;
}

$counts = ['ouverts' => 0, 'tous' => 0] + array_fill_keys(array_keys($statuses), 0);
foreach (db_all('SELECT status, COUNT(*) AS n FROM reports GROUP BY status') as $row) {
    $counts[$row['status']] = (int) $row['n'];
    $counts['tous'] += (int) $row['n'];
}
$counts['ouverts'] = $counts['nouveau'] + $counts['en_cours'];

$root = '../';
$page_title = 'Weather report';
$here = 'admin/weather-report.php';
require __DIR__ . '/../includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour">‹</a>
  <div class="period-text"><h1>🌦️ Weather report</h1><p id="insight">Les problèmes signalés par les membres</p></div>
  <a class="pill-btn" href="?statut=<?= e(urlencode($filter)) ?>&amp;export=1" title="Télécharger ces signalements en texte">⬇︎ Exporter</a>
</section>

<div class="chips gap-below report-filters">
  <a class="chip <?= $filter === 'ouverts' ? 'active' : '' ?>" href="?statut=ouverts">À traiter (<?= $counts['ouverts'] ?>)</a>
  <?php foreach ($statuses as $k => $s): ?>
    <a class="chip <?= $filter === $k ? 'active' : '' ?>" href="?statut=<?= e($k) ?>"><?= e($s[0]) ?> (<?= $counts[$k] ?>)</a>
  <?php endforeach; ?>
  <a class="chip <?= $filter === 'tous' ? 'active' : '' ?>" href="?statut=tous">Tous (<?= $counts['tous'] ?>)</a>
</div>

<?php if (!$reports): ?>
  <section class="card glass"><p class="muted">Ciel dégagé : rien ici ☀️</p></section>
<?php endif; ?>

<section class="report-admin">
  <?php foreach ($reports as $r): ?>
    <article class="card glass report" id="r<?= (int) $r['id'] ?>">
      <div class="report-head">
        <?= report_status_chip($r['status']) ?>
        <strong>#<?= (int) $r['id'] ?> <?= e($r['title']) ?></strong>
        <form method="post" class="inline" data-confirm="Supprimer définitivement le signalement #<?= (int) $r['id'] ?> ?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="tx-del" title="Supprimer">✕</button>
        </form>
      </div>
      <small class="muted">
        <?= e(report_kinds()[$r['kind']] ?? $r['kind']) ?> · <?= e(report_pages()[$r['page']] ?? $r['page']) ?>
        · par <b><?= e($r['username']) ?></b> le <?= e(date('d/m/Y à H:i', strtotime($r['created_at']))) ?>
      </small>
      <p><?= nl2br(e($r['description'])) ?></p>
      <?php if ($r['user_agent']): ?><p class="muted small-text">🖥️ <?= e($r['user_agent']) ?></p><?php endif; ?>

      <form method="post" class="form report-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <label>Réponse à <?= e($r['username']) ?> (visible sur sa page Weather report)
          <textarea name="reply" rows="2" maxlength="3000" placeholder="Ex : merci, c'est corrigé !"><?= e((string) $r['admin_reply']) ?></textarea>
        </label>
        <div class="report-actions">
          <select name="status" aria-label="Statut">
            <?php foreach ($statuses as $k => $s): ?>
              <option value="<?= e($k) ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= e($s[0]) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="switch"><input type="checkbox" name="notify" value="1" checked><span class="track"></span>Prévenir par mail</label>
          <button class="btn primary">Enregistrer</button>
        </div>
      </form>
    </article>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
