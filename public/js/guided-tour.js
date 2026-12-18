/* الجولة التعريفية: خطوات قصيرة تشير لعناصر حقيقية بالصفحة.
   الإعدادات (الصفحة، المستخدم، النصوص بلغة الواجهة، الخطوات بعد فلترة
   الصلاحيات) توصل من guided_tour_helper.php كـ JSON داخل الصفحة.
   هنا نتخطى أي خطوة عنصرها غير موجود أو مخفي، ونحفظ «شافها» لكل
   مستخدم وصفحة في localStorage (رقم المستخدم واسم الصفحة بس). */
(function () {
  'use strict';

  function storageKey(userId, page) {
    return 'uj_guided_tour_v1_' + userId + '_' + page;
  }

  function isVisible(el) {
    if (!el || el.hidden) return false;
    var style = window.getComputedStyle(el);
    if (style.display === 'none' || style.visibility === 'hidden') return false;
    var rect = el.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) return false;
    // عنصر داخل القائمة الجانبية المغلقة بالجوال: موجود لكن برا الشاشة
    var inSidebar = el.closest && el.closest('.app-panel, .app-rail');
    if (inSidebar && (rect.right <= 0 || rect.left >= window.innerWidth)) return false;
    return true;
  }

  // أول عنصر ظاهر يحمل data-tour بهذه القيمة (العناصر المتكررة مثل زر
  // «التفاصيل» تحمل نفس القيمة، ونأخذ أول واحد يشوفه المستخدم)
  function findTarget(name) {
    var nodes = document.querySelectorAll('[data-tour="' + name + '"]');
    for (var i = 0; i < nodes.length; i++) {
      if (isVisible(nodes[i])) return nodes[i];
    }
    return null;
  }

  function filterSteps(steps) {
    var out = [];
    (steps || []).forEach(function (step) {
      var el = step && step.target ? findTarget(step.target) : null;
      if (el) out.push({ target: step.target, title: step.title, body: step.body, el: el });
    });
    return out;
  }

  // واجهة صغيرة للاختبار/المحاكاة بدون تشغيل الجولة
  window.GuidedTour = { storageKey: storageKey, filterSteps: filterSteps, isVisible: isVisible };

  var configEl = document.getElementById('guidedTourConfig');
  if (!configEl) return;
  var config;
  try { config = JSON.parse(configEl.textContent || '{}'); } catch (e) { return; }
  if (!config.page || !config.userId || !Array.isArray(config.steps)) return;

  var labels = config.labels || {};
  var key = storageKey(config.userId, config.page);
  var replayBtn = document.querySelector('[data-guided-tour-start]');

  function seen() {
    try { return localStorage.getItem(key) === '1'; } catch (e) { return false; }
  }
  function markSeen() {
    try { localStorage.setItem(key, '1'); } catch (e) {}
  }
  function modalOpen() {
    return !!document.querySelector('.modal.show, .modal[aria-modal="true"].d-block');
  }

  var state = null; // { steps, index, blocker, spotlight, tooltip, returnFocus }

  function buildUi() {
    var blocker = document.createElement('div');
    blocker.className = 'guided-tour-blocker no-print';
    blocker.setAttribute('aria-hidden', 'true');

    var spotlight = document.createElement('div');
    spotlight.className = 'guided-tour-spotlight no-print';
    spotlight.setAttribute('aria-hidden', 'true');

    var tooltip = document.createElement('div');
    tooltip.className = 'guided-tour-tooltip no-print';
    tooltip.setAttribute('role', 'dialog');
    tooltip.setAttribute('aria-modal', 'false');
    tooltip.setAttribute('aria-labelledby', 'guidedTourTitle');
    tooltip.setAttribute('aria-describedby', 'guidedTourBody');
    tooltip.innerHTML =
      '<div class="guided-tour-progress"></div>' +
      '<div class="guided-tour-title" id="guidedTourTitle"></div>' +
      '<p class="guided-tour-body" id="guidedTourBody"></p>' +
      '<div class="guided-tour-actions">' +
        '<button type="button" class="btn btn-link btn-sm guided-tour-skip"></button>' +
        '<span class="guided-tour-nav">' +
          '<button type="button" class="btn btn-light border btn-sm guided-tour-back"></button>' +
          '<button type="button" class="btn btn-primary btn-sm guided-tour-next"></button>' +
        '</span>' +
      '</div>';
    tooltip.querySelector('.guided-tour-skip').textContent = labels.skip || '';
    tooltip.querySelector('.guided-tour-back').textContent = labels.back || '';

    document.body.appendChild(blocker);
    document.body.appendChild(spotlight);
    document.body.appendChild(tooltip);
    return { blocker: blocker, spotlight: spotlight, tooltip: tooltip };
  }

  function position() {
    if (!state) return;
    var step = state.steps[state.index];
    if (!step || !isVisible(step.el)) return;
    var rect = step.el.getBoundingClientRect();
    var pad = 6;
    var spot = state.spotlight;
    spot.style.top = (rect.top - pad) + 'px';
    spot.style.left = (rect.left - pad) + 'px';
    spot.style.width = (rect.width + pad * 2) + 'px';
    spot.style.height = (rect.height + pad * 2) + 'px';

    var tip = state.tooltip;
    var tipRect = tip.getBoundingClientRect();
    var margin = 12;
    var gap = 14;
    var vw = window.innerWidth;
    var vh = window.innerHeight;
    // تحت العنصر لو فيه مكان، وإلا فوقه، ودائماً داخل الشاشة
    var top = rect.bottom + gap;
    if (top + tipRect.height > vh - margin && rect.top - gap - tipRect.height >= margin) {
      top = rect.top - gap - tipRect.height;
    }
    top = Math.max(margin, Math.min(top, vh - tipRect.height - margin));
    var left = rect.left + (rect.width - tipRect.width) / 2;
    left = Math.max(margin, Math.min(left, vw - tipRect.width - margin));
    tip.style.top = top + 'px';
    tip.style.left = left + 'px';
  }

  var rafPending = false;
  function queuePosition() {
    if (rafPending) return;
    rafPending = true;
    window.requestAnimationFrame(function () { rafPending = false; position(); });
  }

  function show(index) {
    if (!state) return;
    state.index = Math.max(0, Math.min(index, state.steps.length - 1));
    var step = state.steps[state.index];
    var tip = state.tooltip;

    state.steps.forEach(function (s) { s.el.classList.remove('guided-tour-target'); });
    step.el.classList.add('guided-tour-target');

    tip.querySelector('.guided-tour-progress').textContent =
      (labels.progress || '{current}/{total}')
        .replace('{current}', String(state.index + 1))
        .replace('{total}', String(state.steps.length));
    tip.querySelector('.guided-tour-title').textContent = step.title || '';
    tip.querySelector('.guided-tour-body').textContent = step.body || '';
    tip.querySelector('.guided-tour-back').disabled = state.index === 0;
    tip.querySelector('.guided-tour-next').textContent =
      state.index === state.steps.length - 1 ? (labels.finish || '') : (labels.next || '');

    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    step.el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
    position();
    window.setTimeout(position, reduced ? 30 : 380);
    tip.querySelector('.guided-tour-next').focus();
  }

  function close(mark) {
    if (!state) return;
    if (mark) markSeen();
    state.steps.forEach(function (s) { s.el.classList.remove('guided-tour-target'); });
    [state.blocker, state.spotlight, state.tooltip].forEach(function (n) { n.remove(); });
    var back = state.returnFocus;
    state = null;
    document.removeEventListener('keydown', onKeydown, true);
    window.removeEventListener('resize', queuePosition);
    window.removeEventListener('scroll', queuePosition, true);
    if (back && document.contains(back)) back.focus();
  }

  function onKeydown(ev) {
    if (!state) return;
    if (ev.key === 'Escape') {
      ev.preventDefault();
      ev.stopPropagation();
      close(true);
      return;
    }
    if (ev.key === 'Tab') {
      // حصر التنقل بالتاب داخل أزرار الجولة وهي مفتوحة
      var buttons = Array.prototype.filter.call(
        state.tooltip.querySelectorAll('button'),
        function (b) { return !b.disabled; }
      );
      if (!buttons.length) return;
      var first = buttons[0];
      var last = buttons[buttons.length - 1];
      if (ev.shiftKey && document.activeElement === first) {
        ev.preventDefault(); last.focus();
      } else if (!ev.shiftKey && document.activeElement === last) {
        ev.preventDefault(); first.focus();
      }
    }
  }

  function start() {
    if (state || modalOpen()) return false;
    if (window.matchMedia && window.matchMedia('print').matches) return false;
    var steps = filterSteps(config.steps);
    if (!steps.length) return false;
    var ui = buildUi();
    state = {
      steps: steps, index: 0,
      blocker: ui.blocker, spotlight: ui.spotlight, tooltip: ui.tooltip,
      returnFocus: document.activeElement
    };
    ui.tooltip.querySelector('.guided-tour-skip').addEventListener('click', function () { close(true); });
    ui.tooltip.querySelector('.guided-tour-back').addEventListener('click', function () { show(state.index - 1); });
    ui.tooltip.querySelector('.guided-tour-next').addEventListener('click', function () {
      if (state.index >= state.steps.length - 1) close(true);
      else show(state.index + 1);
    });
    document.addEventListener('keydown', onKeydown, true);
    window.addEventListener('resize', queuePosition);
    window.addEventListener('scroll', queuePosition, true);
    show(0);
    return true;
  }

  if (replayBtn) {
    replayBtn.addEventListener('click', function () { start(); });
  }
  window.addEventListener('beforeprint', function () { close(false); });

  // إعادة من صفحة المساعدة: tour=1 بالرابط يبدأ الجولة حتى لو انشافت،
  // وننظّف الباراميتر من الرابط عشان تحديث الصفحة ما يعيدها
  var forced = false;
  try {
    var params = new URLSearchParams(window.location.search);
    forced = params.get('tour') === '1';
    if (forced && window.history && window.history.replaceState) {
      params.delete('tour');
      var qs = params.toString();
      window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
    }
  } catch (e) {}

  // أول زيارة: تبدأ وحدها مرة وحدة، إلا لو فيه نافذة منبثقة مفتوحة —
  // ننتظرها تسكر، ولو طوّلت نتركها للزيارة الجاية بدون ما نعلّمها «انشافت»
  if (forced || !seen()) {
    var tries = 0;
    var attempt = function () {
      if ((seen() && !forced) || state) return;
      if (modalOpen() && tries < 15) {
        tries++;
        window.setTimeout(attempt, 800);
        return;
      }
      if (!modalOpen()) start();
    };
    window.setTimeout(attempt, 600);
  }
})();
