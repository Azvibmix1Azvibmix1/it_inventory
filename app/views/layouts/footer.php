<?php
// app/views/layouts/footer.php
$authPageKey = strtolower(trim((string)($_GET['page'] ?? '')));
$authStandalone = !empty($authStandalone) || in_array($authPageKey, [
  'login', 'auth/login', 'users/login',
  'register', 'auth/register', 'users/register',
], true);
?>
<?php if ($authStandalone) { ?>
  </main>

  <footer class="auth-footer no-print">
    <div>Version 1.0</div>
    <div>© <?= htmlspecialchars(function_exists('orgName') ? orgName() : 'جامعة جدة', ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars(function_exists('siteName') ? siteName() : 'رِفد', ENT_QUOTES, 'UTF-8') ?></div>
  </footer>
<?php } else { ?>
      </main>

      <footer class="app-footer no-print">
        <div>Version 1.0</div>
        <div>© جامعة جدة — <?= htmlspecialchars(function_exists('siteName') ? siteName() : 'رِفد', ENT_QUOTES, 'UTF-8') ?>. كل الحقوق محفوظة.</div>
      </footer>

    </div><!-- /.app-content -->
  </div><!-- /.app-shell -->
<?php } ?>

<script>
// المودالات تُنقل لنهاية body: خلفية Bootstrap المعتمة تُضاف على body
// (z-index 1050)، فلو بقي المودال داخل حاوية تصنع سياق تكديس
// (.app-content سابقًا) غطّته الخلفية وصار غامقًا وغير قابل للضغط.
// النقل يحفظ النماذج والمستمعين والأهداف كما هي (appendChild ينقل العقدة).
(function () {
  function moveModalsToBody() {
    document.querySelectorAll('.modal').forEach(function (modal) {
      if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
      }
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', moveModalsToBody);
  } else {
    moveModalsToBody();
  }
})();
</script>

<script>
(function () {
  const body = document.body;
  const panel = document.querySelector('.app-panel');
  const backdrop = document.getElementById('sbBackdrop') || document.querySelector('.backdrop');
  const panelToggleBtn = document.getElementById('panelToggleBtn');
  const panelCloseBtn = document.getElementById('panelCloseBtn');

  function isMobile() {
    return window.matchMedia('(max-width: 991px)').matches;
  }

  function closePanel() {
    body.classList.remove('sb-open');
    if (isMobile()) return;
    body.classList.add('sb-collapsed');
    try { localStorage.setItem('uj_sb_collapsed', '1'); } catch (e) {}
  }

  function toggleCollapsedDesktop() {
    body.classList.remove('sb-open');
    body.classList.toggle('sb-collapsed');
    try {
      localStorage.setItem('uj_sb_collapsed', body.classList.contains('sb-collapsed') ? '1' : '0');
    } catch (e) {}
  }

  function syncStateOnResize() {
    if (isMobile()) {
      body.classList.remove('sb-collapsed');
    } else {
      body.classList.remove('sb-open');
      try {
        if (localStorage.getItem('uj_sb_collapsed') === '1') {
          body.classList.add('sb-collapsed');
        }
      } catch (e) {}
    }
  }

  syncStateOnResize();
  window.addEventListener('resize', syncStateOnResize);

  if (panelToggleBtn) {
    panelToggleBtn.addEventListener('click', function (e) {
      e.preventDefault();
      if (isMobile()) {
        body.classList.toggle('sb-open');
      } else {
        toggleCollapsedDesktop();
      }
    });
  }

  if (panelCloseBtn) {
    panelCloseBtn.addEventListener('click', function (e) {
      e.preventDefault();
      closePanel();
    });
  }

  if (backdrop) {
    backdrop.addEventListener('click', closePanel);
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closePanel();
  });

  if (panel) {
    panel.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () {
        if (isMobile()) closePanel();
      });
    });
  }
})();

// مجموعة الإدارة القابلة للطي (تتذكر حالتها)
(function () {
  const group = document.getElementById('adminMenuGroup');
  const toggle = document.getElementById('adminMenuToggle');
  if (!group || !toggle) return;

  toggle.addEventListener('click', function () {
    const open = group.classList.toggle('open');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (window.RafdPrefs) {
      window.RafdPrefs.set('uj_admin_menu_open', open ? '1' : '0');
    } else {
      try { localStorage.setItem('uj_admin_menu_open', open ? '1' : '0'); } catch (e) {}
    }
  });
})();

