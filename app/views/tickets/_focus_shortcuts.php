<?php
// وضع التركيز + اختصارات لوحة المفاتيح لصفحتي البلاغات (قائمة/تفاصيل).
// التركيز يخفي القائمة الجانبية والبطاقات الثانوية (data-focus-secondary)
// ويُحفظ لكل مستخدم. الاختصارات ما تشتغل أثناء الكتابة بحقل.
$focusUserId = (int)($_SESSION['user_id'] ?? 0);
$canCreateShortcut = !function_exists('can') || can('tickets.create');
?>
<button type="button" class="tickets-focus-exit no-print" id="ticketsFocusExit" hidden>
  <i class="bi bi-fullscreen-exit ms-1"></i><?= t('tickets_focus_off') ?>
</button>

<div class="tickets-shortcuts-backdrop no-print" id="ticketsShortcutsBackdrop" hidden></div>
<div class="tickets-shortcuts-modal no-print" id="ticketsShortcutsModal" role="dialog" aria-modal="true"
     aria-labelledby="ticketsShortcutsTitle" hidden>
  <div class="tickets-shortcuts-head">
    <strong id="ticketsShortcutsTitle"><i class="bi bi-keyboard ms-1"></i><?= t('tickets_shortcuts_title') ?></strong>
    <button type="button" class="icon-btn" id="ticketsShortcutsClose"
            aria-label="<?= htmlspecialchars(t('tickets_shortcuts_close'), ENT_QUOTES, 'UTF-8') ?>">
      <i class="bi bi-x-lg"></i>
    </button>
  </div>
  <ul class="tickets-shortcuts-list">
    <li><kbd dir="ltr">/</kbd><span><?= t('tickets_shortcut_search') ?></span></li>
    <?php if ($canCreateShortcut): ?>
      <li><kbd dir="ltr">n</kbd><span><?= t('tickets_shortcut_new') ?></span></li>
    <?php endif; ?>
    <li><kbd dir="ltr">p</kbd><span><?= t('tickets_shortcut_preview') ?></span></li>
    <li><kbd dir="ltr">f</kbd><span><?= t('tickets_shortcut_focus') ?></span></li>
    <li><kbd dir="ltr">?</kbd><span><?= t('tickets_shortcut_help') ?></span></li>
    <li><kbd dir="ltr">Esc</kbd><span><?= t('tickets_shortcut_close') ?></span></li>
  </ul>
  <div class="td-muted small"><?= t('tickets_shortcuts_hint') ?></div>
</div>

