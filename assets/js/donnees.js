/* =========================================================
   Financity — donnees.js
   Données de l'utilisateur, enregistrement dans MySQL (api.php), petits outils.
   Chargé en 1er : les autres fichiers utilisent ses variables (transactions, goals, settings, state...).

   Le JavaScript du tableau de bord est découpé en 5 fichiers
   (donnees.js, graphiques.js, affichage.js, etudiant.js, evenements.js),
   chargés dans cet ordre par index.php. Ils partagent les mêmes
   variables et fonctions, comme s'il s'agissait d'un seul fichier.
   Aucune librairie : tout est écrit à la main.
   ========================================================= */


/* Les données viennent de la base MySQL : index.php les écrit dans
   window.FINANCITY au chargement de la page, et chaque modification
   est envoyée à api.php (voir save() / sync()). */

/* ---------- 1. Catégories et données ---------- */

// Les catégories et les étiquettes viennent de la base (gérées dans l'administration)
const CATEGORIES = window.FINANCITY.categories;
// Catégorie d'une opération ; si elle n'existe plus, on affiche "Autres" au lieu de planter
const UNKNOWN_CAT = { name: "Autres", emoji: "📦", icon: "", color: "#8e8e93", type: "expense" };
// Icône d'une catégorie : un dessin SVG fait par le PHP (includes/icons.php), le même sur tous les navigateurs.
// Il vient du serveur (liste fixe), pas de l'utilisateur : on peut l'insérer tel quel.
const catIcon = (c) => c.icon || escapeHTML(c.emoji);
const LOCK_ICON = window.FINANCITY.lock || "🔒";
// Opération répétée : tous les combien de mois ? (1 = chaque mois, 12 = chaque année)
const everyOf = (t) => (t.every === 12 ? 12 : 1);
// Une opération répétée est encore active si elle n'a pas été arrêtée (date de fin) avant demain
const isActive = (t, today) => t.recurring && (!t.endDate || t.endDate > today);
const catOf = (key) => CATEGORIES[key] || CATEGORIES.autres || UNKNOWN_CAT;
const TAGS = window.FINANCITY.tags; // [{ id, name, color }]

// Toutes les opérations, les objectifs et les réglages de l'utilisateur connecté
let transactions = window.FINANCITY.transactions;
let goals = window.FINANCITY.goals;
let settings = { hourly: 10, bourse10: true, ...window.FINANCITY.settings };

// État de l'interface (ce qui est affiché en ce moment)
const state = {
  view: window.FINANCITY.view, // "day", "month" ou "year" (retenu dans le cookie fin_vue)
  cursor: new Date(),   // date de la période affichée
  filter: "all",        // filtre de catégorie dans la liste
  search: "",
  formType: "expense",
  formCat: "nourriture",
  formTags: [],         // étiquettes cochées dans le formulaire
  editingId: null,      // id de l'opération modifiée (null = ajout)
};

/* ---- Enregistrement dans la base MySQL (via api.php) ----
   On garde une "photo" de ce qui est déjà dans la base.
   À chaque modification, on compare avec cette photo et on envoie
   seulement les différences : ajouts, modifications, suppressions.
   api.php fait alors un INSERT, un UPDATE ou un DELETE pour chacune. */

const photo = (list) => new Map(list.map((x) => [String(x.id), JSON.stringify(x)]));
let synced = { tx: photo(transactions), goals: photo(goals), settings: JSON.stringify(settings) };
let syncTimer = null;
let syncing = false;
let unsaved = false;    // une modification attend d'être envoyée

function save() {
  clearCalcCache(); // les données ont changé : les calculs gardés en mémoire sont à refaire
  clearTimeout(syncTimer);
  unsaved = true;
  // on attend 0,3 s : plusieurs changements d'affilée = un seul envoi
  syncTimer = setTimeout(sync, 300);
}

