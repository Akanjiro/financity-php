/* =========================================================
   Financity — affichage.js
   Affichage du tableau de bord, fenêtre d'ajout / modification, données d'exemple.
   Chargé en 3e.

   Le JavaScript du tableau de bord est découpé en 5 fichiers
   (donnees.js, graphiques.js, affichage.js, etudiant.js, evenements.js),
   chargés dans cet ordre par index.php. Ils partagent les mêmes
   variables et fonctions, comme s'il s'agissait d'un seul fichier.
   Aucune librairie : tout est écrit à la main.
   ========================================================= */


/* ---------- 5. Affichage ---------- */

// Fait défiler un nombre jusqu'à sa nouvelle valeur (effet compteur)
function countUp(el, to) {
  const from = el._value || 0;
  el._value = to;
  animate(el.id, (p) => { el.textContent = fmt(from + (to - from) * p); }, 700);
}

// Badge "▲ 12 %" sous un chiffre clé. upIsGood = est-ce qu'une hausse est positive ?
// inEuros = afficher l'écart en € plutôt qu'en % (utile pour le solde qui peut être proche de 0)
function setDelta(el, current, previous, upIsGood, inEuros = false) {
  const pct = percentChange(current, previous);
  el.className = "delta";
  if (inEuros) {
    const diff = current - previous;
    if (Math.abs(diff) < 0.5) { el.textContent = "= stable"; return; }
    el.textContent = `${diff > 0 ? "▲ +" : "▼ −"}${fmt(Math.abs(diff))}`;
    el.classList.add(diff > 0 === upIsGood ? "good" : "bad");
    return;
  }
  if (pct === null) { el.textContent = "Nouveau"; return; }
  if (Math.abs(pct) < 0.5) { el.textContent = "= stable"; return; }
  const up = pct > 0;
  el.textContent = `${up ? "▲" : "▼"} ${Math.abs(pct).toFixed(0)} %`;
  el.classList.add(up === upIsGood ? "good" : "bad");
}

function periodLabel() {
  const d = state.cursor;
  if (state.view === "day") {
    return capitalize(d.toLocaleDateString("fr-FR", { weekday: "long", day: "numeric", month: "long", year: "numeric" }));
  }
  if (state.view === "month") {
    return capitalize(d.toLocaleDateString("fr-FR", { month: "long", year: "numeric" }));
  }
  return String(d.getFullYear());
}

// Petite phrase qui résume si on a fait mieux ou moins bien que la période d'avant
function buildInsight(cur, prev) {
  const prevName = { day: "la veille", month: "le mois dernier", year: "l'an dernier" }[state.view];

  if (cur.income === 0 && cur.expense === 0) {
    return "Rien pour l'instant — ajoute une opération avec le bouton +";
  }
  if (prev.income === 0 && prev.expense === 0) {
    return `Solde de ${fmt(cur.balance)} sur cette période`;
  }

  const diff = cur.balance - prev.balance;
  const pct = percentChange(cur.expense, prev.expense);
  let text = diff >= 0
    ? `🎉 ${fmt(diff)} de mieux que ${prevName}`
    : `⚠️ ${fmt(Math.abs(diff))} de moins que ${prevName}`;
  if (pct !== null && Math.abs(pct) >= 1) {
    text += ` · dépenses ${pct > 0 ? "en hausse" : "en baisse"} de ${Math.abs(pct).toFixed(0)} %`;
  }
  return text;
}

