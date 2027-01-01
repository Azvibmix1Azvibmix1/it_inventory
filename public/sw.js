/* رِفد — Service Worker
 * يخزّن الملفات الثابتة فقط (CSS/JS/صور/خطوط/أيقونات) لتسريع الفتح
 * والتثبيت كتطبيق. لا يخزّن أي صفحة HTML ولا بيانات مسجل دخولها
 * ولا مرفقات: التنقل دائماً من الشبكة، وعند انقطاعها صفحة «لا يوجد اتصال».
 */
'use strict';

var CACHE = 'rafd-static-v149';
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
