/**
 * Keeps the first-party `_sbp` cookie in line with Google Consent Mode's `ad_storage`.
 * Shared by the Stape CMS plugins, which all ship this file unedited.
 *
 * config.endpoint       Relative URL that answers a POST with Set-Cookie: _sbp. Not needed with `write`.
 * config.cookieDomains  Domains to delete `_sbp` on, parents included. The host-only cookie is always deleted.
 * config.write          Optional function (done) that replaces the POST. It must call done(), also after a failure.
 *
 * Returns { whenSettled(callback) }: callback runs when the write for a granted `ad_storage` has succeeded or
 * failed. With no write to wait for, it runs at once or on the next tick. There is no time limit.
 */
function stapeConsentReader(config) {
  var COOKIE = '_sbp';
  var UNCONFIRMED_MARKER = '_sbp_unconfirmed';
  var DEADLINE_DELAY = 2000;

  var GRANTED = 'granted';
  var REFUSED = 'refused';
  var PENDING = 'pending';
  var NO_SIGNAL = 'no signal';

  var write = config.write || postToEndpoint;
  var cookieDomains = config.cookieDomains || [];

  var dataLayer;
  var dataLayerConsent = {};
  var consent = NO_SIGNAL;
  var tcfReport;
  var deadlineTimer;
  var deadlinePassed = false;
  var triedWithoutSignal = false;
  var listensToGoogle = false;
  var listensToTcf = false;
  var writing = false;
  var settledCallbacks = [];

  function readDataLayerEntry(entry) {
    // Pages push undefined entries and consent commands without a state. Google ignores both.
    if (!entry) return;
    if (entry.event === 'gtm.load') startDeadline();
    if (entry[0] === 'consent' && entry[2] && entry[2].ad_storage) rememberConsentCommand(entry);
  }

  function rememberConsentCommand(command) {
    var granted = command[2].ad_storage === 'granted';
    if (command[1] === 'update') {
      dataLayerConsent.update = granted;
    } else if (command[1] === 'default') {
      // Only Google knows the visitor's region, so a default for any region counts if it denies, never if it grants.
      if (granted && command[2].region) return;
      dataLayerConsent.default = granted && dataLayerConsent.default !== false;
      if (!granted && !command[2].region) dataLayerConsent.deniedEverywhere = true;
    }
  }

  // Google's old snippet `dataLayer = [{...}]` can replace the array after this reader has attached to it.
  function attachToDataLayer() {
    window.dataLayer = window.dataLayer || [];
    if (window.dataLayer === dataLayer) return;

    var layer = window.dataLayer;
    var originalPush = layer.push;
    dataLayer = layer;
    layer.forEach(readDataLayerEntry);
    layer.push = function () {
      Array.prototype.forEach.call(arguments, readDataLayerEntry);
      evaluateOnNextTick();
      return originalPush.apply(layer, arguments);
    };
  }

  // Undocumented by Google. It also holds what a CMP template inside GTM decided, which dataLayer never gets.
  function getGoogleConsentState() {
    var ics = window.google_tag_data && window.google_tag_data.ics;
    return ics && ics.addListener ? ics : null;
  }

  function subscribe() {
    var ics = getGoogleConsentState();
    if (ics && !listensToGoogle) {
      listensToGoogle = true;
      ics.addListener(['ad_storage'], evaluateOnNextTick);
    }
    if (typeof window.__tcfapi === 'function' && !listensToTcf) {
      listensToTcf = true;
      window.__tcfapi('addEventListener', 2, function (tcData) {
        tcfReport = tcData;
        evaluateOnNextTick();
        if (deadlinePassed) startDeadline();
      });
    }
  }

  function readConsent() {
    var ics = getGoogleConsentState();
    var googleKnows = !!ics && (ics.usedDefault || ics.usedUpdate);
    var adStorage = googleKnows ? readGoogleConsent(ics) : readDataLayerConsent();

    // A CMP can report to TCF first and send `ad_storage` later.
    if (adStorage === NO_SIGNAL && deadlinePassed) return readTcfConsent();
    return adStorage;
  }

  function readDataLayerConsent() {
    var adStorage = interpretAdStorage(dataLayerConsent);
    var deniedForRegionsOnly = adStorage === PENDING && !dataLayerConsent.deniedEverywhere;
    // Google may still find that the visitor is outside those regions. The deadline ends the wait.
    if (deniedForRegionsOnly && !deadlinePassed && readTcfConsent() === NO_SIGNAL) return NO_SIGNAL;
    return adStorage;
  }

  function interpretAdStorage(state) {
    if (typeof state.update === 'boolean') return state.update ? GRANTED : REFUSED;
    if (typeof state.default === 'boolean') return state.default ? GRANTED : PENDING;
    return NO_SIGNAL;
  }

  function readGoogleConsent(ics) {
    var state = ics.entries.ad_storage || {};
    // While a TCF CMP's window is open, Google reports a denial whatever the visitor chose before.
    if (state.update === false && isTcfWindowOpen()) return PENDING;
    return interpretAdStorage(state);
  }

  function readTcfConsent() {
    // The report is null when the TCF API failed.
    if (!tcfReport || tcfReport.gdprApplies === false) return NO_SIGNAL;
    // A report sent before the visitor's choice is known has no purposes.
    var purposeConsents = tcfReport.purpose && tcfReport.purpose.consents;
    if (isTcfWindowOpen() || !purposeConsents) return PENDING;
    // Purpose 1 is the permission to store information on the visitor's device.
    return purposeConsents[1] ? GRANTED : REFUSED;
  }

  // A TCF stub queues its listeners and stays silent until its CMP has loaded.
  function isTcfSilent() {
    return typeof window.__tcfapi === 'function' && tcfReport === undefined;
  }

  function isTcfWindowOpen() {
    return !!tcfReport && tcfReport.eventStatus === 'cmpuishown';
  }

  function evaluate() {
    attachToDataLayer();
    subscribe();
    var previous = consent;
    consent = readConsent();

    if (consent === REFUSED || (consent === PENDING && isUnconfirmed())) {
      deleteCookie();
    }
    if (consent === GRANTED && previous !== GRANTED) {
      clearUnconfirmed();
      if (needsWrite()) startWrite();
    }
  }

  // Google updates its state only after the push() or the TCF callback that caused the change.
  function evaluateOnNextTick() {
    setTimeout(evaluate);
  }

  function startDeadline() {
    clearTimeout(deadlineTimer);
    deadlineTimer = setTimeout(onDeadline, DEADLINE_DELAY);
  }

  function onDeadline() {
    deadlineTimer = null;
    attachToDataLayer();
    if (deadlineTimer) return;

    deadlinePassed = true;
    evaluate();
    // An optimisation plugin can hold GTM back, and a CMP inside GTM cannot speak before GTM runs.
    if (consent === NO_SIGNAL && !isTcfSilent() && window.google_tag_manager && needsWrite() && !triedWithoutSignal) {
      triedWithoutSignal = true;
      markUnconfirmed();
      startWrite();
    }
  }

  function hasCookie() {
    return document.cookie.split('; ').some(function (pair) {
      return pair.indexOf(COOKIE + '=') === 0;
    });
  }

  function deleteCookie() {
    var expired = COOKIE + '=; max-age=0; path=/';
    document.cookie = expired;
    cookieDomains.forEach(function (domain) {
      document.cookie = expired + '; domain=' + domain;
    });
  }

  function needsWrite() {
    return !writing && !hasCookie();
  }

  function startWrite() {
    writing = true;
    write(function () {
      setTimeout(function () {
        writing = false;
        evaluate();
        var callbacks = settledCallbacks;
        settledCallbacks = [];
        callbacks.forEach(function (callback) {
          callback();
        });
      });
    });
  }

  function postToEndpoint(done) {
    fetch(config.endpoint, { method: 'POST' }).then(done, done);
  }

  // localStorage throws when site data is blocked or the storage is full, and is null in some Android WebViews.
  function isUnconfirmed() {
    try {
      return localStorage.getItem(UNCONFIRMED_MARKER) !== null;
    } catch (error) {
      return false;
    }
  }

  function markUnconfirmed() {
    try {
      localStorage.setItem(UNCONFIRMED_MARKER, '1');
    } catch (error) {}
  }

  function clearUnconfirmed() {
    try {
      localStorage.removeItem(UNCONFIRMED_MARKER);
    } catch (error) {}
  }

  attachToDataLayer();
  evaluateOnNextTick();

  // Optimisation plugins such as WP Rocket can start this script after the load event.
  if (document.readyState === 'complete') {
    startDeadline();
  } else {
    window.addEventListener('load', startDeadline);
  }

  return {
    whenSettled: function (callback) {
      if (hasCookie()) {
        callback();
        return;
      }
      setTimeout(function () {
        evaluate();
        if (writing && consent === GRANTED) {
          settledCallbacks.push(callback);
        } else {
          callback();
        }
      });
    }
  };
}
