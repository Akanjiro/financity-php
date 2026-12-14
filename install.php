<?php
/* =========================================================
   Financity — install.php
   Crée la base de données, les tables, les catégories,
   les étiquettes et le premier compte administrateur.

   Si la base contient déjà des tables d'une ANCIENNE version
   de Financity (structure différente), elles sont renommées
   en "ancien_..." (rien n'est effacé) et leurs données sont
   reprises quand c'est possible.

   Une fois un admin créé, la page se bloque (on ne peut pas
   la relancer pour prendre le contrôle du site).
   ========================================================= */

if (!file_exists(__DIR__ . '/config.php')) {
    exit('Copie config.example.php en config.php, remplis-le, puis recharge cette page.');
}
require_once __DIR__ . '/includes/auth.php';

// ---------- 1) Création de la base si elle n'existe pas ----------
if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
    exit('DB_NAME ne doit contenir que des lettres, chiffres et _.');
}
$server = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, '', db_port());
if (!$server) {
    exit('Connexion à MySQL impossible : vérifie DB_HOST, DB_PORT, DB_USER et DB_PASS dans config.php. ('
        . e(mysqli_connect_error()) . ')');
}
// Chez un hébergeur (AlwaysData...), la base est créée depuis son panneau
// et on n'a pas le droit de la créer en SQL : si on peut déjà l'ouvrir, on passe.
// le nom de la base ne peut pas être un paramètre "?" : il est vérifié par la regex juste au-dessus
if (!@mysqli_select_db($server, DB_NAME)
    && !mysqli_query($server, 'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')) {
    exit('Impossible de créer la base "' . e(DB_NAME) . '" : crée-la depuis le panneau de ton hébergeur. ('
        . e(mysqli_error($server)) . ')');
}
mysqli_close($server);

