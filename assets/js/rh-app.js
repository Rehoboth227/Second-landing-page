/* Rehohub as a home-screen app (every page loads this).
   - Registers the service worker (sw.js) so the site can be installed and opened like an app.
   - Remembers the last page on this phone (in this browser only) so tapping the home-screen icon opens it again.
   - Suggests adding Rehohub to the home screen: the browser's own Install prompt on Android and desktop Chrome or
     Edge, and short instructions on iPhone and iPad (Safari has no prompt). "Not now" hides it for 14 days. */
(() => {
  "use strict";
  const me = document.currentScript && document.currentScript.src;
  if (!me) return;
  const ROOT = new URL("../../", me).href; // this script is in assets/js/
  const store = {
    get(k) {
      try {
        return localStorage.getItem(k);
      } catch (e) {
        return null;
      }
    },
    set(k, v) {
      try {
        localStorage.setItem(k, v);
      } catch (e) {
        /* private mode: nothing to remember */
      }
    },
  };
  const standalone =
    (window.matchMedia && matchMedia("(display-mode: standalone)").matches) || navigator.standalone === true;

  // ---------------------------------------------------------------- open where you left off
  const here = new URL(location.href);
  const opened = here.searchParams.get("source") === "app";
  if (opened) {
    try {
      const last = JSON.parse(store.get("rh-last") || "null");
      if (last && last.url && last.url.startsWith(ROOT) && Date.now() - last.at < 60 * 86400e3 && last.url !== ROOT) {
        location.replace(last.url);
        return;
      }
    } catch (e) {
      /* fall through to the home page */
    }
    here.searchParams.delete("source");
    history.replaceState(null, "", here.pathname + here.search + here.hash);
  }
  // Pages not worth reopening: sign-in steps, one-time links and payment returns.
  const skip = /\/account\/(login|register|verify|reset|forgot|invite|setup)\.html$|offline\.html$/;
  const remember = () => {
    const u = new URL(location.href);
    if (!u.href.startsWith(ROOT) || skip.test(u.pathname) || /token=|code=/.test(u.hash + u.search)) return;
    u.searchParams.delete("pay");
    u.searchParams.delete("source");
    store.set("rh-last", JSON.stringify({ url: u.href, at: Date.now() }));
  };
  remember();
  addEventListener("hashchange", remember); // the product apps move between screens with #/...
  addEventListener("pagehide", remember);

  // ---------------------------------------------------------------- service worker
  if ("serviceWorker" in navigator && location.protocol !== "file:") {
    addEventListener("load", () => navigator.serviceWorker.register(ROOT + "sw.js", { scope: ROOT }).catch(() => {}));
  }

  // ---------------------------------------------------------------- "Add to home screen"
  if (standalone) return;
  const later = Number(store.get("rh-install-later") || 0);
  if (Date.now() - later < 14 * 86400e3) return;
  const ua = navigator.userAgent;
  const iOS = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  const iOSSafari = iOS && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS|GSA|FBAN|FBAV|Instagram/.test(ua);
  let deferred = null;

  function banner(body, action) {
    if (document.getElementById("rh-install")) return;
    const el = document.createElement("div");
    el.id = "rh-install";
    el.setAttribute("role", "dialog");
    el.setAttribute("aria-label", "Add Rehohub to your home screen");
    el.style.cssText =
      "position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom,0px));z-index:9000;max-width:440px;margin:0 auto;" +
      "display:grid;grid-template-columns:48px 1fr;gap:12px;align-items:center;padding:14px;border-radius:16px;background:#fff;color:#0b1b36;" +
      "box-shadow:0 18px 50px -12px rgba(7,26,61,.45);font:14px/1.45 Outfit,Poppins,system-ui,sans-serif";
    el.innerHTML =
      `<img src="${ROOT}assets/img/app/icon-192.png" width="48" height="48" alt="" style="border-radius:12px">` +
      `<div><b style="display:block;font-size:15px">Add Rehohub to your home screen</b><span style="color:#475569">${body}</span></div>` +
      `<div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end">` +
      `<button type="button" data-later style="min-height:40px;padding:0 14px;border-radius:10px;border:1.5px solid #e2e8f0;background:#fff;color:#33415c;font:inherit;font-weight:600;cursor:pointer">Not now</button>` +
      (action
        ? `<button type="button" data-add style="min-height:40px;padding:0 16px;border-radius:10px;border:0;background:#1760BA;color:#fff;font:inherit;font-weight:700;cursor:pointer">Add</button>`
        : "") +
      `</div>`;
    document.body.appendChild(el);
    el.querySelector("[data-later]").onclick = () => {
      store.set("rh-install-later", String(Date.now()));
      el.remove();
    };
    const add = el.querySelector("[data-add]");
    if (add)
      add.onclick = async () => {
        el.remove();
        if (!deferred) return;
        deferred.prompt();
        const r = await deferred.userChoice.catch(() => null);
        if (!r || r.outcome !== "accepted") store.set("rh-install-later", String(Date.now()));
        deferred = null;
      };
  }

  // Android, and Chrome or Edge on a computer: the browser can install it in one tap.
  addEventListener("beforeinstallprompt", (e) => {
    e.preventDefault();
    deferred = e;
    setTimeout(() => banner("It opens like an app, right where you left off.", true), 4000);
  });
  addEventListener("appinstalled", () => {
    const el = document.getElementById("rh-install");
    if (el) el.remove();
  });
  // iPhone and iPad: Safari has no install prompt, so show how.
  if (iOSSafari) {
    setTimeout(
      () =>
        banner(
          `Tap <b>Share</b> <svg width="14" height="16" viewBox="0 0 14 18" aria-label="Share" style="display:inline-block;vertical-align:-2px;margin:0 2px"><path d="M7 1v11M3 5l4-4 4 4" fill="none" stroke="#1760BA" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 8H2v9h10V8h-2" fill="none" stroke="#1760BA" stroke-width="1.8" stroke-linejoin="round"/></svg> in Safari, then <b>Add to Home Screen</b>.`,
          false,
        ),
      4000,
    );
  }
})();
