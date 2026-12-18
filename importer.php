<?php
/* =========================================================
   Financity — importer.php
   Import d'un relevé bancaire (CSV, OFX ou QIF), en 2 étapes :
   1) l'utilisateur envoie son fichier ;
   2) aperçu : Financity a deviné les colonnes, le format des dates
      et des montants ; l'utilisateur corrige si besoin avec les
      listes déroulantes, puis importe.
   Les doublons sont repérés et les réglages sont mémorisés
   (table import_formats) pour le prochain relevé de la même banque.
   Reconnaît aussi les sauvegardes de Financity (fichier CSV de
   « Exporter mes données », ou ancienne sauvegarde JSON) : elles
   sont restaurées à l'identique (voir includes/backup.php).
   ========================================================= */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/import.php';
require_once __DIR__ . '/includes/backup.php';
require_once __DIR__ . '/includes/icons.php';

$user = require_login();
require_table('import_formats');
$uid = (int) $user['id'];
$error = '';

// fichier en cours d'import (gardé dans la session entre les 2 étapes)
$import = $_SESSION['import'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? 'preview';

    // ---------- Étape 1 : réception du fichier ----------
    if ($do === 'upload') {
        $file = $_FILES['releve'] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $error = 'Choisis un fichier.';
        } elseif ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > IMP_MAX_BYTES) {
            $error = 'Fichier trop lourd (2 Mo maximum). Exporte une période plus courte.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $error = "Le fichier n'a pas pu être envoyé. Réessaie.";
        } elseif (!preg_match('/\.(csv|ofx|qfx|qif|txt|json)$/i', $file['name'])) {
            $error = 'Formats acceptés : .csv, .ofx, .qif, .txt, ou une sauvegarde Financity (.csv, .json).';
        } elseif ($backup = backup_kind($text = imp_to_utf8((string) file_get_contents($file['tmp_name'])))) {
            // ---------- Sauvegarde Financity : restauration à l'identique ----------
            $parsed = backup_parse($text, $backup);
            if (!$parsed['transactions'] && !$parsed['goals']) {
                $error = 'Cette sauvegarde ne contient aucune opération lisible.';
            } else {
                $_SESSION['import'] = [
                    'name' => mb_substr(basename($file['name']), 0, 80),
                    'kind' => 'backup',
                    'format' => $backup,
                    'parsed' => $parsed,
                ];
                unset($_SESSION['import_done']);
                redirect('importer.php');
            }
        } elseif (preg_match('/\.json$/i', $file['name'])) {
            $error = "Ce fichier JSON n'est pas une sauvegarde Financity.";
        } else {
            $import = [
                'name' => mb_substr(basename($file['name']), 0, 80),
                'kind' => imp_kind($text),
                'text' => $text,
            ];
            $import['sig'] = imp_signature($import);
            // réglages de la dernière fois pour ce type de fichier, sinon on devine
            $saved = imp_saved_cfg($uid, $import['sig']);
            $import['remembered'] = (bool) $saved;
            $import['cfg'] = $saved ?: imp_guess($import);
            // dépenses lues comme des revenus ("To Riley" en +, "Netflix" en +...) : on inverse tout seul
            $import['auto_invert'] = false;
            if (!imp_missing($import, $import['cfg'])) {
                $signs = imp_operations($import, $import['cfg'], $uid)['signs'];
                if ($signs['disagree'] >= 3 && $signs['disagree'] >= 2 * $signs['agree']) {
                    $import['cfg']['invert'] = !$import['cfg']['invert'];
                    $import['auto_invert'] = true;
                }
            }
            $_SESSION['import'] = $import;
            unset($_SESSION['import_done']);
            redirect('importer.php');
        }
    } elseif ($do === 'purge') {
        // ---------- Effacer tout ce qui vient d'un import (pour réimporter proprement) ----------
        if (empty($_POST['confirm'])) {
            $error = 'Coche la case de confirmation pour effacer tes opérations importées.';
        } else {
            $n = db_exec("DELETE FROM transactions WHERE user_id = ? AND (uid LIKE 'imp%' OR uid LIKE 'ofx%')", 'i', [$uid]);
            db_exec('DELETE FROM import_formats WHERE user_id = ?', 'i', [$uid]); // réglages mémorisés oubliés aussi
            unset($_SESSION['import'], $_SESSION['import_done']);
            flash($n . ' opération(s) importée(s) effacée(s). Tu peux réimporter ton relevé.');
            redirect('importer.php');
        }
    } elseif (!$import) {
        redirect('importer.php');
    } elseif ($do === 'cancel') {
        unset($_SESSION['import']);
        redirect('importer.php');
    } elseif ($import['kind'] === 'backup') {
        if ($do === 'restore') {
            $added = backup_restore($uid, $import['parsed']);
            unset($_SESSION['import']);
            $_SESSION['import_done'] = ['added' => $added, 'name' => $import['name'], 'backup' => true];
        }
        redirect('importer.php');
    } else {
        // ---------- Étape 2 : réglages corrigés par l'utilisateur ----------
        $ncols = 0;
        if ($import['kind'] === 'csv') {
            $sep = array_key_exists($_POST['sep'] ?? '', imp_separators()) ? $_POST['sep'] : ';';
            foreach (imp_csv_rows($import['text'], $sep, 40) as $row) {
                $ncols = max($ncols, count($row));
            }
        }
        $cfg = imp_clean_cfg($_POST, $ncols);
        // on change de séparateur : les colonnes ne sont plus les mêmes, on les redevine
        if ($import['kind'] === 'csv' && $cfg['sep'] !== $import['cfg']['sep']) {
            $guess = imp_guess_csv($import['text'], $cfg['sep']);
            $cfg['cols'] = $guess['cols'];
            $cfg['header'] = $guess['header'];
            $cfg['skip'] = $guess['skip'];
        }
        $import['cfg'] = $cfg;
        $_SESSION['import'] = $import;

        if ($do === 'import') {
            $missing = imp_missing($import, $cfg);
            if ($missing) {
                $error = $missing;
            } else {
                $result = imp_operations($import, $cfg, $uid);
                $added = imp_save($uid, $result['ops'], !empty($_POST['duplicates']));
                imp_remember_cfg($uid, $import['sig'], $cfg);
                unset($_SESSION['import']);
                $_SESSION['import_done'] = ['added' => $added, 'name' => $import['name']];
                redirect('importer.php');
            }
        } else {
            redirect('importer.php');
        }
    }
}

