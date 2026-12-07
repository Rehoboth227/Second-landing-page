/* Rehohub accounts: browser client shared by the account pages and the product apps.
   On the website it only talks to this site's own /api/ (same origin). Inside Rehohub's phone apps
   (repo rehohub-apps), window.RH_APP = { api: "https://rehohub.com/api/", id: "com.rehohub.suite" } is set
   first: then it calls that address and carries the sign-in as a token (api/lib/app_clients.php), because
   apps can't use the website's cookie. The server decides who is signed in and what each person may do;
   this file just asks it and shows the right screen. */
(() => {
  "use strict";
  const script = document.currentScript;
  const ROOT = new URL("../../", script.src).href; // site root, works in a sub-folder too
  const APP = window.RH_APP && window.RH_APP.api && window.RH_APP.id ? window.RH_APP : null;
  const API = APP ? APP.api : ROOT + "api/";
  // The app's sign-in token (kept on the phone, in this app only).
  const tokenStore = {
    get() {
      try {
        return localStorage.getItem("rh-app-token") || "";
      } catch (e) {
        return "";
      }
    },
    set(v) {
      try {
        if (v) localStorage.setItem("rh-app-token", v);
      } catch (e) {
        /* nothing to keep */
      }
    },
  };
  /** Headers and options that make a request work from the app (nothing changes on the website). */
  function withApp(init) {
    if (!APP) return init;
    init.credentials = "omit";
    init.headers["X-Rehohub-App"] = APP.id;
    const t = tokenStore.get();
    if (t) {
      init.headers["Authorization"] = "Bearer " + t;
      init.headers["X-Rehohub-Token"] = t; // many hosts drop Authorization
    }
    return init;
  }
  const keepToken = (res) => APP && tokenStore.set(res.headers.get("X-Rehohub-Session"));
  const PRODUCT_NAME = { aipay: "AiPay", aimove: "AiMove", greenfed: "GreenFed", airise: "AiRise", rehohub: "Rehohub" };
  const ROLE_NAME = {
    customer: "Customer",
    rider: "Rider",
    merchant: "Merchant",
    employee: "Employee",
    trainer: "Trainer",
    influencer: "Influencer",
    employer: "Employer",
    admin: "Administrator",
  };
  // Role names as each product calls them
  const ROLE_LABEL = {
    "aipay:customer": "Shopper",
    "aipay:merchant": "Merchant",
    "aipay:influencer": "Influencer",
    "aimove:customer": "Customer",
    "aimove:rider": "Rider",
    "greenfed:customer": "Customer",
    "greenfed:employee": "Employee",
    "airise:customer": "Learner",
    "airise:trainer": "Trainer",
    "airise:employer": "Employer",
  };
  // Where each approved role opens
  const OPEN = {
    "aipay:customer": "products/aipay.html",
    "aipay:merchant": "products/aipay.html",
    "aipay:influencer": "products/aipay.html#/influencer",
    "aimove:customer": "products/aimove.html",
    "aimove:rider": "products/aimove.html",
    "aimove:admin": "products/aimove.html",
    "aipay:admin": "products/aipay.html",
    "greenfed:customer": "products/greenfed.html",
    "greenfed:employee": "products/greenfed.html",
    "greenfed:admin": "products/greenfed.html",
    "airise:customer": "products/airise/dashboard.html",
    "airise:trainer": "products/airise/trainer.html",
    "airise:employer": "products/airise/talent.html",
    "airise:admin": "products/airise/dashboard.html",
  };

  const esc = (v) =>
    String(v ?? "").replace(
      /[&<>"']/g,
      (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c],
    );
  let csrf = null;
  let current = null;

  class ApiError extends Error {
    constructor(message, code, fields, status) {
      super(message);
      this.code = code;
      this.fields = fields || {};
      this.status = status || 0;
    }
  }

  async function call(path, opts = {}, retry = true) {
    const method = opts.method || "GET";
    const init = { method, credentials: "same-origin", headers: { Accept: "application/json" }, cache: "no-store" };
    if (method === "POST") {
      if (!csrf) await session(true);
      init.headers["Content-Type"] = "application/json";
      init.headers["X-CSRF-Token"] = csrf || "";
      init.body = JSON.stringify(opts.body || {});
    }
    let res;
    try {
      res = await fetch(API + path, withApp(init));
    } catch (e) {
      throw new ApiError("We couldn't reach the server. Check your connection and try again.", "offline");
    }
    keepToken(res);
    let data;
    try {
      data = await res.json();
    } catch (e) {
      throw new ApiError(
        res.status === 404 || location.protocol === "file:"
          ? "Accounts work on the live website only (the account service is not installed here)."
          : [403, 406, 429, 503].includes(res.status)
            ? `The web host blocked this request before it reached Rehohub (error ${res.status}). Wait a minute and try again; if it keeps happening, ask the host to check its firewall (ModSecurity / Imunify360) for www.rehohub.com/api.`
            : `The server sent an unexpected response (error ${res.status}). Please try again; if it keeps happening, the details are in cPanel > Errors.`,
        "unavailable",
      );
    }
    if (data.csrf) csrf = data.csrf;
    // Google/Facebook sign-in finishes in the phone's browser, which can't hand it back to the app yet: hide it there.
    if (APP && data.sign_in_with) data.sign_in_with = {};
    if ("user" in data && "csrf" in data) current = data; // only real session replies (product states also have a "user")
    if (!res.ok || !data.ok) {
      if (data.error === "csrf" && retry) {
        await session(true);
        return call(path, opts, false);
      }
      throw new ApiError(data.message || "Something went wrong.", data.error, data.fields, res.status);
    }
    return data;
  }

  /** Sends raw bytes (a piece of a file) to an upload route; same session and CSRF checks as call(). */
  async function raw(path, blob, retry = true) {
    if (!csrf) await session(true);
    let res;
    try {
      res = await fetch(
        API + path,
        withApp({
          method: "POST",
          credentials: "same-origin",
          cache: "no-store",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/octet-stream",
            "X-CSRF-Token": csrf || "",
          },
          body: blob,
        }),
      );
      keepToken(res);
    } catch (e) {
      throw new ApiError("The upload was interrupted. Check your connection and try again.", "offline");
    }
    let data = {};
    try {
      data = await res.json();
    } catch (e) {
      throw new ApiError(
        res.status === 413 ? "That file is too large for the server." : "The server sent an unexpected response.",
        "unavailable",
      );
    }
    if (data.csrf) csrf = data.csrf;
    if (!res.ok || !data.ok) {
      if (data.error === "csrf" && retry) {
        await session(true);
        return raw(path, blob, false);
      }
      throw new ApiError(data.message || "Something went wrong.", data.error, data.fields, res.status);
    }
    return data;
  }

  async function session(force) {
    if (current && !force) return current;
    return call("session");
  }

  // In the apps, links to server files (pictures, lesson videos, documents) go to rehohub.com with the token,
  // because the phone's player can't send headers. Everything else is a page inside the app.
  const url = (path) => {
    if (!APP || !/^api\//.test(path)) return ROOT + path;
    const t = tokenStore.get();
    return (
      API +
      path.slice(4) +
      (path.includes("?") ? "&" : "?") +
      "rh_app_id=" +
      encodeURIComponent(APP.id) +
      (t ? "&rh_app=" + encodeURIComponent(t) : "")
    );
  };

  function here() {
    return location.pathname + location.search + location.hash;
  }

  function loginUrl(next) {
    return url("account/login.html?next=" + encodeURIComponent(next || here()));
  }

  /** Only allow redirects back into this same website. */
  function safeNext(next, fallback) {
    if (!next) return fallback;
    try {
      const u = new URL(next, location.href);
      if (u.origin === location.origin && !/^(javascript|data):/i.test(next)) return u.href;
    } catch (e) {}
    return fallback;
  }

  async function logout(to) {
    try {
      await call("auth/logout", { method: "POST" });
    } catch (e) {}
    location.href = to || url("account/login.html");
  }

  const memberships = (user, product) =>
    user ? user.memberships.filter((m) => !product || m.product === product) : [];
  const isAdminFor = (user, product) => !!user && (user.super_admin || (user.admin_products || []).includes(product));

  /** Roles this person may use in a product right now (approved only). Admins of the product get "admin". */
  function rolesIn(user, product) {
    const roles = memberships(user, product)
      .filter((m) => m.status === "approved")
      .map((m) => m.role);
    if (isAdminFor(user, product) && !roles.includes("admin")) roles.push("admin");
    return roles;
  }

  // ---------------------------------------------------------------- page guard for product apps
  function overlay(html) {
    let el = document.getElementById("rh-guard");
    if (!el) {
      el = document.createElement("div");
      el.id = "rh-guard";
      el.setAttribute("role", "dialog");
      el.setAttribute("aria-modal", "true");
      el.style.cssText =
        "position:fixed;inset:0;z-index:9999;display:grid;place-items:center;padding:20px;background:rgba(7,26,61,.6);backdrop-filter:blur(6px);font-family:Outfit,Poppins,system-ui,sans-serif";
      document.body.appendChild(el);
    }
    el.innerHTML = `<div style="background:#fff;color:#0b1b36;max-width:440px;width:100%;border-radius:18px;padding:26px;box-shadow:0 30px 80px -20px rgba(0,0,0,.5);display:grid;gap:14px;text-align:center">${html}</div>`;
    const f = el.querySelector("a,button");
    if (f) f.focus();
    return el;
  }
  const btn = (href, text, primary) =>
    `<a href="${esc(href)}" style="display:inline-flex;justify-content:center;align-items:center;min-height:46px;padding:0 18px;border-radius:12px;font-weight:700;text-decoration:none;${
      primary ? "background:#1760BA;color:#fff" : "border:1.5px solid #e2e8f0;color:#33415c"
    }">${text}</a>`;

  /**
   * Requires a signed-in person with an approved role in `product`.
   * roles: list of roles that may use the page. Resolves with { user, roles } when allowed.
   */
  async function guard(product, roles) {
    const name = PRODUCT_NAME[product];
    overlay(`<p style="margin:0">Checking your ${name} account…</p>`);
    let s;
    try {
      s = await session(true);
    } catch (e) {
      overlay(
        `<h2 style="margin:0;font-size:22px">Can't check your account</h2><p style="margin:0;color:#64748b">${esc(e.message)}</p>${btn(location.href, "Try again", true)}${btn(url("index.html"), "Back to Rehohub")}`,
      );
      throw e;
    }
    const user = s.user;
    if (!user) {
      location.replace(loginUrl());
      return new Promise(() => {});
    }
    const mine = rolesIn(user, product);
    const allowed = mine.filter((r) => roles.includes(r) || r === "admin");
    if (allowed.length) {
      const el = document.getElementById("rh-guard");
      if (el) el.remove();
      return { user, roles: allowed };
    }
    const pending = memberships(user, product).filter((m) => roles.includes(m.role));
    const wanted = roles[0];
    let body;
    if (pending.some((m) => m.status === "pending")) {
      const docs = pending.some(
        (m) => m.status === "pending" && ["rider", "merchant", "employee", "employer", "trainer"].includes(m.role),
      );
      body = `<h2 style="margin:0;font-size:22px">Waiting for approval</h2><p style="margin:0;color:#64748b">Your ${name} application is being reviewed. We'll email ${esc(user.email)} as soon as it's approved.${
        docs ? " Upload your documents in My account so we can check them." : ""
      }</p>${docs ? btn(url("account/index.html#docs"), "Upload my documents", true) : ""}`;
    } else if (pending.some((m) => m.status === "rejected" || m.status === "suspended")) {
      const m = pending.find((x) => x.status === "rejected" || x.status === "suspended");
      body = `<h2 style="margin:0;font-size:22px">${m.status === "rejected" ? "Application not approved" : "Access suspended"}</h2><p style="margin:0;color:#64748b">${
        m.review_note ? "Reason: " + esc(m.review_note) + ". " : ""
      }See My account for details, or contact info@rehohub.com.</p>`;
    } else {
      body = `<h2 style="margin:0;font-size:22px">Add ${name} to your account</h2><p style="margin:0;color:#64748b">You're signed in as ${esc(user.email)}, but ${name} isn't on your account yet.</p>${btn(
        url(`account/index.html#apply=${product}:${wanted}`),
        "Add " + name,
        true,
      )}`;
    }
    overlay(
      body +
        btn(url("account/index.html"), "My account") +
        `<button type="button" style="border:0;background:none;color:#1760BA;font:inherit;font-weight:600;cursor:pointer" onclick="RH.logout()">Sign out</button>`,
    );
    return new Promise(() => {});
  }

  // ---------------------------------------------------------------- online payments (Flutterwave)
  // payOnline({ purpose, id, amount, ask }) shows what will be paid (with the buyer's share of the fee) and
  // then goes to Flutterwave's secure page. ask: true lets the person type the amount (wallet top-ups).
  function payStyles() {
    if (document.getElementById("rh-pay-css")) return;
    const st = document.createElement("style");
    st.id = "rh-pay-css";
    st.textContent = `.rhp{position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,.55);display:grid;place-items:center;padding:16px;font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
.rhp__box{background:#fff;color:#0f172a;border-radius:18px;max-width:420px;width:100%;padding:22px;display:grid;gap:14px;box-shadow:0 30px 60px -20px rgba(0,0,0,.4)}
.rhp h2{margin:0;font-size:20px}.rhp p{margin:0;color:#475569;font-size:14px}.rhp dl{margin:0;display:grid;gap:6px}.rhp dl div{display:flex;justify-content:space-between;gap:12px}
.rhp dt{color:#475569}.rhp dd{margin:0;font-weight:600}.rhp .tot{border-top:1px solid #e2e8f0;padding-top:8px;font-size:17px}
.rhp button{font:inherit;font-weight:700;border-radius:12px;padding:12px 16px;cursor:pointer;border:1px solid #cbd5e1;background:#fff;color:#0f172a}
.rhp .go{background:#f5a623;border-color:#f5a623;color:#111}.rhp .go:disabled{opacity:.6;cursor:wait}.rhp .row{display:grid;gap:8px}
.rhp input{font:inherit;padding:11px 12px;border:1px solid #cbd5e1;border-radius:10px;width:100%;box-sizing:border-box}.rhp .err{color:#b91c1c}
.rhp .chips{display:flex;flex-wrap:wrap;gap:6px}.rhp .chips button{padding:6px 10px;font-weight:600;font-size:13px}
.rhp-note{position:fixed;left:50%;top:16px;transform:translateX(-50%);z-index:9999;max-width:min(560px,calc(100% - 32px));padding:12px 16px;border-radius:12px;font:600 14px/1.4 system-ui,sans-serif;box-shadow:0 12px 30px -10px rgba(0,0,0,.35)}
.rhp-note--ok{background:#dcfce7;color:#14532d}.rhp-note--bad{background:#fee2e2;color:#7f1d1d}.rhp-note--wait{background:#fef3c7;color:#78350f}`;
    document.head.appendChild(st);
  }
  const naira = (n) => "₦" + Math.round(n).toLocaleString("en-NG");
  function payOnline(opts) {
    payStyles();
    const box = document.createElement("div");
    box.className = "rhp";
    box.setAttribute("role", "dialog");
    box.setAttribute("aria-modal", "true");
    box.setAttribute("aria-label", "Pay online");
    const close = () => box.remove();
    box.addEventListener("click", (e) => e.target === box && close());
    document.addEventListener("keydown", function k(e) {
      if (e.key === "Escape") close(), document.removeEventListener("keydown", k);
    });
    document.body.appendChild(box);
    const draw = (inner) => {
      box.innerHTML = `<div class="rhp__box">${inner}</div>`;
      const c = box.querySelector("[data-x]");
      if (c) c.onclick = close;
    };
    const fail = (msg) =>
      draw(`<h2>Pay online</h2><p class="err">${esc(msg)}</p><button type="button" data-x>Close</button>`);
    const quote = async (amount) => {
      draw(`<h2>Pay online</h2><p>Working out your total…</p>`);
      let q;
      try {
        q = await call("pay/quote", {
          method: "POST",
          body: { purpose: opts.purpose, id: opts.id || 0, amount: amount || 0 },
        });
      } catch (e) {
        return fail(e.message);
      }
      draw(`<h2>Pay online</h2><p>${esc(q.title)}. Pay by card, bank transfer or USSD on Flutterwave's secure page.</p>
        <dl><div><dt>Amount</dt><dd>${naira(q.base)}</dd></div>${q.fee ? `<div><dt>Processing fee</dt><dd>${naira(q.fee)}</dd></div>` : ""}<div class="tot"><dt>You pay</dt><dd>${naira(q.total)}</dd></div></dl>
        <p class="err" data-err hidden></p>
        <div class="row"><button type="button" class="go" data-go>Continue to secure payment</button><button type="button" data-x>Cancel</button></div>
        <p style="font-size:12px">Your card details go only to Flutterwave, never to Rehohub.</p>`);
      box.querySelector("[data-go]").onclick = async (e) => {
        e.target.disabled = true;
        e.target.textContent = "Opening Flutterwave…";
        try {
          const r = await call("pay/start", {
            method: "POST",
            body: { purpose: opts.purpose, id: opts.id || 0, amount: amount || 0 },
          });
          // In the apps, Flutterwave opens in the phone's browser; the app refreshes when the person comes back.
          if (APP && window.RH_APP.openExternal) window.RH_APP.openExternal(r.link);
          else location.href = r.link;
        } catch (er) {
          e.target.disabled = false;
          e.target.textContent = "Continue to secure payment";
          const m = box.querySelector("[data-err]");
          m.hidden = false;
          m.textContent = er.message;
        }
      };
    };
    if (!opts.ask) return quote(0);
    draw(`<h2>${esc(opts.title || "Top up online")}</h2><p>How much would you like to add?</p>
      <div class="chips">${[1000, 2000, 5000, 10000, 20000].map((v) => `<button type="button" data-v="${v}">${naira(v)}</button>`).join("")}</div>
      <label><span class="sr-only">Amount in naira</span><input type="number" min="100" step="1" inputmode="numeric" placeholder="Amount (₦)" value="${opts.amount ? Math.ceil(opts.amount) : ""}" data-amt></label>
      <div class="row"><button type="button" class="go" data-next>Continue</button><button type="button" data-x>Cancel</button></div>`);
    const inp = box.querySelector("[data-amt]");
    box.querySelectorAll("[data-v]").forEach((b) => (b.onclick = () => (inp.value = b.dataset.v)));
    box.querySelector("[data-next]").onclick = () => {
      const v = parseInt(inp.value, 10);
      if (!(v >= 100)) return inp.focus();
      quote(v);
    };
    inp.focus();
  }
  // Coming back from Flutterwave: ?pay=ok|failed|pending|cancelled. Show it once, then tidy the address.
  function payNotice() {
    const st = new URLSearchParams(location.search).get("pay");
    if (!st) return;
    payStyles();
    const msg = {
      ok: ["ok", "Payment received. Thank you!"],
      pending: [
        "wait",
        "We're waiting for Flutterwave to confirm your payment. This page updates once it's confirmed.",
      ],
      failed: ["bad", "The payment didn't go through. No money was taken; you can try again."],
      cancelled: ["bad", "Payment cancelled. You can try again whenever you're ready."],
    }[st] || ["wait", "We couldn't find that payment. If money left your account, contact us."];
    const n = document.createElement("div");
    n.className = "rhp-note rhp-note--" + msg[0];
    n.setAttribute("role", "status");
    n.textContent = msg[1];
    document.body.appendChild(n);
    setTimeout(() => n.remove(), 8000);
    const q = new URLSearchParams(location.search);
    q.delete("pay"); // keep the rest (e.g. ?course=… on the course player)
    history.replaceState(null, "", location.pathname + (q.toString() ? "?" + q : "") + location.hash);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", payNotice);
  else payNotice();

  window.RH = {
    payOnline,
    app: APP ? APP.id : null,
    payOn: () => !!(current && current.pay_online), // online payment is switched on
    call,
    raw,
    session,
    url,
    loginUrl,
    safeNext,
    logout,
    memberships,
    rolesIn,
    isAdminFor,
    guard,
    ApiError,
    esc,
    PRODUCT_NAME,
    ROLE_NAME,
    ROLE_LABEL,
    OPEN,
  };
})();
