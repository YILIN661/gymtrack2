'use strict';

const CACHE_VERSION = 'gymtrack-v5';
YILINTest
const BASE = self.registration.scope;

const PRECACHE = [
    './',
    'index.html',
    'workout.html',
    'offline.html',
    'css/offline.css',
    'css/workout.css',
    'css/profile.css?v=2',
    'manifest.json',
    'css/style.css?v=2',
    'js/idb.js',
    'js/pwa.js',
    'js/Sync.js',
    'js/member.js?v=2',
    'js/account.js',
    'js/script.js',
    'js/Workouts.js',
    'images/logo.png',
    'images/logo.png?v=2',
    'images/frontpageimage.png',
    'images/gym-1.png',
    'images/gym-2.png',
    'images/gym-3.png',
    'images/coach-1.png',
    'images/coach-2.png',
].map((path) => new URL(path, BASE).href);

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_VERSION);
        await Promise.all(PRECACHE.map(async (url) => {
            try {
                const response = await fetch(url, { cache: 'reload' });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                await cache.put(url, response);
            } catch (err) {
                console.warn('[sw] not cached:', url, err.message || err);
            }
        }));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(
            keys.filter((k) => k.startsWith('gymtrack-') && k !== CACHE_VERSION)
                .map((k) => caches.delete(k))
        );
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (url.pathname.includes('/API/')) return;

    if (request.mode === 'navigate') {
        event.respondWith(pageNetworkFirst(request));
    } else {
        event.respondWith(assetStaleWhileRevalidate(event, request));
    }
});

async function pageNetworkFirst(request) {
    const cache = await caches.open(CACHE_VERSION);
    const isWorkout = new URL(request.url).pathname.endsWith('/workout.html');

    try {
        const response = await fetch(request, { cache: 'no-store' });
        if (response.status >= 500) throw new Error('Server error ' + response.status);
        if (isWorkout && response.ok) {
            cache.put(new URL('workout.html', BASE).href, response.clone());   
        }
        return response;
    } catch (err) {
        if (isWorkout) {
            const saved = await cache.match(new URL('workout.html', BASE).href);
            if (saved) return saved;
        }
        const offline = await cache.match(new URL('offline.html', BASE).href);
        return offline || new Response('You are offline.', { status: 503 });
    }
}

async function assetStaleWhileRevalidate(event, request) {
    const cache = await caches.open(CACHE_VERSION);
    const cached = await cache.match(request);
    const refresh = fetch(request)
        .then((response) => {
            if (response.ok) cache.put(request, response.clone());
            return response;
        })
        .catch(() => null);
    if (cached) {
        event.waitUntil(refresh);
        return cached;
    }
    return (await refresh) || Response.error();
}

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (client.url.startsWith(BASE) && 'focus' in client) return client.focus();
        }
        return self.clients.openWindow(new URL('member.html', BASE).href);
    })());
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
});