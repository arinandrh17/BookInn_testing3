// BookInn UI helpers (no dependencies)
(function () {
  var app = document.getElementById('app');
  try { if (app && localStorage.getItem('bookinn_sb') === '1') app.classList.add('expanded'); } catch (e) {}
  document.querySelectorAll('[data-toggle-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () {
      app.classList.toggle('expanded');
      try { localStorage.setItem('bookinn_sb', app.classList.contains('expanded') ? '1' : '0'); } catch (e) {}
    });
  });

  // dropdowns
  document.addEventListener('click', function (ev) {
    var t = ev.target.closest('[data-dropdown]');
    document.querySelectorAll('.dropdown.open').forEach(function (d) { if (!t || d !== t.parentElement) d.classList.remove('open'); });
    if (t) { t.parentElement.classList.toggle('open'); ev.stopPropagation(); }
  });

  // dismiss alerts
  document.querySelectorAll('[data-dismiss]').forEach(function (a) { a.addEventListener('click', function () { a.remove(); }); });

  // modals: <button data-open="id" data-fill='{"field":"value"}'>
  document.addEventListener('click', function (ev) {
    var o = ev.target.closest('[data-open]');
    if (o) {
      var m = document.getElementById(o.getAttribute('data-open'));
      if (!m) return;
      var fill = o.getAttribute('data-fill');
      if (fill) {
        var data = JSON.parse(fill);
        Object.keys(data).forEach(function (k) {
          m.querySelectorAll('[name="' + k + '"]').forEach(function (el) {
            if (el.type === 'checkbox') el.checked = !!data[k];
            else el.value = data[k] == null ? '' : data[k];
          });
          m.querySelectorAll('[data-text="' + k + '"]').forEach(function (el) { el.textContent = data[k]; });
        });
      }
      m.classList.add('open');
      var f = m.querySelector('input:not([type=hidden]),textarea,select'); if (f) f.focus();
      ev.preventDefault();
    }
    if (ev.target.closest('[data-close]') || ev.target.classList.contains('modal')) {
      var mm = ev.target.closest('.modal'); if (mm) mm.classList.remove('open');
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') document.querySelectorAll('.modal.open').forEach(function (m) { m.classList.remove('open'); }); });

  // confirm prompts: <form data-confirm="Are you sure?">
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  // live countdowns: <span data-countdown="2026-12-19T10:00:00+08:00">
  function tick() {
    document.querySelectorAll('[data-countdown]').forEach(function (el) {
      var s = Math.floor((new Date(el.getAttribute('data-countdown')) - new Date()) / 1000);
      if (s <= 0) { el.textContent = 'expired'; return; }
      var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
      el.textContent = (h ? h + 'h ' : '') + m + 'm' + (el.hasAttribute('data-seconds') ? ' ' + sec + 's' : '');
    });
  }
  tick(); setInterval(tick, 1000);

  // client-side filter: <input data-filter="#list"> filters children with [data-search]
  document.querySelectorAll('[data-filter]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var v = inp.value.toLowerCase();
      document.querySelectorAll(inp.getAttribute('data-filter') + ' [data-search]').forEach(function (el) {
        el.style.display = el.getAttribute('data-search').toLowerCase().indexOf(v) > -1 ? '' : 'none';
      });
    });
  });

  // demo account quick fill on login
  document.querySelectorAll('[data-demo]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('[data-demo]').forEach(function (x) { x.classList.remove('on'); });
      b.classList.add('on');
      document.getElementById('login').value = b.getAttribute('data-demo');
      document.getElementById('password').value = 'password123';
    });
  });

  // auto-submit selects: <select data-autosubmit>
  document.querySelectorAll('[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // export column counter
  var cols = document.querySelectorAll('[data-col]');
  function countCols() {
    var n = 0; cols.forEach(function (c) { if (c.checked) n++; });
    var el = document.getElementById('colcount'); if (el) el.textContent = n;
    document.querySelectorAll('[data-colname]').forEach(function (cell) {
      var box = document.querySelector('[data-col][value="' + cell.getAttribute('data-colname') + '"]');
      cell.style.display = box && box.checked ? '' : 'none';
    });
  }
  cols.forEach(function (c) { c.addEventListener('change', countCols); }); countCols();

  // photo gallery viewer: <button data-gallery='[{"src":..,"caption":..}]' data-title="...">
  var lb = null, lbItems = [], lbIdx = 0;
  function lbBuild() {
    lb = document.createElement('div'); lb.className = 'lb'; lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true');
    lb.innerHTML = '<div class="lb-top"><div><b class="lb-title"></b><small class="lb-count"></small></div><button class="lb-close" aria-label="Close">&times;</button></div>'
      + '<div class="lb-stage"><img alt=""><button class="lb-nav lb-prev" aria-label="Previous photo">&#8249;</button><button class="lb-nav lb-next" aria-label="Next photo">&#8250;</button></div>'
      + '<div class="lb-cap"></div><div class="lb-strip"></div>';
    document.body.appendChild(lb);
    lb.querySelector('.lb-close').onclick = lbClose;
    lb.querySelector('.lb-prev').onclick = function () { lbShow(lbIdx - 1); };
    lb.querySelector('.lb-next').onclick = function () { lbShow(lbIdx + 1); };
    lb.addEventListener('click', function (e) { if (e.target === lb) lbClose(); });
  }
  function lbShow(i) {
    lbIdx = (i + lbItems.length) % lbItems.length;
    var it = lbItems[lbIdx];
    lb.querySelector('.lb-stage img').src = it.src;
    lb.querySelector('.lb-cap').textContent = it.caption || '';
    lb.querySelector('.lb-count').textContent = (lbIdx + 1) + ' / ' + lbItems.length;
    lb.querySelectorAll('.lb-strip img').forEach(function (im, k) { im.classList.toggle('on', k === lbIdx); });
    var multi = lbItems.length > 1;
    lb.querySelectorAll('.lb-nav').forEach(function (b) { b.style.display = multi ? '' : 'none'; });
  }
  function lbClose() { if (lb) lb.classList.remove('open'); }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-gallery]');
    if (!t) return;
    e.preventDefault(); e.stopPropagation();
    if (!lb) lbBuild();
    lbItems = JSON.parse(t.getAttribute('data-gallery'));
    lb.querySelector('.lb-title').textContent = t.getAttribute('data-title') || '';
    var strip = lb.querySelector('.lb-strip'); strip.innerHTML = '';
    lbItems.forEach(function (it, k) { var im = document.createElement('img'); im.src = it.src; im.alt = it.caption || ''; im.onclick = function () { lbShow(k); }; strip.appendChild(im); });
    lb.classList.add('open'); lbShow(0);
  }, true);
  document.addEventListener('keydown', function (e) {
    if (!lb || !lb.classList.contains('open')) return;
    if (e.key === 'Escape') lbClose();
    if (e.key === 'ArrowLeft') lbShow(lbIdx - 1);
    if (e.key === 'ArrowRight') lbShow(lbIdx + 1);
  });
})();
