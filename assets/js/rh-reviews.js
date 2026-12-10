/* Ratings and reviews panel shared by AiPay (stores) and AiRise (courses, classes, trainers).
   Server: api/lib/reviews.php. Usage:
     RV.panel(element, "aipay_store", 12, { title: "Reviews" })   full panel: summary, your review, list
     RV.badge(avg, count)                                          small "★ 4.6 (12)" for cards
     RV.summaries("airise_course", ["t3", "self-awareness"])        {id: {avg, count}} for listings
   Everything is escaped; nothing here trusts what reviewers typed. */
(function () {
  "use strict";
  const esc = (s) =>
    String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  const STAR = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.8l2.8 5.8 6.3.9-4.6 4.4 1.1 6.3L12 17.2l-5.6 3 1.1-6.3L2.9 9.5l6.3-.9z"/></svg>`;
  const css = `.rv{display:grid;gap:14px;font-size:15px}.rv [hidden]{display:none!important}.rv h3{margin:0;font-size:18px}
.rv-stars{display:inline-flex;gap:2px;vertical-align:middle}.rv-stars svg{width:16px;height:16px;fill:#d9dde5}.rv-stars svg.on{fill:#f5a524}
.rv-sum{display:flex;gap:22px;align-items:center;flex-wrap:wrap}.rv-big{font-size:40px;font-weight:800;line-height:1}
.rv-dist{display:grid;gap:4px;min-width:200px;flex:1 1 200px;max-width:340px}.rv-dist div{display:grid;grid-template-columns:28px 1fr 30px;gap:8px;align-items:center;font-size:13px}
.rv-dist i{display:block;height:8px;border-radius:4px;background:#eceff4;overflow:hidden}.rv-dist i b{display:block;height:100%;background:#f5a524}
.rv-box{border:1px solid rgba(127,127,127,.25);border-radius:14px;padding:14px;display:grid;gap:10px}
.rv-pick{display:flex;gap:6px}.rv-pick button{border:0;background:none;padding:2px;cursor:pointer;line-height:0}.rv-pick svg{width:32px;height:32px;fill:#d9dde5;transition:fill .1s}.rv-pick svg.on{fill:#f5a524}
.rv-pick button:focus-visible{outline:2px solid #4c7cf0;border-radius:6px}
.rv textarea{width:100%;min-height:80px;border:1px solid rgba(127,127,127,.35);border-radius:10px;padding:10px;font:inherit;color:inherit;background:transparent;resize:vertical;box-sizing:border-box}
.rv-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.rv-btn{border:0;border-radius:10px;padding:9px 16px;font:inherit;font-weight:700;cursor:pointer;background:#1f3b73;color:#fff}
.rv-btn--line{background:transparent;color:inherit;border:1px solid rgba(127,127,127,.45)}.rv-btn[disabled]{opacity:.6;cursor:default}
.rv-list{display:grid;gap:10px}.rv-item{border-top:1px solid rgba(127,127,127,.2);padding-top:10px;display:grid;gap:4px}.rv-item p{margin:0;white-space:pre-line}
.rv-meta{font-size:13px;opacity:.75}.rv-reply{margin-left:14px;padding:8px 12px;border-left:3px solid #f5a524;background:rgba(245,165,36,.08);border-radius:0 10px 10px 0}
.rv-muted{opacity:.75;margin:0}.rv-hidden{opacity:.55}.rv-err{color:#c0392b;margin:0}.rv-badge{display:inline-flex;gap:4px;align-items:center;font-weight:700;font-size:13px;white-space:nowrap}
.rv-badge svg{width:14px;height:14px;fill:#f5a524}.rv-link{background:none;border:0;padding:0;font:inherit;color:#4c7cf0;cursor:pointer;text-decoration:underline}`;
  function addCss() {
    if (document.getElementById("rv-css")) return;
    const s = document.createElement("style");
    s.id = "rv-css";
    s.textContent = css;
    document.head.appendChild(s);
  }
  const stars = (n, label) =>
    `<span class="rv-stars" role="img" aria-label="${esc(label || n + " out of 5 stars")}">${[1, 2, 3, 4, 5].map((k) => STAR.replace("<svg", `<svg class="${k <= Math.round(n) ? "on" : ""}"`)).join("")}</span>`;
  const day = (t) => {
    if (!t) return "";
    const d = new Date(String(t).replace(" ", "T") + "Z");
    return isNaN(d) ? "" : d.toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" });
  };
  const fix1 = (n) => (n == null ? "–" : Number(n).toFixed(1));
  const badge = (avg, count) =>
    addCss() || count ? `<span class="rv-badge" title="${esc(avg)} out of 5 from ${count} review${count === 1 ? "" : "s"}">${STAR}${fix1(avg)} <span style="font-weight:400;opacity:.75">(${count})</span></span>` : `<span class="rv-badge" style="font-weight:400;opacity:.75">No ratings yet</span>`;

  async function summaries(type, ids) {
    if (!ids.length) return {};
    try {
      return (await RH.call(`reviews/summary?type=${encodeURIComponent(type)}&ids=${encodeURIComponent(ids.join(","))}`)).summaries || {};
    } catch (e) {
      return {};
    }
  }

  /** Full panel in `el`. opts: title, ask (heading of the form), onChange(summary). */
  async function panel(el, type, id, opts = {}) {
    addCss();
    let pick = 0;
    let editing = false;
    const post = (path, body) => RH.call(path, { method: "POST", body });
    // Drawing a panel again in the same element replaces the earlier one's listeners.
    if (el._rvAbort) el._rvAbort.abort();
    const ac = new AbortController();
    el._rvAbort = ac;
    async function load() {
      let r;
      try {
        r = await RH.call(`reviews?type=${encodeURIComponent(type)}&id=${encodeURIComponent(id)}&limit=50`);
      } catch (e) {
        el.innerHTML = `<p class="rv-muted">${esc(e.message)}</p>`;
        return;
      }
      const s = r.summary;
      const mine = r.mine;
      if (!editing) pick = mine ? mine.stars : 0;
      const total = s.count || 0;
      const form =
        r.canReview && (editing || !mine)
          ? `<form class="rv-box" data-rv-form novalidate><b>${esc(mine ? "Edit your review" : opts.ask || "Rate and review")}</b>
            <div class="rv-pick" role="radiogroup" aria-label="Your rating">${[1, 2, 3, 4, 5].map((k) => `<button type="button" role="radio" aria-checked="${k === pick}" aria-label="${k} star${k > 1 ? "s" : ""}" data-rv-star="${k}">${STAR.replace("<svg", `<svg class="${k <= pick ? "on" : ""}"`)}</button>`).join("")}</div>
            <label><span class="rv-meta">Tell others what you think (optional)</span><textarea name="note" maxlength="1000">${esc(mine ? mine.note : "")}</textarea></label>
            <p class="rv-err" data-rv-err hidden></p>
            <div class="rv-row"><button class="rv-btn">${mine ? "Save changes" : "Post review"}</button>${mine ? `<button type="button" class="rv-btn rv-btn--line" data-rv-cancel>Cancel</button>` : ""}</div></form>`
          : mine
            ? `<div class="rv-box"><div class="rv-row" style="justify-content:space-between"><b>Your review</b><span class="rv-row">${r.canReview ? `<button type="button" class="rv-link" data-rv-edit>Edit</button>` : ""}<button type="button" class="rv-link" data-rv-del>Delete</button></span></div>
              <div>${stars(mine.stars)}</div>${mine.note ? `<p style="margin:0;white-space:pre-line">${esc(mine.note)}</p>` : ""}${mine.hidden ? `<p class="rv-meta">An administrator has hidden this review.</p>` : ""}</div>`
            : r.isOwner
              ? ""
              : r.why
                ? `<p class="rv-muted">${esc(r.why)}</p>`
                : "";
      const list = r.reviews.filter((x) => !x.mine);
      el.innerHTML = `<section class="rv">${opts.title === false ? "" : `<h3>${esc(opts.title || "Ratings and reviews")}</h3>`}
        <div class="rv-sum"><div><div class="rv-big">${fix1(s.avg)}</div>${stars(s.avg || 0, s.avg == null ? "No ratings yet" : s.avg + " out of 5")}<div class="rv-meta">${total ? `${total} rating${total === 1 ? "" : "s"}` : "No ratings yet"}</div></div>
        <div class="rv-dist">${[5, 4, 3, 2, 1].map((k) => `<div><span>${k} ★</span><i><b style="width:${total ? Math.round((s.dist[k] / total) * 100) : 0}%"></b></i><span>${s.dist[k]}</span></div>`).join("")}</div></div>
        ${form}
        ${list.length ? `<div class="rv-list">${list.map((x) => item(x, r)).join("")}</div>` : total && !mine ? "" : !total ? `<p class="rv-muted">${esc(opts.empty || "No reviews yet.")}</p>` : ""}</section>`;
      if (opts.onChange) opts.onChange(s);
    }
    const item = (x, r) => `<article class="rv-item${x.hidden ? " rv-hidden" : ""}"><div class="rv-row">${stars(x.stars)}<b>${esc(x.name)}</b><span class="rv-meta">${day(x.at)}${x.edited ? " · edited" : ""}${x.hidden ? " · hidden" : ""}</span></div>
      ${x.note ? `<p>${esc(x.note)}</p>` : ""}
      ${x.reply ? `<div class="rv-reply"><b class="rv-meta">Reply from ${esc(r.title)}</b><p>${esc(x.reply)}</p></div>` : ""}
      ${
        r.isOwner || r.canModerate
          ? `<div class="rv-row">${r.isOwner ? `<button type="button" class="rv-link" data-rv-reply="${x.id}">${x.reply ? "Edit reply" : "Reply"}</button>` : ""}${r.canModerate ? `<button type="button" class="rv-link" data-rv-hide="${x.id}" data-h="${x.hidden ? 0 : 1}">${x.hidden ? "Show again" : "Hide (breaks the rules)"}</button>` : ""}</div>
            <form data-rv-replyform="${x.id}" hidden class="rv-box"><textarea name="reply" maxlength="1000" placeholder="Write a polite public reply">${esc(x.reply || "")}</textarea><div class="rv-row"><button class="rv-btn">Post reply</button><button type="button" class="rv-btn rv-btn--line" data-rv-replycancel>Cancel</button></div></form>`
          : ""
      }</article>`;
    el.addEventListener("click", async (e) => {
      const st = e.target.closest("[data-rv-star]");
      if (st) {
        pick = +st.dataset.rvStar;
        el.querySelectorAll("[data-rv-star]").forEach((b) => {
          b.setAttribute("aria-checked", String(+b.dataset.rvStar === pick));
          b.querySelector("svg").classList.toggle("on", +b.dataset.rvStar <= pick);
        });
        return;
      }
      if (e.target.closest("[data-rv-edit]")) {
        editing = true;
        return load();
      }
      if (e.target.closest("[data-rv-cancel]")) {
        editing = false;
        return load();
      }
      if (e.target.closest("[data-rv-del]")) {
        if (!confirm("Delete your review?")) return;
        try {
          await post("reviews/delete", { type, id: String(id) });
        } catch (err) {
          alert(err.message);
        }
        editing = false;
        return load();
      }
      const rp = e.target.closest("[data-rv-reply]");
      if (rp) {
        const f = el.querySelector(`[data-rv-replyform="${rp.dataset.rvReply}"]`);
        f.hidden = !f.hidden;
        if (!f.hidden) f.reply.focus();
        return;
      }
      if (e.target.closest("[data-rv-replycancel]")) {
        e.target.closest("form").hidden = true;
        return;
      }
      const hd = e.target.closest("[data-rv-hide]");
      if (hd) {
        try {
          await post("reviews/hide", { rid: +hd.dataset.rvHide, hidden: hd.dataset.h === "1" });
        } catch (err) {
          alert(err.message);
        }
        return load();
      }
    }, { signal: ac.signal });
    el.addEventListener("submit", async (e) => {
      const f = e.target;
      e.preventDefault();
      const btn = f.querySelector(".rv-btn");
      if (f.matches("[data-rv-form]")) {
        const err = f.querySelector("[data-rv-err]");
        if (!pick) {
          err.textContent = "Choose from 1 to 5 stars.";
          err.hidden = false;
          return;
        }
        btn.disabled = true;
        try {
          await post("reviews/save", { type, id: String(id), stars: pick, note: f.note.value.trim() });
          editing = false;
          await load();
        } catch (x) {
          err.textContent = x.message;
          err.hidden = false;
          btn.disabled = false;
        }
        return;
      }
      if (f.matches("[data-rv-replyform]")) {
        btn.disabled = true;
        try {
          await post("reviews/reply", { rid: +f.dataset.rvReplyform, reply: f.reply.value.trim() });
          await load();
        } catch (x) {
          alert(x.message);
          btn.disabled = false;
        }
      }
    }, { signal: ac.signal });
    await load();
  }

  /** Reviews of everything this account owns in one product (a store, or a trainer's courses, classes and profile). */
  async function received(el, product, opts = {}) {
    addCss();
    let r;
    try {
      r = await RH.call("reviews/received?product=" + product);
    } catch (e) {
      el.innerHTML = `<p class="rv-muted">${esc(e.message)}</p>`;
      return;
    }
    const KIND = { aipay_store: "Store", airise_course: "Course", airise_class: "Class", airise_trainer: "You as a trainer" };
    el.innerHTML = `<section class="rv">${r.subjects.length ? `<div class="rv-list">${r.subjects
      .map((s) => `<div class="rv-row" style="justify-content:space-between"><span><b>${esc(KIND[s.type] || "")}${s.type === "airise_trainer" ? "" : ": " + esc(s.title)}</b></span><span>${stars(s.avg || 0)} <b>${fix1(s.avg)}</b> <span class="rv-meta">(${s.count})</span></span></div>`)
      .join("")}</div>` : `<p class="rv-muted">${esc(opts.empty || "No reviews yet.")}</p>`}
      ${r.reviews.length ? `<div class="rv-list">${r.reviews
        .map((x) => `<article class="rv-item"><div class="rv-row">${stars(x.stars)}<b>${esc(x.name)}</b><span class="rv-meta">${esc(KIND[x.type] || "")}${x.type === "airise_trainer" ? "" : ": " + esc(x.title)} · ${day(x.at)}</span></div>${x.note ? `<p>${esc(x.note)}</p>` : ""}
          ${x.reply ? `<div class="rv-reply"><b class="rv-meta">Your reply</b><p>${esc(x.reply)}</p></div>` : ""}
          <div class="rv-row"><button type="button" class="rv-link" data-rv-reply="${x.id}">${x.reply ? "Edit reply" : "Reply"}</button></div>
          <form data-rv-replyform="${x.id}" hidden class="rv-box"><textarea name="reply" maxlength="1000" placeholder="Write a polite public reply">${esc(x.reply || "")}</textarea><div class="rv-row"><button class="rv-btn">Post reply</button><button type="button" class="rv-btn rv-btn--line" data-rv-replycancel>Cancel</button></div></form></article>`)
        .join("")}</div>` : ""}</section>`;
    if (el.dataset.rvBound) return;
    el.dataset.rvBound = "1";
    el.addEventListener("click", (e) => {
      const rp = e.target.closest("[data-rv-reply]");
      if (rp) {
        const f = el.querySelector(`[data-rv-replyform="${rp.dataset.rvReply}"]`);
        f.hidden = !f.hidden;
        if (!f.hidden) f.reply.focus();
      }
      if (e.target.closest("[data-rv-replycancel]")) e.target.closest("form").hidden = true;
    });
    el.addEventListener("submit", async (e) => {
      const f = e.target;
      if (!f.matches("[data-rv-replyform]")) return;
      e.preventDefault();
      f.querySelector(".rv-btn").disabled = true;
      try {
        await RH.call("reviews/reply", { method: "POST", body: { rid: +f.dataset.rvReplyform, reply: f.reply.value.trim() } });
      } catch (x) {
        alert(x.message);
      }
      received(el, product, opts);
    });
  }

  window.RV = { panel, received, badge, summaries, stars, css: addCss };
})();