function render(animated = true) {
  clearCalcCache(); // on repart de chiffres frais (la date du jour a pu changer, ou les données)
  const { start, end } = getRange(state.view, state.cursor);
  const prevRange = getRange(state.view, shift(state.cursor, state.view, -1));

  const list = getTransactions(start, end);
  const cur = totals(list);
  const prev = totals(getTransactions(prevRange.start, prevRange.end));

  const h1 = $("#periodLabel");
  h1.textContent = periodLabel();
  h1.classList.remove("swap");
  void h1.offsetWidth; // astuce pour relancer l'animation CSS
  h1.classList.add("swap");
  $("#insight").textContent = buildInsight(cur, prev);

  countUp($("#kpiBalance"), cur.balance);
  countUp($("#kpiIncome"), cur.income);
  countUp($("#kpiExpense"), cur.expense);
  countUp($("#kpiInvest"), cur.invest);
  setDelta($("#dBalance"), cur.balance, prev.balance, true, true);
  setDelta($("#dIncome"), cur.income, prev.income, true);
  setDelta($("#dExpense"), cur.expense, prev.expense, false);
  setDelta($("#dInvest"), cur.invest, prev.invest, true);

  // Répartition des dépenses par catégorie (pour le donut)
  const sums = {};
  list.filter((t) => t.type === "expense").forEach((t) => {
    sums[t.category] = (sums[t.category] || 0) + t.amount;
  });
  const byCat = Object.entries(sums)
    .map(([key, value]) => ({ key, value, ...catOf(key) }))
    .sort((a, b) => b.value - a.value);

  $("#donutTotal").textContent = fmt(cur.expense);
  drawDonut(byCat, cur.expense, animated);
  drawLineChart(animated);

  $("#catLegend").innerHTML = byCat.slice(0, 5).map((c) => {
    const pct = (c.value / cur.expense) * 100;
    return `<li>
      <span>${catIcon(c)}</span><span>${escapeHTML(c.name)}</span>
      <span class="val">${pct.toFixed(0)} %</span>
      <div class="bar"><i style="width:${pct}%;background:${c.color}"></i></div>
    </li>`;
  }).join("");

  const items = periodItems(); // la liste affichée = passées + mensuelles à venir
  renderFilterChips(items);
  renderList(items);
  renderSubscriptions();
  renderBudget();
  renderGoals();
  renderSimulator(false);
}

// Opérations de la période affichée + les mensuelles encore à venir.
// Les "à venir" sont seulement affichées (en grisé) : elles ne comptent pas dans les totaux.
function periodItems() {
  const { start, end } = getRange(state.view, state.cursor);
  const past = getTransactions(start, end);
  const now = new Date();
  const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
  const from = start > tomorrow ? start : tomorrow;
  const upcoming = getTransactions(from, end, true)
    .filter((t) => t.recurring && t.date > toISO(now))
    .map((t) => ({ ...t, upcoming: true }));
  return [...upcoming, ...past].sort((a, b) => b.date.localeCompare(a.date));
}

// Le filtre peut être une catégorie, ou "income" / "expense" pour tous les revenus / dépenses
function matchFilter(t) {
  if (state.filter === "all") return true;
  if (state.filter === "income" || state.filter === "expense") return t.type === state.filter;
  if (state.filter.startsWith("tag:")) return (t.tags || []).includes(Number(state.filter.slice(4)));
  return t.category === state.filter;
}

function renderFilterChips(list) {
  // on n'affiche que les catégories présentes sur la période
  const present = [...new Set(list.map((t) => t.category))];
  const presentTags = TAGS.filter((g) => list.some((t) => (t.tags || []).includes(g.id)));
  const fixed = ["all", "income", "expense"];
  const tagKeys = presentTags.map((g) => "tag:" + g.id);
  if (!fixed.includes(state.filter) && !present.includes(state.filter) && !tagKeys.includes(state.filter)) state.filter = "all";

  const chips = [
    `<button class="chip ${state.filter === "all" ? "active" : ""}" data-filter="all">Tout</button>`,
    `<button class="chip ${state.filter === "income" ? "active" : ""}" data-filter="income">💰 Revenus</button>`,
    `<button class="chip ${state.filter === "expense" ? "active" : ""}" data-filter="expense">💸 Dépenses</button>`,
  ];
  present.forEach((key) => {
    const c = catOf(key);
    chips.push(`<button class="chip ${state.filter === key ? "active" : ""}" data-filter="${escapeHTML(key)}">${catIcon(c)} ${escapeHTML(c.name)}</button>`);
  });
  presentTags.forEach((g) => {
    chips.push(`<button class="chip ${state.filter === "tag:" + g.id ? "active" : ""}" data-filter="tag:${g.id}"><i class="dot" style="background:${g.color}"></i> ${escapeHTML(g.name)}</button>`);
  });
  $("#filterChips").innerHTML = chips.join("");
}

