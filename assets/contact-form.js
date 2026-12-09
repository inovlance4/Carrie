/* Progressive enhancement for Carrie contact form with server-side reCAPTCHA verification. */
(function () {
  "use strict";
  var form = document.getElementById("carrie-contact-form");
  if (!form || !window.fetch) return;
  var button = form.querySelector('button[type="submit"]');
  var status = document.getElementById("contact-form-status");
  var fallback = document.getElementById("contact-hosted-fallback");
  var busy = false;

  fallback.addEventListener("click", function () {
    if (busy || !form.reportValidity()) return;
    var alternate = document.createElement("form");
    alternate.method = "post";
    alternate.action = "https://formsubmit.co/souljourneywithcarrie@gmail.com";
    var fields = new FormData(form);
    fields.delete("g-recaptcha-response");
    fields.set("_captcha", "true");
    fields.set("_subject", "New Soul Journey Healing inquiry");
    fields.set("_template", "table");
    fields.set("_next", "https://souljourneywithcarrie.com/contact/thank-you/");
    fields.forEach(function (value, name) {
      var input = document.createElement("input");
      input.type = "hidden";
      input.name = name;
      input.value = value;
      alternate.appendChild(input);
    });
    document.body.appendChild(alternate);
    alternate.submit();
  });

  function show(message, type) {
    if (!status) return;
    status.textContent = message;
    status.classList.remove("is-success", "is-error");
    if (type) status.classList.add("is-" + type);
  }
  form.addEventListener("submit", async function (event) {
    event.preventDefault();
    if (busy) return;
    if (!form.reportValidity()) return;
    if (typeof window.grecaptcha?.getResponse !== "function" || !window.grecaptcha.getResponse()) {
      show("Please complete the reCAPTCHA checkbox before sending.", "error");
      return;
    }
    busy = true;
    fallback.hidden = true;
    button.disabled = true;
    button.textContent = "Sending…";
    show("Sending your message…", "");
    var controller = new AbortController();
    var timer = setTimeout(function () { controller.abort(); }, 25000);
    try {
      var values = Object.fromEntries(new FormData(form).entries());
      // A missing checkbox must be an explicit "No", never inferred as consent.
      values.marketing_email_consent = form.elements.marketing_email_consent.checked
        ? "Yes, I consent to promotional email" : "No";
      var response = await fetch(form.action, {
        method: "POST",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        body: JSON.stringify(values),
        signal: controller.signal
      });
      var result;
      try { result = await response.json(); } catch (_) { result = null; }
      var accepted = response.ok && result &&
        (result.success === "true" || result.success === true);
      if (!accepted) {
        var details = (result && typeof result.message === "string") ? result.message : "";
        throw new Error(details || "Submission could not be confirmed.");
      }
      window.location.assign("/contact/thank-you/");
    } catch (error) {
      var explanations = {
        captcha_failed: "The CAPTCHA check expired or was rejected. Please complete it again.",
        verification_unavailable: "The CAPTCHA service is temporarily unavailable. You can use the alternate form below.",
        delivery_unconfirmed: "The email service did not confirm delivery. You can use the alternate form below.",
        invalid_fields: "One or more fields were rejected. Please review your name, email, topic, and message."
      };
      var explanation = explanations[error.message] || (error.name === "AbortError"
        ? "The request timed out before delivery could be confirmed. You can use the alternate form below."
        : "The form server did not return a confirmation. You can use the alternate form below.");
      fallback.hidden = error.message === "captcha_failed" || error.message === "invalid_fields";
      show(explanation, "error");
    } finally {
      if (typeof window.grecaptcha?.reset === "function") window.grecaptcha.reset();
      clearTimeout(timer);
      busy = false;
      button.disabled = false;
      button.textContent = "Send message";
    }
  });
})();