// ---------- Préparation de l'aperçu ----------
$cfg = $import['cfg'] ?? null;
$sample = [];
$result = null;
$missing = '';
$counts = ['nouveau' => 0, 'deja' => 0, 'doublon' => 0, 'mensuel' => 0];
$backup_counts = $import && $import['kind'] === 'backup' ? backup_counts($uid, $import['parsed']) : null;
if ($import && !$backup_counts) {
    if ($import['kind'] === 'csv') {
        $cfg['skip'] = $cfg['skip'] ?? 0;
        $sample = array_slice(imp_csv_rows($import['text'], $cfg['sep'], $cfg['skip'] + 6), $cfg['skip']);
        $ncols = 0;
        foreach (imp_csv_rows($import['text'], $cfg['sep'], 40) as $row) {
            $ncols = max($ncols, count($row));
        }
        $cfg['cols'] = array_slice(array_pad($cfg['cols'], $ncols, ''), 0, $ncols);
    }
    $missing = imp_missing($import, $cfg);
    if (!$missing) {
        $result = imp_operations($import, $cfg, $uid);
        foreach ($result['ops'] as $op) {
            $counts[$op['status']]++;
        }
    }
}
$cats = [];
foreach (get_categories() as $c) {
    $cats[$c['slug']] = $c;
}
$status_labels = [
    'nouveau' => ['Nouvelle', 'ok'],
    'deja' => ['Déjà importée', 'off'],
    'doublon' => ['Doublon probable', 'warn'],
    'mensuel' => ['Déjà comptée (« Chaque mois »)', 'off'],
];
$kinds = ['csv' => 'CSV', 'ofx' => 'OFX', 'qif' => 'QIF'];
$done = $_SESSION['import_done'] ?? null;
$imported_count = (int) (db_one("SELECT COUNT(*) AS n FROM transactions WHERE user_id = ? AND (uid LIKE 'imp%' OR uid LIKE 'ofx%')", 'i', [$uid])['n'] ?? 0);
$signs = $result['signs'] ?? ['agree' => 0, 'disagree' => 0, 'examples' => []];
$signs_wrong = $signs['disagree'] >= 3 && $signs['disagree'] > $signs['agree'];

$page_title = 'Importer un relevé';
$here = 'importer.php';
require __DIR__ . '/includes/header.php';
?>
<section class="period">
  <a class="icon-btn" href="index.php" title="Retour au tableau de bord">‹</a>
  <div class="period-text"><h1>Importer un relevé</h1><p id="insight">CSV, OFX ou QIF : toutes les banques, et tes sauvegardes Financity</p></div>
</section>

<?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>