// Compare la liste actuelle avec la photo : { add: [...], update: [...], delete: [ids] }
function diff(list, before) {
  const now = photo(list);
  const changes = { add: [], update: [], delete: [] };
  list.forEach((x) => {
    const id = String(x.id);
    if (!before.has(id)) changes.add.push(x);
    else if (before.get(id) !== now.get(id)) changes.update.push(x);
  });
  before.forEach((_, id) => { if (!now.has(id)) changes.delete.push(id); });
  return { changes, now };
}

// keepalive = true : la requête part même si on ferme l'onglet (voir "pagehide" plus bas)
async function sync(keepalive = false) {
  clearTimeout(syncTimer);
  if (syncing && !keepalive) { syncTimer = setTimeout(sync, 300); return; } // un envoi à la fois
  const tx = diff(transactions, synced.tx);
  const gl = diff(goals, synced.goals);
  const st = JSON.stringify(settings);
  const empty = (c) => !c.add.length && !c.update.length && !c.delete.length;
  if (empty(tx.changes) && empty(gl.changes) && st === synced.settings) { unsaved = false; return; }

  syncing = true;
  try {
    const r = await fetch("api.php", {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": window.FINANCITY.csrf },
      body: JSON.stringify({
        transactions: tx.changes,
        goals: gl.changes,
        settings: st === synced.settings ? null : settings,
      }),
      keepalive,
    });
    if (r.status === 401) { location.href = "connexion.php"; return; }
    if (r.status === 400) { // jeton expiré (session terminée) : on recharge pour en avoir un neuf
      toast("⚠️ Session expirée : recharge la page", () => location.reload(), "Recharger", 8000);
      return;
    }
    if (r.status === 503) { // mode maintenance : la modification reste en attente
      if (!keepalive) toast("🛠️ Site en maintenance : modification pas encore enregistrée", () => sync(), "Réessayer", 8000);
      return;
    }
    if (!r.ok) throw new Error();
    synced = { tx: tx.now, goals: gl.now, settings: st };
    unsaved = false;
  } catch (e) {
    if (keepalive) return; // page en train de se fermer : pas de message
    toast("⚠️ Pas de connexion au serveur : modification non enregistrée", () => sync(), "Réessayer", 6000);
  } finally {
    syncing = false;
  }
}

// Petit outil cookies : le thème, le mode discret et la vue sont gardés dans des cookies
function setCookie(name, value) {
  document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=31536000; samesite=lax`;
}

// petit identifiant unique (date + aléatoire)
function uid() {
  return Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
}


/* ---------- 2. Outils ---------- */

const $ = (sel) => document.querySelector(sel);

const money = new Intl.NumberFormat("fr-FR", { style: "currency", currency: "EUR" });
const fmt = (n) => money.format(n);

const pad = (n) => String(n).padStart(2, "0");

// Date -> "2026-11-18" (on évite toISOString() qui décale à cause du fuseau horaire)
const toISO = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

// "2026-11-18" -> Date
function parseISO(str) {
  const [y, m, d] = str.split("-").map(Number);
  return new Date(y, m - 1, d);
}

const daysInMonth = (y, m) => new Date(y, m + 1, 0).getDate();
// Date d'un prélèvement un mois donné (si le jour n'existe pas, ex : 31 février -> dernier jour du mois)
const payDate = (y, m, day) => new Date(y, m, Math.min(day, daysInMonth(y, m)));
const isSummer = (m) => m === 6 || m === 7; // juillet et août (les mois commencent à 0 en JS)
const DAY = 24 * 60 * 60 * 1000;            // un jour en millisecondes
const shortDate = (d) => d.toLocaleDateString("fr-FR", { day: "numeric", month: "short" });
const capitalize = (s) => s.charAt(0).toUpperCase() + s.slice(1);

// évite qu'un libellé contenant du HTML casse la page
function escapeHTML(str) {
  const div = document.createElement("div");
  div.textContent = str;
  return div.innerHTML;
}
