/*!
 * Droost Cockpit: cockpit.js
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Small, dependency-free. Load it deferred:
 *   <script src="/cockpit.js" defer></script>
 *
 * What it does (everything is driven by attributes in the markup):
 *   [data-sidebar-toggle]      collapse/expand the sidebar (.shell.is-collapsed),
 *                              remembered in localStorage "cockpit.sidebar".
 *   .topbar__menu              (with or without data-sidebar-toggle) on a phone, where
 *                              the sidebar is off-canvas, either button opens and closes
 *                              it instead (.shell.is-nav-open); Escape and a tap outside
 *                              close it.
 *   [data-theme-toggle]        cycle auto -> light -> dark (or set the theme named in
 *                              the attribute's value), remembered in "cockpit.theme",
 *                              applied as data-theme on <html>.
 *   [data-refresh="seconds"]   re-fetch data-refresh-url (default: this page) and swap
 *                              in the element with the same id. Needs an id. Skipped
 *                              while the tab is hidden, while focus or a text selection
 *                              is inside the element. Fires "cockpit:refresh" on the
 *                              new element.
 *   [data-confirm="question"]  on a button, link or form: ask before going on.
 *   [data-copy="#selector"]    copy that element's text, then say "Copied".
 *   [data-autosubmit]          on a select or any other form control: submit its form
 *                              when its value changes.
 *   tr[data-href]              a click on the row follows the link.
 *
 * Before paint. A deferred script runs after the first paint, so a stored dark
 * theme or collapsed sidebar would flash. Two inline snippets prevent that.
 *
 *   In <head>, before the stylesheet link:
 *     <script>try{var t=localStorage.getItem('cockpit.theme');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
 *
 *   As the first child of <div class="shell">:
 *     <script>try{if(localStorage.getItem('cockpit.sidebar')==='collapsed')document.currentScript.parentNode.classList.add('is-collapsed')}catch(e){}</script>
 *
 * Both are optional: without them this file applies the same state when it runs.
 * The app prints these two strings under its content security policy, so they
 * and the two localStorage keys must stay exactly as they are.
 *
 * Content security policy: this file uses no inline event handler, no eval or
 * new Function, and adds no <script> element. Markup it fetches for a refresh
 * goes through DOMParser, where scripts do not run. It sets styles only through
 * element.style (a min-width while a copy button says "Copied", and the hidden
 * textarea of the copy fallback), never by writing a style attribute.
 */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var THEME_KEY = 'cockpit.theme';
  var SIDEBAR_KEY = 'cockpit.sidebar';
  var THEMES = ['auto', 'light', 'dark'];
  var phone = window.matchMedia('(max-width: 640px)');

  var store = {
    get: function (key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } },
    set: function (key, value) { try { window.localStorage.setItem(key, value); } catch (e) { /* private mode */ } }
  };

  function all(selector, scope) {
    return Array.prototype.slice.call((scope || doc).querySelectorAll(selector));
  }

  function closest(target, selector) {
    return target && target.closest ? target.closest(selector) : null;
  }

  // A polite live region, so "Copied" reaches a screen reader too.
  var live;
  function announce(text) {
    if (!live) {
      live = doc.createElement('div');
      live.setAttribute('role', 'status');
      live.setAttribute('aria-live', 'polite');
      live.className = 'visually-hidden';
      doc.body.appendChild(live);
    }
    live.textContent = '';
    window.setTimeout(function () { live.textContent = text; }, 30);
  }

  /* Theme ----------------------------------------------------------------- */

  function theme() {
    var value = root.getAttribute('data-theme');
    return THEMES.indexOf(value) > -1 ? value : 'auto';
  }

  function labelThemeToggles() {
    var current = theme();
    var next = THEMES[(THEMES.indexOf(current) + 1) % THEMES.length];
    all('[data-theme-toggle]').forEach(function (button) {
      var target = button.getAttribute('data-theme-toggle');
      if (THEMES.indexOf(target) > -1) {
        button.setAttribute('aria-pressed', String(target === current));
        return;
      }
      var label = 'Theme: ' + current + '. Switch to ' + next + '.';
      button.setAttribute('aria-label', label);
      button.setAttribute('title', label);
    });
  }

  function setTheme(value, remember) {
    root.setAttribute('data-theme', value);
    if (remember) { store.set(THEME_KEY, value); }
    labelThemeToggles();
  }

  /* Sidebar ---------------------------------------------------------------- */

  function shell() { return doc.querySelector('.shell'); }

  // What a toggle reports as "expanded": the off-canvas menu on a phone, the
  // wide sidebar everywhere else.
  function syncToggles() {
    var el = shell();
    if (!el) { return; }
    var expanded = phone.matches ? el.classList.contains('is-nav-open') : !el.classList.contains('is-collapsed');
    all('[data-sidebar-toggle], .topbar__menu').forEach(function (button) {
      button.setAttribute('aria-expanded', String(expanded));
    });
  }

  function toggleSidebar() {
    var el = shell();
    if (!el) { return; }
    var collapsed = el.classList.toggle('is-collapsed');
    store.set(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded');
    syncToggles();
  }

  function setNavOpen(open, returnFocus) {
    var el = shell();
    if (!el) { return; }
    el.classList.toggle('is-nav-open', open);
    syncToggles();
    if (open) {
      var first = el.querySelector('.sidebar a, .sidebar button');
      if (first) { first.focus(); }
    } else if (returnFocus) {
      var menu = doc.querySelector('.topbar__menu');
      if (menu) { menu.focus(); }
    }
  }

  function navIsOpen() {
    var el = shell();
    return !!el && el.classList.contains('is-nav-open');
  }

  /* Copy ------------------------------------------------------------------- */

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var area = doc.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
      doc.body.appendChild(area);
      area.select();
      try {
        if (doc.execCommand('copy')) { resolve(); } else { reject(new Error('copy refused')); }
      } catch (e) {
        reject(e);
      }
      area.remove();
    });
  }

  // The words on the button: a [data-copy-label] child, else its own last
  // piece of text. An icon-only button has neither and gets a CSS bubble.
  function labelNode(button) {
    var marked = button.querySelector('[data-copy-label]');
    if (marked) { return marked; }
    for (var i = button.childNodes.length - 1; i >= 0; i--) {
      var node = button.childNodes[i];
      if (node.nodeType === 3 && node.nodeValue.trim()) { return node; }
    }
    return null;
  }

  function say(button, message) {
    if (button.__cockpitCopy) { return; }
    var node = labelNode(button);
    var before = node ? node.textContent : null;
    button.__cockpitCopy = true;
    button.style.minWidth = button.offsetWidth + 'px';
    button.classList.add('is-copied');
    button.setAttribute('data-copied', message);
    if (node) { node.textContent = message; }
    announce(message);
    window.setTimeout(function () {
      if (node) { node.textContent = before; }
      button.classList.remove('is-copied');
      button.removeAttribute('data-copied');
      button.style.minWidth = '';
      button.__cockpitCopy = false;
    }, 1600);
  }

  function copyFrom(button) {
    var source;
    try { source = doc.querySelector(button.getAttribute('data-copy')); } catch (e) { source = null; }
    if (!source) { return; }
    var text = 'value' in source && typeof source.value === 'string' ? source.value : source.textContent;
    copyText(text.trim()).then(
      function () { say(button, button.getAttribute('data-copy-done') || 'Copied'); },
      function () { say(button, 'Not copied'); }
    );
  }

  /* Clicks, submits, keys --------------------------------------------------- */

  doc.addEventListener('click', function (event) {
    var target = event.target;

    // Ask first: a refusal stops everything else on this click.
    var asks = closest(target, '[data-confirm]');
    if (asks && asks.tagName !== 'FORM') {
      if (!window.confirm(asks.getAttribute('data-confirm'))) {
        event.preventDefault();
        event.stopPropagation();
        return;
      }
      if (asks.form) { asks.form.__cockpitConfirmed = true; }
    }

    var themeButton = closest(target, '[data-theme-toggle]');
    if (themeButton) {
      var wanted = themeButton.getAttribute('data-theme-toggle');
      setTheme(THEMES.indexOf(wanted) > -1 ? wanted : THEMES[(THEMES.indexOf(theme()) + 1) % THEMES.length], true);
      return;
    }

    // One kind of button, two jobs: on a phone it opens the off-canvas menu,
    // elsewhere it collapses the sidebar. (.topbar__menu only shows on a phone.)
    if (closest(target, '[data-sidebar-toggle], .topbar__menu')) {
      if (phone.matches) { setNavOpen(!navIsOpen(), false); } else { toggleSidebar(); }
      return;
    }

    if (navIsOpen()) {
      // The scrim is .shell::after, so a click on it lands on .shell itself.
      if (target === shell() || closest(target, '.sidebar a')) { setNavOpen(false, false); }
    }

    var copier = closest(target, '[data-copy]');
    if (copier) { event.preventDefault(); copyFrom(copier); return; }

    var row = closest(target, 'tr[data-href]');
    if (row && !closest(target, 'a, button, input, select, textarea, label, summary')) {
      var selection = window.getSelection && window.getSelection();
      if (selection && !selection.isCollapsed) { return; }
      var href = row.getAttribute('data-href');
      if (event.metaKey || event.ctrlKey) { window.open(href, '_blank', 'noopener'); } else { window.location.href = href; }
    }
  });

  doc.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.hasAttribute || !form.hasAttribute('data-confirm')) { return; }
    if (form.__cockpitConfirmed) { form.__cockpitConfirmed = false; return; }
    if (!window.confirm(form.getAttribute('data-confirm'))) { event.preventDefault(); }
  });

  // A control that submits its form when changed. requestSubmit() runs the
  // form's validation and its submit event (so data-confirm still asks).
  doc.addEventListener('change', function (event) {
    var control = closest(event.target, '[data-autosubmit]');
    var form = control && (control.form || closest(control, 'form'));
    if (!form) { return; }
    if (typeof form.requestSubmit === 'function') { form.requestSubmit(); } else { form.submit(); }
  });

  doc.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && navIsOpen()) { setNavOpen(false, true); }
  });

  function onPhoneChange() { if (!phone.matches && navIsOpen()) { setNavOpen(false, false); } syncToggles(); }
  if (phone.addEventListener) { phone.addEventListener('change', onPhoneChange); } else if (phone.addListener) { phone.addListener(onPhoneChange); }

  /* Refresh ----------------------------------------------------------------- */

  var timers = {};
  var fetching = {};

  function busyInside(el) {
    if (el.contains(doc.activeElement) && doc.activeElement !== doc.body) { return true; }
    var selection = window.getSelection && window.getSelection();
    return !!selection && !selection.isCollapsed && el.contains(selection.anchorNode);
  }

  // Scroll offsets (a board or a diff scrolled sideways) survive the swap
  // when the fresh copy has the same shape.
  function scrolled(el) {
    var found = [];
    [el].concat(all('*', el)).forEach(function (node, index) {
      if (node.scrollLeft || node.scrollTop) { found.push([index, node.scrollLeft, node.scrollTop]); }
    });
    return found;
  }

  function restoreScroll(el, found, count) {
    var nodes = [el].concat(all('*', el));
    if (nodes.length !== count) { return; }
    found.forEach(function (entry) {
      nodes[entry[0]].scrollLeft = entry[1];
      nodes[entry[0]].scrollTop = entry[2];
    });
  }

  function schedule(id) {
    window.clearTimeout(timers[id]);
    var el = doc.getElementById(id);
    var seconds = el ? parseFloat(el.getAttribute('data-refresh')) : 0;
    if (!(seconds > 0)) { delete timers[id]; return; }
    timers[id] = window.setTimeout(function () { refresh(id); }, seconds * 1000);
  }

  function refresh(id) {
    var el = doc.getElementById(id);
    if (!el || !el.hasAttribute('data-refresh')) { delete timers[id]; return; }
    if (fetching[id]) { return; }
    if (doc.hidden || busyInside(el)) { schedule(id); return; }
    fetching[id] = true;
    window.clearTimeout(timers[id]);

    var url = el.getAttribute('data-refresh-url') || window.location.href;
    window.fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (response) {
      if (!response.ok) { throw new Error('HTTP ' + response.status); }
      return response.text();
    }).then(function (html) {
      var current = doc.getElementById(id);
      var fresh = new window.DOMParser().parseFromString(html, 'text/html').getElementById(id);
      // No such element in the answer (a sign-in page, say): keep what is shown.
      if (!current || !fresh || busyInside(current) || fresh.outerHTML === current.outerHTML) { return; }
      var offsets = scrolled(current);
      var count = all('*', current).length + 1;
      var next = doc.importNode(fresh, true);
      current.replaceWith(next);
      restoreScroll(next, offsets, count);
      next.dispatchEvent(new window.CustomEvent('cockpit:refresh', { bubbles: true, detail: { id: id } }));
    }).catch(function () {
      /* offline or an error page: try again at the next turn */
    }).then(function () {
      fetching[id] = false;
      schedule(id);
    });
  }

  doc.addEventListener('visibilitychange', function () {
    if (!doc.hidden) { Object.keys(timers).forEach(refresh); }
  });

  /* Start ------------------------------------------------------------------- */

  function start() {
    var storedTheme = store.get(THEME_KEY);
    if (THEMES.indexOf(storedTheme) > -1 && storedTheme !== theme()) { setTheme(storedTheme, false); }
    labelThemeToggles();

    var el = shell();
    if (el && store.get(SIDEBAR_KEY) === 'collapsed') { el.classList.add('is-collapsed'); }
    syncToggles();

    all('[data-refresh][id]').forEach(function (node) { schedule(node.id); });
  }

  if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', start); } else { start(); }

  // For the few places that add markup themselves.
  window.cockpit = { refresh: refresh, setTheme: function (value) { if (THEMES.indexOf(value) > -1) { setTheme(value, true); } } };
}());
