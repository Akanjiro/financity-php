/* =========================================================
   Financity — app.js
   Petit JavaScript fait maison (aucune librairie).
   Le site marche aussi sans : tout passe par des formulaires PHP.
   ========================================================= */

// Demande une confirmation avant les suppressions (formulaires avec data-confirm)
document.querySelectorAll("form[data-confirm]").forEach(form => {
  form.addEventListener("submit", e => {
    if (!confirm(form.dataset.confirm)) e.preventDefault();
  });
});

// Lumière qui suit la souris sur les cartes (une seule mise à jour par image)
let lightEvent = null;
document.addEventListener("pointermove", e => {
  if (e.pointerType !== "mouse") return;
  if (!lightEvent) requestAnimationFrame(() => {
    const ev = lightEvent;
    lightEvent = null;
    const card = ev.target.closest && ev.target.closest(".card");
    if (!card) return;
    const r = card.getBoundingClientRect();
    card.style.setProperty("--mx", `${Math.round(ev.clientX - r.left)}px`);
    card.style.setProperty("--my", `${Math.round(ev.clientY - r.top)}px`);
  });
  lightEvent = e;
}, { passive: true });

// Les messages de confirmation disparaissent tout seuls
document.querySelectorAll(".flash:not(.error)").forEach(el => {
  setTimeout(() => {
    el.style.transition = "opacity .5s";
    el.style.opacity = "0";
    setTimeout(() => el.remove(), 500);
  }, 4000);
});

// Formulaires data-autosubmit (aperçu de l'import) : un réglage changé = aperçu mis à jour
document.querySelectorAll("form[data-autosubmit]").forEach(form => {
  form.addEventListener("change", e => {
    if (e.target.matches("select, input[type=checkbox]:not([name=duplicates])")) {
      form.classList.add("loading");
      form.submit(); // sans bouton : le PHP comprend "actualiser l'aperçu"
    }
  });
});
