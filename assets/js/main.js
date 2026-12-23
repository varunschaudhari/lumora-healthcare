/* Lumora Healthcare — site behaviour (no dependencies) */
(function () {
  'use strict';

  var doc = document;
  doc.documentElement.classList.add('js');

  /* Header shadow once the page scrolls */
  var header = doc.querySelector('.site-header');
  function onScroll() {
    if (header) header.classList.toggle('is-scrolled', window.scrollY > 8);
  }
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  /* Dropdown menus (Specialties) */
  var dropdowns = Array.prototype.slice.call(doc.querySelectorAll('.has-dropdown'));
  function setDropdown(item, open) {
    item.classList.toggle('is-open', open);
    var btn = item.querySelector('.nav-link');
    if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  dropdowns.forEach(function (item) {
    var btn = item.querySelector('.nav-link');
    if (!btn) return;
    btn.addEventListener('click', function () {
      setDropdown(item, !item.classList.contains('is-open'));
    });
  });
  doc.addEventListener('click', function (e) {
    /* A link inside the menu may jump within the current page (dental.html#equipment),
       so close the menu and drop focus, or :focus-within would keep it open. */
    var menuLink = e.target.closest ? e.target.closest('.dropdown a') : null;
    dropdowns.forEach(function (item) {
      if (!item.contains(e.target) || menuLink) setDropdown(item, false);
    });
    if (menuLink) menuLink.blur();
  });

  /* Mobile navigation */
  var toggle = doc.querySelector('.nav-toggle');
  var panel = doc.getElementById('nav-panel');
  function setNav(open) {
    if (!toggle || !panel) return;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    panel.classList.toggle('is-open', open);
  }
  if (toggle && panel) {
    toggle.addEventListener('click', function () {
      setNav(toggle.getAttribute('aria-expanded') !== 'true');
    });
    panel.addEventListener('click', function (e) {
      if (e.target.closest('a')) setNav(false);
    });
    var desktop = window.matchMedia('(min-width: 1021px)');
    var onChange = function (e) { if (e.matches) setNav(false); };
    if (desktop.addEventListener) desktop.addEventListener('change', onChange);
    else if (desktop.addListener) desktop.addListener(onChange);
  }

  doc.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    dropdowns.forEach(function (item) { setDropdown(item, false); });
    if (toggle && toggle.getAttribute('aria-expanded') === 'true') {
      setNav(false);
      toggle.focus();
    }
  });

  /* Accessible tabs (scenario switcher) */
  Array.prototype.forEach.call(doc.querySelectorAll('[data-tabs]'), function (root) {
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
    var panels = tabs.map(function (t) { return doc.getElementById(t.getAttribute('aria-controls')); });
    function select(index, focus) {
      tabs.forEach(function (t, j) {
        var on = j === index;
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
        if (panels[j]) panels[j].hidden = !on;
      });
      if (focus) tabs[index].focus();
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { select(i); });
      t.addEventListener('keydown', function (e) {
        var next = null;
        if (e.key === 'ArrowRight') next = (i + 1) % tabs.length;
        else if (e.key === 'ArrowLeft') next = (i - 1 + tabs.length) % tabs.length;
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = tabs.length - 1;
        if (next !== null) { e.preventDefault(); select(next, true); }
      });
    });
    if (tabs.length) select(0);
  });

  /* Reveal-on-scroll */
  var reveals = doc.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    Array.prototype.forEach.call(reveals, function (el) { io.observe(el); });
  } else {
    Array.prototype.forEach.call(reveals, function (el) { el.classList.add('is-visible'); });
  }

  /* Services page: highlight the section in view */
  var tocLinks = Array.prototype.slice.call(doc.querySelectorAll('.toc a[href^="#"]'));
  if (tocLinks.length && 'IntersectionObserver' in window) {
    var byId = {};
    tocLinks.forEach(function (a) { byId[a.getAttribute('href').slice(1)] = a; });
    var so = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        tocLinks.forEach(function (a) { a.classList.remove('is-active'); });
        var link = byId[entry.target.id];
        if (link) link.classList.add('is-active');
      });
    }, { rootMargin: '-35% 0px -60% 0px' });
    Object.keys(byId).forEach(function (id) {
      var section = doc.getElementById(id);
      if (section) so.observe(section);
    });
  }

  /* Contact form: show server status, pre-select from links like contact.html?service=denials */
  var params = new URLSearchParams(window.location.search);
  var alertBox = doc.getElementById('form-alert');
  if (alertBox) {
    var status = params.get('status');
    var messages = {
      invalid: 'Please add your name, practice name, a valid email address and a short message, then try again.',
      error: 'Sorry, your message could not be sent. Please try again, or email us directly at the address on this page.'
    };
    if (messages[status]) {
      alertBox.textContent = messages[status];
      alertBox.hidden = false;
    }
  }
  function preselect(selectId, value) {
    var select = doc.getElementById(selectId);
    if (!select || !value) return;
    Array.prototype.forEach.call(select.options, function (o) {
      if (o.value === value) select.value = value;
    });
  }
  preselect('service', params.get('service'));
  preselect('specialty', params.get('specialty'));

  /* Current year in the footer */
  Array.prototype.forEach.call(doc.querySelectorAll('[data-year]'), function (el) {
    el.textContent = String(new Date().getFullYear());
  });
})();
