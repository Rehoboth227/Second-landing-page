/* AiRise trainer studio: list a trainer's courses and upload a new one in four steps
   (details, curriculum, assessment, review and submit).
   Courses are saved on the server (api/lib/airise.php) and reviewed by AiRise administrators
   before learners see them. Files upload straight away in 4 MB pieces to private storage. */
(() => {
  "use strict";
  const { COURSES, esc, ic } = window.AiRise;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const SKILLS = COURSES.slice(0, 9).map((c) => c.title);
  const api = (path, body) => RH.call(path, body === undefined ? {} : { method: "POST", body });
  let mine = [];
  async function reload() {
    const st = await api("airise/state");
    mine = st.mine || [];
    renderCourses();
    if (st.seriesOwner) await loadSeries();
  }

  // ---------------------------------------------------------------- Rehohub's own courses (course owner only)
  let series = [];
  const S_STATUS = {
    builtin: "Built-in outline",
    draft: "Draft",
    review: "Waiting for approval",
    changes: "Changes requested",
    published: "Published",
  };
  const isSeries = () => typeof editing === "string" && editing.startsWith("s:");
  async function loadSeries() {
    const r = await api("airise/series");
    if (!r.editable) return;
    series = r.items;
    $("[data-series-box]").hidden = false;
    $("[data-series-rows]").innerHTML = series
      .map((c) => {
        const st = c.status === "published" ? "published" : c.status === "builtin" ? "draft" : c.status;
        const view = `<a class="btn btn--ghost btn--sm" href="learn.html?course=${esc(c.id)}${c.status !== "builtin" ? "&preview=1" : ""}">Preview</a>`;
        const acts =
          c.status === "review"
            ? `<button class="btn btn--ghost btn--sm" type="button" data-s-withdraw="${esc(c.id)}">Withdraw</button>`
            : `<button class="btn btn--ghost btn--sm" type="button" data-s-edit="${esc(c.id)}">Edit</button>${
                ["draft", "changes"].includes(c.status)
                  ? ` <button class="btn btn--ghost btn--sm" type="button" data-s-discard="${esc(c.id)}">Discard draft</button>`
                  : ""
              }`;
        return `<tr>
        <td><div class="who"><span class="avatar ${c.live ? "" : "avatar--soft"}">${c.n === 10 ? "RT" : "C" + c.n}</span><div><b>${esc(c.title)}</b><small>${c.live ? "Learners see your published version" : "Learners see the built-in outline"}</small>${c.status === "changes" && c.note ? `<small style="color:var(--red)">Super admin: ${esc(c.note)}</small>` : ""}</div></div></td>
        <td><span class="status status--${st}">${S_STATUS[c.status]}</span></td>
        <td>${c.learners || "—"}</td>
        <td style="white-space:nowrap">${c.updated ? esc(fmtDay(c.updated)) : "—"}</td>
        <td style="white-space:nowrap">${acts} ${view}</td>
      </tr>`;
      })
      .join("");
  }
  document.addEventListener("click", async (e) => {
    const ed = e.target.closest("[data-s-edit]");
    const wd = e.target.closest("[data-s-withdraw]");
    const dc = e.target.closest("[data-s-discard]");
    if (ed) {
      const c = series.find((x) => x.id === ed.dataset.sEdit);
      fill(c.data);
      editing = "s:" + c.id;
      syncSeries();
      show("create");
      step(0);
      toast(c.status === "changes" ? "Make the changes, then send it again" : `Editing ${c.title}`);
    }
    if (wd || dc) {
      if (dc && !confirm("Discard this draft? Learners keep the current version.")) return;
      try {
        const r = await api("airise/series", {
          slug: (wd || dc).dataset[wd ? "sWithdraw" : "sDiscard"],
          action: wd ? "withdraw" : "discard",
        });
        toast(r.message);
        await loadSeries();
      } catch (er) {
        toast(er.message);
      }
    }
  });
  // Rehohub courses are always free: hide the price while editing one.
  function syncSeries() {
    const fs = form.pricing[0].closest("fieldset");
    fs.style.display = isSeries() ? "none" : "";
    if (isSeries()) form.pricing.value = "free";
    syncPrice();
    const sb = $("[data-submit]");
    sb.innerHTML = isSeries() ? sb.dataset.label.replace("Submit for review", "Send for approval") : sb.dataset.label;
  }

  const toast = (msg) => {
    const t = $(".toast");
    t.querySelector("span").textContent = msg;
    t.classList.add("is-on");
    clearTimeout(toast.t);
    toast.t = setTimeout(() => t.classList.remove("is-on"), 3200);
  };
  const size = (b) => (b > 1048576 ? (b / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(b / 1024)) + " KB");
  const STATUS = { published: "Published", review: "In review", draft: "Draft", changes: "Changes requested" };
  const fmtDay = (t) =>
    new Date(String(t).replace(" ", "T") + "Z").toLocaleDateString("en-GB", {
      day: "numeric",
      month: "short",
      year: "numeric",
    });

  // ---------------------------------------------------------------- tabs
  const tabs = $$('[role="tab"]');
  const show = (id) => {
    tabs.forEach((t) => t.setAttribute("aria-selected", String(t.dataset.tab === id)));
    $$(".panel").forEach((p) => (p.hidden = p.id !== id));
    $$(".side__link[data-tab-link]").forEach((a) => a.toggleAttribute("aria-current", a.dataset.tabLink === id));
    if (id === "courses") renderCourses();
    if (id === "payouts") loadPayouts();
    if (id === "reviews" && window.RV)
      RV.received($("[data-my-reviews]"), "airise", { empty: "No ratings yet. They appear here as learners rate your courses, classes and you." });
    window.scrollTo({ top: 0, behavior: "smooth" });
  };
  tabs.forEach((t) => t.addEventListener("click", () => show(t.dataset.tab)));
  document.addEventListener("click", (e) => {
    const a = e.target.closest("[data-tab-link]");
    if (!a) return;
    e.preventDefault();
    document.body.classList.remove("nav-open");
    show(a.dataset.tabLink);
  });

  // ---------------------------------------------------------------- my courses
  function renderCourses() {
    const n = (st) => mine.filter((c) => c.status === st).length;
    $("[data-kpis]").innerHTML = [
      ["Published", n("published")],
      ["In review", n("review")],
      ["Drafts", n("draft") + n("changes")],
      ["Learners", mine.reduce((a, c) => a + (c.learners || 0), 0)],
    ]
      .map(([l, v]) => `<div class="kpi card"><small>${l}</small><b>${v}</b></div>`)
      .join("");
    $("[data-course-rows]").innerHTML =
      mine
        .map((c) => {
          const d = c.data;
          const editable = c.status === "draft" || c.status === "changes";
          // A published course can be edited; the edit goes back to AiRise and learners keep the approved version.
          const acts = c.live
            ? c.status === "published"
              ? `<button class="btn btn--ghost btn--sm" type="button" data-edit="${c.id}">Edit</button> <a class="btn btn--ghost btn--sm" href="learn.html?course=t${c.id}">View</a>`
              : c.status === "review"
                ? `<button class="btn btn--ghost btn--sm" type="button" data-withdraw="${c.id}">Withdraw</button> <a class="btn btn--ghost btn--sm" href="learn.html?course=t${c.id}&preview=1">Preview edits</a>`
                : `<button class="btn btn--ghost btn--sm" type="button" data-edit="${c.id}">Continue editing</button> <button class="btn btn--ghost btn--sm" type="button" data-discard="${c.id}">Discard edits</button>`
            : editable
              ? `<button class="btn btn--ghost btn--sm" type="button" data-edit="${c.id}">${c.status === "draft" ? "Continue" : "Make changes"}</button> <button class="btn btn--ghost btn--sm" type="button" data-del="${c.id}" aria-label="Delete draft ${esc(c.title)}">${ic("trash")}</button>`
              : `<a class="btn btn--ghost btn--sm" href="learn.html?course=t${c.id}">Preview</a>`;
          const liveNote =
            c.live && c.status !== "published"
              ? `<small style="color:var(--muted,#64748b)">Edits ${c.status === "review" ? "waiting for approval" : "not sent yet"}: learners still see the approved version</small>`
              : "";
          return `<tr>
        <td><div class="who"><span class="avatar ${c.status === "published" ? "" : "avatar--soft"}">${esc(c.title.slice(0, 2).toUpperCase())}</span><div><b>${esc(c.title)}</b><small>${esc(d.track)} · ${d.modules.length} modules · ${c.lessons} lessons · ${d.price > 0 ? "₦" + Number(d.price).toLocaleString("en-NG") : "Free"}</small>${c.status === "changes" && c.note ? `<small style="color:var(--red)">AiRise: ${esc(c.note)}</small>` : ""}${liveNote}</div></div></td>
        <td>${(d.skills.length ? d.skills : ["Not mapped"])
          .slice(0, 2)
          .map((x) => `<span class="pill pill--navy">${esc(x)}</span>`)
          .join(" ")}</td>
        <td><span class="status status--${c.status}">${c.live && c.status !== "published" ? (c.status === "review" ? "Edits in review" : c.status === "changes" ? "Changes requested" : "Published · editing") : STATUS[c.status]}</span></td>
        <td>${c.learners || "—"}</td>
        <td style="white-space:nowrap">${esc(fmtDay(c.updated))}</td>
        <td style="white-space:nowrap">${acts}</td>
      </tr>`;
        })
        .join("") ||
      `<tr><td colspan="6">No courses yet. Use <b>Upload a course</b> to create your first one.</td></tr>`;
  }
  document.addEventListener("click", async (e) => {
    const b = e.target.closest("[data-edit]");
    const del = e.target.closest("[data-del]");
    const back = e.target.closest("[data-withdraw],[data-discard]");
    if (back) {
      const discard = !!back.dataset.discard;
      if (discard && !confirm("Discard your edits? The approved version stays as it is.")) return;
      try {
        const r = await api("airise/course", {
          id: +(back.dataset.discard || back.dataset.withdraw),
          action: discard ? "discard" : "withdraw",
        });
        await reload();
        toast(r.message);
      } catch (er) {
        toast(er.message);
      }
      return;
    }
    if (del) {
      if (!confirm("Delete this draft? This cannot be undone.")) return;
      try {
        await api("airise/course", { id: +del.dataset.del, action: "delete" });
        await reload();
        toast("Draft deleted");
      } catch (er) {
        toast(er.message);
      }
    }
    if (!b) return;
    const c = mine.find((x) => x.id === +b.dataset.edit);
    if (c) {
      fill(c.data);
      editing = c.id;
      show("create");
      step(0);
      toast(
        c.status === "changes"
          ? "Make the changes, then submit again"
          : c.live
            ? "Editing a published course: after you submit, AiRise approves the changes before learners see them"
            : "Draft loaded",
      );
    }
  });

  // ---------------------------------------------------------------- wizard
  const form = $("#course-form");
  const steps = $$(".wstep", form);
  const stepper = $$(".stepper li");
  let at = 0;
  function step(i) {
    at = i;
    steps.forEach((s, k) => (s.hidden = k !== i));
    stepper.forEach((li, k) => {
      li.toggleAttribute("aria-current", k === i);
      if (k === i) li.setAttribute("aria-current", "step");
      li.classList.toggle("is-done", k < i);
    });
    $("[data-back]").disabled = i === 0;
    $("[data-next]").hidden = i === steps.length - 1;
    $("[data-submit]").hidden = i !== steps.length - 1;
    if (i === steps.length - 1) renderSummary();
    $("#create").scrollIntoView({ behavior: "smooth", block: "start" });
  }

  // Validation per step
  function check(i) {
    let ok = true;
    $$(".field", steps[i]).forEach((f) => f.classList.remove("has-err"));
    const need = (el, cond) => {
      if (!cond) {
        el.closest(".field").classList.add("has-err");
        ok = false;
      }
    };
    if (i === 0) {
      need(form.title, form.title.value.trim().length >= 5);
      need(form.summary, form.summary.value.trim().length >= 30);
      need($('[name="skills"]', form), isSeries() || $$('[name="skills"]:checked', form).length > 0);
      need(form.hours, Number(form.hours.value) > 0);
    }
    if (i === 1) {
      const titled = $$(".lrow [data-l=title]", form).filter((x) => x.value.trim()).length;
      if (!titled) {
        toast("Add at least one lesson with a title");
        ok = false;
      }
      const rows = $$(".lrow", form).filter((r) => $("[data-l=title]", r).value.trim());
      const noText = rows.find(
        (r) =>
          $("[data-l=type]", r).value === "Reading" &&
          $("[data-l=html]", r).innerText.trim().length < 20 &&
          !$("[data-l=html] table", r),
      );
      const badPq = rows
        .filter((r) => $("[data-l=type]", r).value === "Practice activity")
        .flatMap((r) => $$(".pq", r))
        .find((q) => !$("[data-q=text]", q).value.trim() || !$("input[type=radio]:checked", q));
      if (ok && noText) {
        toast("Type or paste the text for each Reading lesson");
        $("[data-l=html]", noText).focus();
        ok = false;
      } else if (ok && badPq) {
        toast("Each practice question needs text and a correct answer");
        badPq.scrollIntoView({ block: "center" });
        ok = false;
      }
    }
    if (i === 2) {
      const qs = $$(".q", qWrap);
      const bad = qs.find((q) => !$("[data-q=text]", q).value.trim() || !$("input[type=radio]:checked", q));
      if (qs.length && bad) {
        toast("Each question needs text and a correct answer");
        bad.scrollIntoView({ block: "center" });
        ok = false;
      }
    }
    if (i === 3) {
      need(
        $("#agree-rights"),
        $$(".checks input", form).every((c) => c.checked),
      );
    }
    if (!ok) {
      const f = $(".has-err", steps[i]);
      if (f) f.scrollIntoView({ block: "center" });
    }
    return ok;
  }
  $("[data-next]").addEventListener("click", () => check(at) && step(at + 1));
  $("[data-back]").addEventListener("click", () => at > 0 && step(at - 1));
  stepper.forEach((li, k) =>
    li.addEventListener("click", () => {
      if (k < at || check(at)) step(k);
    }),
  );

  // Skills chips
  $("[data-skills]").innerHTML = SKILLS.map(
    (s) => `<label class="chip"><input type="checkbox" name="skills" value="${esc(s)}"><span>${esc(s)}</span></label>`,
  ).join("");

  // Drop zones (cover image + lesson files)
  // Uploads go to the server in 4 MB pieces; the zone keeps the stored file's id, name, type and size.
  async function upload(file, use, onPct) {
    const st = await api("airise/upload/start", { name: file.name, size: file.size, use });
    let off = 0;
    let out = null;
    while (off < file.size) {
      const r = await RH.raw("airise/upload/chunk?id=" + st.id + "&offset=" + off, file.slice(off, off + st.chunk));
      off = r.received;
      onPct(Math.round((off / file.size) * 100));
      if (r.done) out = r.file;
    }
    return out;
  }
  const fileHtml = (f, extra = "") =>
    `<div class="file">${ic(/^video/.test(f.mime || f.type || "") ? "play-circle" : /^image/.test(f.mime || f.type || "") ? "image" : "file")}<span>${esc(f.name)}</span><em>${extra || size(f.size)}</em></div>`;
  let uploading = 0;
  function bindDrop(zone) {
    const input = $("input[type=file]", zone);
    const out = zone.parentElement.querySelector("[data-files]");
    const isCover = zone.hasAttribute("data-cover");
    const showFiles = async (files) => {
      if (!files.length) return;
      const f = files[0];
      if (out) out.innerHTML = fileHtml(f, "Uploading 0%");
      if (zone.hasAttribute("data-preview") && f.type.startsWith("image")) {
        const r = new FileReader();
        r.onload = () => {
          const img =
            $("img.preview", zone) ||
            zone.appendChild(
              Object.assign(document.createElement("img"), { className: "preview", alt: "Cover preview" }),
            );
          img.src = r.result;
        };
        r.readAsDataURL(f);
      }
      uploading++;
      try {
        const saved = await upload(f, isCover ? "cover" : "lesson", (p) => {
          if (out) out.innerHTML = fileHtml(f, `Uploading ${p}%`);
        });
        zone.dataset.file = JSON.stringify(saved);
        if (out) out.innerHTML = fileHtml(saved);
      } catch (er) {
        zone.removeAttribute("data-file");
        if (out)
          out.innerHTML = `<div class="file" style="color:var(--red)">${ic("file")}<span>${esc(f.name)}</span><em>Not uploaded</em></div>`;
        toast(er.message);
      }
      uploading--;
    };
    input.addEventListener("change", () => showFiles(input.files));
    ["dragenter", "dragover"].forEach((ev) =>
      zone.addEventListener(ev, (e) => {
        e.preventDefault();
        zone.classList.add("is-over");
      }),
    );
    ["dragleave", "drop"].forEach((ev) => zone.addEventListener(ev, () => zone.classList.remove("is-over")));
    zone.addEventListener("drop", (e) => {
      e.preventDefault();
      showFiles(e.dataTransfer.files);
    });
  }
  bindDrop($("[data-cover]"));

  // Curriculum builder
  const modWrap = $("[data-modules]");
  // Each lesson type has its own content: Video and Document upload a file, Reading is typed or pasted text, and a
  // Practice activity is multiple-choice questions learners pass before the next module opens. (Live sessions are
  // run in Cohorts.)
  const TYPES = ["Video", "Document", "Reading", "Practice activity"];
  const ACCEPT = { Video: ".mp4,.m4v,.webm,.mov,.mp3,.m4a,.wav,.ogg", Document: ".pdf,.ppt,.pptx,.doc,.docx" };
  const DROP_LABEL = { Video: "Upload video or audio", Document: "Upload PDF, slides or Word document" };
  const pqHtml = (q = { text: "", opts: ["", "", "", ""], correct: -1 }) => {
    const name = "p" + Date.now() + Math.random().toString(16).slice(2, 8);
    return `<div class="q pq"><div class="q__head"><b data-pqn></b><input class="inp" data-q="text" type="text" placeholder="Practice question" value="${esc(q.text)}" aria-label="Practice question"><button class="x-btn" type="button" data-del-pq aria-label="Remove question">${ic("trash")}</button></div>
      <div class="q__opts">${q.opts.map((o, i) => `<label class="q__opt"><input type="radio" name="${name}" ${q.correct === i ? "checked" : ""} aria-label="Mark option ${"ABCD"[i]} correct"><input class="inp" data-q="opt" type="text" placeholder="Option ${"ABCD"[i]}" value="${esc(o)}"></label>`).join("")}</div></div>`;
  };
  const lessonRow = (l = {}) => {
    const type = l.type === "Live session" ? "Reading" : TYPES.includes(l.type) ? l.type : "Video";
    return `<div class="lrow" draggable="true" data-type="${type}">
      <span class="grip" title="Drag to reorder">${ic("grip")}</span>
      <input class="inp" data-l="title" type="text" placeholder="Lesson title" value="${esc(l.title || "")}" aria-label="Lesson title">
      <select class="inp" data-l="type" aria-label="Lesson type">${TYPES.map((t) => `<option ${type === t ? "selected" : ""}>${t}</option>`).join("")}</select>
      <input class="inp" data-l="min" type="number" min="1" placeholder="Mins" value="${esc(l.min || "")}" aria-label="Duration in minutes">
      <button class="x-btn" type="button" data-del-lesson aria-label="Remove lesson">${ic("trash")}</button>
      <div class="lrow__file" data-part="file" ${ACCEPT[type] ? "" : "hidden"}><label class="drop"${l.file && ACCEPT[type] ? ` data-file='${esc(JSON.stringify(l.file))}'` : ""}>${ic("upload")}<span><b data-drop-label>${DROP_LABEL[type] || DROP_LABEL.Video}</b></span><input type="file" accept="${ACCEPT[type] || ACCEPT.Video}" aria-label="Upload lesson file"></label><div data-files>${l.file && ACCEPT[type] ? fileHtml(l.file) : ""}</div></div>
      <div class="lrow__file" data-part="text" ${type === "Reading" ? "" : "hidden"}>${rteHtml(l)}</div>
      <div class="lrow__file" data-part="practice" ${type === "Practice activity" ? "" : "hidden"}>
        <p class="note" style="margin:0 0 8px">Learners answer these before the next module opens. Select the circle next to each correct answer. They need the course pass mark to finish the activity.</p>
        <div data-pqs>${(l.questions || []).map(pqHtml).join("")}</div>
        <button class="btn btn--ghost btn--sm" type="button" data-add-pq>${ic("plus")} Add practice question</button></div>
    </div>`;
  };
  // ---- Reading lessons: a small formatting editor (bold, italic, headings, lists, quote, tables).
  // What it produces is cleaned here and again on the server, which keeps only the same safe formatting.
  const RT_TAGS = ["P", "BR", "B", "STRONG", "I", "EM", "U", "UL", "OL", "LI", "H3", "H4", "BLOCKQUOTE", "TABLE", "THEAD", "TBODY", "TR", "TH", "TD", "HR"];
  const RT_RENAME = { H1: "H3", H2: "H3", H5: "H4", H6: "H4", DIV: "P", SECTION: "P", ARTICLE: "P" };
  const RT_DROP = ["SCRIPT", "STYLE", "IFRAME", "OBJECT", "EMBED", "TEMPLATE", "SVG", "MATH", "HEAD", "TITLE", "META", "LINK", "NOSCRIPT", "IMG", "VIDEO", "AUDIO"];
  function cleanRich(html) {
    const src = new DOMParser().parseFromString(`<div>${html || ""}</div>`, "text/html").body.firstChild;
    const out = document.createElement("div");
    const walk = (from, to) => {
      from.childNodes.forEach((n) => {
        if (n.nodeType === 3) return to.appendChild(document.createTextNode(n.nodeValue));
        if (n.nodeType !== 1 || RT_DROP.includes(n.tagName)) return;
        // Word and Google Docs mark bold and italic with styles: keep them as tags.
        const st = n.getAttribute("style") || "";
        let tag = RT_RENAME[n.tagName] || n.tagName;
        if (tag === "SPAN" && /font-weight:\s*(bold|[6-9]00)/i.test(st)) tag = "B";
        else if (tag === "SPAN" && /font-style:\s*italic/i.test(st)) tag = "I";
        if (n.tagName === "B" && /font-weight:\s*normal/i.test(st)) tag = "SPAN"; // Google Docs wraps everything in <b style="font-weight:normal">
        if (!RT_TAGS.includes(tag)) return walk(n, to);
        const el = document.createElement(tag);
        if (tag === "TD" || tag === "TH")
          ["colspan", "rowspan"].forEach((a) => {
            const v = parseInt(n.getAttribute(a), 10);
            if (v > 1 && v <= 20) el.setAttribute(a, v);
          });
        to.appendChild(el);
        walk(n, el);
      });
    };
    walk(src, out);
    out.querySelectorAll("p").forEach((p) => !p.textContent.trim() && !p.querySelector("br,table") && p.remove());
    return out.innerHTML;
  }
  const textToRich = (t) =>
    String(t || "")
      .split(/\n\s*\n/)
      .filter((x) => x.trim())
      .map((x) => `<p>${esc(x.trim()).replace(/\n/g, "<br>")}</p>`)
      .join("");
  const RT_BTNS = [
    ["bold", "<b>B</b>", "Bold (Ctrl+B)"],
    ["italic", "<i>I</i>", "Italic (Ctrl+I)"],
    ["underline", "<u>U</u>", "Underline (Ctrl+U)"],
    ["|"],
    ["h3", "H", "Heading"],
    ["h4", "h", "Small heading"],
    ["p", "¶", "Normal text"],
    ["|"],
    ["insertUnorderedList", "• List", "Bulleted list"],
    ["insertOrderedList", "1. List", "Numbered list"],
    ["quote", "❝", "Quote"],
    ["|"],
    ["table", "▦ Table", "Insert a table"],
    ["row", "+ Row", "Add a row below"],
    ["col", "+ Col", "Add a column to the right"],
    ["delrow", "− Row", "Delete this row"],
    ["delcol", "− Col", "Delete this column"],
    ["|"],
    ["removeFormat", "Clear", "Clear formatting"],
    ["undo", "↶", "Undo"],
    ["redo", "↷", "Redo"],
  ];
  const rteHtml = (l) => `<div class="rte"><div class="rte__bar" role="toolbar" aria-label="Formatting">${RT_BTNS.map((b) =>
    b[0] === "|" ? '<span class="sep" aria-hidden="true"></span>' : `<button type="button" data-rt="${b[0]}" title="${b[2]}" aria-label="${b[2]}">${b[1]}</button>`,
  ).join("")}</div><div class="rte__area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Reading text" data-l="html" data-placeholder="Type or paste the reading here. Use the toolbar for bold, headings, lists and tables.">${cleanRich(l.html || textToRich(l.text))}</div></div>`;
  function rtCommand(area, cmd) {
    area.focus();
    const sel = getSelection();
    const node = sel.anchorNode && (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement);
    const cell = node && area.contains(node) ? node.closest("td,th") : null;
    const block = { h3: "<h3>", h4: "<h4>", p: "<p>", quote: "<blockquote>" };
    if (block[cmd]) return document.execCommand("formatBlock", false, block[cmd]);
    if (cmd === "table") {
      const head = `<tr><th>Heading</th><th>Heading</th><th>Heading</th></tr>`;
      const row = `<tr><td><br></td><td><br></td><td><br></td></tr>`;
      return document.execCommand("insertHTML", false, `<table><thead>${head}</thead><tbody>${row}${row}</tbody></table><p><br></p>`);
    }
    if (["row", "col", "delrow", "delcol"].includes(cmd)) {
      if (!cell) return toast("Click inside a table cell first");
      const tr = cell.parentElement;
      const table = cell.closest("table");
      const i = [...tr.children].indexOf(cell);
      if (cmd === "row") {
        const n = tr.cloneNode(false);
        [...tr.children].forEach(() => n.appendChild(Object.assign(document.createElement("td"), { innerHTML: "<br>" })));
        (tr.parentElement.tagName === "THEAD" ? table.tBodies[0] || table.appendChild(document.createElement("tbody")) : tr.parentElement).insertBefore(
          n,
          tr.parentElement.tagName === "THEAD" ? (table.tBodies[0] || {}).firstChild || null : tr.nextSibling,
        );
      }
      if (cmd === "col")
        table.querySelectorAll("tr").forEach((r) => {
          const ref = r.children[i];
          const c = document.createElement(r.parentElement.tagName === "THEAD" ? "th" : "td");
          c.innerHTML = "<br>";
          r.insertBefore(c, ref ? ref.nextSibling : null);
        });
      if (cmd === "delrow") tr.remove();
      if (cmd === "delcol") table.querySelectorAll("tr").forEach((r) => r.children[i] && r.children[i].remove());
      if (!table.querySelector("td,th")) table.remove();
      return;
    }
    document.execCommand(cmd, false, null);
  }
  const numberPq = (row) => $$("[data-pqn]", row).forEach((b, i) => (b.textContent = "P" + (i + 1)));
  function addModule(m = { title: "", lessons: [{}] }) {
    const d = document.createElement("div");
    d.className = "module";
    d.innerHTML = `<div class="module__head"><b data-mnum></b><input class="inp" data-m="title" type="text" placeholder="Module title, e.g. The SHIFT model" value="${esc(m.title)}" aria-label="Module title"><button class="x-btn" type="button" data-del-module aria-label="Remove module">${ic("trash")}</button></div>
      <div class="lessons-edit">${m.lessons.map(lessonRow).join("")}</div>
      <button class="btn btn--ghost btn--sm" type="button" data-add-lesson style="margin-top:12px">${ic("plus")} Add lesson</button>`;
    modWrap.appendChild(d);
    $$(".drop", d).forEach(bindDrop);
    $$(".lrow", d).forEach(numberPq);
    number();
  }
  const number = () => $$("[data-mnum]", modWrap).forEach((b, i) => (b.textContent = `Module ${i + 1}`));
  $("[data-add-module]").addEventListener("click", () => addModule());
  modWrap.addEventListener("change", (e) => {
    const sel = e.target.closest("[data-l=type]");
    if (!sel) return;
    const row = sel.closest(".lrow");
    const t = sel.value;
    row.dataset.type = t;
    $("[data-part=file]", row).hidden = !ACCEPT[t];
    $("[data-part=text]", row).hidden = t !== "Reading";
    $("[data-part=practice]", row).hidden = t !== "Practice activity";
    if (ACCEPT[t]) {
      const drop = $(".drop", row);
      $("input[type=file]", drop).accept = ACCEPT[t];
      $("[data-drop-label]", drop).textContent = DROP_LABEL[t];
      // A file of the other kind (e.g. a PDF on a lesson switched to Video) doesn't belong any more.
      const f = drop.dataset.file ? JSON.parse(drop.dataset.file) : null;
      const ext = f ? "." + String(f.name).split(".").pop().toLowerCase() : "";
      if (f && !ACCEPT[t].split(",").includes(ext)) {
        drop.removeAttribute("data-file");
        $("[data-files]", row).innerHTML = "";
      }
    }
    if (t === "Practice activity" && !$$(".pq", row).length) {
      $("[data-pqs]", row).insertAdjacentHTML("beforeend", pqHtml());
      numberPq(row);
    }
  });
  // Formatting buttons keep the text selection (mousedown) and act on the lesson's own editor.
  modWrap.addEventListener("mousedown", (e) => {
    if (e.target.closest("[data-rt]")) e.preventDefault();
  });
  modWrap.addEventListener("paste", (e) => {
    const area = e.target.closest(".rte__area");
    if (!area) return;
    e.preventDefault();
    const html = e.clipboardData.getData("text/html");
    const text = e.clipboardData.getData("text/plain");
    document.execCommand("insertHTML", false, html ? cleanRich(html) : textToRich(text));
  });
  modWrap.addEventListener("drop", (e) => {
    if (e.target.closest(".rte__area") && e.dataTransfer && e.dataTransfer.files.length) e.preventDefault(); // no pictures in text
  });
  modWrap.addEventListener("click", (e) => {
    const rb = e.target.closest("[data-rt]");
    if (rb) rtCommand($(".rte__area", rb.closest(".rte")), rb.dataset.rt);
    if (e.target.closest("[data-add-pq]")) {
      const row = e.target.closest(".lrow");
      $("[data-pqs]", row).insertAdjacentHTML("beforeend", pqHtml());
      numberPq(row);
      $(".pq:last-child [data-q=text]", row).focus();
    }
    if (e.target.closest("[data-del-pq]")) {
      const row = e.target.closest(".lrow");
      e.target.closest(".pq").remove();
      numberPq(row);
    }
    if (e.target.closest("[data-add-lesson]")) {
      const wrap = $(".lessons-edit", e.target.closest(".module"));
      wrap.insertAdjacentHTML("beforeend", lessonRow());
      bindDrop($(".lrow:last-child .drop", wrap));
      $(".lrow:last-child [data-l=title]", wrap).focus();
    }
    if (e.target.closest("[data-del-lesson]")) {
      const row = e.target.closest(".lrow");
      if ($$(".lrow", row.parentElement).length > 1) row.remove();
      else toast("A module needs at least one lesson");
    }
    if (e.target.closest("[data-del-module]")) {
      if ($$(".module", modWrap).length > 1) {
        e.target.closest(".module").remove();
        number();
      } else toast("A course needs at least one module");
    }
  });
  // Drag to reorder lessons within a module
  let dragged = null;
  modWrap.addEventListener("dragstart", (e) => {
    const r = e.target.closest(".lrow");
    if (r && !e.target.closest("input,select,label,textarea,.pq,.rte")) {
      dragged = r;
      r.style.opacity = ".5";
    }
  });
  modWrap.addEventListener("dragend", () => {
    if (dragged) dragged.style.opacity = "";
    dragged = null;
  });
  modWrap.addEventListener("dragover", (e) => {
    const over = e.target.closest(".lrow");
    if (!dragged || !over || over === dragged || over.parentElement !== dragged.parentElement) return;
    e.preventDefault();
    const after = e.clientY > over.getBoundingClientRect().top + over.offsetHeight / 2;
    over.parentElement.insertBefore(dragged, after ? over.nextSibling : over);
  });

  // Assessment builder
  const qWrap = $("[data-questions]");
  function addQuestion(q = { text: "", opts: ["", "", "", ""], correct: -1 }) {
    const n = $$(".q", qWrap).length + 1;
    const d = document.createElement("div");
    d.className = "q";
    const name = "c" + Date.now() + Math.random().toString(16).slice(2, 6);
    d.innerHTML = `<div class="q__head"><b>Q${n}</b><input class="inp" data-q="text" type="text" placeholder="Question" value="${esc(q.text)}" aria-label="Question ${n}"><button class="x-btn" type="button" data-del-q aria-label="Remove question">${ic("trash")}</button></div>
      <div class="q__opts">${q.opts.map((o, i) => `<label class="q__opt"><input type="radio" name="${name}" ${q.correct === i ? "checked" : ""} aria-label="Mark option ${"ABCD"[i]} correct"><input class="inp" data-q="opt" type="text" placeholder="Option ${"ABCD"[i]}" value="${esc(o)}"></label>`).join("")}</div>
      <p class="note">Select the circle next to the correct answer.</p>`;
    qWrap.appendChild(d);
    $("[data-qcount]").textContent = $$(".q", qWrap).length;
  }
  $("[data-add-q]").addEventListener("click", () => addQuestion());
  qWrap.addEventListener("click", (e) => {
    if (!e.target.closest("[data-del-q]")) return;
    e.target.closest(".q").remove();
    $$(".q__head b", qWrap).forEach((b, i) => (b.textContent = "Q" + (i + 1)));
    $("[data-qcount]").textContent = $$(".q", qWrap).length;
  });

  // ---------------------------------------------------------------- collect / fill
  function collect() {
    const modules = $$(".module", modWrap).map((m) => ({
      title: $("[data-m=title]", m).value.trim(),
      lessons: $$(".lrow", m).map((r) => ({
        title: $("[data-l=title]", r).value.trim(),
        type: $("[data-l=type]", r).value,
        min: $("[data-l=min]", r).value,
        file: ACCEPT[$("[data-l=type]", r).value] && $(".drop", r).dataset.file ? JSON.parse($(".drop", r).dataset.file) : null,
        html: $("[data-l=type]", r).value === "Reading" ? cleanRich($("[data-l=html]", r).innerHTML) : "",
        text: $("[data-l=type]", r).value === "Reading" ? $("[data-l=html]", r).innerText.trim() : "",
        questions:
          $("[data-l=type]", r).value === "Practice activity"
            ? $$(".pq", r).map((q) => ({
                text: $("[data-q=text]", q).value.trim(),
                opts: $$("[data-q=opt]", q).map((o) => o.value.trim()),
                correct: $$("input[type=radio]", q).findIndex((x) => x.checked),
              }))
            : [],
      })),
    }));
    return {
      title: form.title.value.trim(),
      track: form.track.value,
      level: form.level.value,
      hours: form.hours.value,
      summary: form.summary.value.trim(),
      outcomes: form.outcomes.value.trim(),
      skills: $$('[name="skills"]:checked', form).map((c) => c.value),
      cover: $("[data-cover]").dataset.file ? JSON.parse($("[data-cover]").dataset.file) : null,
      modules,
      questions: $$(".q", qWrap).map((q) => ({
        text: $("[data-q=text]", q).value.trim(),
        opts: $$("[data-q=opt]", q).map((o) => o.value.trim()),
        correct: $$("input[type=radio]", q).findIndex((r) => r.checked),
      })),
      scenario: form.scenario.value.trim(),
      pass: form.pass.value,
      price: form.pricing.value === "paid" ? Number(form.price.value) || 0 : 0,
    };
  }
  function fill(d) {
    form.reset();
    ["title", "track", "level", "hours", "summary", "outcomes", "scenario", "pass"].forEach(
      (k) => d[k] !== undefined && (form[k].value = d[k]),
    );
    $$('[name="skills"]', form).forEach((c) => (c.checked = d.skills.includes(c.value)));
    form.pricing.value = d.price > 0 ? "paid" : "free";
    form.price.value = d.price > 0 ? d.price : "";
    syncPrice();
    const cz = $("[data-cover]");
    const pv = $("img.preview", cz);
    if (pv) pv.remove();
    if (d.cover) {
      cz.dataset.file = JSON.stringify(d.cover);
      $("[data-cover-files]").innerHTML = fileHtml(d.cover);
      cz.appendChild(
        Object.assign(document.createElement("img"), {
          className: "preview",
          alt: "Cover preview",
          src: RH.url("api/airise/file?id=" + d.cover.id),
        }),
      );
    } else {
      cz.removeAttribute("data-file");
      $("[data-cover-files]").innerHTML = "";
    }
    modWrap.innerHTML = "";
    (d.modules.length ? d.modules : [{ title: "", lessons: [{}] }]).forEach(addModule);
    qWrap.innerHTML = "";
    d.questions.forEach(addQuestion);
    $("[data-qcount]").textContent = d.questions.length;
  }
  let editing = null;

  // ---------------------------------------------------------------- price and payouts
  let SHARE = 85;
  function syncPrice() {
    const paid = form.pricing.value === "paid";
    $("[data-price-box]").hidden = !paid;
    $("[data-price-note]").textContent = paid
      ? `Learners pay once to open the course. You receive ${SHARE}% of the price, paid into your payout account (Payouts tab) by Flutterwave.`
      : "Free courses are open to every learner.";
  }
  form.addEventListener("change", (e) => e.target.name === "pricing" && syncPrice());
  const naira = (n) => "₦" + Math.round(n).toLocaleString("en-NG");
  async function loadPayouts() {
    let r;
    try {
      r = await api("airise/payout");
    } catch (e) {
      $("[data-payout-intro]").textContent = e.message;
      return;
    }
    SHARE = r.share;
    const pf = $("#payoutF");
    $("[data-banks]").innerHTML =
      `<option value="">Choose…</option>` + r.banks.map((b) => `<option>${esc(b)}</option>`).join("");
    if (r.account) {
      pf.bank_name.value = r.account.bank_name;
      pf.account_number.value = r.account.account_number;
      pf.account_name.value = r.account.account_name;
    }
    $("[data-payout-intro]").innerHTML =
      `When a learner buys one of your paid courses, <b>${r.share}% of the price</b> is paid into this account by Flutterwave, usually the next working day. ` +
      (r.account
        ? r.linked
          ? `<b>Linked</b>${r.verified_name ? ` (${esc(r.verified_name)})` : ""}.`
          : r.online
            ? `<b>Not linked yet</b>: save it again, or check the details.`
            : `Saved.`
        : `Add it before you send a paid course for review.`);
    $("[data-sales]").innerHTML = r.sales.length
      ? `<p style="margin:0 0 10px"><b>${r.sales.length} sale${r.sales.length === 1 ? "" : "s"}</b> · you have earned <b>${naira(r.earned)}</b></p><div class="table"><table><thead><tr><th>Course</th><th>Learner</th><th>Price</th><th>Your ${r.share}%</th><th>Date</th></tr></thead><tbody>${r.sales
          .map(
            (s) =>
              `<tr><td>${esc(s.course)}</td><td>${esc(s.learner)}</td><td>${naira(s.price)}</td><td><b>${naira(s.share)}</b></td><td>${esc(String(s.at).slice(0, 10))}</td></tr>`,
          )
          .join("")}</tbody></table></div>`
      : `<p class="note" style="margin:0">No sales yet. Make a course paid on the Upload a course tab.</p>`;
  }
  $("#payoutF").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = e.target;
    const btn = $("button[type=submit]", f);
    btn.disabled = true;
    const m = $("[data-payout-msg]");
    try {
      const r = await api("airise/payout", {
        bank_name: f.bank_name.value,
        account_number: f.account_number.value.trim(),
        account_name: f.account_name.value.trim(),
      });
      m.hidden = false;
      m.textContent = r.message;
      await loadPayouts();
    } catch (er) {
      m.hidden = false;
      m.textContent = er.message;
    }
    btn.disabled = false;
  });

  function renderSummary() {
    const d = collect();
    const lessons = d.modules.reduce((a, m) => a + m.lessons.filter((l) => l.title).length, 0);
    const files = d.modules.reduce((a, m) => a + m.lessons.filter((l) => l.file).length, 0);
    const mins = d.modules.reduce((a, m) => a + m.lessons.reduce((b, l) => b + (Number(l.min) || 0), 0), 0);
    $("[data-summary]").innerHTML = [
      ["Course", d.title || "Untitled"],
      ["Track and level", `${d.track} · ${d.level}`],
      ["Mapped to", d.skills.join(", ") || "None selected"],
      ["Structure", `${d.modules.length} modules · ${lessons} lessons`],
      ["Files attached", `${files} of ${lessons} lessons${d.cover ? " · cover image" : ""}`],
      ["Lesson time", `${Math.round((mins / 60) * 10) / 10} hours (estimate: ${d.hours || "?"} hours)`],
      ["Quiz", `${d.questions.length} multiple-choice questions${d.scenario ? " · scenario task" : ""}`],
      ["Pass mark", `${d.pass}%`],
      [
        "Price",
        d.price > 0
          ? `₦${d.price.toLocaleString("en-NG")} · you receive ${SHARE}% (₦${Math.floor((d.price * SHARE) / 100).toLocaleString("en-NG")}) per sale`
          : "Free",
      ],
    ]
      .map(([k, v]) => `<div><small>${k}</small><b>${esc(v)}</b></div>`)
      .join("");
  }

  async function store(action) {
    if (uploading) {
      toast("Wait for the uploads to finish");
      return null;
    }
    try {
      if (isSeries()) {
        const r = await api("airise/series", { slug: editing.slice(2), data: collect(), action });
        await loadSeries();
        toast(r.message);
        return r;
      }
      const r = await api("airise/course", { id: editing || 0, data: collect(), action });
      editing = r.id;
      await reload();
      toast(r.message);
      return r;
    } catch (er) {
      toast(er.message);
      return null;
    }
  }
  function resetForm() {
    editing = null;
    syncSeries();
    form.reset();
    modWrap.innerHTML = "";
    addModule({ title: "", lessons: [{}, {}] });
    qWrap.innerHTML = "";
    addQuestion();
    $("[data-qcount]").textContent = 1;
    $("[data-cover]").removeAttribute("data-file");
    const pv = $("[data-cover] img.preview");
    if (pv) pv.remove();
    $("[data-cover-files]").innerHTML = "";
    syncPrice();
    step(0);
  }
  $("[data-save-draft]").addEventListener("click", () => {
    if (!form.title.value.trim()) {
      toast("Give the course a title before saving");
      form.title.focus();
      return;
    }
    store("save");
  });
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!check(3)) return;
    const btn = $("[data-submit]");
    btn.disabled = true;
    const r = await store("submit");
    btn.disabled = false;
    if (!r) return;
    resetForm();
    show("courses");
  });

  // Start
  $("[data-submit]").dataset.label = $("[data-submit]").innerHTML;
  addModule({ title: "", lessons: [{}, {}] });
  addQuestion();
  step(0);
  renderCourses();
  reload().catch((er) => toast(er.message));
  if (["#create", "#guidelines", "#reviews", "#payouts"].includes(location.hash)) show(location.hash.slice(1));
})();
