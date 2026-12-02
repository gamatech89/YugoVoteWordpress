/**
 * Stranica liste: „Podeli listu“ / „Podeli moj broj 1“ i blagi poziv gostu da napravi nalog.
 *
 * Broj 1 = stavka sa najvišom ocenom u panelu „Moji glasovi“ (#vlpPanelList, data-vote-value).
 * Link: stranica liste + ?glas=<ID> (server crta karticu „Moj broj 1“); bez glasova čist link liste.
 * Telefon: Web Share meni; računar: Kopiraj link / WhatsApp / Facebook.
 */
(function () {
  "use strict";

  var cfg = window.ygvListShare || {};

  function myTop() {
    var best = null;
    document.querySelectorAll("#vlpPanelList .vlp-panel__item[data-item-id]").forEach(function (el) {
      var v = parseInt(el.getAttribute("data-vote-value"), 10) || 0;
      if (!best || v > best.value) {
        var item = document.querySelector('.vlp-item[data-item-id="' + el.getAttribute("data-item-id") + '"]');
        var t = item && item.querySelector(".vlp-item__title a, .vlp-item__title");
        best = {
          id: el.getAttribute("data-item-id"),
          value: v,
          title: ((t && t.textContent) || "").replace(/\s+/g, " ").trim(),
        };
      }
    });
    return best && best.title ? best : null;
  }

  function shareData(root) {
    var title = root.getAttribute("data-title") || document.title;
    var url = new URL(root.getAttribute("data-url") || location.href, location.origin);
    url.search = "";
    url.hash = "";
    var top = myTop();
    if (top) {
      url.searchParams.set("glas", top.id);
      return { title: title, url: url.toString(), text: "Moj broj 1 na listi „" + title + "“: " + top.title + ". Ko je tvoj?" };
    }
    return { title: title, url: url.toString(), text: "Glasaj na listi „" + title + "“. Ko je tvoj broj 1?" };
  }

  function count(listId) {
    if (!cfg.api || !listId) return;
    try {
      fetch(cfg.api + listId + "/share", { method: "POST", credentials: "same-origin", keepalive: true }).catch(function () {});
    } catch (e) {}
  }

  function copy(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (resolve, reject) {
      var ta = document.createElement("textarea");
      ta.value = text;
      ta.setAttribute("readonly", "");
      ta.style.position = "fixed";
      ta.style.opacity = "0";
      document.body.appendChild(ta);
      ta.select();
      var ok = document.execCommand("copy");
      ta.remove();
      ok ? resolve() : reject(new Error("copy"));
    });
  }

  function bind(root) {
    var btn = root.querySelector("[data-ygv-list-share-btn]");
    var panel = root.querySelector(".vlp-share__fallback");
    var status = root.querySelector(".vlp-share__status");
    var listId = root.getAttribute("data-list-id");
    if (!btn || !panel) return;

    var say = function (msg) {
      if (status) status.textContent = msg;
    };
    var refreshLinks = function () {
      var d = shareData(root);
      var wa = panel.querySelector("[data-ygv-list-share-wa]");
      var fb = panel.querySelector("[data-ygv-list-share-fb]");
      if (wa) wa.href = "https://wa.me/?text=" + encodeURIComponent(d.text + " " + d.url);
      if (fb) fb.href = "https://www.facebook.com/sharer/sharer.php?u=" + encodeURIComponent(d.url);
      return d;
    };

    panel.querySelectorAll("[data-ygv-list-share-wa], [data-ygv-list-share-fb]").forEach(function (a) {
      a.addEventListener("click", function () {
        refreshLinks();
        count(listId);
      });
    });
    var copyBtn = panel.querySelector("[data-ygv-list-share-copy]");
    if (copyBtn) {
      copyBtn.addEventListener("click", function () {
        var d = refreshLinks();
        copy(d.text + " " + d.url).then(
          function () {
            say("Link je kopiran. Nalepi ga u poruku.");
            count(listId);
          },
          function () {
            say(d.url);
          }
        );
      });
    }

    btn.addEventListener("click", function () {
      var d = refreshLinks();
      if (navigator.share) {
        navigator.share(d).then(
          function () {
            count(listId);
          },
          function (e) {
            if (e && e.name === "AbortError") return; // zatvoren meni
            panel.hidden = false;
            btn.setAttribute("aria-expanded", "true");
          }
        );
        return;
      }
      panel.hidden = !panel.hidden;
      btn.setAttribute("aria-expanded", panel.hidden ? "false" : "true");
    });
  }

  /* ---------- poziv gostu: posle 3. glasa, najviše jednom nedeljno ---------- */

  var NUDGE_KEY = "ygv_reg_nudge_until";
  var NUDGE_AFTER = 3;

  function nudgeAllowed() {
    if (document.body.classList.contains("logged-in")) return false;
    try {
      return (parseInt(localStorage.getItem(NUDGE_KEY), 10) || 0) < Date.now();
    } catch (e) {
      return false;
    }
  }

  function snooze(days) {
    try {
      localStorage.setItem(NUDGE_KEY, String(Date.now() + days * 864e5));
    } catch (e) {}
  }

  function showNudge() {
    if (document.querySelector(".ygv-nudge") || !nudgeAllowed()) return;
    snooze(7); // i ako se samo zatvori stranica: ne ponavljati odmah
    var box = document.createElement("div");
    box.className = "ygv-nudge";
    box.setAttribute("role", "dialog");
    box.setAttribute("aria-label", "Napravi nalog");
    box.innerHTML =
      '<button type="button" class="ygv-nudge__close" aria-label="Zatvori">×</button>' +
      '<p class="ygv-nudge__title">Tvoj glas može da vredi više</p>' +
      '<p class="ygv-nudge__text">Sa nalogom skupljaš nivoe kroz kvizove, a viši nivo ti donosi bonus poene kad glasaš na listama.</p>' +
      '<div class="ygv-nudge__actions">' +
      '<a class="ygv-nudge__cta" href="/registracija/">Napravi nalog besplatno</a>' +
      '<button type="button" class="ygv-nudge__later">Kasnije</button>' +
      "</div>";
    document.body.appendChild(box);
    requestAnimationFrame(function () {
      box.classList.add("is-visible");
    });
    var close = function () {
      box.classList.remove("is-visible");
      setTimeout(function () {
        box.remove();
      }, 250);
    };
    box.querySelector(".ygv-nudge__close").addEventListener("click", close);
    box.querySelector(".ygv-nudge__later").addEventListener("click", close);
  }

  function watchPanel() {
    var list = document.getElementById("vlpPanelList");
    if (!list) return;
    var panelShare = document.querySelector(".vlp-share--panel");
    var start = list.querySelectorAll(".vlp-panel__item").length;
    var nudgeTimer = 0;
    var sync = function () {
      var n = list.querySelectorAll(".vlp-panel__item").length;
      if (panelShare) panelShare.hidden = n === 0;
      // Samo glasovi u ovoj poseti (ne oni već sačuvani od ranije)
      // posle poruke „Glas zabeležen“ (3,5 s), da se ne preklapaju
      if (n >= NUDGE_AFTER && n > start && !nudgeTimer) nudgeTimer = setTimeout(showNudge, 3800);
    };
    sync();
    new MutationObserver(sync).observe(list, { childList: true });
  }

  function init() {
    document.querySelectorAll("[data-ygv-list-share]").forEach(bind);
    watchPanel();
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