// petites pastilles de couleur pour les étiquettes d'une opération
function tagBadges(t) {
  if (t.hidden || !t.tags || !t.tags.length) return "";
  return `<em class="tags">${t.tags.map((id) => {
    const g = TAGS.find((x) => x.id === id);
    return g ? `<i class="tag" style="--c:${g.color}">${escapeHTML(g.name)}</i>` : "";
  }).join("")}</em>`;
}

// Optimisation (v1.2.0) : sur une année, la liste peut contenir des milliers d'opérations.
// On n'en dessine que LIST_BATCH à la fois ; les suivantes arrivent quand on fait défiler la liste.
const LIST_BATCH = 60;
const dayHeadFmt = new Intl.DateTimeFormat("fr-FR", { weekday: "long", day: "numeric", month: "long" });
let listState = { items: [], shown: 0, lastDate: "" };

function renderList(list) {
  const q = state.search.toLowerCase();
  const filtered = list.filter((t) =>
    matchFilter(t) &&
    // une opération masquée ne doit pas pouvoir être retrouvée en tapant son nom
    ((!t.hidden && t.label.toLowerCase().includes(q)) || catOf(t.category).name.toLowerCase().includes(q))
  );

  $("#emptyState").classList.toggle("show", filtered.length === 0);
  $("#demoBtn").style.display = transactions.length === 0 ? "" : "none";

  listState = { items: filtered, shown: 0, lastDate: "" };
  listObserver.disconnect();
  $("#txList").innerHTML = "";
  $("#txList").scrollTop = 0;
  renderMoreList();
}

// Ajoute le paquet suivant d'opérations à la fin de la liste
function renderMoreList() {
  const { items, shown } = listState;
  if (shown >= items.length) return;
  let html = "";
  items.slice(shown, shown + LIST_BATCH).forEach((t, k) => {
    const i = shown + k;
    if (t.date !== listState.lastDate && state.view !== "day") {
      listState.lastDate = t.date;
      html += `<li class="day-head">${dayHeadFmt.format(parseISO(t.date))}</li>`;
    }
    const c = catOf(t.category);
    const sign = t.type === "income" ? "+" : "−";
    html += `<li class="tx ${t.upcoming ? "upcoming" : ""} ${t.hidden ? "masked" : ""}" data-id="${t.id}" style="--i:${shown ? 0 : Math.min(i, 15)}">
      <div class="tx-icon" style="background:${c.color}22;color:${c.color}">${t.hidden ? LOCK_ICON : catIcon(c)}</div>
      <div class="tx-info">
        <strong>${t.hidden ? "Opération masquée" : escapeHTML(t.label)}</strong>
        <span>${t.upcoming ? "⏳ à venir · " : ""}${escapeHTML(c.name)}${t.recurring ? (t.endDate ? " · ⏹ arrêté" : everyOf(t) === 12 ? " · 🔁 annuel" : " · 🔁 mensuel") : ""}${t.type === "expense" && settings.hourly > 0 && !t.hidden ? " · ≈ " + jobTime(t.amount) + " de job" : ""}</span>
        ${tagBadges(t)}
      </div>
      <div class="tx-amount ${t.type}">${sign}${fmt(t.amount)}</div>
      <div class="tx-actions">
        <button class="tx-hide">${t.hidden ? "Afficher" : "Masquer"}</button>
        <button class="tx-del" title="Supprimer">✕</button>
      </div>
    </li>`;
  });
  listState.shown = Math.min(shown + LIST_BATCH, items.length);
  $("#txList").querySelector(".list-more")?.remove();
  // repère invisible en bas de la liste : quand il devient visible (on a fait défiler), on ajoute la suite
  if (listState.shown < items.length) html += `<li class="list-more" aria-hidden="true"></li>`;
  $("#txList").insertAdjacentHTML("beforeend", html);
  const more = $("#txList").querySelector(".list-more");
  if (more) listObserver.observe(more);
}
const listObserver = new IntersectionObserver((entries) => {
  if (entries.some((x) => x.isIntersecting)) {
    entries.forEach((x) => listObserver.unobserve(x.target));
    renderMoreList();
  }
});

