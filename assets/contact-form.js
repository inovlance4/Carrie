/* Progressive enhancement for Carrie contact form with server-side reCAPTCHA verification. */
(function () {
  "use strict";
  var form = document.getElementById("carrie-contact-form");
  if (!form || !window.fetch) return;
  var button = form.querySelector('button[type="submit"]');
  var status = document.getElementById("contact-form-status");
  var busy = false;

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
    if (!window.grecaptcha || !window.grecaptcha.getResponse()) {
      show("Please complete the reCAPTCHA checkbox before sending.", "error");
      return;
    }
    busy = true;
    button.disabled = true;
    button.textContent = "Sending…";
    show("Sending your message…", "");
    var controller = new AbortController();
    var timer = setTimeout(function () { controller.abort(); }, 20000);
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
      form.reset();
      show("Thank you! Your message was submitted successfully. Carrie will receive it after her FormSubmit address has been activated.", "success");
    } catch (error) {
      var explanation = error.name === "AbortError"
        ? "The request timed out. Please check your connection and try again."
        : "Your message could not be confirmed. Please try again, or email Carrie directly at souljourneywithcarrie@gmail.com.";
      show(error.message === "captcha_failed" ? "Please complete a new reCAPTCHA check and try again." : explanation, "error");
    } finally {
      if (window.grecaptcha) window.grecaptcha.reset();
      clearTimeout(timer);
      busy = false;
      button.disabled = false;
      button.textContent = "Send message";
    }
  });
})();
