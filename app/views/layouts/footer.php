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
    <div>© <?= htmlspecialchars(function_exists('orgName') ? orgName() : 'جامعة جدة', ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars(function_exists('siteName') ? siteName() : 'رَفد', ENT_QUOTES, 'UTF-8') ?></div>
  </footer>
<?php } else { ?>
      </main>

      <footer class="app-footer no-print">
        <div>Version 1.0</div>
        <div>© جامعة جدة — <?= htmlspecialchars(function_exists('siteName') ? siteName() : 'رَفد', ENT_QUOTES, 'UTF-8') ?>. كل الحقوق محفوظة.</div>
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
</body>
</html>