// Liste des opérations récurrentes encore actives + prochaine date
function renderSubscriptions() {
  const today = toISO(new Date());
  const subs = transactions.filter((t) => isActive(t, today));

  let monthly = 0;
  const items = subs.map((t, i) => {
    const c = catOf(t.category);
    const yearly = everyOf(t) === 12;
    // un abonnement annuel compte pour 1/12 de son prix chaque mois dans le total
    if (t.type === "expense") monthly += yearly ? t.amount / 12 : t.amount;

    // prochaine échéance : ce mois-ci (ou cette année) si pas encore passée, sinon la suivante
    const now = new Date();
    const first = parseISO(t.date);
    const day = first.getDate();
    let next = yearly ? payDate(now.getFullYear(), first.getMonth(), day) : payDate(now.getFullYear(), now.getMonth(), day);
    if (toISO(next) < today) {
      next = yearly ? payDate(now.getFullYear() + 1, first.getMonth(), day) : payDate(now.getFullYear(), now.getMonth() + 1, day);
    }
    if (toISO(next) < t.date) next = first;
    const when = next.toLocaleDateString("fr-FR", yearly ? { day: "numeric", month: "short", year: "numeric" } : { day: "numeric", month: "short" });

    return `<li class="sub ${t.hidden ? "masked" : ""}" data-id="${t.id}" style="--i:${i}" title="Cliquer pour modifier">
      <div class="tx-icon" style="background:${c.color}22;color:${c.color}">${t.hidden ? LOCK_ICON : catIcon(c)}</div>
      <div>${t.hidden ? "Opération masquée" : escapeHTML(t.label)}<small>${yearly ? "chaque année · " : ""}le ${when}</small></div>
      <div class="sub-right">
        <span class="sub-amount">${t.type === "income" ? "+" : "−"}${fmt(t.amount)}</span>
        <div class="sub-btns">
          <button class="hide-btn" data-hide="${t.id}">${t.hidden ? "Afficher" : "Masquer"}</button>
          <button data-stop="${t.id}">Arrêter</button>
        </div>
      </div>
    </li>`;
  });

  $("#subsList").innerHTML = items.join("") ||
    `<li class="muted" style="padding:8px">Coche « Chaque mois » ou « Chaque année » en ajoutant une opération pour la voir ici.</li>`;
  $("#subsTotal").textContent = monthly ? `${fmt(monthly)} / mois` : "";
}

function toast(message, callback, buttonText = "Annuler", duration = 3500) {
  const el = $("#toast");
  el.innerHTML = `<span>${message}</span>${callback ? `<button>${buttonText}</button>` : ""}`;
  if (callback) el.querySelector("button").onclick = () => { callback(); el.classList.remove("show"); };
  el.classList.add("show");
  clearTimeout(el._timer);
  el._timer = setTimeout(() => el.classList.remove("show"), duration);
}

// Place la "pilule" sous le bouton actif d'un contrôle segmenté
function movePill(segmented) {
  const active = segmented.querySelector("button.active");
  const pill = segmented.querySelector(".seg-pill");
  pill.style.width = active.offsetWidth + "px";
  pill.style.transform = `translateX(${active.offsetLeft}px)`;
}


/* ---------- 6. Formulaire ---------- */

function renderCatGrid(animate = false) {
  const cats = Object.entries(CATEGORIES).filter(([, c]) => c.type === state.formType);
  const grid = $("#catGrid");
  // animate = les catégories arrivent une par une (changement Dépense / Revenu)
  grid.classList.remove("swap");
  if (animate) { void grid.offsetWidth; grid.classList.add("swap"); }
  grid.innerHTML = cats.map(([key, c], i) =>
    `<button type="button" class="cat-btn ${key === state.formCat ? "active" : ""}" data-cat="${key}" style="--c:${c.color};--i:${i}">
      <span>${catIcon(c)}</span>${escapeHTML(c.name)}
    </button>`
  ).join("");
}

