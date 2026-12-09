/* Progressive enhancement for Carrie contact form using FormSubmit's official AJAX endpoint. */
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
    // Silently reject obvious bot submissions.
    var honey = form.querySelector('[name="_honey"]');
    if (honey && honey.value.trim()) {
      show("We could not submit your message. Please try again.", "error");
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
      show("Thank you! Your message was submitted. Carrie will receive it once the email address is activated with FormSubmit.", "success");
    } catch (error) {
      var explanation = error.name === "AbortError"
        ? "The request timed out. Please check your connection and try again."
        : "Your message could not be confirmed. Please try again, or email Carrie directly at souljourneywithcarrie@gmail.com.";
      show(explanation, "error");
    } finally {
      clearTimeout(timer);
      busy = false;
      button.disabled = false;
      button.textContent = "Send message";
    }
  });
})();
