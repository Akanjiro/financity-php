/* =========================================================
   Financity — graphiques.js
   Calculs (périodes, totaux, opérations mensuelles) et graphiques en canvas.
   Chargé en 2e.

   Le JavaScript du tableau de bord est découpé en 5 fichiers
   (donnees.js, graphiques.js, affichage.js, etudiant.js, evenements.js),
   chargés dans cet ordre par index.php. Ils partagent les mêmes
   variables et fonctions, comme s'il s'agissait d'un seul fichier.
   Aucune librairie : tout est écrit à la main.
   ========================================================= */


/* ---------- 3. Calculs ---------- */

// Début et fin de la période (jour, mois ou année) qui contient "date"
function getRange(view, date) {
  const y = date.getFullYear(), m = date.getMonth(), d = date.getDate();
  if (view === "day")   return { start: new Date(y, m, d), end: new Date(y, m, d) };
  if (view === "month") return { start: new Date(y, m, 1), end: new Date(y, m + 1, 0) };
  return { start: new Date(y, 0, 1), end: new Date(y, 11, 31) };
}

// Avance ou recule de n périodes
function shift(date, view, n) {
  const d = new Date(date);
  if (view === "day") {
    d.setDate(d.getDate() + n);
  } else if (view === "month") {
    const day = d.getDate();
    d.setDate(1);
    d.setMonth(d.getMonth() + n);
    d.setDate(Math.min(day, daysInMonth(d.getFullYear(), d.getMonth())));
  } else {
    d.setFullYear(d.getFullYear() + n);
  }
  return d;
}

/*
  Renvoie toutes les opérations entre start et end (inclus), de la plus récente à la plus ancienne.

  Les opérations récurrentes (abonnements, loyer, bourse...) ne sont enregistrées
  qu'UNE seule fois. Ici on fabrique une copie pour chaque mois concerné :
  ex. Netflix ajouté le 12/06 en "chaque mois" -> 12/07, 12/08, 12/09...
  S'il y a une date de fin (abonnement résilié), on s'arrête là.
  includeFuture = true pour voir aussi ce qui n'est pas encore passé
  (utile pour connaître les prélèvements à venir).

  Astuce : les dates au format "AAAA-MM-JJ" peuvent se comparer comme du texte,
  car l'ordre alphabétique est le même que l'ordre chronologique.
*/
// Libellé simplifié pour comparer deux opérations : "OpenAI *ChatGPT" -> "openai chatgpt"
const labelKey = (label) => String(label).toLowerCase().normalize("NFD").replace(/[^a-z0-9]+/g, " ").trim();

/*
  Optimisation (v1.2.0) : un affichage du tableau de bord demande les mêmes périodes
  plusieurs fois (totaux, courbe, liste, reste à vivre, simulateur...).
  On garde donc les résultats en mémoire tant que les données ne changent pas.
  save() (donnees.js) et render() vident ce cache : jamais de chiffre périmé.
*/
let calcCache = { paid: null, results: new Map() };
function clearCalcCache() {
  calcCache = { paid: null, results: new Map() };
}

// Paiements réels déjà enregistrés, par mois : "expense|openai|2026-11" -> [18.63]
// Si une opération "Chaque mois" a déjà son vrai paiement ce mois-là (même libellé,
// montant proche), on ne la compte pas une 2e fois. Calculé une seule fois (cache).
function paidIndex() {
  if (calcCache.paid) return calcCache.paid;
  const paid = new Map();
  for (const t of transactions) {
    if (t.recurring) continue;
    const key = `${t.type}|${labelKey(t.label)}|${t.date.slice(0, 7)}`;
    if (!paid.has(key)) paid.set(key, []);
    paid.get(key).push(t.amount);
  }
  return (calcCache.paid = paid);
}

