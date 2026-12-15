/* =========================================================
   Financity — evenements.js
   Événements (clics, clavier, fermeture de la page) et démarrage.
   Chargé en DERNIER : il branche les boutons et lance le premier affichage.

   Le JavaScript du tableau de bord est découpé en 5 fichiers
   (donnees.js, graphiques.js, affichage.js, etudiant.js, evenements.js),
   chargés dans cet ordre par index.php. Ils partagent les mêmes
   variables et fonctions, comme s'il s'agissait d'un seul fichier.
   Aucune librairie : tout est écrit à la main.
   ========================================================= */


/* ---------- 8. Événements (clics, clavier...) ---------- */

// --- Navigation : vue jour / mois / année et périodes
function setView(view) {
  state.view = view;
  setCookie("fin_vue", { day: "jour", month: "mois", year: "annee" }[view]);
  document.querySelectorAll("#viewSwitch button").forEach((b) => b.classList.toggle("active", b.dataset.view === view));
  movePill($("#viewSwitch"));
  render();
}
$("#viewSwitch").addEventListener("click", (e) => { if (e.target.dataset.view) setView(e.target.dataset.view); });
$("#prevBtn").onclick = () => { state.cursor = shift(state.cursor, state.view, -1); render(); };
$("#nextBtn").onclick = () => { state.cursor = shift(state.cursor, state.view, 1); render(); };
$("#todayBtn").onclick = () => { state.cursor = new Date(); render(); };

// --- Barre du haut
$("#themeBtn").onclick = () => {
  applyTheme(document.documentElement.dataset.theme === "dark" ? "light" : "dark");
  render(false); // on redessine les graphiques avec les nouvelles couleurs
};
$("#privacyBtn").onclick = () => applyPrivacy(!document.body.classList.contains("privacy"));
$("#settingsBtn").onclick = openSettings;

// --- Fenêtres : "Annuler" ou clic à côté pour fermer
document.querySelectorAll("[data-close]").forEach((b) => b.addEventListener("click", closeForm));
document.querySelectorAll(".backdrop").forEach((b) =>
  b.addEventListener("click", (e) => { if (e.target === b) closeForm(); })
);

// --- Formulaire d'opération
$("#addBtn").onclick = () => openForm();
$("#txForm").addEventListener("submit", submitForm);
$("#amount").addEventListener("input", updateTimeCost);
// Chaque mois / Chaque année : un seul des deux à la fois
$("#recurring").addEventListener("change", (e) => { if (e.target.checked) $("#yearly").checked = false; updateRepeatHints(); });
$("#yearly").addEventListener("change", (e) => { if (e.target.checked) $("#recurring").checked = false; updateRepeatHints(); });
// Opération arrêtée : « La relancer » enlève la date de fin (enregistré avec le bouton Enregistrer)
$("#restartBtn").addEventListener("click", () => { state.formEnd = null; updateRepeatHints(); });
$("#typeSwitch").addEventListener("click", (e) => { if (e.target.dataset.type) setFormType(e.target.dataset.type); });
$("#tagPick").addEventListener("click", (e) => {
  const chip = e.target.closest("[data-tag]");
  if (!chip) return;
  const id = Number(chip.dataset.tag);
  state.formTags = state.formTags.includes(id) ? state.formTags.filter((x) => x !== id) : [...state.formTags, id];
  chip.classList.toggle("active", state.formTags.includes(id)); // la couleur s'anime
});
$("#catGrid").addEventListener("click", (e) => {
  const btn = e.target.closest(".cat-btn");
  if (!btn) return;
  state.formCat = btn.dataset.cat;
  // on change juste la classe : le contour coloré s'anime au lieu de tout redessiner
  $("#catGrid").querySelectorAll(".cat-btn").forEach((b) => b.classList.toggle("active", b === btn));
});

// --- Liste des opérations : ✕ = supprimer, "Masquer", clic ailleurs = modifier
$("#txList").addEventListener("click", (e) => {
  const li = e.target.closest(".tx");
  if (!li) return;
  if (e.target.closest(".tx-del")) deleteTransaction(li.dataset.id, li);
  else if (e.target.closest(".tx-hide")) toggleHidden(li.dataset.id);
  else openForm(li.dataset.id);
});
$("#filterChips").addEventListener("click", (e) => {
  const chip = e.target.closest(".chip");
  if (!chip) return;
  state.filter = chip.dataset.filter;
  render(false);
});
$("#search").addEventListener("input", (e) => {
  state.search = e.target.value;
  renderList(periodItems());
});
$("#demoBtn").onclick = loadDemo;

// --- Cartes du haut : un clic filtre la liste des opérations
$(".kpis").addEventListener("click", (e) => {
  const card = e.target.closest("[data-kpi]");
  if (!card) return;
  state.filter = card.dataset.kpi;
  render(false);
  $("#txList").closest(".card").scrollIntoView({ behavior: "smooth", block: "center" });
});

// --- Récurrents : "Arrêter", "Masquer", clic ailleurs = modifier
$("#subsList").addEventListener("click", (e) => {
  if (e.target.dataset.stop) return stopRecurring(e.target.dataset.stop);
  if (e.target.dataset.hide) return toggleHidden(e.target.dataset.hide);
  const li = e.target.closest(".sub");
  if (li) openForm(li.dataset.id);
});

// --- Graphique : info-bulle au survol
$("#lineChart").addEventListener("mousemove", handleChartHover);
$("#lineChart").addEventListener("mouseleave", () => $("#tooltip").classList.remove("show"));

