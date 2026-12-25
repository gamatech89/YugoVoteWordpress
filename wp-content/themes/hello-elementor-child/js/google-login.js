/* Prijava preko Google-a: crta zvanično dugme i šalje ID token serveru. */
(function () {
  "use strict";
  var cfg = window.ygvGoogle;
  var box = document.querySelector(".ygv-google-btn");
  if (!cfg || !box) return;
  var msg = document.querySelector(".ygv-google-msg");
  var busy = false;

  function show(text) {
    msg.textContent = text;
    msg.hidden = false;
  }

  function onCredential(res) {
    if (busy) return;
    busy = true;
    msg.hidden = true;
    box.style.opacity = "0.5";

    var data = new URLSearchParams({
      action: "ygv_google_login",
      nonce: cfg.nonce,
      credential: res.credential,
      redirect_to: new URLSearchParams(location.search).get("redirect_to") || "",
    });

    fetch(cfg.ajaxurl, { method: "POST", body: data, credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (r && r.success) {
          location.href = r.data.redirect;
          return;
        }
        throw new Error((r && r.data && r.data.message) || "");
      })
      .catch(function (e) {
        busy = false;
        box.style.opacity = "";
        show(e instanceof SyntaxError || e instanceof TypeError || !e.message
          ? "Greška pri komunikaciji sa serverom. Pokušajte ponovo."
          : e.message);
      });
  }

  function render() {
    google.accounts.id.initialize({ client_id: cfg.clientId, callback: onCredential, ux_mode: "popup" });
    google.accounts.id.renderButton(box, {
      type: "standard",
      theme: "outline",
      size: "large",
      text: "continue_with",
      logo_alignment: "center",
      locale: "sr-Latn",
      width: Math.min(400, Math.max(200, box.clientWidth)),
    });
  }

  var tries = 0;
  (function wait() {
    if (window.google && google.accounts && google.accounts.id) return render();
    if (++tries > 50) return show("Google prijava trenutno nije dostupna. Koristite email i lozinku.");
    setTimeout(wait, 200);
  })();
})();
