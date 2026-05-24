<?php
$config = parse_ini_file(dirname(__DIR__) . '/config.conf', true) ?: [];
$appVersion = $config['app']['app_version']
    ?? $config['app_version']
    ?? $config['ui']['app_version']
    ?? '1.0';
$assetVersion = rawurlencode((string)$appVersion);

$cardFiles = glob(__DIR__ . '/images/cards-svg/*.svg') ?: [];
$cardUrls = array_map(
    fn($file) => 'images/cards-svg/' . basename($file) . '?v=' . $assetVersion,
    $cardFiles
);

$pwaIcons = [
    'images/pwa/icon-192.png',
    'images/pwa/icon-512.png',
    'images/pwa/maskable-192.png',
    'images/pwa/maskable-512.png',
];
$existingIcons = array_values(array_filter(
    $pwaIcons,
    fn($icon) => is_file(__DIR__ . '/' . $icon)
));
$iconUrls = array_map(fn($icon) => $icon . '?v=' . $assetVersion, $existingIcons);

header('Content-Type: application/javascript; charset=UTF-8');
?>
const APP_VERSION = <?= json_encode((string)$appVersion) ?>;
const CACHE_NAME = `cau-ca-v${APP_VERSION}`;
const APP_SHELL = [
  './',
  'manifest.webmanifest?v=<?= $assetVersion ?>',
  'css/style.css?v=<?= $assetVersion ?>',
  'js/game_core.js?v=<?= $assetVersion ?>',
  'js/game_ui.js?v=<?= $assetVersion ?>',
  'js/pwa.js?v=<?= $assetVersion ?>',
  ...<?= json_encode($iconUrls, JSON_UNESCAPED_SLASHES) ?>
];
const CARD_ASSETS = <?= json_encode($cardUrls, JSON_UNESCAPED_SLASHES) ?>;

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => cache.addAll(APP_SHELL))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys
        .filter(key => key.startsWith('cau-ca-v') && key !== CACHE_NAME)
        .map(key => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const request = event.request;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (url.pathname.endsWith('api.php')) {
    event.respondWith(fetch(new Request(request, { cache: 'no-store' })));
    return;
  }

  if (request.method !== 'GET') {
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(networkFirst(request));
    return;
  }

  if (CARD_ASSETS.some(asset => url.pathname.endsWith(asset.split('?')[0]))) {
    event.respondWith(cacheFirst(request));
    return;
  }

  if (url.pathname.endsWith('.css') || url.pathname.endsWith('.js') || url.pathname.endsWith('.webmanifest') || url.pathname.includes('/images/pwa/')) {
    event.respondWith(cacheFirst(request));
  }
});

async function networkFirst(request) {
  const cache = await caches.open(CACHE_NAME);
  try {
    const fresh = await fetch(request);
    cache.put(request, fresh.clone());
    return fresh;
  } catch (error) {
    return (await cache.match(request)) || (await cache.match('./'));
  }
}

async function cacheFirst(request) {
  const cache = await caches.open(CACHE_NAME);
  const cached = await cache.match(request);
  if (cached) return cached;

  const fresh = await fetch(request);
  cache.put(request, fresh.clone());
  return fresh;
}
