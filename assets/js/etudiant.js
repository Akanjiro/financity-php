/* =========================================================
   Financity — etudiant.js
   Spécial étudiant : reste à vivre, été sans bourse, objectifs, simulateur, coût en temps, réglages, export / import.
   Chargé en 4e.

   Le JavaScript du tableau de bord est découpé en 5 fichiers
   (donnees.js, graphiques.js, affichage.js, etudiant.js, evenements.js),
   chargés dans cet ordre par index.php. Ils partagent les mêmes
   variables et fonctions, comme s'il s'agissait d'un seul fichier.
   Aucune librairie : tout est écrit à la main.
   ========================================================= */


/* ---------- 7. Spécial étudiant ---------- */

// La bourse = l'opération mensuelle de catégorie "bourse" encore active
function getBourse() {
  const today = toISO(new Date());
  return transactions.find((t) => isActive(t, today) && t.category === "bourse");
}

/*
  RESTE À VIVRE
  On regarde le "cycle" entre le dernier versement de bourse et le prochain.
  reste = revenus du cycle - dépenses du cycle - prélèvements mensuels encore à venir
  puis on divise par le nombre de jours avant la prochaine bourse.
  Sans bourse enregistrée, le cycle = le mois en cours.
*/
function budgetInfo() {
  const now = new Date();
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  const bourse = getBourse();
  let start, next;

  if (bourse) {
    const day = parseISO(bourse.date).getDate();
    // prochain versement : on avance d'un mois tant que la date est passée
    // (ou tombe en été si la bourse est sur 10 mois)
    let m = today.getMonth();
    next = payDate(today.getFullYear(), m, day);
    while (next <= today || (settings.bourse10 && isSummer(next.getMonth()))) {
      m++;
      next = payDate(today.getFullYear(), m, day);
    }
    // versement précédent : on recule d'un mois depuis le prochain (en sautant l'été)
    let pm = m - 1;
    start = payDate(today.getFullYear(), pm, day);
    while (settings.bourse10 && isSummer(start.getMonth())) {
      pm--;
      start = payDate(today.getFullYear(), pm, day);
    }
  } else {
    start = new Date(today.getFullYear(), today.getMonth(), 1);
    next = new Date(today.getFullYear(), today.getMonth() + 1, 1);
  }

  const done = totals(getTransactions(start, today));
  // les abonnements/loyer qui vont encore tomber avant la prochaine bourse
  const upcoming = getTransactions(new Date(today.getTime() + DAY), new Date(next.getTime() - DAY), true)
    .filter((t) => t.recurring && t.type === "expense");
  const upcomingSum = upcoming.reduce((sum, t) => sum + t.amount, 0);

  const left = done.income - done.expense - upcomingSum;
  const days = Math.max(Math.round((next - today) / DAY), 1);
  const progress = (today - start) / (next - start);

  return { bourse, start, next, left, days, perDay: left / days, progress, upcoming, upcomingSum };
}

/*
  ÉTÉ SANS BOURSE
  Bourse sur 10 mois = rien en juillet et août.
  Besoin estimé = 2 mois de dépenses habituelles (moyenne des 3 derniers mois),
  réparti sur les mois qui restent avant juillet.
*/
function summerAdvice() {
  if (!settings.bourse10 || !getBourse()) return null;
  const now = new Date();
  const m = now.getMonth();
  if (isSummer(m)) return { summer: true };

  const monthsLeft = m < 6 ? 6 - m : 12 - m + 6; // ex : novembre -> nov à juin = 8 mois
  const pastMonths = [1, 2, 3]
    .map((i) => {
      const r = getRange("month", shift(now, "month", -i));
      return totals(getTransactions(r.start, r.end)).expense;
    })
    .filter((v) => v > 0);
  if (pastMonths.length === 0) return null;

  const need = (pastMonths.reduce((a, b) => a + b, 0) / pastMonths.length) * 2;
  return { summer: false, need, perMonth: need / monthsLeft, monthsLeft };
}

