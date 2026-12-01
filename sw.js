/* Rehohub service worker: lets the site be added to the home screen and open like an app.
   Pages and files always come from the network first, so people get the latest version; a saved copy is only
   used when the phone is offline (then the offline page shows if there is none). Account, payment and other
   server requests (api/) are never stored. */
const VERSION = "rh-v1";
const SHELL = ["offline.html", "assets/img/app/icon-192.png", "assets/img/favicon.svg"];

self.addEventListener("install", (e) => {
  e.waitUntil(
    caches
      .open(VERSION)
      .then((c) => c.addAll(SHELL))
      .then(() => self.skipWaiting()),
  );
});

self.addEventListener("activate", (e) => {
  e.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim()),
  );
});

self.addEventListener("fetch", (e) => {
  const req = e.request;
  if (req.method !== "GET") return;
  const url = new URL(req.url);
  const root = new URL("./", self.registration.scope);
  if (url.origin !== location.origin || !url.href.startsWith(root.href)) return;
  if (url.pathname.startsWith(new URL("api/", root).pathname)) return; // never stored
  const isPage = req.mode === "navigate";
  if (!isPage && !/\.(css|js|svg|png|jpe?g|webp|woff2?|json)$/i.test(url.pathname)) return;
  e.respondWith(
    fetch(req)
      .then((res) => {
        if (res.ok && res.type === "basic") {
          const copy = res.clone();
          caches.open(VERSION).then((c) => c.put(req, copy));
        }
        return res;
      })
      .catch(() =>
        caches
          .match(req, { ignoreSearch: isPage })
          .then((hit) => hit || (isPage ? caches.match(new URL("offline.html", root).href) : Response.error())),
      ),
  );
});
