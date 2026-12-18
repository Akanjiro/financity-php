/* =========================================================
   Financity — pwa.js (depuis la v1.4.0)
   Enregistre sw.js : Financity devient installable comme une appli
   et ses fichiers (CSS, JS, icônes) restent sur l'appareil.
   Chargé sur toutes les pages (tableau de bord et autres).
   ========================================================= */

if ("serviceWorker" in navigator && document.currentScript) {
  // sw.js est à la racine du site, deux dossiers au-dessus de ce fichier (assets/js/)
  const swUrl = new URL("../../sw.js", document.currentScript.src);
  window.addEventListener("load", () => {
    navigator.serviceWorker.register(swUrl).catch(() => {}); // pas grave si refusé (navigation privée...)
  });
}
