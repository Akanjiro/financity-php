<?php
/* =========================================================
   Financity — index.php
   Point d'entrée du site.
   - Visiteur : page d'accueil (inscription / connexion)
   - Membre : le tableau de bord complet. Les données de l'utilisateur
     sont lues dans MySQL et données au JavaScript (window.FINANCITY) ;
     chaque modification repart vers api.php.
   ========================================================= */

if (!file_exists(__DIR__ . '/config.php')) {
    header('Location: install.php');
    exit;
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/tools.php';

$user = current_user();

// ================= Visiteur non connecté =================
if (!$user) {
    $page_title = 'Gestion de budget étudiant';
    $here = 'index.php';
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="hero">
      <h1>Ton budget d'étudiant,<br>enfin clair.</h1>
      <p>Bourse, job, loyer, abonnements, imprévus : Financity calcule tout pour toi,
         mois après mois. Tes opérations mensuelles reviennent toutes seules.</p>
      <div class="hero-actions">
        <a class="btn primary" href="inscription.php">Créer un compte</a>
        <a class="btn ghost" href="connexion.php">Se connecter</a>
      </div>
      <?php $rating = table_ready('reviews') ? db_one('SELECT COUNT(*) AS n, AVG(rating) AS avg FROM reviews') : null; ?>
      <?php if ($rating && $rating['n'] > 0): ?>
        <a class="hero-rating" href="avis.php"><span class="stars"><?= stars($rating['avg']) ?></span>
          <?= number_format((float) $rating['avg'], 1, ',', '') ?> / 5 · <?= (int) $rating['n'] ?> avis</a>
      <?php endif; ?>
    </section>
    <section class="kpis">
      <article class="card glass" style="--d:0"><h2>📅 Jour, mois, année</h2><p class="muted">Solde, revenus, dépenses et argent investi, avec graphiques.</p></article>
      <article class="card glass" style="--d:1"><h2>🎓 Reste à vivre</h2><p class="muted">Combien dépenser par jour jusqu'à ta prochaine bourse.</p></article>
      <article class="card glass" style="--d:2"><h2>🎯 Objectifs</h2><p class="muted">Un billet d'avion, un ordi : suis ton épargne.</p></article>
      <article class="card glass" style="--d:3"><h2>🙈 Mode discret</h2><p class="muted">Floute tous les montants quand quelqu'un regarde ton écran.</p></article>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// ================= Tableau de bord =================

// Données envoyées au JavaScript (assets/js/). JSON_HEX_TAG empêche un libellé
// contenant "</script>" de casser la page.
$vues = ['jour' => 'day', 'mois' => 'month', 'annee' => 'year'];
$data = get_user_data($user['id']);
$data['categories'] = categories_for_js();
$data['tags'] = tags_for_js();
$data['lock'] = icon_svg('cadenas'); // icône des opérations masquées
$data['view'] = $vues[pref('fin_vue')];
$data['csrf'] = csrf_token();
$data['version'] = FIN_VERSION;
$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

$theme = pref('fin_theme');
$discret = pref('fin_discret') === '1';
?>
<!DOCTYPE html>
<html lang="fr" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <!-- Le site gère déjà son propre mode sombre : on demande aux extensions
       "mode sombre" (ex : Dark Reader) de ne pas le modifier -->
  <meta name="darkreader-lock">
  <meta name="color-scheme" content="dark light">
  <title>Financity — Gestion de budget étudiant</title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= FIN_VERSION ?>">
  <link rel="stylesheet" href="assets/css/php.css?v=<?= FIN_VERSION ?>">
  <link rel="manifest" href="manifest.json">
  <meta name="theme-color" content="#1c1c2e">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='10' fill='%231c1c2e'/%3E%3Ccircle cx='11' cy='11' r='3.5' fill='%23ff9f0a'/%3E%3Crect x='6' y='25' width='5.5' height='9' rx='1.2' fill='%235e5ce6'/%3E%3Crect x='13.5' y='20' width='5.5' height='14' rx='1.2' fill='%236e7cf5'/%3E%3Crect x='21' y='15' width='5.5' height='19' rx='1.2' fill='%230a84ff'/%3E%3Crect x='28.5' y='9' width='5.5' height='25' rx='1.2' fill='%2330b0f0'/%3E%3C/svg%3E">
</head>
<body class="<?= $discret ? 'privacy' : '' ?>">

  <!-- Fond animé : des bulles de couleur floues qui bougent derrière le verre -->
  <div class="bg">
    <span class="blob b1"></span>
    <span class="blob b2"></span>
    <span class="blob b3"></span>
    <span class="blob b4"></span>
    <span class="blob b5"></span>
  </div>

  <!-- ===== Barre du haut ===== -->
  <header class="topbar glass">
    <div class="brand">
      <!-- Logo "ville en barres" : 4 immeubles = 4 barres de graphique qui montent -->
      <svg class="logo" viewBox="0 0 40 40" aria-hidden="true">
        <rect width="40" height="40" rx="10" fill="#1c1c2e"/>
        <circle class="sun" cx="11" cy="11" r="3.5" fill="#ff9f0a"/>
        <rect class="bld" x="6"    y="25" width="5.5" height="9"  rx="1.2" fill="#5e5ce6"/>
        <rect class="bld" x="13.5" y="20" width="5.5" height="14" rx="1.2" fill="#6e7cf5"/>
        <rect class="bld" x="21"   y="15" width="5.5" height="19" rx="1.2" fill="#0a84ff"/>
        <rect class="bld" x="28.5" y="9"  width="5.5" height="25" rx="1.2" fill="#30b0f0"/>
      </svg>
      <span>Financity</span>
    </div>

    <!-- Choix de la vue : jour / mois / année (retenu dans le cookie fin_vue) -->
    <div class="segmented" id="viewSwitch" role="group" aria-label="Période affichée">
      <span class="seg-pill" aria-hidden="true"></span>
      <button data-view="day">Jour</button>
      <button data-view="month">Mois</button>
      <button data-view="year">Année</button>
    </div>

    <div class="top-actions">
      <button class="icon-btn" id="privacyBtn" title="Masquer les montants" aria-label="Masquer les montants">👁️</button>
      <button class="icon-btn" id="settingsBtn" title="Réglages" aria-label="Réglages">⚙️</button>
      <button class="icon-btn" id="themeBtn" title="Changer de thème" aria-label="Changer de thème">☀️</button>
      <a class="icon-btn" id="accountBtn" href="compte.php" title="Mon compte (<?= e($user['username']) ?>)" aria-label="Mon compte">👤</a>
      <?= tools_button() ?>
    </div>
  </header>
  <!-- Dossier « Outils » : Avis, Weather report, import, export (et administration) -->
  <?= tools_panel('', $user) ?>

  <main>
    <?php if (maintenance_on()): ?>
      <div class="maintenance-banner" role="status">🛠️ Mode maintenance activé : les visiteurs voient la page « Maintenance ». Tu le désactives dans <a href="admin/index.php">Administration</a>.</div>
    <?php endif; ?>
    <!-- ===== Période affichée ===== -->
    <section class="period">
      <button class="icon-btn" id="prevBtn" title="Période précédente" aria-label="Période précédente">‹</button>
      <div class="period-text">
        <h1 id="periodLabel" aria-live="polite">—</h1>
        <p id="insight"></p>
      </div>
      <button class="icon-btn" id="nextBtn" title="Période suivante" aria-label="Période suivante">›</button>
      <button class="pill-btn" id="todayBtn">Aujourd'hui</button>
    </section>

    <!-- ===== Chiffres clés ===== -->
    <section class="kpis">
      <article class="card glass kpi" data-kpi="all" title="Voir dans les opérations" style="--d:0">
        <span class="kpi-label">Solde</span>
        <strong class="kpi-value" id="kpiBalance">0 €</strong>
        <span class="delta" id="dBalance"></span>
      </article>
      <article class="card glass kpi" data-kpi="income" title="Voir dans les opérations" style="--d:1">
        <span class="kpi-label">Revenus</span>
        <strong class="kpi-value" id="kpiIncome">0 €</strong>
        <span class="delta" id="dIncome"></span>
      </article>
      <article class="card glass kpi" data-kpi="expense" title="Voir dans les opérations" style="--d:2">
        <span class="kpi-label">Dépenses</span>
        <strong class="kpi-value" id="kpiExpense">0 €</strong>
        <span class="delta" id="dExpense"></span>
      </article>
      <article class="card glass kpi" data-kpi="investissement" title="Voir dans les opérations" style="--d:3">
        <span class="kpi-label">Investi</span>
        <strong class="kpi-value" id="kpiInvest">0 €</strong>
        <span class="delta" id="dInvest"></span>
      </article>
    </section>

    <!-- ===== Spécial étudiant : reste à vivre + objectifs ===== -->
    <section class="grid even">
      <article class="card glass" style="--d:4">
        <div class="card-head">
          <h2>Reste à vivre</h2>
          <span class="muted" id="budgetUntil"></span>
        </div>
        <div class="budget-main">
          <strong id="budgetPerDay">0 €</strong><span>/ jour</span>
        </div>
        <p class="budget-sub" id="budgetSub"></p>
        <div class="cycle-bar"><i id="cycleFill"></i></div>
        <div class="cycle-labels"><span id="cycleStart"></span><span id="cycleEnd"></span></div>
        <p class="budget-note" id="budgetNote"></p>
        <div class="summer" id="summerBox"></div>
      </article>

      <article class="card glass" style="--d:5">
        <div class="card-head">
          <h2>Objectifs</h2>
          <button class="pill-btn small" id="addGoalBtn">+ Objectif</button>
        </div>
        <ul class="goals" id="goalsList"></ul>
      </article>
    </section>

    <!-- ===== Graphiques ===== -->
    <section class="grid">
      <article class="card glass chart-card" style="--d:4">
        <div class="card-head">
          <h2>Évolution</h2>
          <div class="legend">
            <span><i class="dot" style="background:var(--green)"></i>Revenus</span>
            <span><i class="dot" style="background:var(--red)"></i>Dépenses</span>
          </div>
        </div>
        <div class="chart-wrap">
          <canvas id="lineChart" role="img" aria-label="Graphique : revenus et dépenses sur la période"></canvas>
          <div class="tooltip" id="tooltip"></div>
        </div>
      </article>

      <article class="card glass" style="--d:5">
        <div class="card-head"><h2>Répartition</h2></div>
        <div class="donut-wrap">
          <canvas id="donutChart" role="img" aria-label="Graphique : répartition des dépenses par catégorie"></canvas>
          <div class="donut-center">
            <span>Dépenses</span>
            <strong id="donutTotal">0 €</strong>
          </div>
        </div>
        <ul class="cat-legend" id="catLegend"></ul>
      </article>
    </section>

    <!-- ===== Transactions + récurrents ===== -->
    <section class="grid">
      <article class="card glass" style="--d:6">
        <div class="card-head">
          <h2>Opérations</h2>
          <a class="pill-btn small no-wrap" href="importer.php" title="Importer un relevé bancaire (CSV, OFX, QIF)" aria-label="Importer un relevé bancaire">📥<span class="hide-sm"> Relevé</span></a>
          <input type="search" id="search" placeholder="Rechercher…" aria-label="Rechercher une opération">
        </div>
        <div class="chips" id="filterChips"></div>
        <ul class="tx-list" id="txList"></ul>
        <div class="empty" id="emptyState">
          <p>Aucune opération sur cette période.</p>
          <button class="pill-btn" id="demoBtn">Charger un exemple</button>
          <a class="pill-btn" href="importer.php">📥 Importer un relevé</a>
        </div>
      </article>

      <article class="card glass" style="--d:7">
        <div class="card-head">
          <h2>Récurrents</h2>
          <span class="muted" id="subsTotal"></span>
        </div>
        <ul class="subs-list" id="subsList"></ul>
      </article>
    </section>

    <!-- ===== Simulateur d'investissement ===== -->
    <section class="card glass sim-card" style="--d:8">
      <div class="card-head">
        <h2>Simulateur d'investissement</h2>
        <span class="muted">Et si tu continuais à investir ?</span>
      </div>
      <div class="sim-body">
        <div class="sim-controls">
          <label>Chaque mois
            <div class="input-unit"><input type="number" id="simMonthly" min="0" step="10"><span>€</span></div>
          </label>
          <label>Rendement moyen par an
            <div class="input-unit"><input type="number" id="simRate" min="0" max="20" step="0.5" value="5"><span>%</span></div>
          </label>
          <label><span>Durée : <b id="simYearsVal">10 ans</b></span>
            <input type="range" id="simYears" min="1" max="30" value="10">
          </label>
          <div class="sim-result">
            <span>Dans <b id="simYearsTxt">10 ans</b>, tu aurais environ</span>
            <strong id="simValue">0 €</strong>
            <div class="sim-split">
              <span><i class="dot" style="background:var(--blue)"></i>Versé <b id="simPaid"></b></span>
              <span><i class="dot" style="background:var(--green)"></i>Intérêts <b id="simGain"></b></span>
            </div>
          </div>
          <p class="sim-warn">Simulation avec un rendement constant : en vrai, les marchés montent et descendent, rien n'est garanti.
            Départ : <b id="simStart"></b> déjà investis.</p>
        </div>
        <div class="sim-chart"><canvas id="simChart" role="img" aria-label="Graphique : simulation de l'investissement"></canvas></div>
      </div>
    </section>

    <footer class="footer">
      <a class="link-btn" href="export.php" title="Toutes tes opérations dans un fichier CSV (Excel), réimportable">Exporter</a>
      <a class="link-btn" href="importer.php" title="Relevé bancaire ou sauvegarde Financity">Importer</a>
      <button class="link-btn danger" id="resetBtn">Tout effacer</button>
      <a class="link-btn" href="avis.php">Donner son avis</a>
      <a class="link-btn" href="weather-report.php">Weather report</a>
      <a class="link-btn" href="confidentialite.php">Confidentialité</a>
      <a class="link-btn" href="nouveautes.php" title="Nouveautés de cette version">v<?= FIN_VERSION ?></a>
      <form method="post" action="deconnexion.php" class="inline">
        <?= csrf_field() ?>
        <button class="link-btn">Se déconnecter</button>
      </form>
    </footer>
  </main>

  <!-- Bouton flottant "+" -->
  <button class="fab" id="addBtn" title="Ajouter une opération (raccourci : N)" aria-label="Ajouter une opération" aria-keyshortcuts="N">+</button>

  <!-- ===== Fenêtre d'ajout / modification ===== -->
  <div class="backdrop" id="backdrop" aria-hidden="true">
    <form class="sheet glass" id="txForm" autocomplete="off" role="dialog" aria-modal="true" aria-labelledby="formTitle">
      <div class="grabber"></div>
      <h2 id="formTitle">Nouvelle opération</h2>

      <div class="segmented full" id="typeSwitch" role="group" aria-label="Type d'opération">
        <span class="seg-pill" aria-hidden="true"></span>
        <button type="button" data-type="expense" class="active">Dépense</button>
        <button type="button" data-type="income">Revenu</button>
      </div>

      <div class="amount-field">
        <input type="number" id="amount" step="0.01" min="0.01" max="10000000" placeholder="0,00" required aria-label="Montant en euros" inputmode="decimal">
        <span>€</span>
      </div>
      <p class="time-cost" id="timeCost"></p>

      <input type="text" id="label" placeholder="Libellé (ex : Courses Super U)" maxlength="100" required aria-label="Libellé">

      <div class="cat-grid" id="catGrid" role="group" aria-label="Catégorie"></div>

      <!-- Étiquettes (relation many-to-many) -->
      <div class="tag-pick" id="tagPick" role="group" aria-label="Étiquettes"></div>

      <div class="row">
        <input type="date" id="date" required aria-label="Date">
        <!-- Répétition : un seul des deux peut être coché (voir evenements.js) -->
        <div class="repeat-pick">
          <label class="switch">
            <input type="checkbox" id="recurring">
            <span class="track"></span>
            Chaque mois
          </label>
          <label class="switch">
            <input type="checkbox" id="yearly">
            <span class="track"></span>
            Chaque année
          </label>
        </div>
      </div>
      <p class="form-hint" id="recurHint">💡 Mets la date du <b>dernier versement déjà passé</b> (ex : le 27 du mois dernier) pour qu'il compte dès maintenant. Les <span id="recurUnit">mois</span> suivants se rajoutent tout seuls.</p>
      <p class="form-hint stopped" id="stoppedHint">⏹ Arrêtée depuis le <b id="stoppedDate"></b> : elle ne revient plus. <button type="button" class="link" id="restartBtn">La relancer</button></p>

      <div class="sheet-actions">
        <button type="button" class="btn ghost" data-close>Annuler</button>
        <button type="submit" class="btn primary" id="submitBtn">Ajouter</button>
      </div>
    </form>
  </div>

  <!-- ===== Fenêtre objectif ===== -->
  <div class="backdrop" id="goalBackdrop" aria-hidden="true">
    <form class="sheet glass" id="goalForm" autocomplete="off" role="dialog" aria-modal="true" aria-labelledby="goalTitle">
      <div class="grabber"></div>
      <h2 id="goalTitle">Nouvel objectif</h2>
      <div class="emoji-pick" id="emojiPick" role="group" aria-label="Emoji de l'objectif"></div>
      <input type="text" id="goalName" placeholder="Nom (ex : Billet Cayenne–Paris)" maxlength="60" required aria-label="Nom de l'objectif">
      <div class="fields">
        <label>Objectif (€)<input type="number" id="goalTarget" min="1" step="0.01" required></label>
        <label>Déjà de côté (€)<input type="number" id="goalSaved" min="0" step="0.01"></label>
        <label>Par mois (€)<input type="number" id="goalMonthly" min="0" step="0.01"></label>
      </div>
      <div class="sheet-actions">
        <button type="button" class="btn ghost danger-text" id="goalDelete">Supprimer</button>
        <button type="button" class="btn ghost" data-close>Annuler</button>
        <button type="submit" class="btn primary">Enregistrer</button>
      </div>
    </form>
  </div>

  <!-- ===== Fenêtre réglages ===== -->
  <div class="backdrop" id="settingsBackdrop" aria-hidden="true">
    <form class="sheet glass" id="settingsForm" autocomplete="off" role="dialog" aria-modal="true" aria-labelledby="settingsTitle">
      <div class="grabber"></div>
      <h2 id="settingsTitle">Réglages</h2>
      <div class="fields">
        <label>Salaire de ton job étudiant (€ net / heure)<input type="number" id="setHourly" min="0" step="0.01"></label>
      </div>
      <label class="switch setting-row">
        <input type="checkbox" id="setBourse10">
        <span class="track"></span>
        <span>Bourse versée sur 10 mois<small>pas de versement en juillet et août</small></span>
      </label>
      <p class="sheet-info">Ta bourse est détectée toute seule : c'est l'opération « Chaque mois » de catégorie 🎓 Bourse.</p>

      <div class="backup-box">
        <strong>💾 Sauvegarde</strong>
        <p>Tes opérations sont enregistrées dans la base de données à chaque modification. Pour garder une copie sur ton ordinateur, utilise « Exporter » en bas de la page : un fichier CSV (lisible dans Excel) que « Importer » sait restaurer.</p>
      </div>
      <div class="sheet-actions">
        <button type="button" class="btn ghost" data-close>Annuler</button>
        <button type="submit" class="btn primary">Enregistrer</button>
      </div>
    </form>
  </div>

  <!-- Petite notification en bas de l'écran -->
  <div class="toast" id="toast" role="status" aria-live="polite"></div>

  <!-- Données de l'utilisateur, lues dans MySQL par PHP -->
  <script nonce="<?= csp_nonce() ?>">window.FINANCITY = <?= $json ?>;</script>
  <!-- JavaScript du tableau de bord (fait main, sans librairie), dans cet ordre -->
  <script defer src="assets/js/donnees.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/graphiques.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/affichage.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/etudiant.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/evenements.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/outils.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/loupe.js?v=<?= FIN_VERSION ?>"></script>
  <script defer src="assets/js/pwa.js?v=<?= FIN_VERSION ?>"></script>
</body>
</html>
