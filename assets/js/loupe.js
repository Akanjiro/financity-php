/* =========================================================
   Financity — loupe.js
   La bulle de verre façon iOS ("liquid glass").

   Comment s'en servir ?
   - Barres de boutons (Jour / Mois / Année, Dépense / Revenu,
     boutons ronds en haut) : appuie et maintiens -> la bulle apparaît.
   - Cartes Solde / Revenus / Dépenses / Investi : appuie et maintiens
     un court instant (0,25 s) -> la bulle apparaît autour de la carte.
   - Catégories et étiquettes de la fenêtre d'ajout, emojis de la fenêtre
     objectif : appuie puis glisse, relâche pour choisir.
   - Objectifs et récurrents : appui long, comme les opérations.
   - Opérations : filtres (Tout, Revenus...) comme la barre du haut ;
     lignes d'opérations avec un appui long, comme les cartes.
   - Fais glisser : la bulle passe d'un bouton (ou d'une carte) à l'autre.
   - Relâche : ce qui est sous la bulle est activé.
     (Si tu relâches loin de la barre / des cartes, rien n'est activé.)

   Pour ajouter la bulle à un autre groupe, ajoute une ligne dans GROUPS.

   Comment le verre déforme ce qu'il y a derrière ?
   On dessine une "carte de déformation" dans un petit canvas
   (chaque pixel dit "va chercher l'image un peu à côté"),
   puis un filtre SVG (feDisplacementMap) l'applique à l'arrière-plan
   de la bulle (backdrop-filter). Ça marche dans Chrome / Arc / Edge /
   Brave et Chrome sur Android. Dans Safari, la bulle reste en verre
   flou, sans la déformation.
   ========================================================= */