function renderBudget() {
  const b = budgetInfo();
  const value = $("#budgetPerDay");
  countUp(value, b.perDay);
  value.className = b.perDay >= 8 ? "ok" : b.perDay >= 0 ? "warn" : "bad";

  $("#budgetUntil").textContent = b.bourse ? "jusqu'à la prochaine bourse" : "jusqu'à la fin du mois";
  $("#budgetSub").textContent = b.left >= 0
    ? `${fmt(b.left)} jusqu'au ${shortDate(b.next)} · ${b.days} jour${b.days > 1 ? "s" : ""}`
    : `Tu dépasses de ${fmt(-b.left)} sur ce cycle · ${b.days} jour${b.days > 1 ? "s" : ""} à tenir`;

  $("#cycleFill").style.width = Math.min(Math.max(b.progress, 0), 1) * 100 + "%";
  $("#cycleStart").textContent = shortDate(b.start);
  $("#cycleEnd").textContent = shortDate(b.next);

  if (!b.bourse) {
    $("#budgetNote").textContent = "Ajoute ta bourse en opération « Chaque mois » (catégorie 🎓 Bourse) pour compter jusqu'au prochain versement.";
  } else if (b.upcomingSum > 0) {
    const names = [...new Set(b.upcoming.map((t) => (t.hidden ? "opération masquée" : t.label)))];
    $("#budgetNote").textContent = `Déjà déduit : ${fmt(b.upcomingSum)} de prélèvements à venir (${names.slice(0, 3).join(", ")}${names.length > 3 ? "…" : ""}).`;
  } else {
    $("#budgetNote").textContent = "Aucun prélèvement mensuel avant la prochaine bourse.";
  }

  const s = summerAdvice();
  const box = $("#summerBox");
  box.classList.toggle("show", !!s);
  if (s && s.summer) {
    box.innerHTML = "☀️ C'est l'été : pas de bourse avant septembre, tiens bon !";
  } else if (s) {
    box.innerHTML = `☀️ <b>Pas de bourse en juillet-août.</b> Mets <b>${fmt(s.perMonth)}/mois</b> de côté
      pendant ${s.monthsLeft} mois pour tenir l'été (besoin estimé : ${fmt(s.need)}).`;
  }
}

/* ---- Objectifs d'épargne ---- */

const GOAL_EMOJIS = ["✈️", "💻", "🚗", "📱", "🎓", "🏝️", "🎁", "🏠"];
let editingGoal = null;
let goalEmoji = GOAL_EMOJIS[0];

function renderGoals() {
  if (goals.length === 0) {
    $("#goalsList").innerHTML = `<li class="muted" style="padding:8px">Un billet d'avion, un ordi, le permis… ajoute ton premier objectif.</li>`;
    return;
  }
  $("#goalsList").innerHTML = goals.map((g, i) => {
    const pct = Math.min((g.saved / g.target) * 100, 100);
    const remaining = Math.max(g.target - g.saved, 0);
    let info = remaining === 0 ? "Objectif atteint 🎉" : `encore ${fmt(remaining)}`;
    if (remaining > 0 && g.monthly > 0) {
      // date estimée = aujourd'hui + nombre de mois nécessaires
      const when = shift(new Date(), "month", Math.ceil(remaining / g.monthly));
      info += ` · vers ${when.toLocaleDateString("fr-FR", { month: "long", year: "numeric" })}`;
    }
    return `<li class="goal" data-goal="${g.id}" style="--i:${i}">
      <div class="goal-top">
        <div class="goal-emoji">${escapeHTML(g.emoji)}</div>
        <div class="goal-name">${escapeHTML(g.name)}<small>${info}</small></div>
        <div class="goal-amount"><b>${fmt(g.saved)}</b> / ${fmt(g.target)}
          ${g.monthly > 0 && remaining > 0 ? `<button data-deposit="${g.id}">+ ${fmt(g.monthly)}</button>` : ""}
        </div>
      </div>
      <div class="goal-bar"><i style="width:${pct}%"></i></div>
    </li>`;
  }).join("");
}

function openGoalForm(id = null) {
  editingGoal = id;
  const g = goals.find((x) => x.id === id);
  goalEmoji = g ? g.emoji : GOAL_EMOJIS[0];
  $("#goalTitle").textContent = g ? "Modifier l'objectif" : "Nouvel objectif";
  $("#goalName").value = g ? g.name : "";
  $("#goalTarget").value = g ? g.target : "";
  $("#goalSaved").value = g ? g.saved : "";
  $("#goalMonthly").value = g ? g.monthly : "";
  $("#goalDelete").style.display = g ? "" : "none";
  renderEmojiPick();
  openSheet("#goalBackdrop");
  setTimeout(() => $("#goalName").focus(), 300);
}

function renderEmojiPick() {
  $("#emojiPick").innerHTML = GOAL_EMOJIS.map((e) =>
    `<button type="button" class="${e === goalEmoji ? "active" : ""}" data-emoji="${e}">${e}</button>`
  ).join("");
}

function submitGoal(e) {
  e.preventDefault();
  const data = {
    emoji: goalEmoji,
    name: $("#goalName").value.trim(),
    target: parseFloat($("#goalTarget").value) || 0,
    saved: parseFloat($("#goalSaved").value) || 0,
    monthly: parseFloat($("#goalMonthly").value) || 0,
  };
  if (!data.name || data.target <= 0) return;
  if (editingGoal) Object.assign(goals.find((g) => g.id === editingGoal), data);
  else goals.push({ id: uid(), ...data });
  save();
  closeForm();
  renderGoals();
  toast(editingGoal ? "Objectif modifié ✓" : "Objectif ajouté ✓");
}

