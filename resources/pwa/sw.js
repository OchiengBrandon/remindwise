/*
 * Service worker for the installable app. Served by PwaController with the build version filled in,
 * so each deploy installs a fresh worker; the page asks the user before switching to it.
 *
 * What it keeps offline: the offline page, icons and the hashed build files (CSS/JS). Pages and data
 * are never stored, because they can hold patient details: they always come from the network, and
 * when the network is down a page visit shows the offline page instead.
 */
const VERSION = '__VERSION__';
const OFFLINE_URL = '__OFFLINE_URL__';
const PRECACHE = __PRECACHE__;
const SHELL_CACHE = `shell-${VERSION}`;
const ASSET_CACHE = `assets-${VERSION}`;
const ASSET_PREFIX = '/build/assets/';
// The page registers `/sw.js?lang=xx` so the offline page is kept in the user's language.
const LANG = new URL(self.location.href).searchParams.get('lang');
const OFFLINE_PAGE = LANG ? `${OFFLINE_URL}?lang=${encodeURIComponent(LANG)}` : OFFLINE_URL;
const SHELL_FILES = PRECACHE.map((url) => (url === OFFLINE_URL ? OFFLINE_PAGE : url));

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(SHELL_CACHE)
            .then((cache) =>
                cache.addAll(SHELL_FILES.map((url) => new Request(url, { cache: 'reload' }))),
            ),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keep = [SHELL_CACHE, ASSET_CACHE];
            const names = await caches.keys();
            await Promise.all(names.filter((n) => !keep.includes(n)).map((n) => caches.delete(n)));
            if (self.registration.navigationPreload) {
                await self.registration.navigationPreload.enable();
            }
            await self.clients.claim();
        })(),
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
    if (event.data && event.data.type === 'VERSION' && event.ports[0]) {
        event.ports[0].postMessage(VERSION);
    }
});

/** Hashed build files never change, so the first copy is kept for this version. */
async function cacheFirst(request) {
    const cache = await caches.open(ASSET_CACHE);
    const hit = await cache.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok && response.type === 'basic') {
        await cache.put(request, response.clone());
    }
    return response;
}

/** Pages: always from the network; the offline page when there is none. */
async function networkOrOffline(event) {
    try {
        const preloaded = await event.preloadResponse;
        if (preloaded) return preloaded;
        return await fetch(event.request);
    } catch (error) {
        const offline = await caches.match(OFFLINE_PAGE);
        if (offline) return offline;
        throw error;
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Full page loads (typing a URL, refresh, opening the installed app).
    if (request.mode === 'navigate') {
        event.respondWith(networkOrOffline(event));
        return;
    }

    if (url.pathname.startsWith(ASSET_PREFIX)) {
        event.respondWith(cacheFirst(request));
        return;
    }

    if (PRECACHE.includes(url.pathname)) {
        event.respondWith(
            caches.match(request, { ignoreSearch: true }).then((hit) => hit || fetch(request)),
        );
    }
    // Everything else (Inertia page data, API calls, uploads) goes straight to the network.
});