<?php if (!$import): ?>
  <?php if ($done): ?>
    <section class="card glass gap-below">
      <div class="card-head"><h2>✅ <?= empty($done['backup']) ? 'Import terminé' : 'Sauvegarde restaurée' ?></h2></div>
      <p><?= (int) $done['added'] ?> opération(s) <?= empty($done['backup']) ? 'ajoutée(s)' : 'restaurée(s)' ?> depuis « <?= e($done['name']) ?> ».</p>
      <p class="muted"<?= empty($done['backup']) ? '' : ' hidden' ?>>Les catégories ont été devinées : tu peux les corriger depuis le tableau de bord. La prochaine fois, Financity reprendra la même catégorie pour le même libellé.</p>
      <p class="gap-top"><a class="btn primary" href="index.php">Voir mon tableau de bord</a></p>
    </section>
  <?php endif; ?>

  <section class="grid even">
    <article class="card glass">
      <div class="card-head"><h2>1. Ton fichier</h2></div>
      <form method="post" enctype="multipart/form-data" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="upload">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= IMP_MAX_BYTES ?>">
        <label class="drop">
          <input type="file" name="releve" accept=".csv,.ofx,.qfx,.qif,.txt,.json,text/csv" required>
          <span>📄 Choisir un relevé (.csv, .ofx, .qif) ou une sauvegarde Financity</span>
        </label>
        <button class="btn primary">Voir l'aperçu</button>
      </form>
      <p class="muted gap-top">Rien n'est enregistré avant que tu valides l'aperçu.</p>
    </article>

    <article class="card glass">
      <div class="card-head"><h2>Où trouver ce fichier ?</h2></div>
      <ul class="help-list">
        <li>Dans l'appli ou le site de ta banque : <b>Comptes → Télécharger / Exporter les opérations</b>.</li>
        <li>Choisis <b>OFX</b> (ou « Money ») si on te le propose : c'est le plus fiable. Sinon <b>CSV</b> (ou « Excel »).</li>
        <li>Revolut : Compte → Relevé → <b>Excel/CSV</b>.</li>
        <li>Les colonnes, le format des dates et la virgule sont détectés tout seuls ; tu pourras corriger chaque choix.</li>
        <li>Pas de risque de doublon : une opération déjà importée n'est jamais ajoutée deux fois.</li>
        <li><b>Sauvegarde Financity</b> : le fichier de « Exporter mes données » (ou une ancienne sauvegarde .json) est reconnu et restauré à l'identique.</li>
      </ul>
    </article>
  </section>

  <?php if ($imported_count): ?>
    <section class="card glass gap-top">
      <div class="card-head"><h2>🧹 Repartir de zéro</h2></div>
      <p>Tu as <b><?= $imported_count ?></b> opération(s) venant d'un import. Si les chiffres ne collent pas avec ta banque
        (dépenses lues en revenus, vieux abonnements comptés chaque mois…), efface-les puis réimporte ton relevé :
        les nouvelles règles feront mieux.</p>
      <p class="muted">Les opérations ajoutées à la main, tes objectifs et tes réglages ne sont pas touchés.</p>
      <form method="post" class="form gap-top">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="purge">
        <label class="switch"><input type="checkbox" name="confirm" value="1" required><span class="track"></span>Oui, effacer mes <?= $imported_count ?> opérations importées</label>
        <button class="btn danger gap-top">Effacer les opérations importées</button>
      </form>
    </section>
  <?php endif; ?>

<?php elseif ($backup_counts): ?>
  <section class="card glass">
    <div class="card-head">
      <h2>💾 Sauvegarde Financity « <?= e($import['name']) ?> »</h2>
      <span class="badge"><?= $import['format'] === 'csv' ? 'CSV' : 'JSON' ?></span>
    </div>
    <div class="chips gap-below">
      <span class="chip status ok"><?= $backup_counts['new'] ?> opération(s) à ajouter</span>
      <?php if ($backup_counts['existing']): ?><span class="chip status off"><?= $backup_counts['existing'] ?> déjà présente(s), remise(s) comme dans la sauvegarde</span><?php endif; ?>
      <?php if ($import['parsed']['goals']): ?><span class="chip status info"><?= count($import['parsed']['goals']) ?> objectif(s)</span><?php endif; ?>
      <?php if ($import['parsed']['ignored']): ?><span class="chip status off"><?= (int) $import['parsed']['ignored'] ?> ligne(s) illisible(s) ignorée(s)</span><?php endif; ?>
    </div>
    <p class="muted">Catégories, étiquettes, « Chaque mois / année », dates de fin et opérations masquées sont repris tels quels.
      Une opération déjà présente n'est jamais ajoutée en double. Tes autres opérations ne sont pas touchées.</p>
    <form method="post" class="sheet-actions gap-top">
      <?= csrf_field() ?>
      <button class="btn ghost" name="do" value="cancel">Annuler</button>
      <button class="btn primary" name="do" value="restore">Restaurer <?= count($import['parsed']['transactions']) ?> opération(s)</button>
    </form>
  </section>