function depositGoal(id) {
  const g = goals.find((x) => x.id === id);
  const before = g.saved;
  g.saved = Math.min(g.saved + g.monthly, g.target);
  save();
  renderGoals();
  toast(g.saved >= g.target ? `🎉 « ${escapeHTML(g.name)} » atteint !` : `${fmt(g.saved - before)} mis de côté ✓`, () => {
    g.saved = before;
    save();
    renderGoals();
  });
}

/* ---- Simulateur d'investissement (intérêts composés) ---- */

/*
  Chaque mois : valeur = valeur × (1 + taux mensuel) + versement
  Les intérêts rapportent eux-mêmes des intérêts : c'est l'effet "boule de neige".
  On garde un point par année pour le graphique.
*/
function simulate(start, monthly, ratePct, years) {
  const r = ratePct / 100 / 12;
  let value = start, paid = start;
  const points = [{ year: 0, paid, value }];
  for (let month = 1; month <= years * 12; month++) {
    value = value * (1 + r) + monthly;
    paid += monthly;
    if (month % 12 === 0) points.push({ year: month / 12, paid, value });
  }
  return points;
}

function renderSimulator(animated = true) {
  const monthlyInput = $("#simMonthly");
  // par défaut : ce que tu investis déjà chaque mois (tant que tu n'as pas changé la valeur)
  if (!monthlyInput.dataset.touched) {
    const today = toISO(new Date());
    const auto = transactions
      .filter((t) => isActive(t, today) && t.category === "investissement")
      .reduce((sum, t) => sum + (everyOf(t) === 12 ? t.amount / 12 : t.amount), 0);
    monthlyInput.value = auto || 50;
  }

  const monthly = parseFloat(monthlyInput.value) || 0;
  const rate = parseFloat($("#simRate").value) || 0;
  const years = parseInt($("#simYears").value, 10);
  const start = totals(getTransactions(new Date(2000, 0, 1), new Date())).invest; // déjà investi

  const points = simulate(start, monthly, rate, years);
  const last = points[points.length - 1];
  const yearsTxt = `${years} an${years > 1 ? "s" : ""}`;

  $("#simYearsVal").textContent = yearsTxt;
  $("#simYearsTxt").textContent = yearsTxt;
  countUp($("#simValue"), last.value);
  $("#simPaid").textContent = fmt(last.paid);
  $("#simGain").textContent = fmt(last.value - last.paid);
  $("#simStart").textContent = fmt(start);
  drawSimChart(points, animated);
}

// Barres empilées : bleu = argent versé, vert = intérêts gagnés
function drawSimChart(points, animated) {
  const { ctx, w, h } = setupCanvas($("#simChart"));
  const padL = 56, padR = 8, padT = 10, padB = 26;
  const max = Math.max(...points.map((p) => p.value), 1) * 1.1;
  const n = points.length;
  const slot = (w - padL - padR) / n;
  const bw = Math.max(Math.min(slot * 0.6, 28), 3);
  const yOf = (v) => h - padB - (v / max) * (h - padT - padB);
  const muted = cssVar("--muted"), blue = cssVar("--blue"), green = cssVar("--green");

  function draw(p) {
    ctx.clearRect(0, 0, w, h);
    drawGrid(ctx, { w, padL, padR, max, yOf, muted });
    points.forEach((pt, i) => {
      const x = padL + slot * i + (slot - bw) / 2;
      // les barres apparaissent les unes après les autres
      const grow = Math.min(Math.max(p * 1.6 - (i / n) * 0.6, 0), 1);
      const paidH = (h - padB - yOf(pt.paid)) * grow;
      const gainH = (yOf(pt.paid) - yOf(pt.value)) * grow;
      ctx.fillStyle = blue;
      ctx.fillRect(x, h - padB - paidH, bw, paidH);
      ctx.fillStyle = green;
      ctx.fillRect(x, h - padB - paidH - gainH, bw, gainH);

      const step = n > 16 ? 5 : n > 8 ? 2 : 1; // pas toutes les étiquettes si beaucoup de barres
      if (i % step === 0 || i === n - 1) {
        ctx.fillStyle = muted;
        ctx.fillText(i === 0 ? "auj." : `${pt.year} a`, x + bw / 2, h - padB + 8);
      }
    });
  }

  animate("sim", draw, 1000, animated);
}

/* ---- Coût en temps : une dépense traduite en heures de job / jours de bourse ---- */

function jobTime(amount) {
  const hours = amount / settings.hourly;
  if (Math.round(hours * 60) < 60) return `${Math.max(Math.round(hours * 60), 1)} min`;
  let h = Math.floor(hours), min = Math.round((hours - h) * 60);
  if (min === 60) { h++; min = 0; }
  return min ? `${h} h ${pad(min)}` : `${h} h`;
}