// Étiquettes du formulaire (relation many-to-many : une opération peut en avoir plusieurs)
function renderTagPick() {
  $("#tagPick").innerHTML = TAGS.map((g) =>
    `<button type="button" class="chip tag-chip ${state.formTags.includes(g.id) ? "active" : ""}" data-tag="${g.id}" style="--c:${g.color}">${escapeHTML(g.name)}</button>`
  ).join("");
}

// animate = false à l'ouverture de la fenêtre (pas d'animation de hauteur)
function setFormType(type, animate = true) {
  const changed = state.formType !== type;
  state.formType = type;
  // si la catégorie choisie ne correspond plus au type, on en met une par défaut
  if (!CATEGORIES[state.formCat] || CATEGORIES[state.formCat].type !== type) {
    const first = Object.keys(CATEGORIES).find((k) => CATEGORIES[k].type === type);
    state.formCat = CATEGORIES[type === "income" ? "bourse" : "nourriture"] ? (type === "income" ? "bourse" : "nourriture") : first;
  }
  document.querySelectorAll("#typeSwitch button").forEach((b) => b.classList.toggle("active", b.dataset.type === type));
  movePill($("#typeSwitch"));

  const grid = $("#catGrid");
  if (animate && changed && grid.animate) {
    // la grille change de hauteur en douceur : la fenêtre et tout ce qui est
    // en dessous (étiquettes, date, boutons) glissent au lieu de sauter
    const before = grid.offsetHeight;
    renderCatGrid(true);
    const after = grid.offsetHeight;
    if (before !== after) {
      if (grid._resize) grid._resize.cancel();
      grid.style.overflow = "hidden";
      const anim = grid.animate(
        [{ height: before + "px" }, { height: after + "px" }],
        { duration: 450, easing: "cubic-bezier(.32, .72, 0, 1)" }
      );
      grid._resize = anim;
      anim.onfinish = () => { if (grid._resize === anim) { grid.style.overflow = ""; grid._resize = null; } };
    }
  } else {
    renderCatGrid();
  }
  updateTimeCost();
}

function openForm(id = null) {
  state.editingId = id;
  const t = id ? transactions.find((x) => x.id === id) : null;

  $("#formTitle").textContent = t ? "Modifier l'opération" : "Nouvelle opération";
  $("#submitBtn").textContent = t ? "Enregistrer" : "Ajouter";
  $("#amount").value = t ? t.amount : "";
  $("#label").value = t ? t.label : "";
  $("#date").value = t ? t.date : toISO(state.view === "day" ? state.cursor : new Date());
  $("#recurring").checked = t ? !!t.recurring && everyOf(t) === 1 : false;
  $("#yearly").checked = t ? !!t.recurring && everyOf(t) === 12 : false;
  state.formEnd = t && t.recurring && t.endDate ? t.endDate : null; // opération répétée déjà arrêtée ?
  updateRepeatHints();
  if (t) state.formCat = t.category;
  state.formTags = t && t.tags ? [...t.tags] : [];
  renderTagPick();

  openSheet("#backdrop");
  setFormType(t ? t.type : state.formType, false);
  setTimeout(() => $("#amount").focus(), 300);
}

// Ouvre / ferme les fenêtres (ajout, objectif, réglages)
// Accessibilité : le focus clavier entre dans la fenêtre, y reste (Tab),
// puis revient sur le bouton qui l'a ouverte quand on la ferme.
let focusBeforeSheet = null;
const FOCUSABLE = "button, input, select, textarea, a[href], [tabindex]:not([tabindex='-1'])";