<script>
(function () {
  var cfg = <?= json_encode([
    'focusKey' => 'rafd_tickets_focus_' . $focusUserId,
    'focusOn' => t('tickets_focus_on'),
    'focusOff' => t('tickets_focus_off'),
    'searchUrl' => url('tickets/index') . '#tickets-search',
    'newUrl' => url('tickets/add'),
    'canCreate' => $canCreateShortcut,
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var exitBtn = document.getElementById('ticketsFocusExit');
  var modal = document.getElementById('ticketsShortcutsModal');
  var backdrop = document.getElementById('ticketsShortcutsBackdrop');
  var closeBtn = document.getElementById('ticketsShortcutsClose');
  var lastFocus = null;

  // زر التركيز ينحط بأزرار رأس الصفحة (قائمة وتفاصيل)
  var toggleBtn = document.createElement('button');
  toggleBtn.type = 'button';
  toggleBtn.className = 'btn btn-light border btn-soft no-print';
  toggleBtn.setAttribute('aria-pressed', 'false');
  var actions = document.querySelector('.page-actions');
  if (actions) { actions.appendChild(toggleBtn); }

  function isFocus() { return document.body.classList.contains('tickets-focus-mode'); }
  function applyFocus(on, save) {
    document.body.classList.toggle('tickets-focus-mode', !!on);
    if (exitBtn) { exitBtn.hidden = !on; }
    toggleBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
    toggleBtn.textContent = '';
    var icon = document.createElement('i');
    icon.className = 'bi ' + (on ? 'bi-fullscreen-exit' : 'bi-bullseye') + ' ms-1';
    toggleBtn.appendChild(icon);
    toggleBtn.appendChild(document.createTextNode(on ? cfg.focusOff : cfg.focusOn));
    if (save) {
      try { localStorage.setItem(cfg.focusKey, on ? '1' : '0'); } catch (e) {}
    }
  }
  var savedFocus = false;
  try { savedFocus = localStorage.getItem(cfg.focusKey) === '1'; } catch (e) {}
  applyFocus(savedFocus, false);
  toggleBtn.addEventListener('click', function () { applyFocus(!isFocus(), true); });
  if (exitBtn) {
    exitBtn.addEventListener('click', function () { applyFocus(false, true); toggleBtn.focus(); });
  }

  function openModal() {
    lastFocus = document.activeElement;
    modal.hidden = false;
    backdrop.hidden = false;
    if (closeBtn) { closeBtn.focus(); }
  }
  function closeModal() {
    modal.hidden = true;
    backdrop.hidden = true;
    if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
  }
  if (closeBtn) { closeBtn.addEventListener('click', closeModal); }
  if (backdrop) { backdrop.addEventListener('click', closeModal); }

  function isTyping(target) {
    if (!target) { return false; }
    var tag = (target.tagName || '').toLowerCase();
    return tag === 'input' || tag === 'textarea' || tag === 'select'
      || target.isContentEditable === true;
  }
  function goSearch() {
    var input = document.getElementById('ticketsSearchInput');
    if (!input) { window.location.href = cfg.searchUrl; return; }
    if (isFocus()) { applyFocus(false, true); }
    input.focus();
    if (input.select) { input.select(); }
  }
  // الوصول من صفحة البلاغ باختصار البحث
  if (window.location.hash === '#tickets-search') {
    setTimeout(goSearch, 60);
  }

  document.addEventListener('keydown', function (event) {
    if (event.defaultPrevented || event.repeat) { return; }
    if (event.ctrlKey || event.metaKey || event.altKey) { return; }
    var key = event.key || '';

    if (key === 'Escape') {
      if (modal && !modal.hidden) {
        event.preventDefault(); event.stopPropagation(); closeModal(); return;
      }
      var preview = document.getElementById('ticketPreview');
      if (preview && !preview.hidden) {
        // نسكّر المعاينة بزرها ونمنع معالجها من إعادة التسكير/الخروج من التركيز
        event.preventDefault(); event.stopPropagation();
        var previewClose = document.getElementById('ticketPreviewClose');
        if (previewClose) { previewClose.click(); }
        return;
      }
      if (isFocus() && !isTyping(event.target)) {
        event.preventDefault(); applyFocus(false, true);
      }
      return;
    }

    if (isTyping(event.target)) { return; }
    if (key === '?' || key === '؟') {
      event.preventDefault();
      if (modal.hidden) { openModal(); } else { closeModal(); }
      return;
    }
    if (modal && !modal.hidden) { return; }
    if (event.shiftKey) { return; }

    var lower = key.toLowerCase();
    if (key === '/') {
      event.preventDefault(); goSearch();
    } else if (lower === 'n' && cfg.canCreate) {
      event.preventDefault(); window.location.href = cfg.newUrl;
    } else if (lower === 'p') {
      var buttons = Array.prototype.slice.call(
        document.querySelectorAll('[data-ticket-preview]'));
      var first = null;
      for (var i = 0; i < buttons.length; i++) {
        if (buttons[i].offsetParent !== null) { first = buttons[i]; break; }
      }
      if (!first) { first = buttons[0] || null; }
      if (first) { event.preventDefault(); first.click(); }
    } else if (lower === 'f') {
      event.preventDefault(); applyFocus(!isFocus(), true);
    }
  }, true);
})();
</script>
