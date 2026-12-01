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
 * \file       public/app.php
 * \ingroup    dolinova
 * \brief      DoliNova application shell, DEVICE mode (standalone PWA, no Dolibarr session).
 *             Pairing deep link: app.php#/pair?k=<invite token> (also accepted as ?k=).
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
 * @var DoliDB    $db
 * @var Translate $langs
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/angularloader.class.php');

$langs->loadLangs(array('main', 'dolinova@dolinova'));

if (!isModEnabled('dolinova')) {
	http_response_code(403);
	print 'Module not enabled';
	exit;
}

$loader = new DoliNovaAngularLoader('device');

// Invitation token received by query string: only a 32 hex chars token is accepted, and it is moved to the hash route
$k = GETPOST('k', 'alphanohtml');
$k = preg_match('/^[a-f0-9]{32}$/', (string) $k) ? $k : '';

$moduleUrl = dolinova_url();
$script = '(function(){'
	// Pairing link: route inside the application, then drop the token from the visible URL
	.($k !== '' ? 'if(!location.hash){location.hash="/pair?k='.$k.'";}try{history.replaceState(null,"",location.pathname+location.hash);}catch(e){}' : '')
	// Install prompt (Android/desktop), consumed by the application
	.'window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();window.__dolinovaInstallPrompt=e;window.dispatchEvent(new Event("dolinova-install-available"));});'
	.'window.addEventListener("appinstalled",function(){window.__dolinovaInstallPrompt=null;window.dispatchEvent(new Event("dolinova-installed"));});'
	// Service worker: network first, offline fallback
	.'if("serviceWorker" in navigator){window.addEventListener("load",function(){navigator.serviceWorker.register('.json_encode($moduleUrl.'/public/sw.php').',{scope:'.json_encode($moduleUrl.'/').'}).catch(function(){});});}'
	.'})();';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-cache');
header('Referrer-Policy: no-referrer');
print $loader->generatePage($langs->transnoentitiesnoconv('DoliNova'), '', $script, $k !== '' ? '?k='.$k : '');
$db->close();
