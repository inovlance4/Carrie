const guideForm = document.querySelector("#guide-signup");
if (guideForm) {
  const status = document.querySelector("#guide-status");
  const button = guideForm.querySelector("button");
  guideForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (button.disabled) return;
    button.disabled = true;
    status.textContent = "Sending your guide…";
    try {
      const response = await fetch(guideForm.action, {
        method: "POST",
        body: new URLSearchParams(new FormData(guideForm)),
        headers: { Accept: "application/json" },
        signal: AbortSignal.timeout(15000)
      });
      const result = await response.json();
      if (response.ok && result.success === true) {
        guideForm.reset();
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ event: "free_guide_request" });
      }
      status.textContent = result.message;
    } catch {
      status.textContent = "We couldn’t confirm the email was sent. Please try again in a moment.";
    } finally {
      button.disabled = false;
    }
  });
}