<?php else: ?>
  <form method="post" class="form" id="impForm" data-autosubmit>
    <?= csrf_field() ?>

    <section class="card glass gap-below">
      <div class="card-head">
        <h2>2. Vérifie la lecture de « <?= e($import['name']) ?> »</h2>
        <span class="badge"><?= e($kinds[$import['kind']]) ?></span>
      </div>
      <?php if ($import['remembered']): ?>
        <p class="muted gap-below">💾 Réglages repris de ton dernier import de ce type de fichier.</p>
      <?php else: ?>
        <p class="muted gap-below">🔎 Réglages détectés automatiquement. Corrige ce qui ne va pas : l'aperçu se met à jour.</p>
      <?php endif; ?>
      <?php if (!empty($import['auto_invert'])): ?>
        <div class="flash">↕️ Dans ce fichier, les dépenses étaient lues comme des revenus : Financity a inversé les signes tout seul. Vérifie l'aperçu.</div>
      <?php endif; ?>
      <?php if ($signs_wrong): ?>
        <div class="flash error">⚠️ Les signes ont l'air inversés, par exemple <?= e(implode(', ', $signs['examples'])) ?>.
          Coche ou décoche « Inverser les signes » ci-dessous.</div>
      <?php endif; ?>

      <div class="imp-settings">
        <?php if ($import['kind'] === 'csv'): ?>
          <label>Séparateur
            <select name="sep">
              <?php foreach (imp_separators() as $v => $text): ?>
                <option value="<?= e($v) ?>" <?= $cfg['sep'] === $v ? 'selected' : '' ?>><?= e($text) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <?php if ($import['kind'] === 'csv'): ?>
          <label>Le tableau commence à la ligne
            <select name="skip">
              <?php for ($k = 0; $k < 20; $k++): ?>
                <option value="<?= $k ?>" <?= $cfg['skip'] === $k ? 'selected' : '' ?>><?= $k + 1 ?></option>
              <?php endfor; ?>
            </select>
          </label>
        <?php endif; ?>
        <?php if ($import['kind'] !== 'ofx'): ?>
          <label>Format des dates
            <select name="date">
              <?php foreach (imp_date_formats() as $v => $text): ?>
                <option value="<?= e($v) ?>" <?= $cfg['date'] === $v ? 'selected' : '' ?>><?= e($text) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php else: ?>
          <input type="hidden" name="date" value="compact">
        <?php endif; ?>
        <?php if ($import['kind'] !== 'ofx'): ?>
          <label>Décimales
            <select name="dec">
              <?php foreach (imp_decimals() as $v => $text): ?>
                <option value="<?= e($v) ?>" <?= $cfg['dec'] === $v ? 'selected' : '' ?>><?= e($text) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php else: ?>
          <input type="hidden" name="dec" value=".">
          <p class="muted">Fichier OFX : dates et montants sont dans un format standard, rien à régler.</p>
        <?php endif; ?>
      </div>
      <div class="imp-switches">
        <?php if ($import['kind'] === 'csv'): ?>
          <label class="switch"><input type="checkbox" name="header" value="1" <?= $cfg['header'] ? 'checked' : '' ?>><span class="track"></span>La 1re ligne du tableau contient les noms des colonnes</label>
        <?php endif; ?>
        <label class="switch"><input type="checkbox" name="invert" value="1" <?= $cfg['invert'] ? 'checked' : '' ?>><span class="track"></span>Inverser les signes (si tes dépenses apparaissent en revenus)</label>
        <label class="switch"><input type="checkbox" name="monthly" value="1" <?= ($cfg['monthly'] ?? true) ? 'checked' : '' ?>><span class="track"></span>Cocher « Chaque mois » pour les abonnements, le loyer et ce qui revient tous les mois (seulement s'ils sont encore payés)</label>
      </div>

      <?php if ($import['kind'] === 'csv'): ?>
        <h3 class="sub-title">À quoi correspond chaque colonne ?</h3>
        <div class="imp-scroll">
          <table class="table imp-cols">
            <tr>
              <?php foreach ($cfg['cols'] as $i => $role): ?>
                <th>
                  <select name="cols[<?= (int) $i ?>]" class="<?= $role !== '' ? 'chosen' : '' ?>">
                    <?php foreach (imp_roles() as $v => $text): ?>
                      <option value="<?= e($v) ?>" <?= $role === $v ? 'selected' : '' ?>><?= e($text) ?></option>
                    <?php endforeach; ?>
                  </select>
                </th>
              <?php endforeach; ?>
            </tr>
            <?php foreach ($sample as $r => $row): ?>
              <tr class="<?= $r === 0 && $cfg['header'] ? 'imp-head' : '' ?>">
                <?php foreach ($cfg['cols'] as $i => $role): ?>
                  <td class="<?= $role === '' ? 'off' : '' ?>"><?= e(mb_strimwidth($row[$i] ?? '', 0, 40, '…')) ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      <?php endif; ?>
      <noscript><button class="pill-btn gap-top" name="do" value="preview">Actualiser l'aperçu</button></noscript>
    </section>

    <section class="card glass">
      <?php if ($missing): ?>
        <div class="flash error"><?= e($missing) ?></div>
      <?php else: ?>
        <div class="card-head">
          <h2>3. Aperçu</h2>
          <span class="muted"><?= count($result['ops']) ?> opération(s) lue(s)</span>
        </div>
        <div class="chips gap-below">
          <span class="chip status ok"><?= $counts['nouveau'] ?> nouvelle(s)</span>
          <?php if ($counts['deja']): ?><span class="chip status off"><?= $counts['deja'] ?> déjà importée(s)</span><?php endif; ?>
          <?php if ($counts['doublon']): ?><span class="chip status warn"><?= $counts['doublon'] ?> doublon(s) probable(s)</span><?php endif; ?>
          <?php if ($counts['mensuel']): ?><span class="chip status off"><?= $counts['mensuel'] ?> déjà comptée(s) par une opération « Chaque mois »</span><?php endif; ?>
          <?php if ($result['ignored']): ?><span class="chip status off"><?= (int) $result['ignored'] ?> ligne(s) ignorée(s) (sans date ou sans montant)</span><?php endif; ?>
        </div>
        <?php if ($result['too_many']): ?>
          <div class="flash error">Ce fichier dépasse <?= IMP_MAX_ROWS ?> opérations : seules les <?= IMP_MAX_ROWS ?> premières seront importées.</div>
        <?php endif; ?>

        <div class="imp-scroll tall">
          <table class="table">
            <tr><th>Date</th><th>Libellé</th><th>Catégorie</th><th class="num">Montant</th><th>État</th></tr>
            <?php foreach (array_slice($result['ops'], 0, 200) as $op): $c = $cats[$op['category']] ?? null; ?>
              <tr class="<?= $op['status'] === 'nouveau' ? '' : 'dim' ?>">
                <td><?= e(date('d/m/Y', strtotime($op['date']))) ?></td>
                <td><?= e($op['label']) ?></td>
                <td class="cat-cell" style="--c:<?= e($c['color'] ?? '#8e8e93') ?>"><?= $c ? icon_svg($c['slug']) . ' ' . e($c['name']) : '' ?><?= $op['recurring'] ? ' <span class="chip status info">🔁 Chaque mois</span>' : '' ?></td>
                <td class="num money <?= $op['type'] === 'income' ? 'plus' : 'minus' ?>"><?= $op['type'] === 'income' ? '+' : '−' ?><?= e(euros($op['amount'])) ?></td>
                <td><span class="chip status <?= $status_labels[$op['status']][1] ?>"><?= e($status_labels[$op['status']][0]) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </table>
          <?php if (count($result['ops']) > 200): ?><p class="muted center">… et <?= count($result['ops']) - 200 ?> autres.</p><?php endif; ?>
        </div>

        <?php if ($counts['doublon']): ?>
          <label class="switch gap-top"><input type="checkbox" name="duplicates" value="1"><span class="track"></span>Importer aussi les doublons probables</label>
        <?php endif; ?>
      <?php endif; ?>

      <div class="sheet-actions gap-top">
        <button class="btn ghost" name="do" value="cancel" formnovalidate>Annuler</button>
        <?php if (!$missing && ($counts['nouveau'] || $counts['doublon'])): ?>
          <button class="btn primary" name="do" value="import">Importer <?= $counts['nouveau'] ?> opération(s)<?= $counts['doublon'] ? ' (+ doublons si cochés)' : '' ?></button>
        <?php elseif (!$missing): ?>
          <span class="muted">Rien de nouveau dans ce fichier : tout est déjà dans Financity.</span>
        <?php endif; ?>
      </div>
    </section>
  </form>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
