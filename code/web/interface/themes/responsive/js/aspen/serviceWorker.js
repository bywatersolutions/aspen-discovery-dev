// TODO currently not accessed but leaving for reference for next phase
//not bundled because we only want to include this if Aspen Progressive Web Application(PWA) is turned on
//importScripts("https://www.gstatic.com/firebasejs/12.1.0/firebase-messaging-sw.js");
importScripts('https://www.gstatic.com/firebasejs/12.1.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/12.1.0/firebase-messaging-compat.js');
const CACHE_NAME = 'aspen-mobile';

const PRECACHE_ASSETS = [
];

const OFFLINE_PAGES = [
	"/MyAccount/LibraryCard"
]
const OFFLINE_ASSETS = [
	'/js/jsBarcode/JsBarcode.all.min.js'
]

async function cacheOfflinePages() {
	const cache = await caches.open(CACHE_NAME);
	let cached_pages = false;
	for (const OFFLINE_PAGE of OFFLINE_PAGES)
	{
		const response = await fetch(OFFLINE_PAGE, {credentials: 'same-origin', cache: 'no-store'});
		if (response.ok) {
			await cache.put(OFFLINE_PAGE, response);
			cached_pages = true;
		}
	}

	if(cached_pages)
	{
		await cache.addAll(OFFLINE_ASSETS);
	}
}

self.addEventListener('install', event => {
	event.waitUntil((async () => {
		const cache = await caches.open(CACHE_NAME);
		cache.addAll(PRECACHE_ASSETS);
	})());
});

self.addEventListener('activate', event => {
	event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', event => {
	event.respondWith((async () => {
		const cache = await caches.open(CACHE_NAME);

		// match the request to our cache
		const cachedResponse = await cache.match(event.request);

		// check if we got a valid response
		if (cachedResponse !== undefined) {
			// Cache hit, return the resource
			return cachedResponse;
		}
		var result = fetch(event.request);
		// Otherwise, go to the network
		return result;
	})());
});

self.addEventListener('push', (event) => {
	event_json = event.data.json();
	notification = event_json.notification;
	path = event_json.data?.path;
	event.waitUntil(
		self.registration.showNotification(notification.title, {
			body: notification.body,
			data: {
				"path": path
			},
			icon: notification.image,
		})
	);
});

self.addEventListener('message', event => {
	if (event.data?.type === 'cacheOfflinePages') {
		event.waitUntil(cacheOfflinePages().catch(e => console.log('Unable to cache offline pages', e)));
	}
});

self.addEventListener('notificationclick', (event) => {
	event.notification.close();
	var fullPath = self.location.origin;
	if(event.notification.data.path)
	{
		fullPath += event.notification.data.path;
	} 
	clients.openWindow(fullPath);
});


