/* =========================================================
   Financity — outils.js
   Dossier « Outils » de la barre du haut : le bouton ouvre un
   petit panneau en verre (comme un dossier d'applis sur téléphone)
   qui sort du bouton en grandissant. Fait main, sans librairie.
   ========================================================= */

(function () {
  const btn = document.getElementById("toolsBtn");
  const panel = document.getElementById("toolsPanel");
  if (!btn || !panel) return;

  // place le panneau sous le bouton, sans sortir de l'écran
  function place() {
    const r = btn.getBoundingClientRect();
    const w = panel.offsetWidth;
    const left = Math.max(12, Math.min(r.right - w, window.innerWidth - w - 12));
    panel.style.top = `${Math.round(r.bottom + 12)}px`;
    panel.style.left = `${Math.round(left)}px`;
    // le panneau "sort" du bouton : l'animation part de là
    panel.style.transformOrigin = `${Math.round(r.left + r.width / 2 - left)}px -12px`;
  }

  function open() {
    panel.hidden = false;
    panel.classList.remove("closing");
    place();
    void panel.offsetWidth; // relance l'animation
    panel.classList.add("open");
    btn.setAttribute("aria-expanded", "true");
    btn.classList.add("active");
  }

  function close() {
    if (panel.hidden) return;
    panel.classList.remove("open");
    panel.classList.add("closing");
    btn.setAttribute("aria-expanded", "false");
    btn.classList.remove("active");
    setTimeout(() => {
      if (panel.classList.contains("closing")) panel.hidden = true;
    }, 220);
  }

  btn.addEventListener("click", (e) => {
    e.stopPropagation();
    panel.hidden || !panel.classList.contains("open") ? open() : close();
  });
  // clic ailleurs, touche Échap, défilement ou redimensionnement : on referme
  document.addEventListener("pointerdown", (e) => {
    if (!panel.hidden && !panel.contains(e.target) && !btn.contains(e.target)) close();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") close();
  });
  window.addEventListener("resize", close);
  window.addEventListener("scroll", () => { if (!panel.hidden) place(); }, { passive: true });
})();