// البحث السريع في القائمة
(function () {
  const searchInput = document.getElementById('menuSearch');
  const menuItems = document.querySelectorAll('#menuList a, #systemMenuList a');
  const adminGroup = document.getElementById('adminMenuGroup');
  const adminToggle = document.getElementById('adminMenuToggle');
  if (!searchInput || menuItems.length === 0) return;

  searchInput.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    // عنوان المجموعة نفسه جزء من البحث: «الإدارة» أو admin تفتح المجموعة
    // وتظهر كل عناصرها، لا تختفي لأن عناصرها لا تحمل اسم المجموعة
    // اسم المجموعة فقط، حتى لا يُظهر بحث «المستخدمون» كل عناصر الإدارة
    const adminHeaderLabel = adminToggle
      ? ((adminToggle.textContent || '') + ' admin administration').toLowerCase()
      : '';
    const adminHeaderMatch = q !== '' && adminHeaderLabel.includes(q);
    let adminMatch = adminHeaderMatch;
    menuItems.forEach(function (item) {
      const inAdmin = !!(adminGroup && adminGroup.contains(item));
      const label = ((item.dataset.label || '') + ' ' + (item.textContent || '')).toLowerCase();
      const show = q === '' || label.includes(q) || (inAdmin && adminHeaderMatch);
      item.style.display = show ? '' : 'none';
      if (show && inAdmin) adminMatch = true;
    });
    if (adminGroup) {
      // أثناء البحث: تفتح المجموعة لو طابق عنوانها أو أحد عناصرها،
      // وتختفي لو ما طابق شيء
      adminGroup.classList.toggle('search-open', q !== '' && adminMatch);
      adminGroup.style.display = (q === '' || adminMatch) ? '' : 'none';
      if (adminToggle) {
        adminToggle.setAttribute('aria-expanded',
          (adminGroup.classList.contains('open') || adminGroup.classList.contains('search-open')) ? 'true' : 'false');
      }
    }
  });
})();

// مزامنة الوضع الليلي (Light / Dark)
(function () {
  const html = document.documentElement;
  const body = document.body;
  const railToggle = document.getElementById('railThemeToggle');
  const panelToggle = document.getElementById('themeToggle');
  const key = 'uj_theme_dark';

  function applyTheme(isDark, save) {
    body.classList.toggle('theme-dark', isDark);
    if (isDark) {
      html.setAttribute('data-theme', 'dark');
      html.setAttribute('data-bs-theme', 'dark');
    } else {
      html.removeAttribute('data-theme');
      html.removeAttribute('data-bs-theme');
    }
    if (save) {
      if (window.RafdPrefs) {
        window.RafdPrefs.set(key, isDark ? '1' : '0');
      } else {
        try { localStorage.setItem(key, isDark ? '1' : '0'); } catch (e) {}
      }
    }
  }

  try {
    const savedTheme = window.RafdPrefs
      ? window.RafdPrefs.migrate(key)
      : localStorage.getItem(key);
    applyTheme(savedTheme === '1', false);
  } catch (e) {}

  [railToggle, panelToggle].forEach(function (btn) {
    if (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        const isDark = !body.classList.contains('theme-dark');
        applyTheme(isDark, true);
      });
    }
  });
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// قائمة إجراءات المستخدمين: موضع ثابت (fixed) حتى لا يقصّها تمرير الجدول،
// مع قلبها للأعلى قرب أسفل الشاشة وإبقائها داخل حدود العرض.
(function () {
  if (!window.bootstrap || !bootstrap.Dropdown) return;
  document.querySelectorAll('[data-users-actions-toggle]').forEach(function (toggle) {
    bootstrap.Dropdown.getOrCreateInstance(toggle, {
      boundary: 'viewport',
      display: 'dynamic',
      popperConfig: {
        strategy: 'fixed',
        modifiers: [
          { name: 'offset', options: { offset: [0, 10] } },
          {
            name: 'flip',
            options: {
              boundary: 'viewport',
              fallbackPlacements: ['top-end', 'top-start', 'bottom-start'],
              padding: 8
            }
          },
          {
            name: 'preventOverflow',
            options: { boundary: 'viewport', padding: 8, altAxis: true }
          }
        ]
      }
    });
  });
})();
</script>
<script>
// تفاصيل قابلة للتوسيع بالقوائم: زر «التفاصيل» يفتح/يسكّر صف أو بطاقة
// التفاصيل بنفس الصفحة. كل زر مستقل (يقدر يفتح أكثر من واحد للمقارنة)،
// والزر <button> فالكيبورد شغال، وaria-expanded يعكس الحالة.
(function () {
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('.expand-toggle') : null;
    if (!btn) return;
    var target = document.getElementById(btn.getAttribute('aria-controls') || '');
    if (!target) return;
    var open = target.hidden;
    target.hidden = !open;
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    var label = btn.querySelector('.expand-toggle-label');
    if (label) {
      var text = open ? btn.getAttribute('data-label-hide') : btn.getAttribute('data-label-show');
      if (text) label.textContent = text;
    }
  });
})();
</script>
<script>
// رسائل flash تتحول لتنبيهات Toast صغيرة أسفل الشاشة بدل شريط
// يدفع محتوى الصفحة. النجاح والمعلومة يختفون لحالهم بعد ثواني
// (ويوقف العد عند التمرير/التركيز)، والتحذير والخطأ يبقون لين
// يسكّرهم المستخدم. بدون جافاسكربت تبقى الرسالة مكانها.
(function () {
  var banners = document.querySelectorAll('.flash-banner');
  if (!banners.length) return;
  var stack = document.createElement('div');
  stack.className = 'flash-toast-stack no-print';
  document.body.appendChild(stack);
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  banners.forEach(function (banner) {
    stack.appendChild(banner);
    requestAnimationFrame(function () { banner.classList.add('is-in'); });
    var auto = banner.classList.contains('alert-success')
      || banner.classList.contains('alert-info');
    if (!auto) return;
    var timer = null;
    function dismiss() {
      banner.classList.add('is-out');
      setTimeout(function () { banner.remove(); }, reduced ? 0 : 240);
    }
    function arm() { timer = setTimeout(dismiss, 6000); }
    function disarm() { if (timer) { clearTimeout(timer); timer = null; } }
    banner.addEventListener('mouseenter', disarm);
    banner.addEventListener('mouseleave', arm);
    banner.addEventListener('focusin', disarm);
    banner.addEventListener('focusout', arm);
    arm();
  });
})();
</script>
<?php if (!$authStandalone && function_exists('guidedTourEligible') && guidedTourEligible()) { ?>
<script src="<?= htmlspecialchars(function_exists('assetUrl') ? assetUrl('js/guided-tour.js?V=2') : 'js/guided-tour.js?V=2', ENT_QUOTES, 'UTF-8') ?>"></script>
<?php } ?>