function openSheet(id) {
  const backdrop = $(id);
  if (!backdrop.classList.contains("open")) focusBeforeSheet = document.activeElement;
  backdrop.classList.add("open");
  backdrop.setAttribute("aria-hidden", "false");
  setTimeout(() => {
    if (!backdrop.contains(document.activeElement)) {
      const first = backdrop.querySelector("input:not([type=hidden]), select, button");
      if (first) first.focus();
    }
  }, 300);
}
function closeForm() {
  const open = document.querySelectorAll(".backdrop.open");
  open.forEach((b) => { b.classList.remove("open"); b.setAttribute("aria-hidden", "true"); });
  if (open.length && focusBeforeSheet && document.contains(focusBeforeSheet)) focusBeforeSheet.focus();
  focusBeforeSheet = null;
}
// Tab / Maj + Tab tournent dans la fenêtre ouverte
document.addEventListener("keydown", (e) => {
  if (e.key !== "Tab") return;
  const backdrop = document.querySelector(".backdrop.open");
  if (!backdrop) return;
  const items = [...backdrop.querySelectorAll(FOCUSABLE)].filter((el) => !el.disabled && el.offsetParent);
  if (!items.length) return;
  const first = items[0], last = items[items.length - 1];
  if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  else if (!backdrop.contains(document.activeElement)) { e.preventDefault(); first.focus(); }
});

function submitForm(e) {
  e.preventDefault();
  const amount = Math.round(parseFloat($("#amount").value) * 100) / 100;
  if (!amount || amount <= 0) return;

  const data = {
    type: state.formType,
    category: state.formCat,
    label: $("#label").value.trim() || catOf(state.formCat).name,
    amount,
    date: $("#date").value,
    recurring: $("#recurring").checked || $("#yearly").checked,
    every: $("#yearly").checked ? 12 : 1,
    tags: [...state.formTags],
  };

  if (state.editingId) {
    const t = transactions.find((x) => x.id === state.editingId);
    Object.assign(t, data);
    // date de fin : gardée si l'opération est arrêtée, enlevée si on l'a relancée ou si elle n'est plus répétée
    if (state.formEnd && data.recurring) t.endDate = state.formEnd;
    else delete t.endDate;
    toast("Opération modifiée ✓");
  } else {
    transactions.push({ id: uid(), ...data });
    toast("Opération ajoutée ✓");
  }

  save();
  closeForm();
  render();
}

function deleteTransaction(id, li) {
  const t = transactions.find((x) => x.id === id);
  if (t.recurring && !confirm("C'est une opération mensuelle : la supprimer efface aussi tout son historique.\nPour juste l'arrêter, utilise « Arrêter » dans Récurrents.\n\nSupprimer quand même ?")) return;

  li.classList.add("removing");
  // on attend la fin de l'animation avant de vraiment supprimer
  setTimeout(() => {
    transactions = transactions.filter((x) => x.id !== id);
    save();
    render(false);
    toast("Opération supprimée", () => {
      transactions.push(t);
      save();
      render(false);
    });
  }, 300);
}

// Masquer / afficher une opération (le montant compte toujours dans les totaux)
function toggleHidden(id) {
  const t = transactions.find((x) => x.id === id);
  t.hidden = !t.hidden;
  save();
  render(false);
  toast(t.hidden ? "Opération masquée 🔒" : "Opération affichée", () => toggleHidden(id));
}

// Thème clair / sombre (mémorisé)
function applyTheme(theme) {
  document.documentElement.dataset.theme = theme;
  $("#themeBtn").textContent = theme === "dark" ? "☀️" : "🌙";
  setCookie("fin_theme", theme);
}

// Mode discret : floute tous les montants de la page (comme "masquer mon solde" des banques)
function applyPrivacy(on) {
  document.body.classList.toggle("privacy", on);
  $("#privacyBtn").textContent = on ? "🙈" : "👁️";
  $("#privacyBtn").title = on ? "Afficher les montants" : "Masquer les montants";
  setCookie("fin_discret", on ? "1" : "0");
}

