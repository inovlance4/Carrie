/* Soul Journey Healing: privacy-first, basic consent manager.
 * Optional GTM tags are not downloaded until consent is given.
 * Review every new GTM tag's additional consent settings before publishing.
 */
(function () {
  "use strict";
  var KEY = "sjh_consent_v1";
  var DAYS = 180;
  var GTM = "GTM-5DK7MDVQ";
  var current = null;
  var gtmStarted = false;

  window.dataLayer = window.dataLayer || [];
  window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
  var denied = {
    analytics_storage: "denied",
    ad_storage: "denied",
    ad_user_data: "denied",
    ad_personalization: "denied",
    functionality_storage: "granted",
    security_storage: "granted",
    personalization_storage: "denied"
  };
  window.gtag("consent", "default", denied);
  window.gtag("set", "ads_data_redaction", true);
  window.gtag("set", "url_passthrough", false);

  function getChoice() {
    try {
      var saved = JSON.parse(localStorage.getItem(KEY) || "null");
      if (saved && saved.version === 1 && saved.at && Date.now() - saved.at < DAYS * 86400000 &&
          typeof saved.analytics === "boolean" && typeof saved.marketing === "boolean") return saved;
    } catch (e) {}
    return null;
  }
  function allow(choice) {
    window.gtag("consent", "update", {
      analytics_storage: choice.analytics ? "granted" : "denied",
      ad_storage: choice.marketing ? "granted" : "denied",
      ad_user_data: choice.marketing ? "granted" : "denied",
      ad_personalization: choice.marketing ? "granted" : "denied",
      personalization_storage: "denied"
    });
    if ((choice.analytics || choice.marketing) && !gtmStarted) {
      gtmStarted = true;
      window.dataLayer.push({ "gtm.start": Date.now(), event: "gtm.js" });
      var script = document.createElement("script");
      script.async = true;
      script.src = "https://www.googletagmanager.com/gtm.js?id=" + encodeURIComponent(GTM);
      document.head.appendChild(script);
    }
  }
  current = getChoice();
  if (current) allow(current);

  document.addEventListener("click", function (event) {
    if (!current || !current.analytics || !(event.target instanceof Element)) return;
    if (event.target.closest('a[href^="mailto:" i]')) {
      window.dataLayer.push({ event: "email_click" });
    }
  });

  function buildUI() {
    var root = document.createElement("div");
    root.id = "sjh-consent-root";
    root.innerHTML =
      '<section class="sjh-consent-banner" role="region" aria-label="Cookie choices" id="sjh-consent-banner" hidden>' +
        '<div class="sjh-consent-copy"><strong>Your privacy matters</strong>' +
        '<p>We use essential storage to remember your preferences. With your permission, we also use optional analytics to improve the website and marketing technologies where enabled. You can reject optional tracking or change your choices anytime. <a href="/cookie-policy/">Cookie Policy</a> · <a href="/privacy-policy/">Privacy Policy</a></p></div>' +
        '<div class="sjh-consent-actions"><button type="button" data-consent="reject">Reject optional</button><button type="button" data-consent="customize">Customize</button><button type="button" class="sjh-consent-primary" data-consent="accept">Accept all</button></div>' +
      '</section>' +
      '<div class="sjh-consent-modal" id="sjh-consent-modal" hidden>' +
        '<div class="sjh-consent-shade" data-consent="close"></div>' +
        '<section class="sjh-consent-dialog" role="dialog" aria-modal="true" aria-labelledby="sjh-consent-title">' +
          '<h2 id="sjh-consent-title">Privacy preferences</h2><p>Choose which optional technologies may run on this website.</p>' +
          '<div class="sjh-consent-item"><strong>Essential</strong><span>Always active: remembering consent and basic website functions.</span></div>' +
          '<label class="sjh-consent-item sjh-consent-check"><input type="checkbox" id="sjh-consent-analytics"><span><strong>Analytics</strong><small>Google Analytics and Microsoft Clarity when configured through GTM. Helps us understand page use.</small></span></label>' +
          '<label class="sjh-consent-item sjh-consent-check"><input type="checkbox" id="sjh-consent-marketing"><span><strong>Marketing tracking</strong><small>Optional advertising or remarketing technologies if enabled in the future. This is not email subscription consent.</small></span></label>' +
          '<div class="sjh-consent-dialog-actions"><button type="button" data-consent="reject">Reject optional</button><button type="button" class="sjh-consent-primary" data-consent="save">Save my choices</button></div>' +
        '</section>' +
      '</div>';
    document.body.appendChild(root);
    var banner = document.getElementById("sjh-consent-banner");
    var modal = document.getElementById("sjh-consent-modal");
    var analytics = document.getElementById("sjh-consent-analytics");
    var marketing = document.getElementById("sjh-consent-marketing");
    var prefs = document.createElement("button");
    prefs.type = "button";
    prefs.className = "sjh-cookie-settings";
    prefs.textContent = "Cookie preferences";
    prefs.setAttribute("aria-label", "Change cookie preferences");
    var footer = document.querySelector("footer");
    if (footer) footer.appendChild(prefs);
    else document.body.appendChild(prefs);

    function openPrefs() {
      var stored = getChoice();
      analytics.checked = stored ? stored.analytics : false;
      marketing.checked = stored ? stored.marketing : false;
      modal.hidden = false;
      document.body.classList.add("sjh-consent-open");
      document.querySelector("#sjh-consent-modal [data-consent='save']").focus();
    }
    function closePrefs() {
      modal.hidden = true;
      document.body.classList.remove("sjh-consent-open");
    }
    function saveChoice(a, m) {
      var wasLoaded = gtmStarted;
      var prev = current;
      current = { version: 1, analytics: Boolean(a), marketing: Boolean(m), at: Date.now() };
      try { localStorage.setItem(KEY, JSON.stringify(current)); } catch (e) {}
      // When withdrawing consent, reload to prevent already-loaded tags continuing to run.
      window.gtag("consent", "update", {
        analytics_storage: a ? "granted" : "denied",
        ad_storage: m ? "granted" : "denied",
        ad_user_data: m ? "granted" : "denied",
        ad_personalization: m ? "granted" : "denied"
      });
      banner.hidden = true;
      closePrefs();
      if (wasLoaded && prev && ((prev.analytics && !a) || (prev.marketing && !m))) {
        location.reload();
        return;
      }
      allow(current);
    }
    prefs.addEventListener("click", openPrefs);
    root.addEventListener("click", function (ev) {
      var button = ev.target.closest("[data-consent]");
      if (!button) return;
      var action = button.getAttribute("data-consent");
      if (action === "accept") saveChoice(true, true);
      else if (action === "reject") saveChoice(false, false);
      else if (action === "customize") openPrefs();
      else if (action === "save") saveChoice(analytics.checked, marketing.checked);
      else if (action === "close") closePrefs();
    });
    document.addEventListener("keydown", function (ev) { if (ev.key === "Escape" && !modal.hidden) closePrefs(); });
    if (!current) banner.hidden = false;
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", buildUI);
  else buildUI();
})();
