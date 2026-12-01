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
 * \file       public/gateway.php
 * \ingroup    dolinova
 * \brief      DoliNova gateway, DEVICE mode: no Dolibarr session, authenticated by the header
 *             X-DoliNova-Token (docs/specifications/01-contrat-gateway.md §1). The user attached to the device
 *             is loaded and every action applies his rights.
 */

foreach (array('NOLOGIN', 'NOCSRFCHECK', 'NOIPCHECK', 'NOTOKENRENEWAL', 'NOREQUIREMENU', 'NOREQUIREHTML', 'NOREQUIREAJAX') as $dolinovaConst) {
	if (!defined($dolinovaConst)) {
		define($dolinovaConst, '1');
	}
}

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res && !empty($_SERVER['SCRIPT_FILENAME'])) {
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
 * @var Conf      $conf
 * @var DoliDB    $db
 * @var Translate $langs
 * @var User      $user
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/gateway.class.php');
dol_include_once('/dolinova/class/device.class.php');

$langs->loadLangs(array('main', 'dolinova@dolinova'));

if (!isModEnabled('dolinova')) {
	DoliNovaGateway::send(DoliNovaGateway::bareError('MODULE_DISABLED', $langs->transnoentitiesnoconv('DoliNovaErrModuleNotEnabled')), 403);
	exit;
}

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
if ($method !== 'POST') {
	DoliNovaGateway::send(DoliNovaGateway::bareError('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest')), 405);
	exit;
}
// Marker header: a plain cross-site form cannot set it (no cookie is used in this mode anyway)
if (!isset($_SERVER['HTTP_X_DOLINOVA']) || $_SERVER['HTTP_X_DOLINOVA'] !== '1') {
	DoliNovaGateway::send(DoliNovaGateway::bareError('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest')), 400);
	exit;
}
$raw = (string) file_get_contents('php://input', false, null, 0, DoliNovaGateway::MAX_BODY_BYTES + 1);

// Peek the action: device.pair is the only call without token
$peek = json_decode($raw, true);
$peekAction = (is_array($peek) && isset($peek['action']) && is_string($peek['action'])) ? $peek['action'] : '';

$device = null;
if (!in_array($peekAction, DoliNovaGateway::$publicActions, true)) {
	$token = isset($_SERVER['HTTP_X_DOLINOVA_TOKEN']) ? trim((string) $_SERVER['HTTP_X_DOLINOVA_TOKEN']) : '';
	$device = new DoliNovaDevice($db);
	if ($token === '' || $device->fetchByToken($token) <= 0) {
		$gw = new DoliNovaGateway($db, $user, $langs, 'device', null);
		DoliNovaGateway::send($gw->errorEnvelope(new DoliNovaException('DEVICE_UNKNOWN', $langs->transnoentitiesnoconv('DoliNovaErrDeviceUnknown'))));
		exit;
	}

	// Work in the entity of the device
	if ((int) $device->entity !== (int) $conf->entity) {
		$conf->entity = (int) $device->entity;
		$conf->setValues($db);
	}

	$deviceUser = $device->isActive() ? $device->loadUser() : null;
	if ($deviceUser === null) {
		$gw = new DoliNovaGateway($db, $user, $langs, 'device', $device);
		$envelope = $gw->errorEnvelope(new DoliNovaException('DEVICE_REVOKED', $langs->transnoentitiesnoconv('DoliNovaErrDeviceRevoked'), null, null, array('wipe' => true)));
		DoliNovaGateway::send($envelope);
		exit;
	}

	// From now on the whole request runs as the device user
	$user = $deviceUser;
	$userLang = !empty($user->lang) ? $user->lang : getDolGlobalString('MAIN_LANG_DEFAULT', 'auto');
	if ($userLang && $userLang !== 'auto') {
		$langs->setDefaultLang($userLang);
	}
	$langs->loadLangs(array('main', 'dolinova@dolinova'));

	if (!$user->hasRight('dolinova', 'use')) {
		$gw = new DoliNovaGateway($db, $user, $langs, 'device', $device);
		DoliNovaGateway::send($gw->errorEnvelope(new DoliNovaException('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden'))));
		exit;
	}
	$device->touch();
}

$gateway = new DoliNovaGateway($db, $user, $langs, 'device', $device);
DoliNovaGateway::send($gateway->handleRaw($raw, 'POST'));
$db->close();
