<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       public/sw.php
 * \ingroup    dolinova
 * \brief      Service worker of the DoliNova PWA. NETWORK-FIRST for every intercepted request: the cache is only an
 *             offline fallback, never served while online. Gateway, Dolibarr pages and admin screens are never touched.
 */

if (!defined('NOLOGIN')) {
	define('NOLOGIN', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (!defined('NOIPCHECK')) {
	define('NOIPCHECK', '1');
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res && !empty($_SERVER['SCRIPT_FILENAME'])) {
	// Walk up from the URL-mapped path (works when the module folder is a symlink)
	$tmpdir = dirname($_SERVER['SCRIPT_FILENAME']);
	for ($tmpi = 0; $tmpi < 6 && !$res; $tmpi++) {
		if (file_exists($tmpdir.'/main.inc.php')) {
			$res = @include $tmpdir.'/main.inc.php';
		}
		$tmpparent = dirname($tmpdir);
		if ($tmpparent === $tmpdir) {
			break;
		}
		$tmpdir = $tmpparent;
	}
}
if (!$res && file_exists('../main.inc.php')) {
	$res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}
/**
 * @var DoliDB $db
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/angularloader.class.php');

if (!isModEnabled('dolinova')) {
	http_response_code(404);
	exit;
}

$loader = new DoliNovaAngularLoader('device');
$moduleUrl = dolinova_url();
$cacheName = 'dolinova-v'.dolinova_version().'-'.$loader->getBuildTime();

header('Content-Type: application/javascript; charset=UTF-8');
header('Service-Worker-Allowed: '.$moduleUrl.'/');
header('Cache-Control: no-cache');

?>
/* DoliNova service worker - network first */
const CACHE = <?php echo json_encode($cacheName); ?>;
const MODULE = <?php echo json_encode($moduleUrl.'/'); ?>;
const APP_SHELL = <?php echo json_encode($moduleUrl.'/public/app.php'); ?>;
const PRECACHE = <?php echo json_encode($loader->getPrecacheUrls(), JSON_UNESCAPED_SLASHES); ?>;
// Only these areas are intercepted (offline fallback). Everything else (gateway, ajax, admin, session pages) is left to the browser.
const ALLOWED = [MODULE + 'app/browser/', MODULE + 'img/', MODULE + 'public/app.php', MODULE + 'public/manifest.php'];

self.addEventListener('install', (event) => {
	event.waitUntil(
		caches.open(CACHE).then((cache) =>
			Promise.all(PRECACHE.map((url) => cache.add(new Request(url, {cache: 'reload'})).catch(() => null)))
		).then(() => self.skipWaiting())
	);
});

self.addEventListener('activate', (event) => {
	event.waitUntil(
		caches.keys()
			.then((keys) => Promise.all(keys.filter((k) => k.indexOf('dolinova-v') === 0 && k !== CACHE).map((k) => caches.delete(k))))
			.then(() => self.clients.claim())
	);
});

function isIntercepted(url) {
	if (url.origin !== self.location.origin) {
		return false;
	}
	for (const prefix of ALLOWED) {
		if (url.pathname.indexOf(prefix) === 0) {
			return true;
		}
	}
	return false;
}

// The page asks to store what it already loaded (the very first visit is not intercepted)
self.addEventListener('message', (event) => {
	const data = event.data;
	if (!data || data.type !== 'CACHE_URLS' || !Array.isArray(data.urls)) {
		return;
	}
	event.waitUntil(caches.open(CACHE).then((cache) => Promise.all(data.urls.slice(0, 300).map((u) => {
		let url;
		try {
			url = new URL(u, self.location.origin);
		} catch (e) {
			return null;
		}
		if (!isIntercepted(url)) {
			return null;
		}
		const isShell = url.pathname === APP_SHELL;
		return cache.add(isShell ? new Request(APP_SHELL) : new Request(url.href, {cache: 'reload'})).catch(() => null);
	}))));
});

self.addEventListener('fetch', (event) => {
	const req = event.request;
	if (req.method !== 'GET') {
		return;
	}
	const url = new URL(req.url);
	if (!isIntercepted(url)) {
		return;
	}
	const isShell = url.pathname === APP_SHELL;
	event.respondWith(
		fetch(req).then((res) => {
			if (res && res.ok && !res.redirected) {
				const copy = res.clone();
				// The shell is stored without its query string (pairing token)
				const key = isShell ? new Request(APP_SHELL) : req;
				caches.open(CACHE).then((cache) => cache.put(key, copy)).catch(() => null);
			}
			return res;
		}).catch(() =>
			caches.match(isShell ? new Request(APP_SHELL) : req, {ignoreSearch: url.pathname.indexOf('manifest.php') !== -1}).then((hit) => hit || Response.error())
		)
	);
});
<?php
$db->close();