function getTransactions(start, end, includeFuture = false) {
  const s = toISO(start), e = toISO(end);
  const today = toISO(new Date());
  const cacheKey = `${s}|${e}|${includeFuture ? 1 : 0}|${today}`;
  const cached = calcCache.results.get(cacheKey);
  if (cached) return cached.slice(); // copie : celui qui appelle peut trier ou filtrer sans abîmer le cache

  const list = [];
  const paid = paidIndex();

  for (const t of transactions) {
    if (!t.recurring) {
      if (t.date >= s && t.date <= e) list.push(t);
      continue;
    }
    // commence après la période, ou arrêtée avant : rien à fabriquer
    if (t.date > e || (t.endDate && t.endDate < s)) continue;

    const first = parseISO(t.date);
    const day = first.getDate();
    const every = everyOf(t); // 1 = chaque mois, 12 = chaque année
    const key = labelKey(t.label); // calculé une fois par opération (avant : une fois par mois)
    const amounts = (occ) => paid.get(`${t.type}|${key}|${occ.slice(0, 7)}`) || [];
    // on part du 1er mois utile : le début de la période, ou le mois de départ de l'opération
    // (avant, on partait toujours du début de la période : depuis l'an 2000 pour le simulateur)
    let y = start.getFullYear(), m = start.getMonth();
    if (t.date > s) { y = first.getFullYear(); m = first.getMonth(); }

    // on parcourt chaque mois de la période
    while (new Date(y, m, 1) <= end) {
      // chaque année : seulement le mois anniversaire
      const gap = (y - first.getFullYear()) * 12 + (m - first.getMonth());
      if (gap % every !== 0) {
        m++;
        if (m > 11) { m = 0; y++; }
        continue;
      }
      const occ = toISO(payDate(y, m, day));
      const stopped = t.endDate && occ > t.endDate;
      if (stopped) break; // les mois suivants seront arrêtés aussi
      const future = occ > today && !includeFuture; // pas encore payé -> on ne le compte pas
      // bourse sur 10 mois : pas de versement en juillet (6) et août (7)
      const noBourse = t.category === "bourse" && settings.bourse10 && isSummer(m);
      // occ > t.date : le mois de départ est l'opération elle-même, toujours comptée
      const duplicate = occ > t.date && amounts(occ).some((a) => Math.abs(a - t.amount) <= 0.25 * t.amount);
      if (occ >= t.date && occ >= s && occ <= e && !future && !noBourse && !duplicate) {
        list.push({ ...t, date: occ });
      }
      m++;
      if (m > 11) { m = 0; y++; }
    }
  }
  list.sort((a, b) => (a.date < b.date ? 1 : a.date > b.date ? -1 : 0));
  calcCache.results.set(cacheKey, list);
  return list.slice();
}

// Additionne revenus / dépenses d'une liste
function totals(list) {
  let income = 0, expense = 0, invest = 0;
  for (const t of list) {
    if (t.type === "income") {
      income += t.amount;
    } else {
      expense += t.amount;
      if (t.category === "investissement") invest += t.amount;
    }
  }
  return { income, expense, invest, balance: income - expense };
}

// Variation en % entre deux valeurs (null si on ne peut pas comparer)
function percentChange(current, previous) {
  if (previous === 0) return current === 0 ? 0 : null;
  return ((current - previous) / Math.abs(previous)) * 100;
}


/* ---------- 4. Graphiques ---------- */

// Prépare un canvas net sur les écrans Retina (on multiplie par devicePixelRatio)
function setupCanvas(canvas) {
  const dpr = window.devicePixelRatio || 1;
  const rect = canvas.getBoundingClientRect();
  canvas.width = rect.width * dpr;
  canvas.height = rect.height * dpr;
  const ctx = canvas.getContext("2d");
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  return { ctx, w: rect.width, h: rect.height };
}

/*
  Lance une animation : appelle draw(p) à chaque image avec p qui va de 0 à 1.
  On garde l'id de l'animation pour l'annuler si on redessine avant la fin.
  animated = false : on dessine directement l'état final.
*/
const runningAnims = {};
function animate(key, draw, duration = 800, animated = true) {
  cancelAnimationFrame(runningAnims[key]);
  if (!animated) return draw(1);
  const t0 = performance.now();
  function frame(now) {
    const p = Math.min((now - t0) / duration, 1);
    draw(1 - Math.pow(1 - p, 3)); // "ease-out" : rapide au début, doux à la fin
    if (p < 1) runningAnims[key] = requestAnimationFrame(frame);
  }
  runningAnims[key] = requestAnimationFrame(frame);
}

// 1500 -> "1,5 k€", 300 -> "300 €"
const axisLabel = (v) => v >= 1000 ? (v / 1000).toFixed(1).replace(".", ",") + " k€" : Math.round(v) + " €";

const cssVar = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

// Lignes horizontales + montants à gauche (commun aux 2 graphiques)
function drawGrid(ctx, { w, padL, padR, max, yOf, muted }) {
  ctx.font = "11px -apple-system, Inter, sans-serif";
  ctx.textAlign = "right";
  ctx.textBaseline = "middle";
  ctx.strokeStyle = "rgba(120,120,128,.15)";
  ctx.fillStyle = muted;
  for (let i = 0; i <= 4; i++) {
    const v = (max / 4) * i, y = yOf(v);
    ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(w - padR, y); ctx.stroke();
    ctx.fillText(axisLabel(v), padL - 8, y);
  }
  ctx.textAlign = "center"; // prêt pour les étiquettes du bas
  ctx.textBaseline = "top";
}

// Infos du graphique gardées pour l'info-bulle au survol
let chartGeo = null;

// Calcule les données de la courbe : les 7 derniers jours / 6 derniers mois / 5 dernières années
function getSeries() {
  const count = { day: 7, month: 6, year: 5 }[state.view];
  const labels = [], income = [], expense = [];

  for (let i = count - 1; i >= 0; i--) {
    const d = shift(state.cursor, state.view, -i);
    const { start, end } = getRange(state.view, d);
    const t = totals(getTransactions(start, end));
    income.push(t.income);
    expense.push(t.expense);

    if (state.view === "day") labels.push(d.toLocaleDateString("fr-FR", { weekday: "short", day: "numeric" }));
    else if (state.view === "month") labels.push(d.toLocaleDateString("fr-FR", { month: "short" }));
    else labels.push(String(d.getFullYear()));
  }
  return { labels, income, expense };
}

