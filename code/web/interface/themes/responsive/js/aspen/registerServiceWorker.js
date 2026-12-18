//not bundled because we only want to include this if Aspen Progressive Web Application(PWA) is turned on
//Registers the service worker for the whole site so the library card can be displayed when the server is unreachable
(function () {
	if (!('serviceWorker' in navigator)) {
		return;
	}
	//identifies the active user so the cached offline page is refreshed when the user changes
	var offlinePageKey = document.currentScript?.dataset.offlinePageKey || 'none';

	navigator.serviceWorker.register('/firebase-messaging-sw.js', {scope: '/'}).then(function () {
		return navigator.serviceWorker.ready;
	}).then(function (registration) {
		Globals.isPWA = true;
		document.cookie = "is_pwa=1; path=/; SameSite=Lax";
		//Refresh the cached offline page when the active user changes or once a day
		var refreshNeeded = true;
		try {
			var lastCached = JSON.parse(localStorage.getItem('aspenOfflinePage'));
			refreshNeeded = !lastCached || lastCached.key !== offlinePageKey || (Date.now() - lastCached.time) > 86400000;
		} catch (e) {
			refreshNeeded = true;
		}
		if (refreshNeeded && registration.active) {
			console.log("refresh was needed");
			registration.active.postMessage({type: 'cacheOfflinePages'});
			try {
				localStorage.setItem('aspenOfflinePage', JSON.stringify({key: offlinePageKey, time: Date.now()}));
			} catch (e) {
				//localStorage is unavailable, the page will be cached on every load
			}
		}
	}).catch(function (error) {
		console.log('Unable to register service worker', error);
	});
})();
