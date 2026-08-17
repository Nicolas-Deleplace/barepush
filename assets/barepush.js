/**
 * Barepush opt-in.
 *
 * - Any element carrying [data-barepush] subscribes the browser when clicked.
 * - Otherwise a discreet prompt appears after N page views (0 disables it).
 *
 * Web Push requires HTTPS (localhost excepted). When it is unavailable the buttons are
 * left untouched, so a link to your feed keeps working as a fallback.
 */
(function () {
  'use strict';

  var cfg = window.BarepushConfig;
  if (!cfg || !cfg.publicKey) return;
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
  if (location.protocol !== 'https:' && location.hostname !== 'localhost') return;

  var t = cfg.i18n || {};
  var KEY = 'barepush';
  var st = {};
  try { st = JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) {}

  injectStyles();
  bindButtons();

  if (Notification.permission === 'granted') {
    subscribe(true);      // silent resync: the endpoint can be rotated by the browser
    markSubscribed();
  } else if (Notification.permission !== 'denied' && !st.done && cfg.promptAfter > 0) {
    var views = (parseInt(sessionStorage.getItem('barepush-pv'), 10) || 0) + 1;
    sessionStorage.setItem('barepush-pv', views);
    if (views >= cfg.promptAfter) showPrompt();
  }

  function bindButtons() {
    each(document.querySelectorAll('[data-barepush]'), function (b) {
      b.addEventListener('click', function (e) {
        e.preventDefault();
        if (Notification.permission === 'denied') { toast(t.blocked); return; }
        subscribe(false);
      });
    });
  }

  function markSubscribed() {
    each(document.querySelectorAll('[data-barepush]'), function (b) {
      b.classList.add('is-subscribed');
      b.setAttribute('aria-disabled', 'true');
      b.textContent = t.subscribed || 'Subscribed';
    });
  }

  function showPrompt() {
    var bar = document.createElement('div');
    bar.className = 'barepush-prompt';
    bar.setAttribute('role', 'dialog');
    bar.setAttribute('aria-live', 'polite');

    var txt = document.createElement('span');
    txt.className = 'barepush-prompt__txt';
    txt.textContent = t.prompt || '';

    var yes = document.createElement('button');
    yes.type = 'button';
    yes.className = 'barepush-yes';
    yes.textContent = t.accept || 'Enable';

    var no = document.createElement('button');
    no.type = 'button';
    no.className = 'barepush-no';
    no.textContent = t.dismiss || 'Not now';

    var btns = document.createElement('span');
    btns.className = 'barepush-prompt__btns';
    btns.appendChild(yes);
    btns.appendChild(no);

    bar.appendChild(txt);
    bar.appendChild(btns);
    document.body.appendChild(bar);

    no.addEventListener('click', function () { st.done = 1; save(); bar.remove(); });
    yes.addEventListener('click', function () { bar.remove(); subscribe(false); });
  }

  /**
   * Subscribes the browser. `done` receives the PushSubscription, or null on failure:
   * companion code needs the endpoint to register its own kind of reminder.
   */
  function subscribe(silent, done) {
    var obtained = null;
    Notification.requestPermission().then(function (p) {
      if (p !== 'granted') { st.done = 1; save(); if (done) done(null); return; }
      navigator.serviceWorker.register(cfg.sw, { scope: '/' }).then(function (reg) {
        return reg.pushManager.getSubscription().then(function (existing) {
          return existing || reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlB64ToUint8(cfg.publicKey)
          });
        });
      }).then(function (sub) {
        obtained = sub;
        return fetch(cfg.subscribe, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
          body: JSON.stringify({ subscription: sub.toJSON(), segments: window.BarepushSegments || [] })
        });
      }).then(function () {
        st.done = 1; save(); markSubscribed();
        if (!silent) toast(t.done);
        if (done) done(obtained);
      }).catch(function () {
        if (!silent) toast(t.failed);
        if (done) done(null);
      });
    });
  }

  function save() { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch (e) {} }

  function each(list, fn) { Array.prototype.forEach.call(list, fn); }

  function toast(msg) {
    if (!msg) return;
    var el = document.createElement('div');
    el.className = 'barepush-toast';
    el.setAttribute('role', 'status');
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(function () { el.classList.add('is-visible'); }, 10);
    setTimeout(function () {
      el.classList.remove('is-visible');
      setTimeout(function () { el.remove(); }, 300);
    }, 3800);
  }

  function urlB64ToUint8(b) {
    var pad = '='.repeat((4 - (b.length % 4)) % 4);
    var s = (b + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(s);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
  }

  /* Deliberately minimal, and every colour is a CSS custom property so a theme can
     restyle the prompt without overriding a single rule. */
  function injectStyles() {
    var css =
      ':root{--barepush-bg:#1f2330;--barepush-fg:#fff;--barepush-accent:#fff;--barepush-accent-fg:#1f2330}' +
      '.barepush-prompt{position:fixed;left:50%;bottom:18px;transform:translateX(-50%);z-index:9000;display:flex;gap:14px;align-items:center;flex-wrap:wrap;justify-content:center;max-width:min(560px,92vw);background:var(--barepush-bg);color:var(--barepush-fg);border-radius:14px;padding:12px 16px;box-shadow:0 12px 40px rgba(0,0,0,.28);font-size:14px;line-height:1.4}' +
      '.barepush-prompt__btns{display:flex;gap:8px}' +
      '.barepush-prompt button{border:0;border-radius:8px;padding:7px 14px;cursor:pointer;font:inherit;font-weight:600;font-size:13px}' +
      '.barepush-yes{background:var(--barepush-accent);color:var(--barepush-accent-fg)}' +
      '.barepush-no{background:transparent;color:currentColor;opacity:.75}' +
      '[data-barepush].is-subscribed{opacity:.65;pointer-events:none}' +
      '.barepush-toast{position:fixed;left:50%;bottom:18px;transform:translateX(-50%) translateY(10px);z-index:9001;background:var(--barepush-bg);color:var(--barepush-fg);border-radius:10px;padding:10px 16px;font-size:14px;opacity:0;transition:opacity .25s,transform .25s;box-shadow:0 10px 30px rgba(0,0,0,.25);max-width:min(520px,92vw);text-align:center}' +
      '.barepush-toast.is-visible{opacity:1;transform:translateX(-50%) translateY(0)}' +
      '@media (prefers-reduced-motion:reduce){.barepush-toast{transition:none}}';
    var el = document.createElement('style');
    el.textContent = css;
    document.head.appendChild(el);
  }
})();
