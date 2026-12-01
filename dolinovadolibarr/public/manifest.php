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
 * \file       public/manifest.php
 * \ingroup    dolinova
 * \brief      Web app manifest. When called with a valid, still usable invitation token (?k=), start_url carries it
 *             so that an installed PWA opens directly on the pairing screen.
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
dol_include_once('/dolinova/class/invite.class.php');

$langs->loadLangs(array('main', 'dolinova@dolinova'));

if (!isModEnabled('dolinova')) {
	http_response_code(404);
	exit;
}

$moduleUrl = dolinova_url();
$startUrl = $moduleUrl.'/public/app.php';

$k = GETPOST('k', 'alphanohtml');
if (preg_match('/^[a-f0-9]{32}$/', (string) $k)) {
	$invite = new DoliNovaInvite($db);
	if ($invite->fetchByToken($k) > 0 && $invite->isUsable()) {
		$startUrl .= '?k='.$k;
	}
}

$appTitle = getDolGlobalString('DOLINOVA_APP_TITLE');
if ($appTitle === '') {
	$appTitle = 'DoliNova';
}
$primary = getDolGlobalString('DOLINOVA_PRIMARY_COLOR');
if ($primary === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $primary)) {
	$primary = '#1565c0';
}

$manifest = array(
	'name' => $appTitle,
	'short_name' => $appTitle,
	'description' => $langs->transnoentitiesnoconv('DoliNovaDescription'),
	'id' => $moduleUrl.'/public/app.php',
	'start_url' => $startUrl,
	'scope' => $moduleUrl.'/',
	'display' => 'standalone',
	'orientation' => 'any',
	'background_color' => '#ffffff',
	'theme_color' => $primary,
	'lang' => str_replace('_', '-', (string) $langs->defaultlang),
	'icons' => array(
		array('src' => $moduleUrl.'/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'),
		array('src' => $moduleUrl.'/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'),
		array('src' => $moduleUrl.'/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'),
	),
);

header('Content-Type: application/manifest+json; charset=UTF-8');
header('Cache-Control: no-cache');
header('Referrer-Policy: no-referrer');
print json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$db->close();