function bourseDays(amount) {
  const days = amount / (getBourse().amount / 30); // la bourse d'un mois couvre ~30 jours
  if (days < 1) return "moins d'1 jour de bourse";
  const txt = (Math.round(days * 10) / 10).toString().replace(".", ",");
  return `${txt} jour${days >= 2 ? "s" : ""} de bourse`;
}

function updateTimeCost() {
  const amount = parseFloat($("#amount").value);
  const parts = [];
  if (state.formType === "expense" && amount > 0) {
    if (settings.hourly > 0) parts.push(`${jobTime(amount)} de job`);
    if (getBourse()) parts.push(bourseDays(amount));
  }
  $("#timeCost").textContent = parts.length ? "≈ " + parts.join(" · ") : "";
}

/* ---- Réglages ---- */

function openSettings() {
  $("#setHourly").value = settings.hourly;
  $("#setBourse10").checked = settings.bourse10;
  openSheet("#settingsBackdrop");
}

function submitSettings(e) {
  e.preventDefault();
  settings.hourly = parseFloat($("#setHourly").value) || 0;
  settings.bourse10 = $("#setBourse10").checked;
  save();
  closeForm();
  render(false);
  toast("Réglages enregistrés ✓");
}


/* ---- Export / import (copie de sécurité en fichier JSON) ----
   Les données sont déjà enregistrées dans MySQL à chaque modification.
   L'export sert à garder une copie sur son ordinateur ; l'import la recharge. */

function backupData() {
  return { transactions, goals, settings };
}

// Vérifie une opération venant d'un fichier (mêmes règles que api.php) ; null si invalide
const VALID_ID = /^[A-Za-z0-9_-]{1,40}$/;
const VALID_DATE = /^\d{4}-\d{2}-\d{2}$/;
function cleanImportedTx(t) {
  if (!t || typeof t !== "object") return null;
  const amount = Math.round(parseFloat(t.amount) * 100) / 100;
  if (!(amount > 0) || !VALID_DATE.test(t.date)) return null;
  const category = CATEGORIES[t.category] ? t.category : (CATEGORIES.autres ? "autres" : Object.keys(CATEGORIES)[0]);
  const tagIds = TAGS.map((g) => g.id);
  const clean = {
    id: VALID_ID.test(t.id) ? t.id : uid(),
    type: CATEGORIES[category].type,
    category,
    label: String(t.label || "").trim().slice(0, 100) || CATEGORIES[category].name,
    amount,
    date: t.date,
    recurring: !!t.recurring,
    every: t.every === 12 ? 12 : 1,
    // étiquettes : par numéro (sauvegarde du tableau de bord) ou par nom (export « Mes données »)
    tags: Array.isArray(t.tags)
      ? [...new Set(t.tags.map((x) => (typeof x === "string" && isNaN(x) ? (TAGS.find((g) => g.name === x) || {}).id : Number(x)))
          .filter((n) => tagIds.includes(n)))]
      : [],
  };
  if (VALID_DATE.test(t.endDate)) clean.endDate = t.endDate;
  if (t.hidden) clean.hidden = true;
  return clean;
}
function cleanImportedGoal(g) {
  if (!g || typeof g !== "object") return null;
  const target = Math.round(parseFloat(g.target) * 100) / 100;
  if (!(target > 0)) return null;
  return {
    id: VALID_ID.test(g.id) ? g.id : uid(),
    emoji: String(g.emoji || "🎯").slice(0, 8),
    name: String(g.name || "").trim().slice(0, 60) || "Objectif",
    target,
    saved: Math.max(0, Math.round(parseFloat(g.saved) * 100) / 100 || 0),
    monthly: Math.max(0, Math.round(parseFloat(g.monthly) * 100) / 100 || 0),
  };
}

// Remplace toutes les données par celles d'une sauvegarde (après vérification)
// Accepte la sauvegarde du tableau de bord ({ transactions, goals, settings })
// et le fichier « Télécharger mes données » de Mon compte ({ operations, objectifs, reglages })
function applyBackup(data) {
  const pickList = (...lists) => lists.find(Array.isArray);
  const list = Array.isArray(data) ? data : data && pickList(data.transactions, data.operations);
  if (!list) throw new Error("Fichier invalide");
  transactions = list.map(cleanImportedTx).filter(Boolean);
  if (!Array.isArray(data)) {
    goals = (pickList(data.goals, data.objectifs) || []).map(cleanImportedGoal).filter(Boolean);
    const s2 = data.settings || data.reglages || {};
    if (typeof s2.hourly === "number" && s2.hourly >= 0) settings.hourly = s2.hourly;
    if (typeof s2.bourse10 === "boolean") settings.bourse10 = s2.bourse10;
  }
  save();
  render();
}