// --- Objectifs
$("#addGoalBtn").onclick = () => openGoalForm();
$("#goalForm").addEventListener("submit", submitGoal);
$("#goalsList").addEventListener("click", (e) => {
  if (e.target.dataset.deposit) return depositGoal(e.target.dataset.deposit);
  const li = e.target.closest(".goal");
  if (li) openGoalForm(li.dataset.goal);
});
$("#emojiPick").addEventListener("click", (e) => {
  if (!e.target.dataset.emoji) return;
  goalEmoji = e.target.dataset.emoji;
  $("#emojiPick").querySelectorAll("button").forEach((b) => b.classList.toggle("active", b === e.target));
});
$("#goalDelete").onclick = () => {
  goals = goals.filter((g) => g.id !== editingGoal);
  save();
  closeForm();
  renderGoals();
  toast("Objectif supprimé");
};

// --- Simulateur : on recalcule à chaque changement
$("#simMonthly").addEventListener("input", (e) => {
  e.target.dataset.touched = "1"; // l'utilisateur a choisi sa valeur, on ne la remplace plus
  renderSimulator(false);
});
$("#simRate").addEventListener("input", () => renderSimulator(false));
$("#simYears").addEventListener("input", () => renderSimulator(false));

// le graphique du simulateur s'anime quand on arrive dessus en scrollant
new IntersectionObserver((entries, observer) => {
  if (entries[0].isIntersecting) {
    renderSimulator(true);
    observer.disconnect();
  }
}, { threshold: 0.3 }).observe($(".sim-card"));

// --- Réglages, export / import
$("#settingsForm").addEventListener("submit", submitSettings);

$("#exportBtn").onclick = () => {
  const blob = new Blob([JSON.stringify(backupData(), null, 2)], { type: "application/json" });
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob);
  a.download = `financity-${toISO(new Date())}.json`;
  a.click();
  URL.revokeObjectURL(a.href);
  toast("Sauvegarde téléchargée ✓");
};

$("#importBtn").onclick = () => $("#importInput").click();
$("#importInput").addEventListener("change", (e) => {
  const file = e.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = () => {
    try {
      applyBackup(JSON.parse(reader.result));
      toast("Sauvegarde importée ✓");
    } catch {
      toast("Fichier invalide ✕");
    }
  };
  reader.readAsText(file);
  e.target.value = "";
});

$("#resetBtn").onclick = () => {
  if (!confirm("Effacer toutes les opérations et les objectifs ? (pense à exporter avant)")) return;
  const before = { transactions, goals };
  transactions = [];
  goals = [];
  render();
  // on attend 6 s avant d'envoyer la suppression à la base : "Annuler" remet tout
  clearTimeout(syncTimer);
  syncTimer = setTimeout(sync, 6000);
  unsaved = true;
  toast("Tout a été effacé", () => {
    clearTimeout(syncTimer);
    transactions = before.transactions;
    goals = before.goals;
    unsaved = false;
    render();
  }, "Annuler", 6000);
};

// --- Clavier : ← → pour changer de période, N = nouvelle opération, Échap pour fermer
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") closeForm();
  if (e.metaKey || e.ctrlKey || e.altKey) return; // Cmd + N, Ctrl + flèche... restent au navigateur
  if (["INPUT", "TEXTAREA", "SELECT"].includes(e.target.tagName) || document.querySelector(".backdrop.open")) return;
  if (e.key === "ArrowLeft") $("#prevBtn").click();
  if (e.key === "ArrowRight") $("#nextBtn").click();
  if (e.key === "n" || e.key === "N") { e.preventDefault(); openForm(); }
});

// --- Effets visuels
// Logo : une animation CSS terminée ne se rejoue pas toute seule,
// donc au survol on l'enlève puis on la remet.
$(".brand").addEventListener("mouseenter", () => {
  document.querySelectorAll(".logo .bld, .logo .sun").forEach((el) => {
    el.style.animation = "none";
    el.getBoundingClientRect(); // force le navigateur à appliquer le "none"
    el.style.animation = "";
  });
});

// lumière qui suit la souris sur les cartes (variables CSS --mx / --my)
// (une seule mise à jour par image : avant, chaque mouvement redessinait la carte en verre)
let lightEvent = null;
document.addEventListener("pointermove", (e) => {
  if (e.pointerType !== "mouse") return; // au doigt, pas de lumière
  if (!lightEvent) requestAnimationFrame(moveLight);
  lightEvent = e;
}, { passive: true });
function moveLight() {
  const e = lightEvent;
  lightEvent = null;
  const card = e.target.closest && e.target.closest(".card");
  if (!card) return;
  const r = card.getBoundingClientRect();
  card.style.setProperty("--mx", `${Math.round(e.clientX - r.left)}px`);
  card.style.setProperty("--my", `${Math.round(e.clientY - r.top)}px`);
}

// on redessine les graphiques quand la fenêtre change de taille
let resizeTimer;
window.addEventListener("resize", () => {
  clearTimeout(resizeTimer);
  resizeTimer = setTimeout(() => {
    render(false);
    movePill($("#viewSwitch"));
  }, 150);
});


// Fermeture / changement d'onglet : on envoie tout de suite ce qui reste
window.addEventListener("pagehide", () => { if (unsaved) sync(true); });
document.addEventListener("visibilitychange", () => { if (document.hidden && unsaved) sync(true); });
// hors connexion avec des modifications non envoyées : le navigateur prévient avant de fermer
window.addEventListener("beforeunload", (e) => { if (unsaved && !navigator.onLine) { e.preventDefault(); e.returnValue = ""; } });

/* ---------- Démarrage ---------- */

// thème et mode discret : déjà posés par index.php à partir des cookies
applyTheme(document.documentElement.dataset.theme);
document.querySelectorAll("#viewSwitch button").forEach((b) => b.classList.toggle("active", b.dataset.view === state.view));
movePill($("#viewSwitch"));
applyPrivacy(document.body.classList.contains("privacy"));
render();
