/* رِفد — Service Worker
 * يخزّن الملفات الثابتة فقط (CSS/JS/صور/خطوط/أيقونات) لتسريع الفتح
 * والتثبيت كتطبيق. لا يخزّن أي صفحة HTML ولا بيانات مسجل دخولها
 * ولا مرفقات: التنقل دائماً من الشبكة، وعند انقطاعها صفحة «لا يوجد اتصال».
 */
'use strict';

var CACHE = 'rafd-static-v151';
var STATIC_EXT = /\.(?:css|js|png|jpg|jpeg|gif|svg|webp|ico|woff2?|ttf|webmanifest)$/i;

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(CACHE).then(function (cache) {
      return cache.addAll([
        'offline.html',
        'manifest.webmanifest',
        'img/icon-192.png',
        'img/icon-512.png',
        'img/icon-maskable-512.png',
        'img/apple-touch-icon.png'
      ]).catch(function () { /* ملف ناقص ما يمنع التثبيت */ });
    }).then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.map(function (key) {
        return key === CACHE ? null : caches.delete(key);
      }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (event) {
  var request = event.request;
  if (request.method !== 'GET') return;

  var url;
  try { url = new URL(request.url); } catch (e) { return; }
  if (url.origin !== self.location.origin) return;

  // التنقل والصفحات: الشبكة دائماً، ولا تُخزّن أبداً
  if (request.mode === 'navigate' || request.destination === 'document') {
    event.respondWith(
      fetch(request).catch(function () {
        return caches.match('offline.html', { ignoreSearch: true });
      })
    );
    return;
  }

  // الثابت فقط، وباستثناء المرفقات والصور المرفوعة
  if (!STATIC_EXT.test(url.pathname)) return;
  if (/\/(?:uploads|storage)\//i.test(url.pathname)) return;

  event.respondWith(
    caches.match(request).then(function (cached) {
      var network = fetch(request).then(function (response) {
        if (response && response.ok && response.type === 'basic') {
          var copy = response.clone();
          caches.open(CACHE).then(function (cache) { cache.put(request, copy); });
        }
        return response;
      }).catch(function () { return cached; });
      // المخزّن أولاً لسرعة الفتح، والتحديث بالخلفية للنسخة التالية
      return cached || network;
    })
  );
});


// إشعارات الجوال (Web Push): إسناد بلاغ وطلب اعتماد إغلاق.
// يُكتم الإشعار فقط إن كانت نافذة مركّزة على نفس البلاغ أصلاً؛
// التطبيق مفتوح على صفحة ثانية لا يعني أن الحدث وصل لعين المستخدم.
self.addEventListener('push', function (event) {
  var data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
  var title = data.title || 'رِفد';
  var options = {
    body: data.body || '',
    icon: 'img/icon-192.png',
    badge: 'img/icon-192.png',
    tag: data.tag || 'rafd-notification',
    renotify: false,
    dir: 'rtl',
    lang: 'ar',
    data: { url: data.url || '.' }
  };
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then(function (clients) {
        var targetId = '';
        try {
          targetId = new URL(options.data.url, self.registration.scope)
            .searchParams.get('id') || '';
        } catch (e) {}
        var focused = targetId !== '' && clients.some(function (client) {
          if (!(client.focused || client.visibilityState === 'visible')) {
            return false;
          }
          try {
            var u = new URL(client.url);
            return /tickets\/show/.test(u.pathname)
              && u.searchParams.get('id') === targetId;
          } catch (e) { return false; }
        });
        if (focused) {
          clients.forEach(function (client) {
            try { client.postMessage({ type: 'rafd-push', tag: options.tag }); } catch (e) {}
          });
          return null;
        }
        return self.registration.showNotification(title, options);
      })
      .catch(function () {
        return self.registration.showNotification(title, options);
      })
  );
});

// الضغط على الإشعار يفتح البلاغ: نافذة قائمة تُركّز وتُوجّه،
// وإلا نافذة جديدة على رابط البلاغ.
self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var target = (event.notification.data && event.notification.data.url) || '.';
  var absolute = new URL(target, self.registration.scope).href;
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then(function (clients) {
        for (var i = 0; i < clients.length; i++) {
          var client = clients[i];
          if ('navigate' in client && 'focus' in client) {
            return client.navigate(absolute).then(function (c) {
              return (c || client).focus();
            }).catch(function () { return client.focus(); });
          }
        }
        return self.clients.openWindow(absolute);
      })
  );
});