// ---------- 2) Tables (avec les colonnes attendues) ----------
// Les contraintes (clés étrangères) ont un nom à elles : pas de conflit
// avec celles d'une ancienne version.
$tables = [
    // comptes : role = 'admin' donne accès à l'administration
    'users' => ['id, username, email, password_hash, role', "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(30) NOT NULL UNIQUE,
        email VARCHAR(190) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    'categories' => ['id, slug, name, emoji, color, type, position', "CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(50) NOT NULL,
        emoji VARCHAR(16) NOT NULL,
        color CHAR(7) NOT NULL,
        type ENUM('income', 'expense') NOT NULL,
        position INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // uid = identifiant donné par le JavaScript ; recurring = 1 : opération mensuelle
    'transactions' => ['id, user_id, uid, category_id, label, amount, date, recurring, end_date, hidden', "CREATE TABLE IF NOT EXISTS transactions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        uid VARCHAR(40) NOT NULL,
        category_id INT UNSIGNED NOT NULL,
        label VARCHAR(100) NOT NULL,
        amount DECIMAL(10, 2) NOT NULL,
        date DATE NOT NULL,
        recurring TINYINT(1) NOT NULL DEFAULT 0,
        end_date DATE NULL,
        hidden TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY user_uid (user_id, uid),
        CONSTRAINT fk_fin_tx_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_fin_tx_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    'tags' => ['id, name, color', "CREATE TABLE IF NOT EXISTS tags (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(30) NOT NULL UNIQUE,
        color CHAR(7) NOT NULL DEFAULT '#8e8e93'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // RELATION MANY TO MANY : une opération a plusieurs étiquettes
    // ET une étiquette est posée sur plusieurs opérations
    'transaction_tag' => ['transaction_id, tag_id', "CREATE TABLE IF NOT EXISTS transaction_tag (
        transaction_id INT UNSIGNED NOT NULL,
        tag_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (transaction_id, tag_id),
        CONSTRAINT fk_fin_tt_tx FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
        CONSTRAINT fk_fin_tt_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // objectifs d'épargne
    'goals' => ['id, user_id, uid, emoji, name, target, saved, monthly', "CREATE TABLE IF NOT EXISTS goals (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        uid VARCHAR(40) NOT NULL,
        emoji VARCHAR(16) NOT NULL DEFAULT '🎯',
        name VARCHAR(60) NOT NULL,
        target DECIMAL(10, 2) NOT NULL,
        saved DECIMAL(10, 2) NOT NULL DEFAULT 0,
        monthly DECIMAL(10, 2) NOT NULL DEFAULT 0,
        UNIQUE KEY user_uid (user_id, uid),
        CONSTRAINT fk_fin_goal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // réglages (salaire horaire, bourse sur 10 mois...) : une ligne = un réglage
    'settings' => ['user_id, name, value', "CREATE TABLE IF NOT EXISTS settings (
        user_id INT UNSIGNED NOT NULL,
        name VARCHAR(30) NOT NULL,
        value VARCHAR(255) NOT NULL,
        PRIMARY KEY (user_id, name),
        CONSTRAINT fk_fin_setting_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // demandes "mot de passe oublié" : on garde seulement l'empreinte (hash) du jeton envoyé par mail
    'password_resets' => ['id, user_id, token_hash, expires_at', "CREATE TABLE IF NOT EXISTS password_resets (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        UNIQUE KEY token (token_hash),
        CONSTRAINT fk_fin_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // essais de connexion ratés (limite contre les attaques par force brute)
    'login_attempts' => ['id, email, ip, attempted_at', "CREATE TABLE IF NOT EXISTS login_attempts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email (email, attempted_at),
        INDEX idx_ip (ip, attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // import de relevés : réglages mémorisés (colonnes, dates...) par type de fichier
    'import_formats' => ['user_id, signature, settings', "CREATE TABLE IF NOT EXISTS import_formats (
        user_id INT UNSIGNED NOT NULL,
        signature CHAR(40) NOT NULL,
        settings VARCHAR(2000) NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, signature),
        CONSTRAINT fk_fin_import_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // avis : UN avis par utilisateur (clé unique), note de 1 à 5
    'reviews' => ['id, user_id, rating, comment', "CREATE TABLE IF NOT EXISTS reviews (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        rating TINYINT UNSIGNED NOT NULL,
        comment VARCHAR(1000) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY one_per_user (user_id),
        CONSTRAINT fk_fin_review_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],

    // Weather report : problèmes signalés par les membres, gérés par l'admin
    'reports' => ['id, user_id, kind, page, title, description, status, admin_reply', "CREATE TABLE IF NOT EXISTS reports (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        kind VARCHAR(20) NOT NULL,
        page VARCHAR(20) NOT NULL,
        title VARCHAR(120) NOT NULL,
        description TEXT NOT NULL,
        user_agent VARCHAR(255) NOT NULL DEFAULT '',
        status ENUM('nouveau', 'en_cours', 'resolu', 'classe') NOT NULL DEFAULT 'nouveau',
        admin_reply TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_status (status, created_at),
        CONSTRAINT fk_fin_report_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],
];

function table_exists($name)
{
    return (bool) db_one('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', 'ss', [DB_NAME, $name]);
}

function table_columns($name, $schema = DB_NAME)
{
    return array_column(db_all('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
        'ss', [$schema, $name]), 'COLUMN_NAME');
}

// ---------- 3) Anciennes tables avec une autre structure : on les met de côté ----------
$renamed = [];
foreach ($tables as $name => $def) {
    if (!table_exists($name)) {
        continue;
    }
    $missing = array_diff(array_map('trim', explode(',', $def[0])), table_columns($name));
    if ($missing) {
        $renamed[] = $name;
    }
}
// si "transactions" change, sa table de liaison doit suivre
if (in_array('transactions', $renamed, true) && table_exists('transaction_tag') && !in_array('transaction_tag', $renamed, true)) {
    $renamed[] = 'transaction_tag';
}
$renamed_as = [];
foreach ($renamed as $name) {
    $new = 'ancien_' . $name;
    $i = 2;
    while (table_exists($new)) {
        $new = 'ancien' . $i++ . '_' . $name;
    }
    db_exec("RENAME TABLE `$name` TO `$new`"); // noms fixes, aucune donnée de l'utilisateur dans le SQL
    $renamed_as[$name] = $new;
}

foreach ($tables as $def) {
    db_exec($def[1]);
}

// ---------- 4) Données de départ (catégories et étiquettes par défaut) ----------
$categories = [
    ['bourse', 'Bourse', '🎓', '#30d158', 'income'],
    ['salaire', 'Salaire / Job', '💼', '#34c759', 'income'],
    ['revenus', 'Autres revenus', '💰', '#64d2ff', 'income'],
    ['loyer', 'Loyer', '🏠', '#5e5ce6', 'expense'],
    ['nourriture', 'Nourriture', '🍔', '#ff9f0a', 'expense'],
    ['abonnements', 'Abonnements', '📺', '#bf5af2', 'expense'],
    ['transports', 'Transports', '🚌', '#0a84ff', 'expense'],
    ['investissement', 'Investissement', '📈', '#30b0c7', 'expense'],
    ['etudes', 'Études', '📚', '#ffd60a', 'expense'],
    ['sante', 'Santé', '💊', '#ff6482', 'expense'],
    ['loisirs', 'Loisirs', '🎮', '#ff375f', 'expense'],
    ['shopping', 'Shopping', '🛍️', '#ac8e68', 'expense'],
    ['imprevus', 'Imprévus', '⚠️', '#ff453a', 'expense'],
    ['autres', 'Autres', '📦', '#8e8e93', 'expense'],
];
foreach ($categories as $pos => $c) {
    db_exec('INSERT IGNORE INTO categories (slug, name, emoji, color, type, position) VALUES (?, ?, ?, ?, ?, ?)',
        'sssssi', [$c[0], $c[1], $c[2], $c[3], $c[4], $pos]);
}
$tags = [
    ['Essentiel', '#30d158'], ['Plaisir', '#ff375f'], ['Entre amis', '#ff9f0a'],
    ['En ligne', '#0a84ff'], ['Remboursable', '#bf5af2'], ['À surveiller', '#ff453a'],
];
foreach ($tags as $t) {
    db_exec('INSERT IGNORE INTO tags (name, color) VALUES (?, ?)', 'ss', $t);
}

// ---------- 5) Reprise des données de la 1re version PHP (avec user_id) ----------
$old_tx = $renamed_as['transactions'] ?? null;
if ($old_tx && in_array('user_id', table_columns($old_tx), true) && in_array('category_id', table_columns($old_tx), true)) {
    db_exec("INSERT IGNORE INTO transactions (user_id, uid, category_id, label, amount, date, recurring, end_date, hidden)
             SELECT o.user_id, CONCAT('v1-', o.id), o.category_id, o.label, o.amount, o.date, o.recurring, o.end_date, o.hidden
             FROM `$old_tx` o JOIN users u ON u.id = o.user_id JOIN categories c ON c.id = o.category_id");
    $old_tt = $renamed_as['transaction_tag'] ?? null;
    if ($old_tt) {
        db_exec("INSERT IGNORE INTO transaction_tag (transaction_id, tag_id)
                 SELECT t.id, o.tag_id FROM `$old_tt` o
                 JOIN `$old_tx` ot ON ot.id = o.transaction_id
                 JOIN transactions t ON t.user_id = ot.user_id AND t.uid = CONCAT('v1-', ot.id)
                 JOIN tags g ON g.id = o.tag_id");
    }
}

// ---------- 6) Déjà installé ? ----------
if (db_one("SELECT id FROM users WHERE role = 'admin' LIMIT 1")) {
    http_response_code(403);
    $msg = $renamed_as ? ' La structure de la base a été mise à jour (anciennes tables gardées sous le nom : '
        . e(implode(', ', $renamed_as)) . ').' : '';
    exit('Financity est déjà installé : la base est à jour (' . count($tables) . ' tables).' . $msg . ' <a href="index.php">Aller sur le site</a>');
}

/* ---------- 7) Données du site d'avant (version localStorage + api.php) ----------
   Ses tables n'avaient pas de user_id. On les cherche dans cette base
   (renommées en ancien_...) ou dans l'ancienne base "financity". */
function find_original_data()
{
    $places = [];
    $rows = db_all("SELECT TABLE_SCHEMA AS db, TABLE_NAME AS t FROM information_schema.TABLES
                    WHERE (TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'ancien%transactions')
                       OR (TABLE_SCHEMA = 'financity' AND TABLE_NAME = 'transactions')", 's', [DB_NAME]);
    foreach ($rows as $row) {
        $cols = table_columns($row['t'], $row['db']);
        if (in_array('category', $cols, true) && !in_array('user_id', $cols, true)) {
            $places[] = $row;
        }
    }
    foreach ($places as $p) {
        // noms lus dans information_schema (pas tapés par un visiteur)
        $n = db_one('SELECT COUNT(*) AS n FROM `' . $p['db'] . '`.`' . $p['t'] . '`')['n'];
        if ($n > 0) {
            return $p + ['count' => $n];
        }
    }
    return null;
}

function import_original_data($place, $user_id)
{
    $db = $place['db'];
    $tx = $place['t'];
    $prefix = substr($tx, 0, -strlen('transactions')); // "ancien_" ou ""
    // opérations : catégorie retrouvée par son code (slug), sinon "autres"
    db_exec("INSERT IGNORE INTO transactions (user_id, uid, category_id, label, amount, date, recurring, end_date, hidden)
             SELECT ?, LEFT(o.id, 40), COALESCE(c.id, (SELECT id FROM categories WHERE slug = 'autres')),
                    o.label, o.amount, o.date, o.recurring, o.end_date, o.hidden
             FROM `$db`.`$tx` o LEFT JOIN categories c ON c.slug = BINARY o.category", 'i', [$user_id]);

    $goals = $prefix . 'goals';
    $cols = table_columns($goals, $db);
    if (in_array('target', $cols, true) && !in_array('user_id', $cols, true)) {
        db_exec("INSERT IGNORE INTO goals (user_id, uid, emoji, name, target, saved, monthly)
                 SELECT ?, LEFT(id, 40), emoji, name, target, saved, monthly FROM `$db`.`$goals`", 'i', [$user_id]);
    }
    $settings = $prefix . 'settings';
    $cols = table_columns($settings, $db);
    if (in_array('value', $cols, true) && !in_array('user_id', $cols, true)) {
        db_exec("INSERT IGNORE INTO settings (user_id, name, value)
                 SELECT ?, name, value FROM `$db`.`$settings`", 'i', [$user_id]);
    }
}

$original = find_original_data();
$errors = [];
$form = ['username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form['username'] = trim($_POST['username'] ?? '');
    $form['email'] = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $form['username'])) {
        $errors[] = "Nom d'utilisateur : 3 à 30 lettres, chiffres ou _.";
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Adresse email invalide.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Mot de passe : 8 caractères minimum.';
    }

    if (!$errors) {
        // tout ou rien : compte admin + reprise des données
        mysqli_begin_transaction(db());
        db_exec("INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, 'admin')",
            'sss', [$form['username'], $form['email'], password_hash($password, PASSWORD_DEFAULT)]);
        $admin_id = db_last_id();

        if ($original && !empty($_POST['import'])) {
            import_original_data($original, $admin_id);
            flash('Installation terminée ! Tes ' . $original['count'] . ' opérations ont été reprises.');
        } else {
            flash('Installation terminée ! Tu peux charger un exemple depuis le tableau de bord.');
        }
        mysqli_commit(db());
        login_user($admin_id);
        redirect('index.php');
    }
}

$page_title = 'Installation';
$here = 'install.php';
require __DIR__ . '/includes/header.php';
?>
<section class="sheet glass form-card">
  <h2>Installation de Financity</h2>
  <p class="muted center">La base « <?= e(DB_NAME) ?> » et ses <?= count($tables) ?> tables sont prêtes. Crée maintenant le compte administrateur.</p>

  <?php if ($renamed_as): ?>
    <div class="flash">Anciennes tables mises de côté (rien n'est effacé) : <?= e(implode(', ', $renamed_as)) ?>.</div>
  <?php endif; ?>
  <?php foreach ($errors as $err): ?>
    <div class="flash error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Nom d'utilisateur
      <input type="text" name="username" value="<?= e($form['username']) ?>" required maxlength="30">
    </label>
    <label>Email
      <input type="email" name="email" value="<?= e($form['email']) ?>" required>
    </label>
    <label>Mot de passe (8 caractères minimum)
      <input type="password" name="password" required minlength="8">
    </label>
    <?php if ($original): ?>
      <label class="switch setting-row">
        <input type="checkbox" name="import" value="1" checked><span class="track"></span>
        <span>Reprendre mes données de l'ancien site<small><?= (int) $original['count'] ?> opérations trouvées dans <?= e($original['db'] . '.' . $original['t']) ?>, avec objectifs et réglages</small></span>
      </label>
    <?php endif; ?>
    <button class="btn primary">Installer</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
