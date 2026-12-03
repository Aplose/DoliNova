<?php
/* Copyright (C) 2026 Aplose — session AJAX bootstrap for DoliNova admin endpoints */

if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res && !empty($_SERVER['DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res && !empty($_SERVER['SCRIPT_FILENAME'])) {
	$tmpdir = dirname($_SERVER['SCRIPT_FILENAME']);
	for ($tmpi = 0; $tmpi < 8 && !$res; $tmpi++) {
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
if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) {
	$res = @include __DIR__.'/../../../main.inc.php';
}
if (!$res && file_exists(__DIR__.'/../../../../main.inc.php')) {
	$res = @include __DIR__.'/../../../../main.inc.php';
}
if (!$res) {
	http_response_code(500);
	header('Content-Type: application/json');
	echo json_encode(array('success' => false, 'error' => 'MAIN_INC_LOAD_FAILED'));
	exit;
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($user->id)) {
	http_response_code(401);
	echo json_encode(array('success' => false, 'error' => 'UNAUTHORIZED'));
	exit;
}
if (!isModEnabled('dolinova')) {
	http_response_code(403);
	echo json_encode(array('success' => false, 'error' => 'MODULE_DISABLED'));
	exit;
}

$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : '';
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true);
if (!is_array($body)) {
	$body = array();
}

/**
 * @param array $payload
 * @param int   $code
 * @return never
 */
function dolinova_json_exit(array $payload, $code = 200)
{
	http_response_code((int) $code);
	echo json_encode($payload);
	exit;
}

/**
 * @return bool
 */
function dolinova_user_is_admin_cfg()
{
	// Super-admin (entity 0) or entity-admin (entity N) or dolinova.admin right.
	dol_include_once('/dolinova/lib/dolinova.lib.php');
	return dolinova_is_any_admin();
}

// Write actions: POST + JSON + CSRF (gateway-equivalent). Confirmation for destructive
// ops must live in the JSON body — never accept write via GET/query string alone.
$dolinovaAjaxWriteActions = array(
	'save-general',
	'save-ia',
	'save-fields-layout',
	'run-demo-seed',
	'purge-demo-seed',
	'track-classic',
	'reload-module',
);
if (in_array($action, $dolinovaAjaxWriteActions, true)) {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		dolinova_json_exit(array('success' => false, 'error' => 'METHOD_NOT_ALLOWED'), 405);
	}
	$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string) $_SERVER['CONTENT_TYPE']) : '';
	if (strpos($contentType, 'application/json') === false) {
		dolinova_json_exit(array('success' => false, 'error' => 'UNSUPPORTED_MEDIA_TYPE'), 415);
	}
	$token = isset($body['token']) && is_string($body['token']) ? $body['token'] : '';
	if (!dolinova_csrf_token_valid($token)) {
		dolinova_json_exit(array('success' => false, 'error' => 'CSRF_INVALID'), 403);
	}
}