(function () {
  // group = la zone, items = ce qu'on peut choisir dedans,
  // hold = temps d'appui avant que la bulle apparaisse (ms),
  // radius = arrondi de la bulle (null = forme de pilule), pad = combien elle dépasse
  const GROUPS = [
    { group: "#viewSwitch",  items: "button", hold: 0,   radius: null, padX: 10, padY: 8 },
    { group: "#typeSwitch",  items: "button", hold: 0,   radius: null, padX: 10, padY: 8 },
    { group: ".top-actions", items: "button", hold: 0,   radius: null, padX: 8,  padY: 8 },
    { group: "#bottomNav",   items: "button, a", hold: 0, radius: null, padX: 8, padY: 6 },
    { group: ".kpis",        items: ".kpi",   hold: 250, radius: 28,   padX: 6,  padY: 6, cards: true },
    // Opérations : les filtres (Tout, Revenus, Dépenses...) -> la bulle glisse de gauche à droite.
    // Au doigt on attend un appui long, pour pouvoir faire défiler les filtres normalement.
    { group: "#filterChips", items: ".chip",  hold: 0, holdTouch: 250, radius: null, padX: 8, padY: 6, touchAction: "pan-x" },
    // Opérations : les lignes (mannettes, Salaire...) -> appui long, puis on glisse de ligne en ligne
    { group: "#txList",      items: ".tx",    hold: 250, radius: 18,   padX: 4,  padY: 3, cards: true },
    // Fenêtre d'ajout : les catégories -> appuie et glisse d'une catégorie à l'autre, relâche pour choisir.
    // Au doigt, un court appui d'abord, pour pouvoir faire défiler la fenêtre normalement.
    { group: "#catGrid",     items: ".cat-btn", hold: 0, holdTouch: 200, radius: 14, padX: 5, padY: 5, cards: true },
    // Fenêtre d'ajout : les étiquettes -> on glisse, relâcher allume / éteint celle sous la bulle
    { group: "#tagPick",     items: ".tag-chip", hold: 0, holdTouch: 200, radius: null, padX: 7, padY: 5, cards: true },
    // Fenêtre objectif : les emojis -> même principe que les catégories
    { group: "#emojiPick",   items: "button", hold: 0, holdTouch: 200, radius: 12, padX: 5, padY: 5, cards: true },
    // Objectifs et récurrents : appui long, puis on glisse de ligne en ligne (comme les opérations)
    { group: "#goalsList",   items: ".goal",  hold: 250, radius: 18,   padX: 4,  padY: 3, cards: true },
    { group: "#subsList",    items: ".sub",   hold: 250, radius: 16,   padX: 4,  padY: 3, cards: true },
    // Dossier « Outils » de la barre du haut : on glisse d'une appli à l'autre, relâcher l'ouvre
    { group: ".tools-grid",  items: ".tool-app", hold: 0, holdTouch: 150, radius: 20, padX: 4, padY: 4, cards: true },
    // Weather report : le type de problème (Bug, Affichage...) et les filtres de l'admin
    { group: ".kind-pick",   items: ".chip",  hold: 0, holdTouch: 200, radius: null, padX: 8, padY: 6, cards: true },
    { group: ".report-filters", items: ".chip", hold: 0, holdTouch: 250, radius: null, padX: 8, padY: 6, touchAction: "pan-x" },
  ];
  const ZOOM = 1.10;        // léger grossissement au centre de la bulle
  const CANCEL_DIST = 60;   // relâcher à plus de 60 px de la zone = annuler

  const ua = navigator.userAgent;
  const canRefract = /Chrome|Chromium|Edg\//.test(ua) && !/Firefox/.test(ua);

  // ---------- La bulle (un seul élément, réutilisé) ----------
  const bubble = document.createElement("div");
  bubble.className = "glass-bubble";
  bubble.setAttribute("aria-hidden", "true");
  document.body.appendChild(bubble);

  // ---------- Carte de déformation (rectangle aux coins arrondis) ----------
  const svgHolder = document.createElement("div");
  svgHolder.style.cssText = "position:absolute;width:0;height:0;overflow:hidden";
  document.body.appendChild(svgHolder);
  const filters = {};

  function filterFor(W, H, radius) {
    W = Math.round(W); H = Math.round(H);
    const rr = Math.min(radius, H / 2, W / 2);
    const id = `bulle-${W}x${H}r${Math.round(rr)}`;
    if (filters[id]) return id;

    const hx = W / 2 - rr, hy = H / 2 - rr;   // le "cœur" du rectangle (sans les arrondis)
    const k = 1 - 1 / ZOOM;
    const edgeMax = rr * 0.45;                // force de la déformation sur le bord
    const scale = (Math.max(W, H) / 2) * k * 2 + edgeMax * 2 + 2;

    const canvas = document.createElement("canvas");
    canvas.width = W; canvas.height = H;
    const ctx = canvas.getContext("2d");
    const img = ctx.createImageData(W, H);

    for (let y = 0; y < H; y++) {
      for (let x = 0; x < W; x++) {
        const px = x + 0.5 - W / 2, py = y + 0.5 - H / 2;
        // point le plus proche dans le "cœur"
        const cx = Math.max(-hx, Math.min(hx, px));
        const cy = Math.max(-hy, Math.min(hy, py));
        const ox = px - cx, oy = py - cy;
        const dist = Math.hypot(ox, oy);      // 0 au milieu, rr sur le bord
        // 1) grossissement : on va chercher l'image plus près du centre
        let sx = -px * k, sy = -py * k;
        // 2) bord : la tranche du verre "aspire" l'image de l'extérieur
        if (dist > rr * 0.55 && dist <= rr) {
          const t = (dist - rr * 0.55) / (rr * 0.45);
          const e = t * t * edgeMax;
          sx += (ox / dist) * e; sy += (oy / dist) * e;
        }
        if (dist > rr) { sx = 0; sy = 0; }
        const i = (y * W + x) * 4;
        img.data[i]     = 128 + (sx / scale) * 255;
        img.data[i + 1] = 128 + (sy / scale) * 255;
        img.data[i + 2] = 128;
        img.data[i + 3] = 255;
      }
    }
    ctx.putImageData(img, 0, 0);

    svgHolder.insertAdjacentHTML("beforeend", `
      <svg xmlns="http://www.w3.org/2000/svg" width="0" height="0">
        <filter id="${id}" x="0" y="0" width="${W}" height="${H}"
                filterUnits="userSpaceOnUse" primitiveUnits="userSpaceOnUse"
                color-interpolation-filters="sRGB">
          <feImage href="${canvas.toDataURL()}" x="0" y="0" width="${W}" height="${H}"
                   preserveAspectRatio="none" result="carte"/>
          <feDisplacementMap in="SourceGraphic" in2="carte" scale="${scale.toFixed(2)}"
                             xChannelSelector="R" yChannelSelector="G"/>
        </filter>
      </svg>`);
    filters[id] = true;
    return id;
  }

  // ---------- État ----------
  let drag = null;      // glisser en cours (null = rien)
  let fade = null;      // disparition de la bulle en cours
  let pending = null;   // appui en attente (pour les cartes : on attend 0,25 s)

  const center = (el) => {
    const r = el.getBoundingClientRect();
    return { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height };
  };
  const itemsOf = (group, cfg) =>
    [...group.querySelectorAll(cfg.items)].filter((b) => !b.classList.contains("seg-pill") && b.offsetParent);

  // l'élément le plus proche du point (x, y)
  function nearest(items, x, y) {
    let best = items[0], bestD = Infinity;
    for (const el of items) {
      const c = center(el);
      const d = Math.hypot(x - c.x, y - c.y);
      if (d < bestD) { bestD = d; best = el; }
    }
    return best;
  }

  function setHover(el) {
    if (drag.hover === el) return;
    if (drag.hover) drag.hover.classList.remove("glide-hover");
    drag.hover = el;
    el.classList.add("glide-hover");
    const c = center(el);
    drag.tw = c.w + drag.cfg.padX * 2;
    drag.th = c.h + drag.cfg.padY * 2;
    if (drag.moved && navigator.vibrate && navigator.userActivation && navigator.userActivation.hasBeenActive) {
      navigator.vibrate(5); // petit "tic" sur téléphone
    }
  }

  // ---------- Début : appui ----------
  function onDown(e, group, cfg) {
    if (e.button !== 0 || (drag && !drag.ending) || pending) return;
    const el = e.target.closest(cfg.items);
    if (!el || !group.contains(el) || el.classList.contains("seg-pill")) return;

    const hold = e.pointerType === "mouse" ? cfg.hold : (cfg.holdTouch ?? cfg.hold);
    if (hold > 0) {
      // cartes : on attend un appui long, sinon c'est un clic normal (ou un défilement)
      pending = {
        x: e.clientX, y: e.clientY, pointerId: e.pointerId,
        timer: setTimeout(() => { const p = pending; pending = null; start(p.ev, group, cfg, el, true); }, hold),
        ev: e,
      };
    } else {
      start(e, group, cfg, el);
    }
  }

  function start(e, group, cfg, el, held = false) {
    if (fade) { fade.cancel(); fade = null; }   // nouvelle bulle pendant que l'ancienne s'efface
    const c = center(el);
    drag = {
      group, cfg, pointerId: e.pointerId, items: itemsOf(group, cfg),
      startX: e.clientX, startY: e.clientY, moved: false, hover: null,
      x: c.x, y: c.y, tx: c.x, ty: c.y,                  // position actuelle / visée
      w: c.w + cfg.padX * 2, h: c.h + cfg.padY * 2,      // taille actuelle
      tw: 0, th: 0,                                      // taille visée
      stretch: 0, ending: false,
    };
    setHover(el);
    try { group.setPointerCapture(e.pointerId); } catch (err) { /* rien */ }
    bubble.style.borderRadius = cfg.radius ? cfg.radius + 6 + "px" : "999px";
    lastFilter = "";
    if (!looping) { looping = true; requestAnimationFrame(loop); }
    // Un simple clic ne fait pas apparaître la bulle : elle vient seulement
    // si on glisse, ou si on garde le bouton appuyé un petit moment (0,15 s).
    const me = drag;
    if (held) reveal();                                 // appui long déjà attendu (cartes)
    else drag.revealTimer = setTimeout(() => { if (drag === me && !me.ending) reveal(); }, 150);
  }

  function reveal() {
    if (!drag || drag.visible) return;
    drag.visible = true;
    clearTimeout(drag.revealTimer);
    drag.group.classList.add("gliding");
    bubble.classList.remove("leave");
    bubble.classList.add("show");
  }

  // ---------- Pendant : on glisse ----------
  function onMove(e) {
    if (pending && e.pointerId === pending.pointerId) {
      // on a bougé avant la fin de l'appui long : c'est un défilement, pas une bulle
      if (Math.hypot(e.clientX - pending.x, e.clientY - pending.y) > 8) cancelPending();
      else pending.ev = e;
      return;
    }
    if (!drag || drag.ending || e.pointerId !== drag.pointerId) return;
    if (Math.hypot(e.clientX - drag.startX, e.clientY - drag.startY) > 4) { drag.moved = true; reveal(); }

    const g = drag.group.getBoundingClientRect();
    if (drag.cfg.cards) {
      // cartes : la bulle suit le doigt partout dans la zone des cartes
      drag.tx = Math.max(g.left, Math.min(g.right, e.clientX));
      drag.ty = Math.max(g.top, Math.min(g.bottom, e.clientY));
      setHover(nearest(drag.items, drag.tx, drag.ty));
      // la bulle reste "accrochée" à la carte mais se laisse tirer vers le doigt
      const c = center(drag.hover);
      drag.tx = c.x + (drag.tx - c.x) * 0.25;
      drag.ty = c.y + (drag.ty - c.y) * 0.25;
    } else {
      // barres : la bulle glisse de gauche à droite, avec un petit jeu vertical
      drag.tx = Math.max(g.left, Math.min(g.right, e.clientX));
      const cy = g.top + g.height / 2;
      drag.ty = cy + Math.max(-10, Math.min(10, (e.clientY - cy) * 0.25));
      setHover(nearest(drag.items, drag.tx, cy));
    }
  }

  // ---------- Fin : on relâche (ou le navigateur annule) ----------
  function finish(e, activate) {
    if (pending && (!e || e.pointerId === pending.pointerId)) cancelPending();
    if (!drag || drag.ending) return;
    if (e && e.pointerId !== undefined && e.pointerId !== drag.pointerId) return;

    const { group, hover } = drag;
    drag.ending = true;

    // relâché trop loin de la zone ? -> on annule
    if (activate && e) {
      const g = group.getBoundingClientRect();
      const dx = Math.max(g.left - e.clientX, 0, e.clientX - g.right);
      const dy = Math.max(g.top - e.clientY, 0, e.clientY - g.bottom);
      if (Math.hypot(dx, dy) > CANCEL_DIST) activate = false;
    }

    hover.classList.remove("glide-hover");
    group.classList.remove("gliding");
    try { group.releasePointerCapture(drag.pointerId); } catch (err) { /* rien */ }

    clearTimeout(drag.revealTimer);
    if (!drag.visible) {
      // simple clic : la bulle n'était pas sortie, rien à effacer
      drag = null;
      ignoreNextClick(group);
      if (activate) hover.click();
      return;
    }

    // la bulle se pose sur l'élément choisi et disparaît tout de suite (0,15 s)
    const c = center(hover);
    drag.tx = c.x; drag.ty = c.y;
    bubble.getAnimations().forEach((a) => a.cancel()); // coupe l'animation d'apparition
    const from = getComputedStyle(bubble).opacity;
    fade = bubble.animate([{ opacity: from }, { opacity: 0 }], { duration: 150, easing: "ease-out", fill: "forwards" });
    const me = drag, myFade = fade;
    myFade.onfinish = () => {
      if (drag === me) drag = null;
      if (fade === myFade) { bubble.classList.remove("show", "leave"); fade.cancel(); fade = null; }
    };

    // le navigateur envoie aussi un "click" tout seul : on l'ignore, on clique nous-mêmes
    ignoreNextClick(group);
    if (activate) hover.click();
  }

  function cancelPending() {
    if (!pending) return;
    clearTimeout(pending.timer);
    pending = null;
  }

  function ignoreNextClick(group) {
    const stop = (ev) => { if (ev.isTrusted) { ev.stopPropagation(); ev.preventDefault(); } };
    group.addEventListener("click", stop, true);
    setTimeout(() => group.removeEventListener("click", stop, true), 0);
  }

  // ---------- Animation (60 images / seconde) ----------
  let lastFilter = "";
  let looping = false;
  function loop() {
    if (!drag) { looping = false; return; }
    const px = drag.x, py = drag.y;
    drag.x += (drag.tx - drag.x) * 0.25;
    drag.y += (drag.ty - drag.y) * 0.25;
    drag.w += (drag.tw - drag.w) * 0.25;
    drag.h += (drag.th - drag.h) * 0.25;
    // plus ça va vite, plus la bulle s'étire (effet liquide)
    const vx = Math.abs(drag.x - px), vy = Math.abs(drag.y - py);
    const v = Math.min(Math.hypot(vx, vy) / 30, 0.15);
    drag.stretch += (v - drag.stretch) * 0.3;
    const horiz = vx >= vy;
    const sx = horiz ? 1 + drag.stretch : 1 - drag.stretch * 0.5;
    const sy = horiz ? 1 - drag.stretch * 0.5 : 1 + drag.stretch;

    const W = Math.round(drag.w / 2) * 2, H = Math.round(drag.h / 2) * 2;
    bubble.style.width = W + "px";
    bubble.style.height = H + "px";
    bubble.style.transform = `translate(${drag.x - W / 2}px, ${drag.y - H / 2}px) scale(${sx}, ${sy})`;

    if (canRefract) {
      const radius = drag.cfg.radius ? drag.cfg.radius + 6 : H / 2;
      const key = `${W}x${H}r${radius}`;
      if (key !== lastFilter) {
        lastFilter = key;
        // pendant que la taille change beaucoup, on évite de fabriquer 50 cartes : on arrondit
        bubble.style.backdropFilter = `url(#${filterFor(W, H, radius)}) saturate(160%) brightness(1.08)`;
      }
    }
    requestAnimationFrame(loop);
  }

  // ---------- Branchement sur chaque groupe ----------
  function attach(group, cfg) {
    if (group.dataset.glide) return;
    group.dataset.glide = "1";
    // barres : le doigt ne fait jamais défiler la page ;
    // cartes : on peut défiler normalement, sauf pendant la bulle (voir touchmove)
    group.style.touchAction = cfg.touchAction || (cfg.cards ? "pan-y" : "none");
    group.addEventListener("pointerdown", (e) => onDown(e, group, cfg));
    group.addEventListener("pointermove", onMove);
    group.addEventListener("lostpointercapture", (e) => finish(e, false));
    group.addEventListener("contextmenu", (e) => { if (drag || pending) e.preventDefault(); });
    group.addEventListener("touchmove", (e) => { if (drag && e.cancelable) e.preventDefault(); }, { passive: false });
    group.addEventListener("dragstart", (e) => e.preventDefault()); // pas de "glisser une image"
  }
  GROUPS.forEach((cfg) => document.querySelectorAll(cfg.group).forEach((g) => attach(g, cfg)));

  // Filets de sécurité : la bulle disparaît TOUJOURS
  window.addEventListener("pointermove", onMove);                    // si la souris sort de la zone
  window.addEventListener("pointerup", (e) => finish(e, true));      // relâché n'importe où
  window.addEventListener("pointercancel", (e) => finish(e, false)); // le navigateur annule
  window.addEventListener("blur", () => finish(null, false));        // on change de fenêtre / d'onglet
  document.addEventListener("visibilitychange", () => { if (document.hidden) finish(null, false); });
  document.documentElement.addEventListener("mouseleave", () => finish(null, false)); // souris hors de la page
  window.addEventListener("scroll", () => cancelPending(), { passive: true });
})();