<?php if (!$authStandalone) { ?>
<!-- نافذة تثبيت رِفد كتطبيق (جوال وويندوز) -->
<div class="modal fade" id="pwaInstallModal" tabindex="-1" aria-hidden="true" aria-labelledby="pwaInstallModalTitle">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:18px;">
      <div class="modal-header">
        <h6 class="modal-title fw-bold" id="pwaInstallModalTitle">
          <i class="bi bi-download ms-1"></i><?= t('pwa_install_title') ?>
        </h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small">
        <p class="text-muted"><?= t('pwa_install_desc') ?></p>
        <div id="pwaInstalledNote" class="alert alert-success py-2" style="display:none;">
          <i class="bi bi-check2-circle ms-1"></i><?= t('pwa_install_installed') ?>
        </div>
        <button type="button" id="pwaInstallNowBtn" class="btn btn-primary w-100 mb-3" style="display:none;border-radius:12px;">
          <i class="bi bi-download ms-1"></i><?= t('pwa_install_button') ?>
        </button>
        <ul class="mb-2" style="line-height:2;">
          <li><?= t('pwa_install_android') ?></li>
          <li><?= t('pwa_install_ios') ?></li>
          <li><?= t('pwa_install_windows') ?></li>
        </ul>
        <div class="text-muted"><?= t('pwa_install_https_note') ?></div>
        <?php if (!empty($_SESSION['user_id']) && empty($_SESSION['impersonator'])): ?>
        <hr>
        <div class="fw-bold mb-1"><i class="bi bi-bell ms-1"></i><?= t('push_title') ?></div>
        <p class="text-muted mb-2"><?= t('push_desc') ?></p>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <button type="button" class="btn btn-outline-primary btn-sm push-toggle-btn" disabled>
            <i class="bi bi-bell ms-1"></i><span class="push-toggle-label"><?= t('push_enable') ?></span>
          </button>
          <span class="push-status text-muted"></span>
        </div>
        <div class="push-ios-note text-muted mt-2" style="display:none;"><?= t('push_ios_note') ?></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php } ?>
