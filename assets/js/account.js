/* Rehohub accounts: page logic for /account/*.html (needs rh-auth.js first). */
(() => {
  "use strict";
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = (v) =>
    String(v ?? "").replace(
      /[&<>"']/g,
      (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c],
    );
  const page = document.body.dataset.page;
  const params = new URLSearchParams(location.search);
  const hashToken = () => new URLSearchParams(location.hash.slice(1)).get("token") || "";
  const fmt = (d) =>
    d ? new Date(d.replace(" ", "T") + "Z").toLocaleString("en-GB", { dateStyle: "medium", timeStyle: "short" }) : "—";

  // ---------------------------------------------------------------- what people can sign up for
  const OPTIONS = [
    { product: "aipay", role: "customer", title: "Shop on AiPay", sub: "Buy from stores near you" },
    { product: "aipay", role: "merchant", title: "Sell on AiPay", sub: "Open your store", review: true },
    { product: "aipay", role: "influencer", title: "Influence on AiPay", sub: "Share your link, earn points" },
    { product: "aimove", role: "customer", title: "Send with AiMove", sub: "Book deliveries and track them" },
    { product: "aimove", role: "rider", title: "Ride for AiMove", sub: "Deliver packages and earn", review: true },
    { product: "greenfed", role: "customer", title: "Eat well with GreenFed", sub: "Meal plans, groceries, community" },
    {
      product: "greenfed",
      role: "employee",
      title: "Work at GreenFed",
      sub: "Nutrition, supply, QA, delivery",
      review: true,
    },
    { product: "airise", role: "customer", title: "Learn with AiRise", sub: "Courses, assessments, certificates" },
    { product: "airise", role: "trainer", title: "Teach on AiRise", sub: "Upload and run courses", review: true },
    { product: "airise", role: "employer", title: "Hire from AiRise", sub: "Search learner portfolios", review: true },
  ];
  const DETAILS = {
    merchant: [
      ["business_name", "Business name", "text", true],
      ["business_address", "Business address", "text", true],
      ["business_category", "What do you sell?", "text", false, "e.g. Food & drinks, fashion"],
      ["cac_number", "CAC registration number", "text", false, "Optional, but speeds up approval"],
    ],
    rider: [
      ["vehicle_type", "Vehicle", "select", true, "", ["motorcycle", "bicycle", "car", "van", "truck"]],
      ["plate_number", "Plate number", "text", true],
      ["licence_number", "Driver's licence number", "text", true],
      ["city", "City you'll ride in", "text", true],
    ],
    employee: [
      [
        "employee_type",
        "Your role",
        "select",
        true,
        "",
        ["nutritionist", "packaging_delivery", "health_specialist", "supplier"],
      ],
      ["city", "City", "text", false],
    ],
    trainer: [
      ["expertise", "What do you teach?", "text", true, "e.g. CV writing, customer service"],
      ["experience_years", "Years of experience", "number", true],
      ["profile_url", "LinkedIn or portfolio link", "url", false, "https://"],
      ["bio", "Short bio", "textarea", false],
    ],
    influencer: [
      ["platform", "Where you post", "text", false, "e.g. Instagram, TikTok"],
      ["handle", "Your handle", "text", false, "@yourname"],
    ],
    employer: [
      ["company_name", "Company name", "text", true],
      ["job_title", "Your job title", "text", true, "e.g. HR manager"],
      ["company_website", "Company website", "url", false, "https://"],
      ["hiring_for", "Roles you hire for", "text", false, "e.g. Graduate analysts, customer service"],
    ],
  };
  const NICE = {
    motorcycle: "Motorcycle",
    bicycle: "Bicycle",
    car: "Car",
    van: "Van",
    truck: "Truck",
    nutritionist: "Nutritionist",
    packaging_delivery: "Packaging & delivery",
    health_specialist: "Health specialist",
    supplier: "Supplier",
  };
  const FIELD_LABEL = Object.fromEntries(
    Object.values(DETAILS)
      .flat()
      .map(([k, l]) => [k, l]),
  );
  const label = (product, role) =>
    role === "admin"
      ? product === "rehohub"
        ? "Super administrator"
        : RH.PRODUCT_NAME[product] + " administrator"
      : RH.PRODUCT_NAME[product] + " " + (RH.ROLE_LABEL[product + ":" + role] || role).toLowerCase();

  function detailFields(role, values = {}) {
    return (DETAILS[role] || [])
      .map(([k, l, type, req, hint, opts]) => {
        const id = "d_" + k;
        const v = values[k] ?? "";
        let input;
        if (type === "select")
          input = `<select class="inp" id="${id}" name="d.${k}" ${req ? "required" : ""}><option value="">Choose…</option>${opts
            .map((o) => `<option value="${o}" ${v === o ? "selected" : ""}>${NICE[o] || o}</option>`)
            .join("")}</select>`;
        else if (type === "textarea")
          input = `<textarea class="inp" id="${id}" name="d.${k}" maxlength="600">${esc(v)}</textarea>`;
        else
          input = `<input class="inp" id="${id}" name="d.${k}" type="${type}" ${type === "number" ? 'min="0" max="60" inputmode="numeric"' : ""} value="${esc(v)}" placeholder="${esc(
            hint || "",
          )}" ${req ? "required" : ""} maxlength="200">`;
        return `<label class="field" for="${id}"><span>${l}${req ? "" : " (optional)"}</span>${input}</label>`;
      })
      .join("");
  }
  const readDetails = (form) =>
    Object.fromEntries(
      $$("[name^='d.']", form)
        .filter((x) => x.value.trim() !== "")
        .map((x) => [x.name.slice(2), x.value.trim()]),
    );

  // Two sides: accounts people can use straight away, and accounts our team approves first.
  function roleChooser(name, selected, exclude = []) {
    const opts = OPTIONS.filter((o) => !exclude.includes(o.product + ":" + o.role));
    const item = (o) =>
      `<label class="role"><input type="radio" name="${name}" value="${o.product}:${o.role}" ${selected === o.product + ":" + o.role ? "checked" : ""} required><span><b>${o.title}</b><small>${o.sub}</small></span></label>`;
    const col = (title, sub, list) =>
      list.length
        ? `<div class="roles__col"><p class="roles__h">${title}<small>${sub}</small></p>${list.map(item).join("")}</div>`
        : "";
    return `<div class="roles" role="radiogroup" aria-label="What you are signing up for">${col(
      "For users",
      "Ready as soon as you confirm your email",
      opts.filter((o) => !o.review),
    )}${col(
      "Needs approval",
      "Our team reviews these first",
      opts.filter((o) => o.review),
    )}</div>`;
  }

  // ---------------------------------------------------------------- form helpers
  function clearErrors(form) {
    $$(".ferr", form).forEach((e) => e.remove());
    $$(".bad", form).forEach((e) => e.classList.remove("bad"));
    const n = $("[data-msg]", form);
    if (n) {
      n.hidden = true;
      n.textContent = "";
    }
  }
  function showError(form, err) {
    const n = $("[data-msg]", form);
    let first = null;
    Object.entries(err.fields || {}).forEach(([k, msg]) => {
      const el =
        form.querySelector(`[name="${k}"], [name="d.${k}"]`) ||
        (k === "role" ? form.querySelector("[name=pick]") : null);
      if (!el) return;
      const host = el.closest(".field") || el.closest(".check") || el.closest("fieldset") || el.parentElement;
      if (el.classList.contains("inp")) el.classList.add("bad");
      const p = document.createElement("span");
      p.className = "ferr";
      p.textContent = msg;
      host.appendChild(p);
      first = first || el;
    });
    if (n) {
      n.className = "note note--bad";
      n.textContent = err.message;
      n.hidden = false;
    }
    (first || n)?.focus?.();
  }
  function note(form, text, kind = "ok") {
    const n = $("[data-msg]", form);
    n.className = "note note--" + kind;
    n.textContent = text;
    n.hidden = false;
  }
  async function submitting(form, fn) {
    const b = $("button[type=submit], button:not([type])", form);
    clearErrors(form);
    if (b) b.disabled = true;
    try {
      await fn();
    } catch (e) {
      showError(form, e);
    } finally {
      if (b) b.disabled = false;
    }
  }
  function toast(text) {
    let t = $(".toast");
    if (!t) {
      t = document.createElement("div");
      t.className = "toast";
      t.setAttribute("role", "status");
      document.body.appendChild(t);
    }
    t.textContent = text;
    t.classList.add("on");
    clearTimeout(toast.t);
    toast.t = setTimeout(() => t.classList.remove("on"), 3000);
  }
  // show/hide password buttons
  document.addEventListener("click", (e) => {
    const b = e.target.closest("[data-pw]");
    if (!b) return;
    const i = b.parentElement.querySelector("input");
    const show = i.type === "password";
    i.type = show ? "text" : "password";
    b.textContent = show ? "Hide" : "Show";
    b.setAttribute("aria-pressed", String(show));
  });
  const clearHash = () => history.replaceState(null, "", location.pathname + location.search);

  // ---------------------------------------------------------------- Google and Facebook sign-in
  const SOCIAL_ICON = {
    google: `<svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>`,
    facebook: `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#1877F2" d="M24 12a12 12 0 1 0-13.88 11.85v-8.38H7.08V12h3.04V9.36c0-3 1.79-4.67 4.53-4.67 1.31 0 2.68.24 2.68.24v2.95h-1.51c-1.49 0-1.95.92-1.95 1.87V12h3.32l-.53 3.47h-2.79v8.38A12 12 0 0 0 24 12z"/><path fill="#fff" d="M16.67 15.47 17.2 12h-3.32V9.75c0-.95.46-1.87 1.95-1.87h1.51V4.93s-1.37-.24-2.68-.24c-2.74 0-4.53 1.66-4.53 4.67V12H7.08v3.47h3.04v8.38a12.1 12.1 0 0 0 3.76 0v-8.38z"/></svg>`,
  };
  const SOCIAL_NAME = { google: "Google", facebook: "Facebook" };
  const SOCIAL_MSG = {
    cancelled: (p) => `${p} sign-in was cancelled.`,
    expired: () => "That took too long or was opened in another browser. Please try again.",
    failed: (p) => `We couldn't confirm your ${p} account. Please try again, or use your email and password.`,
    blocked: () => "This account cannot sign in. Please contact info@rehohub.com.",
    no_email: (p) =>
      `Your ${p} account didn't share a confirmed email address, so we can't use it. Please sign up or sign in with your email instead.`,
    link_needed: (p) =>
      `You already have a Rehohub account with that email. Sign in with your password below, then connect ${p} in My account (Ways to sign in).`,
  };
  let SIGN_IN_WITH = {};
  /** Renders "Continue with Google / Facebook" into box when switched on. pick() gives the chosen role, if any. */
  function socialButtons(box, intent, s, pick = () => "") {
    const on = Object.entries((s && s.sign_in_with) || {}).filter(([, v]) => v);
    if (!box || !on.length) return;
    box.hidden = false;
    const or = `<div class="or">or</div>`;
    const btns = on
      .map(
        ([p]) =>
          `<button type="button" class="btn btn--block btn--social" data-social-go="${p}">${SOCIAL_ICON[p]}Continue with ${SOCIAL_NAME[p]}</button>`,
      )
      .join("");
    box.innerHTML = intent === "login" ? btns + or : or + btns;
    box.addEventListener("click", async (e) => {
      const b = e.target.closest("[data-social-go]");
      if (!b) return;
      b.disabled = true;
      try {
        const r = await RH.call("auth/social/start", {
          method: "POST",
          body: { provider: b.dataset.socialGo, intent, next: params.get("next") || "", pick: pick() },
        });
        location.href = r.url;
      } catch (err) {
        b.disabled = false;
        toast(err.message);
      }
    });
  }

  // ---------------------------------------------------------------- pages
  const P = {};

  P.login = async () => {
    const f = $("#login");
    const next = RH.safeNext(params.get("next"), RH.url("account/index.html"));
    const s = await RH.session().catch((e) => (note(f, e.message, "bad"), null));
    // ?switch=1 (from an invitation): let them sign in as another account instead of bouncing back.
    if (s && s.user && !params.get("switch")) return location.replace(next);
    if (params.get("email")) f.email.value = params.get("email");
    socialButtons($("[data-social]"), "login", s);
    const why = params.get("social");
    if (why && SOCIAL_MSG[why]) {
      const m = $("[data-social-msg]");
      m.hidden = false;
      m.className = "note " + (why === "link_needed" ? "note--warn" : "note--bad");
      m.textContent = SOCIAL_MSG[why](SOCIAL_NAME[params.get("provider")] || "Social");
    }
    $("[data-register]").href = RH.url(
      "account/register.html" + (params.get("next") ? "?next=" + encodeURIComponent(params.get("next")) : ""),
    );
    f.addEventListener("submit", (e) => {
      e.preventDefault();
      submitting(f, async () => {
        try {
          await RH.call("auth/login", { method: "POST", body: { email: f.email.value, password: f.password.value } });
          location.href = next;
        } catch (err) {
          if (err.code === "unverified") {
            showError(f, err);
            const b = document.createElement("button");
            b.type = "button";
            b.className = "btn btn--line btn--sm";
            b.textContent = "Send a new confirmation link";
            b.onclick = async () => {
              b.disabled = true;
              try {
                const r = await RH.call("auth/resend", { method: "POST", body: { email: f.email.value } });
                note(f, r.message);
              } catch (x) {
                showError(f, x);
              }
            };
            $("[data-msg]", f).after(b);
          } else throw err;
        }
      });
    });
  };

  P.register = async () => {
    const f = $("#register");
    const pre = params.get("product") && params.get("role") ? params.get("product") + ":" + params.get("role") : "";
    $("[data-roles]").innerHTML = roleChooser("pick", pre);
    const pickNow = () => (f.querySelector("[name=pick]:checked") || {}).value || "";
    // Coming back from Google/Facebook: their name and confirmed email are waiting on the server.
    let social = null;
    if (params.get("social")) {
      try {
        social = (await RH.call("auth/social/pending")).pending;
      } catch (e) {}
      if (social) {
        const as = $("[data-social-as]");
        as.hidden = false;
        as.innerHTML = `Signing up with ${esc(social.provider_name)} as <b>${esc(social.email)}</b>. No password needed. <a href="register.html">Use email instead</a>`;
        f.full_name.value = social.name;
        f.email.value = social.email;
        f.email.readOnly = true;
        $("[data-pw-fields]").hidden = true;
        f.password.required = f.password2.required = false;
      } else {
        note(f, "That took too long. Choose Google or Facebook again, or sign up with your email.", "bad");
      }
    }
    if (!social) socialButtons($("[data-social]"), "register", await RH.session().catch(() => null), pickNow);
    const syncDetails = () => {
      const v = (f.querySelector("[name=pick]:checked") || {}).value || "";
      const role = v.split(":")[1];
      $("[data-details]").innerHTML = detailFields(role);
      const o = OPTIONS.find((x) => x.product + ":" + x.role === v);
      $("[data-review]").hidden = !(o && o.review);
    };
    f.addEventListener("change", (e) => e.target.name === "pick" && syncDetails());
    syncDetails();
    f.addEventListener("submit", (e) => {
      e.preventDefault();
      submitting(f, async () => {
        if (social) {
          const [product, role] = (pickNow() || ":").split(":");
          const r = await RH.call("auth/social/complete", {
            method: "POST",
            body: {
              full_name: f.full_name.value,
              phone: f.phone.value,
              product,
              role,
              details: readDetails(f),
              accept_terms: f.accept_terms.checked,
            },
          });
          const docs = r.user.memberships.some(
            (m) => m.status === "pending" && ["rider", "merchant", "employee", "employer", "trainer"].includes(m.role),
          );
          location.href = docs
            ? RH.url("account/index.html#docs")
            : RH.safeNext(params.get("next"), RH.url(RH.OPEN[product + ":" + role] || "account/index.html"));
          return r;
        }
        if (f.password.value !== f.password2.value) {
          throw new RH.ApiError("The passwords don't match.", "invalid", { password2: "The passwords don't match." });
        }
        const [product, role] = ((f.querySelector("[name=pick]:checked") || {}).value || ":").split(":");
        const r = await RH.call("auth/register", {
          method: "POST",
          body: {
            full_name: f.full_name.value,
            email: f.email.value,
            phone: f.phone.value,
            password: f.password.value,
            product,
            role,
            details: readDetails(f),
            accept_terms: f.accept_terms.checked,
          },
        });
        $("[data-done-email]").textContent = f.email.value.trim();
        $("#step-form").hidden = true;
        $("#step-done").hidden = false;
        $("#step-done h1").focus();
        $("[data-resend]").onclick = async (ev) => {
          ev.target.disabled = true;
          try {
            const x = await RH.call("auth/resend", { method: "POST", body: { email: f.email.value } });
            toast(x.message);
          } catch (x) {
            toast(x.message);
          }
        };
        return r;
      });
    });
  };

  P.verify = async () => {
    const out = $("#out");
    const token = hashToken();
    clearHash();
    if (!token) {
      out.innerHTML = `<div class="note note--bad">This page needs the link from your email. Open the link again, or <a href="login.html">sign in</a>.</div>`;
      return;
    }
    try {
      const s = await RH.call("auth/verify", { method: "POST", body: { token } });
      const pending = s.user.memberships.filter((m) => m.status === "pending");
      const ready = s.user.memberships.filter((m) => m.status === "approved");
      out.innerHTML = `<div class="big-ico" aria-hidden="true">✓</div><h1 class="center" tabindex="-1">Email confirmed</h1>
        ${pending.length ? `<div class="note note--warn">Your ${pending.map((m) => esc(label(m.product, m.role))).join(", ")} application is now with our team. We'll email you when it's approved.</div>` : ""}
        ${pending.some((m) => ["rider", "merchant", "employee", "employer", "trainer"].includes(m.role)) ? `<a class="btn btn--block" href="index.html#docs">Upload your documents</a>` : ""}
        ${ready.map((m) => `<a class="btn btn--block" href="${RH.url(RH.OPEN[m.product + ":" + m.role] || "account/index.html")}">Open ${esc(RH.PRODUCT_NAME[m.product])}</a>`).join("")}
        <a class="btn btn--ghost btn--block" href="index.html">Go to My account</a>`;
      $("h1", out).focus();
    } catch (e) {
      out.innerHTML = `<div class="note note--bad">${esc(e.message)}</div><a class="btn btn--line btn--block" href="login.html">Sign in to request a new link</a>`;
    }
  };

  // From the unsubscribe link in tips and reminder emails: account/unsubscribe.html#<user id>.<token>
  P.unsubscribe = async () => {
    const out = $("#out");
    const token = location.hash.slice(1);
    clearHash();
    if (!/^\d+\.[a-f0-9]{32}$/.test(token)) {
      out.innerHTML = `<div class="note note--bad">This page needs the link from your email. Open the link again.</div>`;
      return;
    }
    const send = async (subscribe) => {
      try {
        const r = await RH.call("email/unsubscribe", { method: "POST", body: { token, subscribe } });
        out.innerHTML = `<div class="big-ico" aria-hidden="true">✓</div><h1 class="center" tabindex="-1">${subscribe ? "Subscribed again" : "Unsubscribed"}</h1>
          <div class="note note--ok">${esc(r.message)}</div>
          ${subscribe ? "" : `<button class="btn btn--line btn--block" type="button" id="resub">Changed your mind? Subscribe again</button>`}
          <a class="btn btn--ghost btn--block" href="index.html">Go to My account</a>`;
        $("h1", out).focus();
        const b = $("#resub", out);
        if (b) b.addEventListener("click", () => send(true));
      } catch (e) {
        out.innerHTML = `<div class="note note--bad">${esc(e.message)}</div><a class="btn btn--line btn--block" href="mailto:info@rehohub.com">Email us to unsubscribe</a>`;
      }
    };
    send(false);
  };

  P.forgot = () => {
    const f = $("#forgot");
    f.addEventListener("submit", (e) => {
      e.preventDefault();
      submitting(f, async () => {
        const r = await RH.call("auth/forgot", { method: "POST", body: { email: f.email.value } });
        note(f, r.message);
      });
    });
  };

  P.reset = () => {
    const f = $("#reset");
    const token = hashToken();
    clearHash();
    if (!token) {
      note(f, "This page needs the link from your email. Request a new one from 'Forgot password'.", "bad");
      $("button", f).disabled = true;
      return;
    }
    f.addEventListener("submit", (e) => {
      e.preventDefault();
      submitting(f, async () => {
        if (f.password.value !== f.password2.value)
          throw new RH.ApiError("The passwords don't match.", "invalid", { password2: "The passwords don't match." });
        const r = await RH.call("auth/reset", { method: "POST", body: { token, password: f.password.value } });
        f.innerHTML = `<div class="note note--ok">${esc(r.message)}</div><a class="btn btn--block" href="login.html">Sign in</a>`;
      });
    });
  };

  P.invite = async () => {
    const out = $("#out");
    let token = hashToken();
    if (token) sessionStorage.setItem("rh-invite", token);
    else token = sessionStorage.getItem("rh-invite") || "";
    clearHash();
    if (!token) {
      out.innerHTML = `<div class="note note--bad">This page needs the invitation link from your email.</div>`;
      return;
    }
    let info;
    try {
      info = await RH.call("invites/check", { method: "POST", body: { token } });
    } catch (e) {
      sessionStorage.removeItem("rh-invite");
      out.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      return;
    }
    const what = esc(label(info.product, info.role));
    const accept = async (body, form) => {
      await RH.call("invites/accept", { method: "POST", body: { token, ...body } });
      sessionStorage.removeItem("rh-invite");
      location.href =
        info.role === "admin" ? "admin.html" : RH.url(RH.OPEN[info.product + ":" + info.role] || "account/index.html");
    };
    // Signed in as someone else in this browser (e.g. the administrator who sent the invitation):
    // sign out first, otherwise the sign-in page would send them straight back here.
    const signIn = `login.html?switch=1&email=${encodeURIComponent(info.email)}&next=${encodeURIComponent(location.pathname)}`;
    if (info.signed_in_as && !info.signed_in_as_invitee) {
      out.innerHTML = `<h1>You're invited</h1><p>This invitation to join as <b>${what}</b> is for <b>${esc(info.email)}</b>, but this browser is signed in as <b>${esc(info.signed_in_as)}</b>.</p>
        <p class="mute">If you are the administrator who sent it, forward the email to ${esc(info.email)} instead, or open the link in a private window.</p>
        <button class="btn btn--block" type="button" id="switch">Sign out and continue as ${esc(info.email)}</button>`;
      $("#switch").addEventListener("click", () => RH.logout(info.account_exists ? signIn : location.pathname));
      return;
    }
    if (info.account_exists && !info.signed_in_as_invitee) {
      out.innerHTML = `<h1>You're invited</h1><p>You've been invited to join as <b>${what}</b>. You already have a Rehohub account with <b>${esc(info.email)}</b>. Sign in with it to accept.</p>
        <a class="btn btn--block" href="${signIn}">Sign in to accept</a>`;
      return;
    }
    if (info.account_exists) {
      out.innerHTML = `<h1>You're invited</h1><p>Accept to add <b>${what}</b> to your account (${esc(info.email)}).</p><form id="acc" novalidate><div data-msg hidden></div><button class="btn btn--block">Accept invitation</button></form>`;
      const f = $("#acc");
      f.addEventListener("submit", (e) => (e.preventDefault(), submitting(f, () => accept({}, f))));
      return;
    }
    out.innerHTML = `<h1>You're invited</h1><p>Create your account to join as <b>${what}</b>.</p>
      <form id="acc" novalidate>
        <label class="field"><span>Email</span><input class="inp" value="${esc(info.email)}" disabled></label>
        <label class="field"><span>Full name</span><input class="inp" name="full_name" autocomplete="name" required></label>
        <label class="field"><span>Choose a password</span><span class="pw"><input class="inp" name="password" type="password" autocomplete="new-password" required><button type="button" data-pw>Show</button></span><small>At least 10 characters.</small></label>
        <div data-msg hidden></div><button class="btn btn--block">Create account and accept</button></form>`;
    const f = $("#acc");
    f.addEventListener(
      "submit",
      (e) => (
        e.preventDefault(), submitting(f, () => accept({ full_name: f.full_name.value, password: f.password.value }, f))
      ),
    );
  };

  P.setup = async () => {
    const out = $("#out");
    let st;
    try {
      st = await RH.call("setup/status");
    } catch (e) {
      out.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      return;
    }
    if (!st.needed) {
      out.innerHTML = `<h1>Setup is complete</h1><p>An administrator already exists. New administrators are invited from the admin console.</p><a class="btn btn--block" href="login.html">Sign in</a>`;
      return;
    }
    if (!st.token_configured) {
      out.innerHTML = `<h1>Setup is turned off</h1><p>Add a <code>setup_token</code> (24+ characters) to your private config file on the server, then reload this page. See DEPLOY.md, step 6.</p>`;
      return;
    }
    $("#setup").hidden = false;
    const f = $("#setup");
    f.addEventListener("submit", (e) => {
      e.preventDefault();
      submitting(f, async () => {
        if (f.password.value !== f.password2.value)
          throw new RH.ApiError("The passwords don't match.", "invalid", { password2: "The passwords don't match." });
        await RH.call("setup", {
          method: "POST",
          body: {
            setup_token: f.setup_token.value,
            full_name: f.full_name.value,
            email: f.email.value,
            password: f.password.value,
          },
        });
        location.href = "admin.html";
      });
    });
  };

  // ---------------------------------------------------------------- my account
  async function needUser() {
    let s;
    try {
      s = await RH.session(true);
    } catch (e) {
      $("main").innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      throw e;
    }
    if (!s.user) {
      location.replace(RH.loginUrl());
      throw new Error("redirect");
    }
    $$("[data-admin-link]").forEach((a) => (a.hidden = !(s.user.super_admin || s.user.admin_products.length)));
    $$("[data-logout]").forEach((b) => (b.onclick = () => RH.logout()));
    SIGN_IN_WITH = s.sign_in_with || {};
    return s.user;
  }

  P.account = async () => {
    const draw = (user) => {
      $("[data-hello]").textContent = "Hello, " + user.full_name.split(" ")[0];
      $("[data-email]").textContent = user.email;
      const ms = user.memberships;
      $("#roles").innerHTML = ms.length
        ? `<ul class="list">${ms
            .map((m) => {
              const open = m.status === "approved" && RH.OPEN[m.product + ":" + m.role];
              return `<li><div><b>${esc(label(m.product, m.role))}</b><small>${
                m.status === "pending"
                  ? "Waiting for approval · applied " + fmt(m.created_at)
                  : m.status === "rejected"
                    ? "Not approved" + (m.review_note ? ": " + esc(m.review_note) : "") + " · you can apply again below"
                    : m.status === "suspended"
                      ? "Suspended" + (m.review_note ? ": " + esc(m.review_note) : "")
                      : m.review_note === "Invited"
                        ? "Added by invitation"
                        : "Active"
              }</small></div><div class="row"><span class="st st--${m.status}">${m.status}</span>${
                open
                  ? `<a class="btn btn--sm" href="${RH.url(open)}">Open</a>`
                  : m.role === "admin"
                    ? `<a class="btn btn--sm" href="admin.html">Admin console</a>`
                    : ""
              }${
                ["approved", "pending"].includes(m.status)
                  ? `<button class="btn btn--sm btn--ghost" type="button" data-leave="${esc(m.product + ":" + m.role)}" data-label="${esc(label(m.product, m.role))}" data-pending="${m.status === "pending" ? 1 : ""}">${m.status === "pending" ? "Withdraw" : "Leave"}</button>`
                  : ""
              }</div></li>`;
            })
            .join("")}</ul>`
        : `<p class="mute">Nothing yet. Add a product below.</p>`;
      loadDocs();
      const have = ms.filter((m) => m.status !== "rejected").map((m) => m.product + ":" + m.role);
      const want = (new URLSearchParams(location.hash.slice(1)).get("apply") || "").replace(/[^a-z:]/g, "");
      $("[data-apply-roles]").innerHTML = roleChooser("pick", have.includes(want) ? "" : want, have);
      $("[data-apply-details]").innerHTML = "";
      drawSignIn(user);
      const pf = $("#profile");
      pf.full_name.value = user.full_name;
      pf.phone.value = user.phone || "";
      if (want && !have.includes(want)) {
        syncApply();
        $("#apply").scrollIntoView({ block: "start" });
      }
    };
    // Google / Facebook connections, and a password for accounts made with them.
    function drawSignIn(user) {
      const on = Object.entries(SIGN_IN_WITH)
        .filter(([, v]) => v)
        .map(([p]) => p);
      const linked = user.social && !Array.isArray(user.social) ? user.social : {};
      $("#pw-card").hidden = !user.password_set;
      $("#signin").hidden = !on.length && user.password_set;
      const why = params.get("social");
      const prov = SOCIAL_NAME[params.get("provider")] || "";
      $("[data-signin]").innerHTML =
        (why === "linked"
          ? `<div class="note note--ok">${esc(prov)} is connected. You can now sign in with it.</div>`
          : "") +
        (why === "taken"
          ? `<div class="note note--bad">That ${esc(prov)} account is already connected to another Rehohub account.</div>`
          : "") +
        `<ul class="list">${on
          .map(
            (p) =>
              `<li><div><b>${SOCIAL_NAME[p]}</b><small>${p in linked ? "Connected" + (linked[p] ? " · " + esc(linked[p]) : "") : "Not connected"}</small></div>${
                p in linked
                  ? `<button type="button" class="btn btn--ghost btn--sm" data-unlink="${p}">Disconnect</button>`
                  : `<button type="button" class="btn btn--sm btn--social" data-link="${p}">${SOCIAL_ICON[p]}Connect</button>`
              }</li>`,
          )
          .join("")}<li><div><b>Password</b><small>${
          user.password_set
            ? "Set. You can change it below."
            : "Not set yet. You sign in with " +
              Object.keys(linked)
                .map((p) => SOCIAL_NAME[p])
                .join(" or ") +
              "."
        }</small></div>${user.password_set ? "" : `<button type="button" class="btn btn--line btn--sm" data-setpw>Email me a link to set a password</button>`}</li></ul>`;
      if (location.hash === "#signin") $("#signin").scrollIntoView({ block: "start" });
    }
    document.addEventListener("click", async (e) => {
      const l = e.target.closest("[data-link]");
      const u = e.target.closest("[data-unlink]");
      const sp = e.target.closest("[data-setpw]");
      if (!l && !u && !sp) return;
      try {
        if (l) {
          l.disabled = true;
          const r = await RH.call("auth/social/start", {
            method: "POST",
            body: { provider: l.dataset.link, intent: "link" },
          });
          location.href = r.url;
        } else if (u) {
          if (!confirm(`Disconnect ${SOCIAL_NAME[u.dataset.unlink]}? You won't be able to sign in with it.`)) return;
          const r = await RH.call("me/social/unlink", { method: "POST", body: { provider: u.dataset.unlink } });
          history.replaceState(null, "", location.pathname);
          draw(r.user);
          toast(r.message);
        } else {
          sp.disabled = true;
          await RH.call("auth/forgot", { method: "POST", body: { email: $("[data-email]").textContent } });
          toast("We've emailed you a link to choose a password.");
        }
      } catch (err) {
        if (l) l.disabled = false;
        if (sp) sp.disabled = false;
        toast(err.message);
      }
    });

    // Documents for applications (ID, licence, CAC / SMEDAN certificate, CV...), sent in 4 MB pieces.
    const kb = (n) => (n >= 1048576 ? (n / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(n / 1024)) + " KB");
    async function loadDocs() {
      let r;
      try {
        r = await RH.call("me/docs");
      } catch (e) {
        return;
      }
      $("#docs-card").hidden = !r.items.length;
      const accept = r.types.map((t) => "." + t).join(",");
      $("#docs").innerHTML = r.items
        .map((it) => {
          const rules = it.rules
            .map((ru) => {
              const files = it.files.filter((f) => f.kind === ru.kind);
              return `<li class="doc"><div class="doc__head"><b>${esc(ru.label)}</b><span class="st st--${ru.required ? (files.length ? "approved" : "pending") : "active"}">${
                ru.required ? (files.length ? "added" : "needed") : "optional"
              }</span></div><small>${esc(ru.hint)}</small>${files
                .map(
                  (f) =>
                    `<div class="doc__file"><a href="${RH.url("api/me/docs/file?id=" + f.id)}" target="_blank" rel="noopener">${esc(f.name)}</a><small>${kb(f.size)}</small>${
                      it.locked
                        ? ""
                        : `<button type="button" class="btn btn--ghost btn--sm" data-doc-del="${f.id}" aria-label="Remove ${esc(f.name)}">Remove</button>`
                    }</div>`,
                )
                .join("")}${
                it.locked
                  ? ""
                  : `<label class="btn btn--line btn--sm doc__add">${files.length ? "Add another file" : "Upload"}<input type="file" class="sr-only" accept="${accept}" data-doc-up="${it.membership_id}:${ru.kind}" aria-label="Upload ${esc(ru.label)}"></label><small data-doc-prog="${it.membership_id}:${ru.kind}" role="status"></small>`
              }</li>`;
            })
            .join("");
          const state = it.locked
            ? `<div class="note note--ok">Approved. Contact us if a document needs changing.</div>`
            : it.missing.length
              ? `<div class="note note--warn">Still needed: ${esc(it.missing.join(", "))}.</div>`
              : `<div class="note note--ok">All required documents are in.${it.status === "pending" ? " Our team will review your application." : ""}</div>`;
          return `<div class="docs-app"><h3>${esc(label(it.product, it.role))} <span class="st st--${it.status}">${it.status}</span></h3>${state}<ul class="list">${rules}</ul></div>`;
        })
        .join("");
      if (location.hash === "#docs") $("#docs-card").scrollIntoView({ block: "start" });
    }
    document.addEventListener("change", async (e) => {
      const inp = e.target.closest("[data-doc-up]");
      if (!inp || !inp.files[0]) return;
      const file = inp.files[0];
      const [mid, kind] = inp.dataset.docUp.split(":");
      const prog = $(`[data-doc-prog="${inp.dataset.docUp}"]`);
      inp.disabled = true;
      try {
        const st = await RH.call("me/docs/start", {
          method: "POST",
          body: { membership_id: Number(mid), kind, name: file.name, size: file.size },
        });
        let off = 0;
        while (off < file.size) {
          const r = await RH.raw(`me/docs/chunk?id=${st.id}&offset=${off}`, file.slice(off, off + st.chunk));
          off = r.received;
          prog.textContent = `Uploading ${Math.round((off / file.size) * 100)}%`;
        }
        toast("Uploaded.");
        await loadDocs();
      } catch (err) {
        prog.textContent = "";
        inp.disabled = false;
        inp.value = "";
        toast(err.message);
      }
    });
    document.addEventListener("click", async (e) => {
      const b = e.target.closest("[data-doc-del]");
      if (!b || !confirm("Remove this file?")) return;
      try {
        await RH.call("me/docs/delete", { method: "POST", body: { id: Number(b.dataset.docDel) } });
        await loadDocs();
      } catch (err) {
        toast(err.message);
      }
    });

    const syncApply = () => {
      const v = ($("#apply [name=pick]:checked") || {}).value || "";
      $("[data-apply-details]").innerHTML = detailFields(v.split(":")[1]);
    };
    const user = await needUser();
    draw(user);
    // Leave one service or role (or withdraw an application); the rest of the account stays.
    $("#roles").addEventListener("click", async (e) => {
      const b = e.target.closest("[data-leave]");
      if (!b) return;
      const [product, role] = b.dataset.leave.split(":");
      const ask = b.dataset.pending
        ? `Withdraw your application for ${b.dataset.label}?`
        : `Leave ${b.dataset.label}? You'll lose access to it, but your history is kept and you can join again later` +
          (["rider", "merchant", "employee", "trainer", "employer", "admin"].includes(role)
            ? " (it would need approval again)."
            : ".");
      if (!confirm(ask)) return;
      b.disabled = true;
      try {
        const r = await RH.call("me/memberships/leave", { method: "POST", body: { product, role } });
        draw(r.user);
        toast(r.message);
      } catch (x) {
        toast(x.message);
        b.disabled = false;
      }
    });
    $("#apply").addEventListener("change", (e) => e.target.name === "pick" && syncApply());
    $("#apply").addEventListener("submit", (e) => {
      e.preventDefault();
      const f = e.target;
      submitting(f, async () => {
        const [product, role] = (($("[name=pick]:checked", f) || {}).value || ":").split(":");
        const r = await RH.call("me/memberships", { method: "POST", body: { product, role, details: readDetails(f) } });
        history.replaceState(null, "", location.pathname);
        draw(r.user);
        note(
          f,
          r.message +
            (["rider", "merchant", "employee", "employer"].includes(role)
              ? " Upload your documents above so we can check them."
              : ""),
        );
      });
    });
    $("#profile").addEventListener("submit", (e) => {
      e.preventDefault();
      const f = e.target;
      submitting(f, async () => {
        const r = await RH.call("me/profile", {
          method: "POST",
          body: { full_name: f.full_name.value, phone: f.phone.value },
        });
        note(f, r.message);
        draw((await RH.session(true)).user);
      });
    });
    $("#password").addEventListener("submit", (e) => {
      e.preventDefault();
      const f = e.target;
      submitting(f, async () => {
        const r = await RH.call("me/password", {
          method: "POST",
          body: { current_password: f.current_password.value, new_password: f.new_password.value },
        });
        f.reset();
        note(f, r.message);
      });
    });
  };

  // ---------------------------------------------------------------- admin console
  P.admin = async () => {
    const user = await needUser();
    if (!user.super_admin && !user.admin_products.length) {
      $("main").innerHTML =
        `<div class="card"><h1>Not available</h1><p class="mute">Only administrators can open this page.</p><a class="btn" href="index.html">My account</a></div>`;
      return;
    }
    const products = user.super_admin ? ["aipay", "aimove", "greenfed", "airise"] : user.admin_products;
    $("[data-scope]").textContent = user.super_admin
      ? "Super administrator · all products"
      : "Administrator · " + products.map((p) => RH.PRODUCT_NAME[p]).join(", ");
    $$("[data-super]").forEach((x) => (x.hidden = !user.super_admin));
    $("#f-product").innerHTML =
      `<option value="">All products</option>` +
      products.map((p) => `<option value="${p}">${RH.PRODUCT_NAME[p]}</option>`).join("");

    // tabs
    const show = (name) => {
      $$("[role=tab]").forEach((t) => t.setAttribute("aria-selected", String(t.dataset.tab === name)));
      $$("[data-panel]").forEach((p) => (p.hidden = p.dataset.panel !== name));
      loaders[name]();
    };
    $$("[role=tab]").forEach((t) => (t.onclick = () => show(t.dataset.tab)));

    // applications
    async function loadApps() {
      const qs = new URLSearchParams({
        status: $("#f-status").value,
        product: $("#f-product").value,
        q: $("#f-q").value.trim(),
      });
      const box = $("#apps");
      box.innerHTML = `<p class="mute">Loading…</p>`;
      try {
        const r = await RH.call("admin/memberships?" + qs);
        const sum = await RH.call("admin/summary");
        const n = sum.pending.reduce((a, x) => a + Number(x.n), 0);
        $("[data-pending-n]").textContent = n;
        $("[data-pending-n]").hidden = !n;
        box.innerHTML = r.items.length
          ? r.items
              .map((m) => {
                const det = Object.entries(m.details || {})
                  .map(
                    ([k, v]) =>
                      `<dt>${esc(FIELD_LABEL[k] || k)}</dt><dd>${k === "profile_url" ? `<a href="${esc(v)}" rel="noopener noreferrer" target="_blank">${esc(v)}</a>` : esc(NICE[v] || v)}</dd>`,
                  )
                  .join("");
                const acts = {
                  pending: [
                    ["approve", "Approve", "btn--ok"],
                    ["reject", "Reject", "btn--bad"],
                  ],
                  rejected: [["approve", "Approve", "btn--ok"]],
                  approved: [["suspend", "Suspend", "btn--ghost"]],
                  suspended: [["reinstate", "Reinstate", "btn--ok"]],
                }[m.status];
                const self = Number(m.user_id) === Number(user.id);
                return `<article class="app-item"><div class="app-item__head"><div><b>${esc(m.full_name)}</b> · <span class="mute">${esc(m.email)}</span><br><small>${esc(label(m.product, m.role))} · applied ${fmt(
                  m.created_at,
                )}${m.account_status !== "active" ? ` · account <span class="st st--${m.account_status}">${m.account_status.replace("_", " ")}</span>` : ""}</small></div><span class="st st--${m.status}">${m.status}</span></div>
                  <dl>${m.phone ? `<dt>Phone</dt><dd>${esc(m.phone)}</dd>` : ""}<dt>Email confirmed</dt><dd>${m.email_verified_at ? "Yes" : "Not yet"}</dd>${det}${aipayStore(m)}${
                    m.reviewed_at
                      ? `<dt>Reviewed</dt><dd>${fmt(m.reviewed_at)}${m.reviewer ? " by " + esc(m.reviewer) : ""}${m.review_note ? " · " + esc(m.review_note) : ""}</dd>`
                      : ""
                  }</dl>
                  ${appDocs(m)}
                  ${!self ? aipayFeeButtons(m) : ""}
                  ${
                    self
                      ? `<p class="mute">This is your own account; another administrator must review it.</p>`
                      : `<div class="row">${(acts || [])
                          .map(
                            ([d, t, c]) =>
                              `<button class="btn btn--sm ${c}" data-decide="${d}" data-id="${m.id}" data-who="${esc(m.full_name)}"${
                                d === "approve" && m.docs && m.docs.missing.length
                                  ? ` data-missing="${esc(m.docs.missing.join(", "))}"`
                                  : ""
                              }>${t}</button>`,
                          )
                          .join("")}</div>`
                  }</article>`;
              })
              .join("")
          : `<p class="mute">No applications match.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    $("#filters").addEventListener("submit", (e) => (e.preventDefault(), loadApps()));
    $("#f-status").onchange = loadApps;
    $("#f-product").onchange = loadApps;

    // AiPay stores: store profile and the one-off review fee (paid by bank transfer to Rehohub).
    const FEE_LABEL = {
      no_store: "Store profile not set up yet",
      unpaid: "Not paid yet",
      submitted: "Merchant says they paid: check the Rehohub Moniepoint account",
      confirmed: "Confirmed",
      rejected: "Not received",
    };
    function aipayStore(m) {
      const s = m.aipay_store;
      if (!s) return "";
      const rows = [["AiPay review fee", FEE_LABEL[s.fee_status] || s.fee_status]];
      if (s.fee_sender)
        rows.push([
          "Paid from",
          `${s.fee_sender} (${s.fee_bank || ""})${s.fee_submitted_at ? " · " + fmt(s.fee_submitted_at) : ""}`,
        ]);
      if (s.fee_note) rows.push(["Fee note", s.fee_note]);
      if (s.fee_status !== "no_store") {
        rows.push(["Store", [s.business_name, s.category].filter(Boolean).join(" · ")]);
        rows.push(["Store address", [s.city, s.state].filter(Boolean).join(", ")]);
        if (s.reg_number) rows.push(["ID / CAC number", s.reg_number]);
        if (s.social) rows.push(["Social", s.social]);
        rows.push(["Payout account", s.bank]);
      }
      return rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join("");
    }
    // Documents uploaded with the application; each view is recorded in the activity log.
    function appDocs(m) {
      const d = m.docs;
      if (!d || !d.rules.length) return "";
      const kb = (n) => (n >= 1048576 ? (n / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(n / 1024)) + " KB");
      return `<div class="docs-app"><h3>Documents ${
        d.missing.length
          ? `<span class="st st--pending">missing: ${esc(d.missing.join(", "))}</span>`
          : `<span class="st st--approved">all required in</span>`
      }</h3><ul class="list">${d.rules
        .map((ru) => {
          const files = d.files.filter((f) => f.kind === ru.kind);
          return `<li class="doc"><div class="doc__head"><b>${esc(ru.label)}</b><small>${ru.required ? "required" : "optional"}</small></div><div class="doc-files">${
            files
              .map(
                (f) =>
                  `<a href="${RH.url("api/admin/docs/file?id=" + f.id)}" target="_blank" rel="noopener">${esc(f.name)}</a> <small>${kb(f.size)} · ${fmt(f.at)}</small>`,
              )
              .join("") || `<small class="mute">Not uploaded</small>`
          }</div></li>`;
        })
        .join("")}</ul></div>`;
    }
    function aipayFeeButtons(m) {
      const s = m.aipay_store;
      if (!s || !["submitted", "rejected"].includes(s.fee_status)) return "";
      return `<div class="row"><button class="btn btn--sm btn--ok" data-fee="confirm" data-uid="${m.user_id}" data-who="${esc(m.full_name)}">Confirm fee received</button>${
        s.fee_status === "submitted"
          ? `<button class="btn btn--sm btn--bad" data-fee="reject" data-uid="${m.user_id}" data-who="${esc(m.full_name)}">Fee not received</button>`
          : ""
      }</div>`;
    }
    document.addEventListener("click", async (e) => {
      const b = e.target.closest("[data-fee]");
      if (!b) return;
      const confirmIt = b.dataset.fee === "confirm";
      let note = "";
      if (confirmIt) {
        if (!confirm(`Confirm that the AiPay review fee from ${b.dataset.who} is in the Rehohub account?`)) return;
      } else {
        note = (prompt(`Why couldn't you confirm ${b.dataset.who}'s payment? They will see this.`) || "").trim();
        if (!note) return;
      }
      b.disabled = true;
      try {
        const r = await RH.call("admin/aipay/fee", {
          method: "POST",
          body: { user_id: Number(b.dataset.uid), decision: b.dataset.fee, note },
        });
        toast(r.message || "Saved.");
        loadApps();
      } catch (err) {
        toast(err.message);
        b.disabled = false;
      }
    });

    // decision dialog
    const dlg = $("#decide");
    document.addEventListener("click", (e) => {
      const b = e.target.closest("[data-decide]");
      if (!b) return;
      const f = $("form", dlg);
      f.id_.value = b.dataset.id;
      f.decision.value = b.dataset.decide;
      $("[data-dlg-title]", dlg).textContent = b.textContent + " " + b.dataset.who + "?";
      f.note.required = b.dataset.decide === "reject";
      $("[data-note-label]", dlg).textContent =
        b.dataset.decide === "reject" ? "Reason (sent to the applicant)" : "Note (optional, sent to the applicant)";
      f.note.value = "";
      const warn = $("[data-dlg-warn]", dlg);
      warn.hidden = !b.dataset.missing;
      warn.textContent = b.dataset.missing
        ? `Documents missing: ${b.dataset.missing}. Approve only if you have checked them another way.`
        : "";
      clearErrors(f);
      dlg.showModal();
    });
    $("[data-cancel]", dlg).onclick = () => dlg.close();
    $("form", dlg).addEventListener("submit", (e) => {
      e.preventDefault();
      const f = e.target;
      submitting(f, async () => {
        await RH.call("admin/memberships/decide", {
          method: "POST",
          body: { id: Number(f.id_.value), decision: f.decision.value, note: f.note.value },
        });
        dlg.close();
        toast("Saved. The applicant has been emailed.");
        loadApps();
      });
    });

    // users (super admin)
    async function loadUsers() {
      const box = $("#users");
      box.innerHTML = `<p class="mute">Loading…</p>`;
      try {
        const qs = new URLSearchParams({ q: $("#u-q").value.trim(), status: $("#u-status").value });
        const r = await RH.call("admin/users?" + qs);
        box.innerHTML = `<div class="tbl"><table><thead><tr><th>Name</th><th>Email</th><th>Roles</th><th>Joined</th><th>Last sign-in</th><th>Status</th></tr></thead><tbody>${r.items
          .map(
            (u) =>
              `<tr><td><b>${esc(u.full_name)}</b>${u.phone ? `<br><small class="mute">${esc(u.phone)}</small>` : ""}</td><td>${esc(u.email)}</td><td>${u.memberships
                .map(
                  (m) =>
                    `<span class="st st--${m.status}" style="margin:0 4px 4px 0;display:inline-flex;align-items:center;gap:4px">${esc(label(m.product, m.role))}${
                      Number(u.id) === Number(user.id)
                        ? ""
                        : `<button type="button" data-rm-role="${m.id}" data-who="${esc(u.full_name)}" data-label="${esc(label(m.product, m.role))}" aria-label="Remove ${esc(label(m.product, m.role))} from ${esc(u.full_name)}" title="Remove this role" style="border:0;background:none;cursor:pointer;font:inherit;font-weight:700;padding:0 2px;line-height:1;color:inherit">×</button>`
                    }</span>`,
                )
                .join("")}</td><td>${fmt(u.created_at)}</td><td>${fmt(u.last_login_at)}</td><td>${
                Number(u.id) === Number(user.id) || u.status === "pending_verification"
                  ? `<span class="st st--${u.status}">${u.status.replace("_", " ")}</span>`
                  : `<select data-ustatus="${u.id}" aria-label="Status for ${esc(u.full_name)}">${[
                      "active",
                      "warning",
                      "suspended",
                      "banned",
                      "deactivated",
                    ]
                      .map((s) => `<option value="${s}" ${u.status === s ? "selected" : ""}>${s}</option>`)
                      .join("")}</select>`
              }</td></tr>`,
          )
          .join("")}</tbody></table></div>${r.items.length ? "" : `<p class="mute">No users match.</p>`}`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    $("#ufilters").addEventListener("submit", (e) => (e.preventDefault(), loadUsers()));
    // Remove one role from someone without changing their account status.
    $("#users").addEventListener("click", async (e) => {
      const b = e.target.closest("[data-rm-role]");
      if (!b) return;
      if (!confirm(`Remove "${b.dataset.label}" from ${b.dataset.who}? The rest of their account stays as it is.`))
        return;
      const note = prompt("Reason (optional; sent to the person by email):") || "";
      b.disabled = true;
      try {
        toast(
          (await RH.call("admin/memberships/remove", { method: "POST", body: { id: +b.dataset.rmRole, note } }))
            .message,
        );
        loadUsers();
      } catch (x) {
        toast(x.message);
        b.disabled = false;
      }
    });
    $("#u-status").onchange = loadUsers;
    document.addEventListener("change", async (e) => {
      const s = e.target.closest("[data-ustatus]");
      if (!s) return;
      const noteText =
        s.value === "active"
          ? ""
          : prompt(`Reason for setting this account to "${s.value}" (sent to the person):`) || "";
      try {
        await RH.call("admin/users/status", {
          method: "POST",
          body: { id: Number(s.dataset.ustatus), status: s.value, note: noteText },
        });
        toast("Status updated");
      } catch (x) {
        toast(x.message);
      }
      loadUsers();
    });

    // invitations
    const inv = $("#invite");
    const roleOpts = () => {
      const p = inv.product.value;
      const roles =
        p === "rehohub"
          ? ["admin"]
          : {
              aipay: ["customer", "merchant", "influencer"],
              aimove: ["customer", "rider"],
              greenfed: ["customer", "employee"],
              airise: ["customer", "trainer", "employer"],
            }[p] || [];
      const all = user.super_admin && p !== "rehohub" ? [...roles, "admin"] : roles;
      inv.role.innerHTML = all
        .map(
          (r) => `<option value="${r}">${r === "admin" ? "Administrator" : RH.ROLE_LABEL[p + ":" + r] || r}</option>`,
        )
        .join("");
      syncInvRole();
    };
    const syncInvRole = () => {
      $("[data-inv-details]").innerHTML = inv.role.value === "employee" ? detailFields("employee") : "";
    };
    inv.product.innerHTML =
      (user.super_admin ? `<option value="rehohub">Rehohub (all products)</option>` : "") +
      products.map((p) => `<option value="${p}">${RH.PRODUCT_NAME[p]}</option>`).join("");
    if (user.super_admin) inv.product.value = products[0];
    inv.product.onchange = roleOpts;
    inv.role.onchange = syncInvRole;
    roleOpts();
    inv.addEventListener("submit", (e) => {
      e.preventDefault();
      submitting(inv, async () => {
        const r = await RH.call("admin/invites", {
          method: "POST",
          body: { email: inv.email.value, product: inv.product.value, role: inv.role.value, details: readDetails(inv) },
        });
        inv.email.value = "";
        note(inv, r.message);
        loadInvites();
      });
    });
    async function loadInvites() {
      const box = $("#invites");
      try {
        const r = await RH.call("admin/invites");
        box.innerHTML = r.items.length
          ? `<ul class="list">${r.items
              .map(
                (i) =>
                  `<li><div><b>${esc(i.email)}</b><small>${esc(label(i.product, i.role))}${i.details && i.details.employee_type ? " · " + esc(NICE[i.details.employee_type]) : ""} · sent ${fmt(i.created_at)}${
                    i.invited_by ? " by " + esc(i.invited_by) : ""
                  }</small></div><div class="row"><span class="st st--${i.state}">${i.state}</span>${
                    i.state === "pending"
                      ? `<button class="btn btn--ghost btn--sm" data-revoke="${i.id}">Revoke</button>`
                      : ""
                  }</div></li>`,
              )
              .join("")}</ul>`
          : `<p class="mute">No invitations yet.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    document.addEventListener("click", async (e) => {
      const b = e.target.closest("[data-revoke]");
      if (!b || !confirm("Revoke this invitation? The link will stop working.")) return;
      try {
        await RH.call("admin/invites/revoke", { method: "POST", body: { id: Number(b.dataset.revoke) } });
        toast("Invitation revoked");
      } catch (x) {
        toast(x.message);
      }
      loadInvites();
    });

    // audit (super admin)
    async function loadAudit() {
      const box = $("#audit");
      try {
        const r = await RH.call("admin/audit");
        box.innerHTML = `<div class="tbl"><table><thead><tr><th>When</th><th>Action</th><th>By</th><th>Account</th><th>Details</th><th>IP</th></tr></thead><tbody>${r.items
          .map(
            (a) =>
              `<tr><td>${fmt(a.created_at)}</td><td>${esc(a.action.replace(/_/g, " "))}</td><td>${esc(a.actor || "—")}</td><td>${esc(a.target || "—")}</td><td><small>${esc(
                Object.entries(a.details || {})
                  .filter(([, v]) => v !== "" && v !== null)
                  .map(([k, v]) => k + ": " + v)
                  .join(" · "),
              )}</small></td><td><small>${esc(a.ip || "")}</small></td></tr>`,
          )
          .join("")}</tbody></table></div>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    // AiRise courses: trainers' courses waiting for review, published or sent back.
    $$("[data-airise]").forEach((x) => (x.hidden = !products.includes("airise")));
    const C_ST = {
      review: "pending",
      published: "approved",
      changes: "rejected",
      draft: "pending",
      builtin: "pending",
    };
    const C_LABEL = {
      review: "waiting for review",
      published: "published",
      changes: "changes requested",
      draft: "draft",
      builtin: "built-in outline",
    };
    const courseMsg = (m, bad) =>
      ($("[data-course-msg]").innerHTML = m ? `<div class="note ${bad ? "note--bad" : ""}">${esc(m)}</div>` : "");
    async function loadDocs(status) {
      const box = $("#courses");
      try {
        const r = await RH.call("admin/airise/docs?status=" + status);
        box.innerHTML =
          r.items
            .map(
              (d) =>
                `<article class="app-item"><div class="app-item__head"><div><b>${esc(d.title)}</b>${d.grade ? " · grade <b>" + esc(d.grade) + "</b>" : ""} · <span class="mute">${esc(d.folder)}</span><br><small>${esc(d.learner)} (${esc(d.email)}) · ${esc([d.profile.course, d.profile.institution].filter(Boolean).join(", ") || "no course given")}${d.profile.cgpa !== null ? " · CGPA " + d.profile.cgpa + "/" + d.profile.scale : ""} · added ${fmt(d.at)}</small></div><span class="st st--${d.status === "verified" ? "approved" : d.status === "rejected" ? "rejected" : "pending"}">${esc(d.status)}</span></div>
                <div class="row"><a class="btn btn--sm btn--ghost" href="${esc(RH.url("api/airise/file?id=" + d.file.id))}" target="_blank" rel="noopener">Open ${esc(d.file.name)}</a>${d.status === "pending" ? `<button class="btn btn--sm btn--ok" data-doc="${d.id}" data-dd="verify">Verified</button><button class="btn btn--sm btn--bad" data-doc="${d.id}" data-dd="reject">Can't verify</button>` : ""}</div></article>`,
            )
            .join("") || `<p class="mute">No documents here.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    async function loadOpps() {
      const box = $("#courses");
      try {
        const r = await RH.call("admin/airise/opportunities");
        box.innerHTML =
          r.items
            .map(
              (o) =>
                `<article class="app-item"><div class="app-item__head"><div><b>${esc(o.title)}</b> · <span class="mute">${esc(o.kindLabel)} at ${esc(o.company)}</span><br><small>Posted by ${esc(o.employer)} (${esc(o.email)}) · ${esc(o.location)} · ${o.applicants} applicant${o.applicants === 1 ? "" : "s"} · ${fmt(o.at)}</small></div><span class="st st--${o.status === "open" ? "approved" : "pending"}">${esc(o.status)}</span></div>
                <p style="margin:6px 0;white-space:pre-line">${esc(o.description.slice(0, 400))}${o.description.length > 400 ? "…" : ""}</p>
                <div class="row"><button class="btn btn--sm btn--bad" data-opp-rm="${o.id}">Remove</button></div></article>`,
            )
            .join("") || `<p class="mute">No opportunities posted.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    async function loadCourses() {
      const box = $("#courses");
      box.innerHTML = `<p class="mute">Loading…</p>`;
      const sv = $("#c-status").value;
      if (sv.startsWith("docs")) return loadDocs(sv === "docs" ? "pending" : "verified");
      if (sv === "opps") return loadOpps();
      try {
        const r = await RH.call("admin/airise/courses?status=" + $("#c-status").value);
        const link = (f) =>
          `<a href="${esc(RH.url("api/airise/file?id=" + f.id))}" target="_blank" rel="noopener">${esc(f.name)}</a>`;
        box.innerHTML =
          r.items
            .map((c) => {
              const d = c.data;
              const lessons = d.modules
                .map(
                  (m, i) =>
                    `<li><b>${esc(m.title || "Module " + (i + 1))}</b><ul>${m.lessons
                      .filter((l) => l.title)
                      .map(
                        (l) =>
                          `<li>${esc(l.title)} <small class="mute">(${esc(l.type)}, ${l.min || "?"} min)</small>${l.file ? " · " + link(l.file) : ""}</li>`,
                      )
                      .join("")}</ul></li>`,
                )
                .join("");
              const qs = d.questions
                .map(
                  (q) =>
                    `<li>${esc(q.text)}<br><small>${q.opts
                      .map((o, k) => (o ? (k === q.correct ? `<b>✓ ${esc(o)}</b>` : esc(o)) : ""))
                      .filter(Boolean)
                      .join(" · ")}</small></li>`,
                )
                .join("");
              const acts = (
                c.series && !r.super
                  ? {}
                  : {
                      review: [
                        ["publish", c.live && !c.series ? "Approve changes" : "Publish", "btn--ok"],
                        ["changes", "Ask for changes", "btn--bad"],
                        ...(c.live && !c.series ? [["unpublish", "Take down", "btn--bad"]] : []),
                      ],
                      published: c.series ? [] : [["unpublish", "Take down", "btn--bad"]],
                    }
              )[c.status];
              return `<article class="app-item"><div class="app-item__head"><div><b>${esc(c.title)}</b> · <span class="mute">${esc(c.trainer)} (${esc(c.email)})</span><br><small>${esc(d.track)} · ${esc(d.level)} · about ${d.hours} hours${c.submitted ? " · sent " + fmt(c.submitted) : ""}${c.status === "published" ? " · " + c.learners + " learners" : ""}</small></div><span class="st st--${C_ST[c.status]}">${c.live && !c.series && c.status !== "published" ? "changes to a published course: " + C_LABEL[c.status] : C_LABEL[c.status]}</span></div>
                <dl><dt>Price</dt><dd>${c.series ? `Free (Rehohub course${c.status === "review" && !r.super ? "; a super administrator approves it" : ""})` : d.price > 0 ? `₦${Number(d.price).toLocaleString("en-NG")} (trainer gets 85%)` : "Free"}</dd><dt>Summary</dt><dd>${esc(d.summary)}</dd>${d.outcomes ? `<dt>Outcomes</dt><dd>${esc(d.outcomes)}</dd>` : ""}<dt>Skills</dt><dd>${esc(d.skills.join(", ") || "None")}</dd><dt>Cover</dt><dd>${d.cover ? link(d.cover) : "None"}</dd>
                <dt>Lessons</dt><dd><ul style="margin:0;padding-left:18px">${lessons}</ul></dd><dt>Quiz</dt><dd>${qs ? `<ol style="margin:0;padding-left:18px">${qs}</ol>Pass mark ${d.pass}%` : "No quiz"}${d.scenario ? `<br>Scenario: ${esc(d.scenario)}` : ""}</dd>${c.note ? `<dt>Last note</dt><dd>${esc(c.note)}</dd>` : ""}</dl>
                <div class="row"><a class="btn btn--sm btn--ghost" href="${esc(RH.url("products/airise/learn.html?course=" + (c.series ? c.id + (c.status === "builtin" ? "" : "&preview=1") : "t" + c.id + "&preview=1")))}" target="_blank" rel="noopener">Preview</a>${(
                  acts || []
                )
                  .map(
                    ([k, t, cl]) =>
                      `<button class="btn btn--sm ${cl}" data-course="${c.id}" data-decision="${k}" data-title="${esc(c.title)}">${t}</button>`,
                  )
                  .join("")}</div></article>`;
            })
            .join("") || `<p class="mute">No courses here.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    $("#c-status").onchange = () => (courseMsg(""), loadCourses());
    $("#courses").addEventListener("click", async (e) => {
      const rm = e.target.closest("[data-opp-rm]");
      if (rm) {
        if (!confirm("Remove this opportunity? Learners will no longer see it.")) return;
        try {
          courseMsg(
            (await RH.call("admin/airise/opportunity", { method: "POST", body: { id: +rm.dataset.oppRm } })).message,
          );
          loadCourses();
        } catch (er) {
          courseMsg(er.message, true);
        }
        return;
      }
      const dd = e.target.closest("[data-dd]");
      if (dd) {
        const decision = dd.dataset.dd;
        let note = "";
        if (decision === "reject") {
          note = prompt("Why can't it be verified? (the learner gets this by email)") || "";
          if (!note.trim()) return;
        } else if (!confirm("Mark this document as verified? It will count fully in the learner's score.")) return;
        dd.disabled = true;
        try {
          const r = await RH.call("admin/airise/doc", {
            method: "POST",
            body: { id: +dd.dataset.doc, decision, note },
          });
          courseMsg(r.message);
          loadCourses();
        } catch (er) {
          courseMsg(er.message, true);
          dd.disabled = false;
        }
        return;
      }
      const b = e.target.closest("[data-decision]");
      if (!b) return;
      const k = b.dataset.decision;
      let note = "";
      if (k === "publish") {
        if (!confirm(`Publish "${b.dataset.title}" for all AiRise learners?`)) return;
      } else {
        note =
          prompt(
            k === "changes"
              ? "What should the trainer change? (they get this by email)"
              : "Why is it being taken down? (the trainer gets this by email)",
          ) || "";
        if (!note.trim()) return;
      }
      b.disabled = true;
      try {
        const r = await RH.call("admin/airise/review", {
          method: "POST",
          body: { id: /^\d+$/.test(b.dataset.course) ? +b.dataset.course : b.dataset.course, decision: k, note },
        });
        courseMsg(r.message);
        loadCourses();
      } catch (er) {
        courseMsg(er.message, true);
        b.disabled = false;
      }
    });
    // Payments to confirm: AiMove top-ups and payouts, GreenFed payments, in one list.
    const PAY_PRODUCTS = ["aimove", "greenfed", "airise"];
    $$("[data-pay]").forEach((x) => (x.hidden = !products.some((p) => PAY_PRODUCTS.includes(p))));
    const payMsg = (m, bad) =>
      ($("[data-pay-msg]").innerHTML = m ? `<div class="note ${bad ? "note--bad" : ""}">${esc(m)}</div>` : "");
    const naira = (n) => "NGN " + Number(n).toLocaleString("en-NG");
    async function loadPayments() {
      const box = $("#payments");
      if (!box) return;
      try {
        const r = await RH.call("admin/payments");
        $("[data-pay-n]").textContent = r.items.length;
        $("[data-pay-n]").hidden = !r.items.length;
        box.innerHTML =
          r.items
            .map(
              (x) =>
                `<article class="app-item"><div class="app-item__head"><div><b>${naira(x.amount)} · ${esc(x.what)}</b><br><small>${esc(x.who)} (${esc(x.email)}) · ${fmt(x.at)}</small></div><span class="st st--pending">${RH.PRODUCT_NAME[x.product]}</span></div>
                <p style="margin:6px 0">${esc(x.detail)}</p>
                ${x.error ? `<div class="note note--bad">${esc(x.error)}</div>` : ""}
                ${x.busy ? `<p class="mute">${esc(x.busy)}</p>` : x.own ? `<p class="mute">This is your own; another administrator must confirm it.</p>` : `<div class="row"><button class="btn btn--sm btn--ok" data-pay-yes data-p="${x.product}" data-id="${esc(x.id)}" data-kind="${esc(x.kind)}" data-amt="${x.amount}">${esc(x.yes)}</button><button class="btn btn--sm btn--bad" data-pay-no data-p="${x.product}" data-id="${esc(x.id)}">${esc(x.no)}</button></div>`}</article>`,
            )
            .join("") ||
          `<p class="mute">Nothing waiting. New transfers show here as soon as someone says they have paid.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    $("#payments").addEventListener("click", async (e) => {
      const b = e.target.closest("[data-pay-yes],[data-pay-no]");
      if (!b) return;
      const yes = b.hasAttribute("data-pay-yes");
      const p = b.dataset.p;
      let note = "";
      if (yes) {
        const q =
          b.dataset.kind === "payout"
            ? /Flutterwave/.test(b.textContent)
              ? `Send ${naira(b.dataset.amt)} to the rider's bank through Flutterwave now?`
              : `Have you sent ${naira(b.dataset.amt)} to the rider's bank?`
            : `Is ${naira(b.dataset.amt)} in the bank account? Only confirm once you have seen it.`;
        if (!confirm(q)) return;
      } else if (p === "greenfed") {
        note = prompt("Message to the customer (optional)", "We couldn't find your transfer in our account.");
        if (note === null) return;
      } else if (!confirm("Mark this as not received? The person is told to contact support.")) return;
      b.disabled = true;
      try {
        const r =
          p === "aimove"
            ? await RH.call("aimove/review", {
                method: "POST",
                body: { id: b.dataset.id, decision: yes ? "confirm" : "reject" },
              })
            : p === "airise"
              ? await RH.call("admin/airise/pack", {
                  method: "POST",
                  body: { id: +b.dataset.id, decision: yes ? "confirm" : "reject" },
                })
              : await RH.call("greenfed/admin", {
                  method: "POST",
                  body: { action: yes ? "confirm_payment" : "reject_payment", id: b.dataset.id, note },
                });
        payMsg(r.message || "Saved.");
        loadPayments();
      } catch (er) {
        payMsg(er.message, true);
        b.disabled = false;
      }
    });
    // Approvals (super administrators): GreenFed grocery item changes from the catalogue owner.
    const naira0 = (n) => "₦" + Number(n || 0).toLocaleString("en-NG");
    const gfPic = (id) =>
      id
        ? `<img src="${esc(RH.url("api/greenfed/image?id=" + id))}" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:10px;border:1px solid var(--line,#e5e7eb);vertical-align:middle">`
        : `<span class="mute">none</span>`;
    const GF_FIELDS = [
      ["name", "Name", (v) => esc(v)],
      ["cat", "Category", (v) => esc(v)],
      ["unit", "Unit", (v) => esc(v)],
      ["price", "Price", naira0],
      ["disc", "Discount", (v) => (v || 0) + "%"],
      ["al", "Contains", (v) => esc((v || []).join(", ") || "nothing listed")],
      ["active", "On sale", (v) => (v ? "yes" : "no")],
      ["img", "Picture", gfPic],
    ];
    const apprMsg = (m, bad) =>
      ($("[data-appr-msg]").innerHTML = m ? `<div class="note ${bad ? "note--bad" : ""}">${esc(m)}</div>` : "");
    async function loadApprovals() {
      const box = $("#approvals");
      if (!box || !user.super_admin) return;
      try {
        const r = await RH.call("admin/greenfed/items");
        const waiting = r.items.filter((it) => it.dstatus === "review");
        $("[data-appr-n]").textContent = waiting.length;
        $("[data-appr-n]").hidden = !waiting.length;
        box.innerHTML =
          r.items
            .map((it) => {
              const d = it.draft || {};
              const changed = it.del
                ? [`<tr><td colspan="3"><b>Delete this item.</b> Customers stop seeing it; past orders keep their details.</td></tr>`]
                : it.isNew
                ? GF_FIELDS.filter(([k]) => k !== "active").map(
                    ([k, l, f]) => `<tr><td>${l}</td><td colspan="2"><b>${f(d[k])}</b></td></tr>`,
                  )
                : GF_FIELDS.filter(([k]) => JSON.stringify(d[k] ?? null) !== JSON.stringify(it[k] ?? null)).map(
                    ([k, l, f]) => `<tr><td>${l}</td><td>${f(it[k])}</td><td>→ <b>${f(d[k])}</b></td></tr>`,
                  );
              const mine = it.dby === r.me;
              const acts =
                it.dstatus === "review"
                  ? mine
                    ? `<p class="mute" style="margin:0">You made this change: another super administrator must approve it.</p>`
                    : `<button class="btn btn--sm btn--ok" data-gf-appr="${esc(it.id)}" data-d="approve" data-del="${it.del ? 1 : ""}" data-name="${esc(d.name || it.name)}">Approve</button><button class="btn btn--sm btn--bad" data-gf-appr="${esc(it.id)}" data-d="changes" data-name="${esc(d.name || it.name)}">Send back</button>`
                  : `<p class="mute" style="margin:0">Sent back${it.dnote ? ": " + esc(it.dnote) : ""}. Waiting for the catalogue owner.</p>`;
              return `<article class="app-item"><div class="app-item__head"><div><b>${esc(d.name || it.name)}</b> · <span class="mute">${it.del ? "delete" : it.isNew ? "new item" : "change"}</span><br><small>From ${esc(it.by || "the catalogue owner")}${it.byEmail ? " (" + esc(it.byEmail) + ")" : ""}${it.at ? " · " + fmt(it.at) : ""}</small></div><span class="st st--${it.dstatus === "review" ? "pending" : "rejected"}">${it.dstatus === "review" ? "waiting for approval" : "sent back"}</span></div>
                <div class="tbl"><table>${it.del ? "" : `<thead><tr><th></th><th>${it.isNew ? "New item" : "Now"}</th>${it.isNew ? "" : "<th>Change</th>"}</tr></thead>`}<tbody>${changed.join("") || `<tr><td colspan="3" class="mute">No visible change</td></tr>`}</tbody></table></div>
                <div class="row">${acts}</div></article>`;
            })
            .join("") || `<p class="mute">Nothing waiting. Changes the GreenFed catalogue owner makes show here.</p>`;
      } catch (e) {
        box.innerHTML = `<div class="note note--bad">${esc(e.message)}</div>`;
      }
    }
    if ($("#approvals"))
      $("#approvals").addEventListener("click", async (e) => {
        const b = e.target.closest("[data-gf-appr]");
        if (!b) return;
        const decision = b.dataset.d;
        let note = "";
        if (decision === "approve") {
          if (!confirm(`Approve the change to "${b.dataset.name}"? Customers see it straight away.${b.dataset.del ? " The item is deleted." : ""}`)) return;
        } else {
          note = prompt("What should the catalogue owner change? (they get this by email)") || "";
          if (!note.trim()) return;
        }
        b.disabled = true;
        try {
          const r = await RH.call("greenfed/admin", {
            method: "POST",
            body: { action: "item_review", slug: b.dataset.gfAppr, decision, note },
          });
          apprMsg(r.message);
          loadApprovals();
        } catch (er) {
          apprMsg(er.message, true);
          b.disabled = false;
        }
      });
    const loaders = {
      approvals: loadApprovals,
      apps: loadApps,
      users: loadUsers,
      invites: loadInvites,
      audit: loadAudit,
      courses: loadCourses,
      payments: loadPayments,
    };
    if (products.some((p) => PAY_PRODUCTS.includes(p))) loadPayments();
    if (user.super_admin) loadApprovals(); // shows how many are waiting on the tab
    show(
      location.hash === "#approvals" && user.super_admin
        ? "approvals"
        : location.hash === "#payments" && products.some((p) => PAY_PRODUCTS.includes(p))
          ? "payments"
          : "apps",
    );
  };

  if (P[page])
    Promise.resolve()
      .then(() => P[page]())
      .catch((e) => e && e.message !== "redirect" && console.error(e));
})();
