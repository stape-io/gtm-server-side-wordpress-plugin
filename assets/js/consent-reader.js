/**
 * Consent reader: makes the first-party `_sbp` cookie wait for Google Consent Mode's `ad_storage`.
 *
 * Shared by the Stape CMS plugins; every plugin ships an unedited copy. Differences go through `config`:
 *   endpoint       URL that answers a POST with Set-Cookie: _sbp. Relative, so it stays on the current host.
 *   cookieDomains  Domains to delete `_sbp` on, e.g. ['.shop.example.com', '.example.com'].
 *                  The host-only cookie is always deleted as well.
 *   write          Optional replacement for the POST: function (done). Call done() once the write is over,
 *                  whether it worked or not.
 *
 * Returns { whenSettled: function (callback) }, described at the end of the function.
 */
function stapeConsentReader(config) {
  var COOKIE = '_sbp';
  // Set when `_sbp` was written on a page without Consent Mode, so without anybody's consent.
  var UNCONFIRMED_MARKER = '_sbp_unconfirmed';
  var DEADLINE_DELAY = 2000;

  var GRANTED = 'granted';
  var REFUSED = 'refused'; // The visitor said no: an update that denies.
  var PENDING = 'pending'; // Nobody has said yes: a default that denies.
  var NO_SIGNAL = 'no signal';

  var write = config.write || postToEndpoint;
  var cookieDomains = config.cookieDomains || [];

  var dataLayer; // The array this reader is attached to.
  var dataLayerConsent = {}; // Same shape as Google's entry: { default: boolean, update: boolean }.
  var consent = NO_SIGNAL;
  var tcfReport; // The last answer of the page's TCF CMP, if it has one.
  var deadlineTimer;
  var deadlinePassed = false; // The page has had its time to send an `ad_storage` signal.
  var triedWithoutSignal = false;
  var listensToGoogle = false;
  var listensToTcf = false;
  var writing = false;
  var settledCallbacks = [];

  // --- Reading consent ---

  function readDataLayerEntry(entry) {
    // Pages push undefined, and consent commands without a state. Google ignores both, and an error here
    // would break the page's own push().
    if (!entry) return;
    if (entry.event === 'gtm.load') startDeadline();
    if (entry[0] === 'consent' && entry[2] && entry[2].ad_storage) rememberConsentCommand(entry);
  }

  function rememberConsentCommand(command) {
    var granted = command[2].ad_storage === 'granted';
    if (command[1] === 'update') {
      dataLayerConsent.update = granted;
    } else if (command[1] === 'default') {
      // Only Google knows the visitor's region, so any denying default counts, whatever its region.
      dataLayerConsent.default = granted && dataLayerConsent.default !== false;
    }
  }

  // Runs again when the page has assigned a new array, as Google's old snippet `dataLayer = [{...}]` does.
  // Commands seen in the old array still count: a new array does not change what the visitor chose.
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

  // Google's own consent state. It also holds what a CMP template inside GTM decided, which never reaches
  // dataLayer. The object is undocumented: without addListener it is not the one we know, so it is not used.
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
      });
    }
  }

  // Decides which source counts: Google's state, else dataLayer, else TCF. TCF has to wait for the deadline,
  // because a CMP can report to TCF first and send `ad_storage` later.
  function readConsent() {
    var ics = getGoogleConsentState();
    var googleKnows = !!ics && (ics.usedDefault || ics.usedUpdate);
    var adStorage = googleKnows ? readGoogleConsent(ics) : interpretAdStorage(dataLayerConsent);

    if (adStorage === NO_SIGNAL && deadlinePassed) return readTcfConsent();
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
    // It is not a refusal: the visitor may close the window and change nothing.
    if (state.update === false && isTcfWindowOpen()) return PENDING;
    return interpretAdStorage(state);
  }

  // TCF is the ad industry's consent standard. Its Purpose 1 is the permission to store information on the
  // visitor's device, which is what `_sbp` needs.
  function readTcfConsent() {
    // The report is null when the TCF API failed. Outside the GDPR's reach the CMP asks for nothing.
    if (!tcfReport || tcfReport.gdprApplies === false) return NO_SIGNAL;
    // A CMP may report before it knows the visitor's choice. Such a report has no purposes.
    var purposeConsents = tcfReport.purpose && tcfReport.purpose.consents;
    if (isTcfWindowOpen() || !purposeConsents) return PENDING;
    return purposeConsents[1] ? GRANTED : REFUSED;
  }

  function isTcfWindowOpen() {
    return !!tcfReport && tcfReport.eventStatus === 'cmpuishown';
  }

  // --- Acting on it ---

  function evaluate() {
    attachToDataLayer();
    subscribe();
    var previous = consent;
    consent = readConsent();

    // Not only on a change: a write that was in flight during the refusal sets the cookie after it.
    if (consent === REFUSED || (consent === PENDING && isUnconfirmed())) {
      deleteCookie();
    }
    // Only on a change, so a failed write is not repeated.
    if (consent === GRANTED && previous !== GRANTED) {
      clearUnconfirmed();
      if (needsWrite()) startWrite();
    }
  }

  // Google updates its state after the push() or the TCF callback that caused the change, so inside them
  // the state is still the old one.
  function evaluateOnNextTick() {
    setTimeout(evaluate);
  }

  // The page gets 2 s to send a signal, counted from the last of: its load event, this reader's start, and GTM's
  // own gtm.load event. GTM can come much later than the page, and a CMP inside it cannot speak before that.
  function startDeadline() {
    clearTimeout(deadlineTimer);
    deadlineTimer = setTimeout(onDeadline, DEADLINE_DELAY);
  }

  function onDeadline() {
    deadlineTimer = null;
    attachToDataLayer();
    // A new array held a gtm.load, so the time has started again.
    if (deadlineTimer) return;

    deadlinePassed = true;
    evaluate();
    // Without GTM nothing reads `_sbp`, and a CMP inside a GTM that is blocked or late has not been heard.
    if (consent === NO_SIGNAL && window.google_tag_manager && needsWrite() && !triedWithoutSignal) {
      triedWithoutSignal = true;
      markUnconfirmed();
      startWrite();
    }
  }

  // --- The cookie ---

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
      // On the next tick, because a custom write may call done() at once, inside evaluate().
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

  // --- The marker ---
  // localStorage throws when the browser blocks site data or the storage is full, and is null in Android
  // WebViews (in-app browsers) that leave DOM storage off. The cookie then works without the marker.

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

  // --- Start ---

  attachToDataLayer();
  evaluateOnNextTick();

  // Optimisation plugins such as WP Rocket can start this script after the load event.
  if (document.readyState === 'complete') {
    startDeadline();
  } else {
    window.addEventListener('load', startDeadline);
  }

  return {
    // For a tag that wants `_sbp` to exist before it loads. If `ad_storage` is granted and `_sbp` is missing,
    // the write is started, unless a write was already tried for this grant, and callback runs when it
    // settles, successful or not. Otherwise there is nothing to wait for: callback runs immediately if `_sbp`
    // exists, else on the next tick, because the caller may be inside the very push() that grants consent.
    // A time limit is the caller's business.
    whenSettled: function (callback) {
      if (hasCookie()) {
        callback();
        return;
      }
      setTimeout(function () {
        // A caller that asks before it passes the granting command on to push() gets here before our own tick.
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
