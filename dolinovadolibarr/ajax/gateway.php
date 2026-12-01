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
 * \file       ajax/gateway.php
 * \ingroup    dolinova
 * \brief      DoliNova gateway, SESSION mode: authenticated by the Dolibarr session cookie, anti-CSRF by the
 *             "token" field of the body (docs/specifications/01-contrat-gateway.md §1).
 */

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
// The CSRF token travels in the JSON body, which Dolibarr cannot see: it is checked by the gateway itself.
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}

// Without session Dolibarr prints its login page: turn any output produced before the gateway ran into SESSION_EXPIRED.
$GLOBALS['dolinova_gateway_ran'] = false;
ob_start(function ($buffer) {
	if (!empty($GLOBALS['dolinova_gateway_ran'])) {
		return $buffer;
	}
	if (!headers_sent()) {
		header_remove('Location');
		http_response_code(401);
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store');
	}
	return json_encode(array(
		'ok' => false,
		'data' => null,
		'errors' => array(array('code' => 'SESSION_EXPIRED', 'message' => 'Session expired')),
		'warnings' => array(),
		'meta' => array('contractVersion' => 1, 'serverTime' => gmdate('Y-m-d\TH:i:s\Z')),
	));
});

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
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	http_response_code(500);
	header('Content-Type: application/json');
	echo json_encode(array('ok' => false, 'data' => null, 'errors' => array(array('code' => 'INTERNAL_ERROR', 'message' => 'Include of main fails')), 'warnings' => array(), 'meta' => array('contractVersion' => 1)));
	exit;
}
/**
 * @var DoliDB    $db
 * @var Translate $langs
 * @var User      $user
 */

$GLOBALS['dolinova_gateway_ran'] = true;

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/gateway.class.php');

$langs->loadLangs(array('main', 'dolinova@dolinova'));

if (!isModEnabled('dolinova')) {
	DoliNovaGateway::send(DoliNovaGateway::bareError('MODULE_DISABLED', $langs->transnoentitiesnoconv('DoliNovaErrModuleNotEnabled')), 403);
	exit;
}
if (empty($user->id)) {
	DoliNovaGateway::send(DoliNovaGateway::bareError('SESSION_EXPIRED', $langs->transnoentitiesnoconv('DoliNovaErrSessionExpired')), 401);
	exit;
}
if (!$user->hasRight('dolinova', 'use')) {
	DoliNovaGateway::send(DoliNovaGateway::bareError('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden')), 403);
	exit;
}

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
$raw = '';
if ($method === 'POST') {
	// application/json cannot be sent cross-site without a CORS preflight: extra CSRF barrier
	$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string) $_SERVER['CONTENT_TYPE']) : '';
	if (strpos($contentType, 'application/json') !== 0) {
		DoliNovaGateway::send(DoliNovaGateway::bareError('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest')), 400);
		exit;
	}
	$raw = (string) file_get_contents('php://input', false, null, 0, DoliNovaGateway::MAX_BODY_BYTES + 1);
} elseif ($method !== 'GET') {
	DoliNovaGateway::send(DoliNovaGateway::bareError('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest')), 405);
	exit;
}

$gateway = new DoliNovaGateway($db, $user, $langs, 'session', null);
DoliNovaGateway::send($gateway->handleRaw($raw, $method, $_GET));
$db->close();