// Bulles d'aide sous « Chaque mois / Chaque année » de la fenêtre d'ajout
function updateRepeatHints() {
  const on = $("#recurring").checked || $("#yearly").checked;
  $("#recurUnit").textContent = $("#yearly").checked ? "années" : "mois";
  $("#recurHint").classList.toggle("show", on && !state.formEnd);
  $("#stoppedHint").classList.toggle("show", on && !!state.formEnd);
  if (state.formEnd) $("#stoppedDate").textContent = parseISO(state.formEnd).toLocaleDateString("fr-FR");
}

function stopRecurring(id) {
  const t = transactions.find((x) => x.id === id);
  t.endDate = toISO(new Date()); // l'historique reste (ce qui est déjà passé), mais plus rien après aujourd'hui
  save();
  render(false);
  toast(`« ${escapeHTML(t.label)} » arrêté`, () => {
    delete t.endDate;
    save();
    render(false);
  });
}


/* ---------- Données d'exemple ---------- */

function loadDemo() {
  const now = new Date();
  const start = new Date(now.getFullYear(), now.getMonth() - 5, 1);
  const rnd = (a, b) => Math.round((a + Math.random() * (b - a)) * 100) / 100;
  const pick = (arr) => arr[Math.floor(Math.random() * arr.length)];
  const list = [];
  const add = (type, category, label, amount, date, recurring = false) =>
    list.push({ id: uid(), type, category, label, amount, date: toISO(date), recurring });

  const y0 = start.getFullYear(), m0 = start.getMonth();
  add("income", "bourse", "Bourse CROUS", 578, new Date(y0, m0, 5), true);
  add("expense", "loyer", "Loyer studio", 380, new Date(y0, m0, 3), true);
  add("expense", "abonnements", "Netflix", 13.49, new Date(y0, m0, 12), true);
  add("expense", "abonnements", "Spotify Étudiant", 6.99, new Date(y0, m0, 15), true);
  add("expense", "abonnements", "Forfait mobile", 15.99, new Date(y0, m0, 8), true);
  add("expense", "investissement", "ETF World (PEA)", 100, new Date(y0, m0, 6), true);

  for (let i = 0; i < 6; i++) {
    const y = y0, m = m0 + i; // new Date() gère tout seul le passage à l'année suivante
    add("income", "salaire", "Job étudiant", rnd(320, 480), new Date(y, m, 12));
    for (let k = 0; k < 7; k++) {
      add("expense", "nourriture", pick(["Courses Super U", "Carrefour Market", "Resto U", "Snack", "Leader Price", "Boulangerie"]), rnd(6, 58), new Date(y, m, 1 + Math.floor(Math.random() * 27)));
    }
    add("expense", "transports", pick(["Essence", "Bus", "Taxi co"]), rnd(15, 45), new Date(y, m, 10));
    add("expense", "transports", pick(["Essence", "Bus"]), rnd(15, 40), new Date(y, m, 22));
    add("expense", "loisirs", pick(["Cinéma", "Sortie entre amis", "Jeu vidéo", "Concert"]), rnd(10, 60), new Date(y, m, 18));
    if (Math.random() < 0.6) add("expense", "shopping", pick(["Vêtements", "Chaussures", "Accessoire tel"]), rnd(15, 70), new Date(y, m, 14));
    if (Math.random() < 0.4) add("expense", "imprevus", pick(["Réparation scooter", "Amende", "Écran cassé"]), rnd(30, 120), new Date(y, m, 20));
    if (Math.random() < 0.4) add("expense", "sante", "Pharmacie", rnd(5, 25), new Date(y, m, 9));
    if (Math.random() < 0.5) add("expense", "etudes", pick(["Livre", "Impressions", "Fournitures"]), rnd(5, 35), new Date(y, m, 4));
  }

  const today = toISO(now);
  transactions = list.filter((t) => t.recurring || t.date <= today);
  if (goals.length === 0) {
    goals = [
      { id: uid(), emoji: "✈️", name: "Billet Cayenne–Paris", target: 650, saved: 220, monthly: 50 },
      { id: uid(), emoji: "💻", name: "Nouvel ordi", target: 900, saved: 150, monthly: 40 },
    ];
  }
  save();
  render();
  toast("Données d'exemple chargées ✓");
}
