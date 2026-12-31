/*!
 * Droost Cockpit: cockpit.js
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Small, dependency-free. Load it deferred:
 *   <script src="/cockpit.js" defer></script>
 *
 * What it does (everything is driven by attributes in the markup):
 *   [data-nav]                 a bar of links that scrolls sideways when it is wider
 *                              than its place: the current link is brought into view,
 *                              and .is-cut-start / .is-cut-end say which edge has
 *                              more links past it (cockpit.css fades that edge).
 *   [data-nav-arrow]           "start" or "end": a button beside a [data-nav], in the
 *                              same parent, printed with [hidden]. While the bar is
 *                              wider than its place both lose [hidden]; the one with no
 *                              link past its edge has aria-disabled="true". A click
 *                              moves the bar most of its width that way, gliding
 *                              unless reduced motion is asked for.
 *   [data-links-toggle]        the bars' links are icons; this turns their names on
 *                              and off, remembered in "cockpit.links", applied as
 *                              data-links="names" on <html>.
 *   [data-theme-toggle]        cycle auto -> light -> dark (or set the theme named in
 *                              the attribute's value), remembered in "cockpit.theme",
 *                              applied as data-theme on <html>.
 *   [data-refresh="seconds"]   re-fetch data-refresh-url (default: this page) and swap
 *                              in the element with the same id. Needs an id. Skipped
 *                              while the tab is hidden. While focus or a text selection
 *                              is inside the element the swap waits, and is tried again
 *                              every few seconds without fetching again. What a person
 *                              typed or chose in a form inside it is put into the fresh
 *                              copy. Fires "cockpit:refresh" on the new element.
 *                              The focus on the heading of a section that folds (below)
 *                              does not make the swap wait: it is put back on the same
 *                              heading afterwards.
 *   [data-live="topics"]       beside data-refresh: the kinds of thing the part shows
 *                              (tickets, runs, questions, agents, sessions,
 *                              journal:<a session's id>), separated by spaces. The page
 *                              listens to the stream named by <body data-live-url>, from
 *                              the cursor in <body data-live-cursor>, for those topics.
 *                              A part is fetched again as soon as the stream says one of
 *                              its topics changed, and otherwise once a minute. A page
 *                              whose stream is refused (a 503, a sign-in page), or that
 *                              hears no "hello" within five seconds of asking, asks on
 *                              each part's data-refresh seconds instead, until it is next
 *                              shown. A hidden tab holds no stream.
 *   [data-confirm="question"]  on a button, link or form: ask before going on.
 *   [data-copy="#selector"]    copy that element's text, then say "Copied".
 *   [data-autosubmit]          on a select or any other form control: submit its form
 *                              when its value changes.
 *   tr[data-href]              a click on the row follows the link.
 *   [data-fold="username"]     around the Dashboard's sections. A section is a
 *                              .dashboard__panel with an id "panel-<id>", whose first
 *                              child is a details.dashboard__fold: the browser folds it
 *                              from its summary, and this file only remembers. The ids
 *                              of the sections that are shut are kept as a JSON list in
 *                              "cockpit.fold.<username>", so each person who signs in in
 *                              a browser has their own. A kept value that is no list is
 *                              read as none shut. Nothing is sent to the cockpit. A
 *                              fresh copy from a refresh is folded as the page is before
 *                              the two are compared.
 *
 * Before paint. A deferred script runs after the first paint, so a stored dark
 * theme would flash. One inline snippet prevents that, in <head>, before the
 * stylesheet link:
 *     <script>try{var t=localStorage.getItem('cockpit.theme');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
 *
 * A second one does the same for the links' names, which would otherwise be
 * drawn after the icons alone:
 *     <script>try{if(localStorage.getItem('cockpit.links')==='names')document.documentElement.setAttribute('data-links','names')}catch(e){}</script>
 *
 * A third is printed on the Dashboard, after its sections, and shuts the ones
 * the person folded, which would otherwise be drawn open first:
 *     <script>try{var f=document.querySelector('[data-fold]'),k=JSON.parse(localStorage.getItem('cockpit.fold.'+f.getAttribute('data-fold')));if(Array.isArray(k))k.forEach(function(i){var s=document.getElementById('panel-'+i),d=s&&s.firstElementChild;if(d&&d.className==='dashboard__fold')d.open=false})}catch(e){}</script>
 *
 * They are optional: without them this file applies the same state when it
 * runs. The app prints those strings under its content security policy, so
 * they and the localStorage keys must stay exactly as they are.
 *
 * Content security policy: this file uses no inline event handler, no eval or
 * new Function, and adds no <script> element. Markup it fetches for a refresh
 * goes through DOMParser, where scripts do not run. The stream is an EventSource
 * to the cockpit itself, which connect-src 'self' (by default-src) allows. It sets styles only through
 * element.style (a min-width while a copy button says "Copied", and the hidden
 * textarea of the copy fallback), never by writing a style attribute.
 */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var THEME_KEY = 'cockpit.theme';
  var THEMES = ['auto', 'light', 'dark'];
  var LINKS_KEY = 'cockpit.links';
  var FOLD_KEY = 'cockpit.fold.';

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

  /* Bars of links ---------------------------------------------------------- */

  // The links are icons, with their names on hover, unless names are on.
  function namesOn() {
    return root.getAttribute('data-links') === 'names';
  }

  function labelLinksToggles() {
    var on = namesOn();
    var label = on ? 'The links\' names are shown. Show their icons only.' : 'Show the links\' names beside their icons.';
    all('[data-links-toggle]').forEach(function (button) {
      button.setAttribute('aria-pressed', String(on));
      button.setAttribute('aria-label', label);
      button.setAttribute('title', label);
    });
  }

  function setNames(on, remember) {
    if (on) { root.setAttribute('data-links', 'names'); } else { root.removeAttribute('data-links'); }
    if (remember) { store.set(LINKS_KEY, on ? 'names' : 'icons'); }
    labelLinksToggles();
    // A bar with names may be wider than the pane, and one of icons is not.
    all('[data-nav]').forEach(function (nav) { fitNav(nav); showCurrent(nav); markCut(nav); });
  }

  // The two arrows that stand beside a bar, in its parent.
  function arrowsOf(nav) {
    return all('[data-nav-arrow]', nav.parentNode).filter(function (arrow) { return arrow.parentNode === nav.parentNode; });
  }

  // Brings a bar's arrows out when it is wider than its place, and puts
  // them away when it is not. The arrows take room from the bar, so it is
  // measured with them away: otherwise a bar that only just fits would have
  // them or not by what it had before.
  function fitNav(nav) {
    var arrows = arrowsOf(nav);
    arrows.forEach(function (arrow) { arrow.hidden = true; });
    var scrolls = nav.scrollWidth - nav.clientWidth > 1;
    arrows.forEach(function (arrow) { arrow.hidden = !scrolls; });
    markCut(nav);
  }

  // Says which edges of a bar have links past them, to the stylesheet and
  // to the bar's arrows.
  function markCut(nav) {
    var most = nav.scrollWidth - nav.clientWidth;
    var at = Math.abs(nav.scrollLeft);
    var cut = { start: most > 1 && at > 1, end: most > 1 && at < most - 1 };
    nav.classList.toggle('is-cut-start', cut.start);
    nav.classList.toggle('is-cut-end', cut.end);
    arrowsOf(nav).forEach(function (arrow) {
      arrow.setAttribute('aria-disabled', String(!cut[arrow.getAttribute('data-nav-arrow')]));
    });
  }

  // An arrow moves its bar by most of what is seen of it, toward its edge.
  // A press that comes while the bar still glides from the one before goes
  // on from where that one was headed, not from where the bar has got to.
  function stepNav(arrow) {
    if (arrow.getAttribute('aria-disabled') === 'true') { return; }
    var nav = arrow.parentNode.querySelector('[data-nav]');
    if (!nav) { return; }
    var reach = parseFloat(window.getComputedStyle(nav).paddingLeft) || 0;
    var turned = window.getComputedStyle(nav).direction === 'rtl' ? -1 : 1;
    var way = (arrow.getAttribute('data-nav-arrow') === 'start' ? -1 : 1) * turned;
    var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var most = nav.scrollWidth - nav.clientWidth;
    var from = typeof nav.__cockpitHeaded === 'number' ? nav.__cockpitHeaded : nav.scrollLeft;
    var to = from + way * Math.max(48, (nav.clientWidth - 2 * reach) * 0.8);
    to = turned * Math.max(0, Math.min(most, turned * to));
    nav.__cockpitHeaded = to;
    window.clearTimeout(nav.__cockpitGlide);
    nav.__cockpitGlide = window.setTimeout(function () { nav.__cockpitHeaded = null; }, 600);
    nav.scrollTo({ left: to, behavior: still ? 'auto' : 'smooth' });
  }

  // Brings a bar's current link into view, without moving the page.
  function showCurrent(nav) {
    var current = nav.querySelector('[aria-current="page"]');
    if (!current || nav.scrollWidth <= nav.clientWidth) { return; }
    var box = nav.getBoundingClientRect();
    var link = current.getBoundingClientRect();
    if (link.left < box.left || link.right > box.right) {
      nav.scrollLeft += link.left - box.left - (box.width - link.width) / 2;
    }
  }

  function startNavs() {
    var navs = all('[data-nav]');
    navs.forEach(function (nav) {
      fitNav(nav);
      showCurrent(nav);
      markCut(nav);
      nav.addEventListener('scroll', function () { markCut(nav); }, { passive: true });
    });
    if (!navs.length) { return; }
    if (typeof window.ResizeObserver === 'function') {
      var watcher = new window.ResizeObserver(function () { navs.forEach(fitNav); });
      navs.forEach(function (nav) { watcher.observe(nav); });
    } else {
      window.addEventListener('resize', function () { navs.forEach(fitNav); });
    }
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

  /* Sections that fold ------------------------------------------------------ */

  // The key a person's folds are kept under, or null on a page with none.
  function foldKey() {
    var around = doc.querySelector('[data-fold]');
    var who = around ? around.getAttribute('data-fold') : '';
    return who ? FOLD_KEY + who : null;
  }

  // The ids of the sections the person folded shut. A kept value that is
  // not a list of ids is none.
  function folded() {
    var key = foldKey();
    var list = null;
    try { list = key ? JSON.parse(store.get(key)) : null; } catch (e) { list = null; }
    return Array.isArray(list) ? list.filter(function (id) { return typeof id === 'string'; }) : [];
  }

  // A section's fold: its first child, a details.dashboard__fold.
  function foldOf(section) {
    var first = section ? section.firstElementChild : null;
    return first && first.tagName === 'DETAILS' && first.classList.contains('dashboard__fold') ? first : null;
  }

  // Every section that folds inside a part, the part itself included.
  function sectionsOf(scope) {
    var found = all('.dashboard__panel', scope).filter(foldOf);
    if (scope !== doc && scope.classList && scope.classList.contains('dashboard__panel') && foldOf(scope)) { found.unshift(scope); }
    return found;
  }

  function sectionId(section) {
    return section.id.indexOf('panel-') === 0 ? section.id.slice(6) : '';
  }

  // Whether an element is the heading of a section that folds.
  function isHeading(node) {
    return !!node && node.tagName === 'SUMMARY' && !!foldOf(closest(node, '.dashboard__panel')) && node.parentNode === foldOf(closest(node, '.dashboard__panel'));
  }

  // Shuts the sections the person folded: what the inline script does as
  // the page is read, done again here for a page that came without it.
  function foldAsKept() {
    var shut = folded();
    if (!shut.length) { return; }
    sectionsOf(doc).forEach(function (section) {
      if (shut.indexOf(sectionId(section)) > -1) { foldOf(section).open = false; }
    });
  }

  // Folds a fresh copy as the page is: a section the page has is shut or
  // open as it is there, and one the page did not have is as it was kept.
  function foldAs(fresh, current) {
    var shut = null;
    sectionsOf(fresh).forEach(function (section) {
      var now = null;
      sectionsOf(current).forEach(function (one) { if (one.id === section.id) { now = one; } });
      if (now) { foldOf(section).open = foldOf(now).open; return; }
      if (shut === null) { shut = folded(); }
      foldOf(section).open = shut.indexOf(sectionId(section)) < 0;
    });
  }

  // Keeps a section's fold when it is folded or opened. The list is read
  // again each time, so a second tab's folds are not lost; an id of a
  // section that is not on the page now stays in it.
  doc.addEventListener('toggle', function (event) {
    var fold = event.target;
    var section = fold && fold.parentNode;
    var key = foldKey();
    if (!key || !section || !section.classList || !section.classList.contains('dashboard__panel') || foldOf(section) !== fold) { return; }
    var id = sectionId(section);
    if (!id) { return; }
    var shut = folded();
    var at = shut.indexOf(id);
    if (fold.open === (at < 0)) { return; }
    if (fold.open) { shut.splice(at, 1); } else { shut.push(id); }
    store.set(key, JSON.stringify(shut));
  }, true);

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

    if (closest(target, '[data-links-toggle]')) {
      setNames(!namesOn(), true);
      return;
    }

    var arrow = closest(target, '[data-nav-arrow]');
    if (arrow) { stepNav(arrow); return; }

    var themeButton = closest(target, '[data-theme-toggle]');
    if (themeButton) {
      var wanted = themeButton.getAttribute('data-theme-toggle');
      setTheme(THEMES.indexOf(wanted) > -1 ? wanted : THEMES[(THEMES.indexOf(theme()) + 1) % THEMES.length], true);
      return;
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

  /* Refresh ----------------------------------------------------------------- */

  var timers = {};
  var fetching = {};
  var again = {};
  var held = {};

  // How long a part that the stream tells waits before it asks on its own.
  var LIVE_SECONDS = 60;
  // How long a page waits for the stream's "hello" before it gives it up.
  var HELLO_WITHIN = 5000;
  // How long a swap held back by focus or a selection waits to try again.
  var HELD_FOR = 3000;

  // A person is working in a part while the focus or a selection is in it.
  // The focus on a section's heading is not work: a click that folds a
  // section leaves it there, and swap() puts it back.
  function busyInside(el) {
    if (el.contains(doc.activeElement) && doc.activeElement !== doc.body && !isHeading(doc.activeElement)) { return true; }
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

  // Each field of a part's forms, keyed by its form (its id, else its place
  // in the part) and its name; a box or a radio button by its value too, and
  // a name that comes more than once by which one it is.
  function fieldsOf(el) {
    var found = [];
    var counted = {};
    all('form', el).forEach(function (form, place) {
      var formKey = form.id || ('#' + place);
      all('input, select, textarea', form).forEach(function (field) {
        var type = (field.type || '').toLowerCase();
        if (!field.name || type === 'hidden' || type === 'file' || type === 'password' || type === 'submit' || type === 'button') { return; }
        var key = formKey + '\n' + field.name + (type === 'checkbox' || type === 'radio' ? '\n' + field.value : '');
        counted[key] = (counted[key] || 0) + 1;
        found.push([key + '\n' + counted[key], field, type]);
      });
    });
    return found;
  }

  // What a person typed or chose in a part's forms: the fields that differ
  // from what the page was sent with.
  function typed(el) {
    var kept = {};
    fieldsOf(el).forEach(function (entry) {
      var field = entry[1];
      var type = entry[2];
      if (type === 'checkbox' || type === 'radio') {
        if (field.checked !== field.defaultChecked) { kept[entry[0]] = field.checked; }
      } else if (field.tagName === 'SELECT') {
        var options = Array.prototype.slice.call(field.options);
        if (options.some(function (option) { return option.selected !== option.defaultSelected; })) {
          kept[entry[0]] = options.filter(function (option) { return option.selected; }).map(function (option) { return option.value; });
        }
      } else if (field.value !== field.defaultValue) {
        kept[entry[0]] = field.value;
      }
    });
    return kept;
  }

  // Puts it into the same fields of the fresh copy.
  function retype(el, kept) {
    fieldsOf(el).forEach(function (entry) {
      if (!Object.prototype.hasOwnProperty.call(kept, entry[0])) { return; }
      var field = entry[1];
      var value = kept[entry[0]];
      if (entry[2] === 'checkbox' || entry[2] === 'radio') {
        field.checked = value;
      } else if (field.tagName === 'SELECT') {
        Array.prototype.slice.call(field.options).forEach(function (option) { option.selected = value.indexOf(option.value) > -1; });
      } else {
        field.value = value;
      }
    });
  }

  function seconds(el) {
    var own = parseFloat(el.getAttribute('data-refresh'));
    if (!(own > 0)) { return 0; }
    return live.on && el.hasAttribute('data-live') ? Math.max(own, LIVE_SECONDS) : own;
  }

  function schedule(id) {
    window.clearTimeout(timers[id]);
    var el = doc.getElementById(id);
    var wait = el ? seconds(el) : 0;
    if (!(wait > 0)) { delete timers[id]; return; }
    timers[id] = window.setTimeout(function () { refresh(id); }, wait * 1000);
  }

  // Swaps the fresh copy in, unless a person is working in the part: then it
  // waits, and tries again in a few seconds without fetching.
  function swap(id, fresh) {
    window.clearTimeout(held[id]);
    delete held[id];
    var current = doc.getElementById(id);
    if (!current) { return; }
    // A section a person shut is sent open: fold the fresh copy as the
    // page is before the two are compared.
    foldAs(fresh, current);
    if (fresh.outerHTML === current.outerHTML) { return; }
    if (busyInside(current)) {
      held[id] = window.setTimeout(function () { swap(id, fresh); }, HELD_FOR);
      return;
    }
    var kept = typed(current);
    var offsets = scrolled(current);
    var count = all('*', current).length + 1;
    var active = doc.activeElement;
    var heading = current.contains(active) && isHeading(active) ? closest(active, '.dashboard__panel').id : '';
    var next = doc.importNode(fresh, true);
    current.replaceWith(next);
    retype(next, kept);
    restoreScroll(next, offsets, count);
    if (heading) {
      // The focus was on a section's heading: it is on the same one again.
      sectionsOf(next).forEach(function (section) {
        if (section.id === heading) { foldOf(section).querySelector('summary').focus({ preventScroll: true }); }
      });
    }
    next.dispatchEvent(new window.CustomEvent('cockpit:refresh', { bubbles: true, detail: { id: id } }));
  }

  function refresh(id) {
    var el = doc.getElementById(id);
    if (!el || !el.hasAttribute('data-refresh')) { delete timers[id]; return; }
    // One under way already: one more follows it, not several.
    if (fetching[id]) { again[id] = true; return; }
    if (doc.hidden) { schedule(id); return; }
    fetching[id] = true;
    again[id] = false;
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
      var fresh = new window.DOMParser().parseFromString(html, 'text/html').getElementById(id);
      // No such element in the answer (a sign-in page, say): keep what is shown.
      if (fresh) { swap(id, fresh); }
    }).catch(function () {
      /* offline or an error page: try again at the next turn */
    }).then(function () {
      fetching[id] = false;
      if (again[id]) { refresh(id); } else { schedule(id); }
    });
  }

  /* Live -------------------------------------------------------------------- */

  var live = { on: false, source: null, hello: null, refused: false, cursor: '' };

  function topicsOf(el) {
    return (el.getAttribute('data-live') || '').split(/\s+/).filter(Boolean);
  }

  function setLive(on) {
    if (live.on === on) { return; }
    live.on = on;
    all('[data-refresh][id]').forEach(function (node) { if (!fetching[node.id]) { schedule(node.id); } });
  }

  function closeLive() {
    window.clearTimeout(live.hello);
    if (live.source) { live.source.close(); }
    live.source = null;
  }

  // Given up: the page asks on its own seconds until it is next shown.
  function refuseLive() {
    closeLive();
    live.refused = true;
    setLive(false);
  }

  function awaitHello() {
    window.clearTimeout(live.hello);
    live.hello = window.setTimeout(refuseLive, HELLO_WITHIN);
  }

  function heard(event) {
    if (event.lastEventId) { live.cursor = event.lastEventId; }
  }

  function openLive() {
    var url = doc.body.getAttribute('data-live-url');
    if (!url || live.source || live.refused || doc.hidden || typeof window.EventSource !== 'function') { return; }
    var topics = [];
    all('[data-live][id]').forEach(function (node) {
      topicsOf(node).forEach(function (topic) { if (topics.indexOf(topic) < 0) { topics.push(topic); } });
    });
    if (!topics.length) { return; }
    var address = url + (url.indexOf('?') > -1 ? '&' : '?') + 'topics=' + encodeURIComponent(topics.join(',')) +
      (live.cursor ? '&since=' + encodeURIComponent(live.cursor) : '');
    var source = new window.EventSource(address);
    live.source = source;
    awaitHello();
    source.addEventListener('hello', function (event) {
      window.clearTimeout(live.hello);
      heard(event);
      setLive(true);
    });
    source.addEventListener('changed', function (event) {
      heard(event);
      var told = [];
      try { told = JSON.parse(event.data).topics || []; } catch (e) { told = []; }
      all('[data-live][id]').forEach(function (node) {
        if (topicsOf(node).some(function (topic) { return told.indexOf(topic) > -1; })) { refresh(node.id); }
      });
    });
    source.addEventListener('error', function () {
      if (live.source !== source) { return; }
      // Closed for good (a 503, a sign-in page): ask as before. Otherwise its
      // hold ended and it opens again by itself, and says hello again.
      if (source.readyState === window.EventSource.CLOSED) { refuseLive(); } else { awaitHello(); }
    });
  }

  doc.addEventListener('visibilitychange', function () {
    if (doc.hidden) {
      closeLive();
      return;
    }
    live.refused = false;
    Object.keys(timers).forEach(refresh);
    openLive();
  });

  /* Start ------------------------------------------------------------------- */

  function start() {
    var storedTheme = store.get(THEME_KEY);
    if (THEMES.indexOf(storedTheme) > -1 && storedTheme !== theme()) { setTheme(storedTheme, false); }
    labelThemeToggles();

    if ((store.get(LINKS_KEY) === 'names') !== namesOn()) { setNames(!namesOn(), false); }
    labelLinksToggles();

    startNavs();
    foldAsKept();

    all('[data-refresh][id]').forEach(function (node) { schedule(node.id); });
    live.cursor = doc.body.getAttribute('data-live-cursor') || '';
    openLive();
  }

  if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', start); } else { start(); }

  // For the few places that add markup themselves.
  window.cockpit = { refresh: refresh, setTheme: function (value) { if (THEMES.indexOf(value) > -1) { setTheme(value, true); } } };
}());