function drawLineChart(animated = true) {
  const canvas = $("#lineChart");
  const { ctx, w, h } = setupCanvas(canvas);
  const { labels, income, expense } = getSeries();

  const padL = 52, padR = 16, padT = 16, padB = 30;
  const max = Math.max(...income, ...expense, 50) * 1.15;
  const step = (w - padL - padR) / (labels.length - 1);
  const xs = labels.map((_, i) => padL + i * step);
  const yOf = (v) => h - padB - (v / max) * (h - padT - padB);

  chartGeo = { xs, labels, income, expense };
  const muted = cssVar("--muted");

  function draw(p) {
    ctx.clearRect(0, 0, w, h);
    drawGrid(ctx, { w, padL, padR, max, yOf, muted });
    labels.forEach((l, i) => ctx.fillText(l, xs[i], h - padB + 10));

    // les 2 courbes (p fait "monter" la courbe pendant l'animation)
    drawCurve(income.map((v) => v * p), cssVar("--green"));
    drawCurve(expense.map((v) => v * p), cssVar("--red"));
  }

  function drawCurve(values, color) {
    const pts = values.map((v, i) => ({ x: xs[i], y: yOf(v) }));

    // Courbe lissée : entre deux points on trace une courbe de Bézier
    // dont les points de contrôle sont au milieu horizontalement.
    const path = new Path2D();
    path.moveTo(pts[0].x, pts[0].y);
    for (let i = 0; i < pts.length - 1; i++) {
      const xc = (pts[i].x + pts[i + 1].x) / 2;
      path.bezierCurveTo(xc, pts[i].y, xc, pts[i + 1].y, pts[i + 1].x, pts[i + 1].y);
    }

    // remplissage en dégradé sous la courbe
    const fill = new Path2D(path);
    fill.lineTo(pts[pts.length - 1].x, h - padB);
    fill.lineTo(pts[0].x, h - padB);
    fill.closePath();
    const grad = ctx.createLinearGradient(0, padT, 0, h - padB);
    grad.addColorStop(0, color + "40");
    grad.addColorStop(1, color + "00");
    ctx.fillStyle = grad;
    ctx.fill(fill);

    ctx.strokeStyle = color;
    ctx.lineWidth = 2.5;
    ctx.stroke(path);

    pts.forEach((pt) => {
      ctx.beginPath();
      ctx.arc(pt.x, pt.y, 3.5, 0, Math.PI * 2);
      ctx.fillStyle = color;
      ctx.fill();
    });
  }

  animate("line", draw, 800, animated);
}

// Info-bulle quand la souris passe sur le graphique
function handleChartHover(e) {
  if (!chartGeo) return;
  const rect = e.currentTarget.getBoundingClientRect();
  const x = e.clientX - rect.left;
  // on cherche le point le plus proche de la souris
  let idx = 0;
  chartGeo.xs.forEach((px, i) => {
    if (Math.abs(px - x) < Math.abs(chartGeo.xs[idx] - x)) idx = i;
  });
  const tip = $("#tooltip");
  tip.innerHTML = `<b>${chartGeo.labels[idx]}</b><br>
    <span style="color:var(--green)">●</span> ${fmt(chartGeo.income[idx])}<br>
    <span style="color:var(--red)">●</span> ${fmt(chartGeo.expense[idx])}`;
  const left = Math.min(Math.max(chartGeo.xs[idx] - tip.offsetWidth / 2, 0), rect.width - tip.offsetWidth);
  tip.style.transform = `translate(${left}px, 4px)`;
  tip.classList.add("show");
}

// Donut : répartition des dépenses par catégorie
function drawDonut(byCat, total, animated = true) {
  const canvas = $("#donutChart");
  const { ctx, w, h } = setupCanvas(canvas);
  const cx = w / 2, cy = h / 2;
  const thick = 22;
  const r = Math.min(w, h) / 2 - thick / 2 - 4;

  function draw(p) {
    ctx.clearRect(0, 0, w, h);
    ctx.lineWidth = thick;

    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.strokeStyle = "rgba(120,120,128,.15)";
    ctx.stroke();
    if (total === 0) return;

    // chaque catégorie = un morceau d'arc proportionnel à son montant
    let angle = -Math.PI / 2; // on commence en haut
    const gap = byCat.length > 1 ? 0.03 : 0;
    for (const c of byCat) {
      const sweep = (c.value / total) * Math.PI * 2 * p;
      ctx.beginPath();
      ctx.arc(cx, cy, r, angle, angle + Math.max(sweep - gap, 0.001));
      ctx.strokeStyle = c.color;
      ctx.stroke();
      angle += sweep;
    }
  }

  animate("donut", draw, 900, animated);
}
