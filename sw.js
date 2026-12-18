/* =========================================================
   Financity — sw.js (« service worker », depuis la v1.4.0)
   Un petit programme que le navigateur garde de côté :
   - il permet d'INSTALLER Financity comme une appli
     (écran d'accueil du téléphone, Dock du Mac) ;
   - il garde le CSS, le JavaScript et les icônes sur l'appareil :
     les pages s'ouvrent plus vite, sans les retélécharger.
   Les pages et api.php passent TOUJOURS par le serveur :
   tes données ne sont jamais gardées par ce fichier.
   Chaque fichier est appelé avec ?v=numéro de version : après une
   mise à jour, le nouveau est téléchargé et l'ancien effacé.
   ========================================================= */

const CACHE = "financity-fichiers";

self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (event) => event.waitUntil(self.clients.claim()));

self.addEventListener("fetch", (event) => {
  const url = new URL(event.request.url);
  // seulement les fichiers du dossier assets/ de ce site (jamais les pages, jamais les données)
  if (event.request.method !== "GET" || url.origin !== location.origin || !url.pathname.includes("/assets/")) return;

  event.respondWith(caches.open(CACHE).then(async (cache) => {
    const saved = await cache.match(event.request);
    if (saved) return saved;
    const response = await fetch(event.request);
    if (response.ok) {
      // l'ancienne version du même fichier (autre ?v=) ne sert plus
      for (const old of await cache.keys()) {
        const u = new URL(old.url);
        if (u.pathname === url.pathname && u.search !== url.search) cache.delete(old);
      }
      cache.put(event.request, response.clone());
    }
    return response;
  }));
});
