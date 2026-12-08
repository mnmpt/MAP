const scope = self.registration.scope;
const cacheName = 'map-offline-v1';
const workspace = new URL('offline', scope).href;
const requiredAssets = ['agriculture.css', 'agriculture.js']
    .map(path => new URL(path, scope).href);
const optionalAssets = ['map-logo.png', 'sulop-municipal-hall.jpg']
    .map(path => new URL(path, scope).href);
const assets = [...requiredAssets, ...optionalAssets];
let workspaceGeneration = 0;

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(cacheName);
        await cache.addAll(requiredAssets);
        await Promise.allSettled(optionalAssets.map(url => cache.add(url)));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil(Promise.all([
        self.clients.claim(),
        caches.keys().then(names => Promise.all(names
            .filter(name => name.startsWith('map-offline-') && name !== cacheName)
            .map(name => caches.delete(name)))),
    ]));
});

async function rememberWorkspace(response, generation) {
    if (!response.ok || !response.headers.has('X-MAP-Offline-Workspace')) return false;
    const cache = await caches.open(cacheName);
    if (generation !== workspaceGeneration) return false;
    await cache.put(workspace, response.clone());
    return true;
}

async function offlineWorkspaceResponse() {
    const cache = await caches.open(cacheName);
    return await cache.match(workspace) ?? new Response(
        'The offline workspace has not been prepared in this browser. Reopen MAPS while connected and sign in first.',
        {status: 503, headers: {'Content-Type': 'text/plain; charset=utf-8'}},
    );
}

self.addEventListener('message', event => {
    if (event.data?.type !== 'prepare-workspace') return;
    const generation = ++workspaceGeneration;
    event.waitUntil(fetch(workspace, {cache: 'no-store'})
        .then(response => response.headers.get('X-MAP-Offline-Workspace') === event.data.user
            && rememberWorkspace(response, generation))
        .then(ready => event.ports[0]?.postMessage({ready}))
        .catch(() => event.ports[0]?.postMessage({ready: false})));
});

self.addEventListener('fetch', event => {
    const {request} = event;
    if (!request.url.startsWith(scope)) return;
    const url = new URL(request.url);
    const route = url.pathname.slice(new URL(scope).pathname.length);
    if (request.method !== 'GET') return;

    if (assets.includes(request.url)) {
        event.respondWith((async () => {
            const cache = await caches.open(cacheName);
            try {
                const response = await fetch(request);
                if (response.ok) {
                    await cache.put(request, response.clone()).catch(() => {});
                    return response;
                }
                return await cache.match(request) ?? response;
            } catch {
                return await cache.match(request) ?? Response.error();
            }
        })());
        return;
    }

    if (request.mode !== 'navigate') return;
    if (route === 'register') {
        event.respondWith(fetch(request).catch(() => {
            return new Response('Registration requires an internet connection.', {
                status: 503,
                headers: {'Content-Type': 'text/plain; charset=utf-8'},
            });
        }));
        return;
    }
    if (!['', 'login', 'offline', 'access', 'reports', 'farmers/directory'].includes(route) && !route.startsWith('sector/')) return;
    const generation = workspaceGeneration;
    event.respondWith((async () => {
        try {
            const response = await fetch(request);
            if (response.status >= 500) {
                const cache = await caches.open(cacheName);
                return await cache.match(workspace) ?? response;
            }
            if (route === 'offline') await rememberWorkspace(response, generation).catch(() => {});
            return response;
        } catch {
            return offlineWorkspaceResponse();
        }
    })());
});