<script>
// تطبيق رِفد (PWA): تسجيل Service Worker للملفات الثابتة فقط،
// وزر التثبيت يلتقط حدث المتصفح (أندرويد وويندوز Edge/Chrome).
(function () {
  var deferredPrompt = null;
  var nowBtn = document.getElementById('pwaInstallNowBtn');
  var installedNote = document.getElementById('pwaInstalledNote');
  var standalone = window.matchMedia('(display-mode: standalone)').matches
    || window.navigator.standalone === true;
  if (standalone && installedNote) installedNote.style.display = '';

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredPrompt = event;
    if (nowBtn && !standalone) nowBtn.style.display = '';
  });
  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    if (nowBtn) nowBtn.style.display = 'none';
    if (installedNote) installedNote.style.display = '';
  });
  if (nowBtn) {
    nowBtn.addEventListener('click', function () {
      if (!deferredPrompt) return;
      deferredPrompt.prompt();
      deferredPrompt.userChoice.then(function () { deferredPrompt = null; });
    });
  }

  if (!('serviceWorker' in navigator)) return;
  if (!(window.isSecureContext || location.hostname === 'localhost'
        || location.hostname === '127.0.0.1')) return;
  var hadController = !!navigator.serviceWorker.controller;
  var reloading = false;
  navigator.serviceWorker.addEventListener('controllerchange', function () {
    // تحديث آمن: إعادة تحميل واحدة فقط عند وصول نسخة جديدة فعلاً
    if (!hadController || reloading) return;
    try {
      // إعادة واحدة لكل تحديث، لا واحدة لكل جلسة تبويب: علامة
      // بوقتها تمنع حلقة إعادة التحميل وتسمح بتحديث لاحق بنفس التبويب
      var last = parseInt(sessionStorage.getItem('rafd_sw_reloaded_at') || '0', 10);
      if (Date.now() - last < 60000) return;
      sessionStorage.setItem('rafd_sw_reloaded_at', String(Date.now()));
    } catch (e) {}
    reloading = true;
    window.location.reload();
  });
  window.addEventListener('load', function () {
    navigator.serviceWorker.register(
      <?= json_encode(function_exists('assetUrl') ? assetUrl('sw.js') : 'sw.js') ?>
    ).then(function (registration) {
      if (registration && registration.update) registration.update();
    }).catch(function () { /* التثبيت ميزة إضافية، فشلها ما يكسر الموقع */ });
  });
})();
</script>
<?php if (!empty($_SESSION['user_id']) && empty($_SESSION['impersonator'])): ?>
<script>
// إشعارات الجوال (Web Push): تفعيل بموافقة المستخدم على هذا
// الجهاز فقط، بحالة واضحة: غير مفعّل/مفعّل/محظور/غير مدعوم.
(function () {
  var buttons = Array.prototype.slice.call(document.querySelectorAll('.push-toggle-btn'));
  if (!buttons.length) return;
  var labels = {
    enable: <?= json_encode(t('push_enable'), JSON_UNESCAPED_UNICODE) ?>,
    disable: <?= json_encode(t('push_disable'), JSON_UNESCAPED_UNICODE) ?>,
    on: <?= json_encode(t('push_state_on'), JSON_UNESCAPED_UNICODE) ?>,
    off: <?= json_encode(t('push_state_off'), JSON_UNESCAPED_UNICODE) ?>,
    blocked: <?= json_encode(t('push_state_blocked'), JSON_UNESCAPED_UNICODE) ?>,
    unsupported: <?= json_encode(t('push_state_unsupported'), JSON_UNESCAPED_UNICODE) ?>,
    unavailable: <?= json_encode(t('push_state_unavailable'), JSON_UNESCAPED_UNICODE) ?>,
    working: <?= json_encode(t('push_working'), JSON_UNESCAPED_UNICODE) ?>
  };
  var csrf = <?= json_encode(function_exists('csrf_token') ? csrf_token() : '') ?>;
  var keyUrl = <?= json_encode(url('notifications/push_key')) ?>;
  var subscribeUrl = <?= json_encode(url('notifications/push_subscribe')) ?>;
  var unsubscribeUrl = <?= json_encode(url('notifications/push_unsubscribe')) ?>;
  var supported = ('serviceWorker' in navigator) && ('PushManager' in window)
    && ('Notification' in window)
    && (window.isSecureContext || location.hostname === 'localhost'
        || location.hostname === '127.0.0.1');
  var standalone = window.matchMedia('(display-mode: standalone)').matches
    || window.navigator.standalone === true;
  var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent || '');
  if (isIos && !standalone) {
    document.querySelectorAll('.push-ios-note').forEach(function (el) {
      el.style.display = '';
    });
  }
  var registration = null;
  var subscription = null;
  var busy = false;
  // صاحب التفعيل على هذا الجهاز: جهاز مشترك لا تنتقل اشتراكاته
  // صامتاً لمن سجّل دخوله بعده، التفعيل الصريح بس ينقلها
  var currentUserId = <?= (int)($_SESSION['user_id'] ?? 0) ?>;
  function pushOwnerMatches() {
    try {
      return parseInt(localStorage.getItem('rafd_push_user') || '0', 10)
        === currentUserId;
    } catch (e) { return false; }
  }

  function render(state) {
    buttons.forEach(function (btn) {
      var label = btn.querySelector('.push-toggle-label');
      var status = btn.parentElement
        ? btn.parentElement.querySelector('.push-status') : null;
      btn.disabled = busy || state === 'blocked' || state === 'unsupported';
      btn.dataset.pushState = state;
      if (label) label.textContent = state === 'working' ? labels.working
        : state === 'on' ? labels.disable : labels.enable;
      if (status) {
        status.textContent = state === 'working' ? labels.working
          : state === 'on' ? labels.on
          : state === 'blocked' ? labels.blocked
          : state === 'unsupported' ? labels.unsupported
          : state === 'unavailable' ? labels.unavailable
          : labels.off;
      }
    });
  }
  function postJson(url, body) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(body || {})
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false }; })
        .then(function (data) { data._status = r.status; return data; });
    });
  }
  function urlBase64ToUint8Array(base64) {
    var padding = '='.repeat((4 - base64.length % 4) % 4);
    var raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }
  function syncSubscription() {
    if (!subscription) return Promise.resolve(false);
    return postJson(subscribeUrl, subscription.toJSON())
      .then(function (data) { return !!data.ok; })
      .catch(function () { return false; });
  }
  function enable() {
    busy = true; render('working');
    return Notification.requestPermission().then(function (permission) {
      if (permission === 'denied') { busy = false; render('blocked'); return null; }
      if (permission !== 'granted') { busy = false; render('off'); return null; }
      return postJson(keyUrl, {}).then(function (data) {
        if (!data.ok || !data.public_key) {
          busy = false; render('unavailable'); return null;
        }
        return registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: urlBase64ToUint8Array(data.public_key)
        });
      });
    }).then(function (sub) {
      if (!sub) return;
      subscription = sub;
      return syncSubscription().then(function (ok) {
        busy = false;
        if (ok) {
          try {
            localStorage.setItem('rafd_push_enabled', '1');
            localStorage.setItem('rafd_push_user', String(currentUserId));
          } catch (e) {}
          render('on');
        } else {
          render('unavailable');
        }
      });
    }).catch(function () { busy = false; render('unavailable'); });
  }
  function disable() {
    if (!subscription) { render('off'); return; }
    busy = true; render('working');
    var endpoint = subscription.endpoint;
    postJson(unsubscribeUrl, { endpoint: endpoint })
      .then(function (data) {
        // فشل الخادم: لا نلغي اشتراك المتصفح ونترك صفاً يتيماً عنده
        if (!data || !data.ok) throw new Error('unsubscribe failed');
        return subscription.unsubscribe();
      })
      .then(function () {
        subscription = null; busy = false;
        try {
          localStorage.removeItem('rafd_push_enabled');
          localStorage.removeItem('rafd_push_user');
        } catch (e) {}
        render('off');
      })
      .catch(function () { busy = false; render('on'); });
  }
  buttons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (busy || !registration) return;
      if (btn.dataset.pushState === 'on') disable(); else enable();
    });
  });

  if (!supported) { render('unsupported'); return; }
  if (Notification.permission === 'denied') { render('blocked'); return; }
  var readyTimeout = setTimeout(function () {
    if (!registration) render('unsupported');
  }, 8000);
  navigator.serviceWorker.ready.then(function (reg) {
    clearTimeout(readyTimeout);
    registration = reg;
    return reg.pushManager.getSubscription();
  }).then(function (sub) {
    subscription = sub;
    if (sub && Notification.permission === 'granted' && pushOwnerMatches()) {
      // مزامنة صامتة: اشتراك قائم يعاد حفظه لنفس المستخدم/الجهاز
      syncSubscription();
      render('on');
      return;
    }
    var wanted = false;
    try {
      wanted = localStorage.getItem('rafd_push_enabled') === '1'
        && pushOwnerMatches();
    } catch (e) {}
    if (wanted && Notification.permission === 'granted') {
      // الاشتراك انتهى من المتصفح والمستخدم فعّله سابقاً: تجديد صامت
      enable();
      return;
    }
    render('off');
  }).catch(function () { render('unsupported'); });
})();
</script>
<?php endif; ?>
</body>

</html>
