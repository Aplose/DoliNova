<?php
/* Copyright (C) 2026 Aplose — DoliNova branded session login / status (NOLOGIN) */

if (!defined('NOLOGIN')) {
	define('NOLOGIN', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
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
if (!$res) {
	http_response_code(500);
	header('Content-Type: application/json');
	echo json_encode(array('success' => false, 'error' => 'MAIN_INC_LOAD_FAILED'));
	exit;
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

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
function dolinova_auth_exit(array $payload, $code = 200)
{
	http_response_code((int) $code);
	echo json_encode($payload);
	exit;
}

/**
 * @return bool
 */
function dolinova_auth_captcha_enabled()
{
	return (bool) getDolGlobalString('MAIN_SECURITY_ENABLECAPTCHA');
}

/**
 * @return bool
 */
function dolinova_auth_validate_captcha($code)
{
	if (!dolinova_auth_captcha_enabled()) {
		return true;
	}
	$sessionkey = 'dol_antispam_value';
	$code = (string) $code;
	return array_key_exists($sessionkey, $_SESSION) && strtolower((string) $_SESSION[$sessionkey]) === strtolower($code);
}

if ($action === 'status' || $action === '') {
	$logged = !empty($_SESSION['dol_login']);
	$root = defined('DOL_URL_ROOT') ? (string) DOL_URL_ROOT : '';
	dolinova_auth_exit(array(
		'success' => true,
		'logged_in' => $logged,
		'captcha_required' => dolinova_auth_captcha_enabled(),
		'captcha_image_url' => $root.'/core/antispamimage.php',
		'login' => $logged ? (string) $_SESSION['dol_login'] : null,
	));
}

if ($action === 'login') {
	$username = isset($body['username']) ? trim((string) $body['username']) : '';
	$password = isset($body['password']) ? (string) $body['password'] : '';
	$code = isset($body['code']) ? (string) $body['code'] : '';
	$entity = isset($body['entity']) ? (int) $body['entity'] : (isset($conf->entity) ? (int) $conf->entity : 1);

	if ($username === '' || $password === '') {
		dolinova_auth_exit(array('success' => false, 'error' => 'MISSING_CREDENTIALS'), 400);
	}
	if (!dolinova_auth_validate_captcha($code)) {
		dolinova_auth_exit(array('success' => false, 'error' => 'BAD_CAPTCHA'), 401);
	}

	$authmode = array();
	if (!empty($conf->authmode) && is_array($conf->authmode)) {
		$authmode = $conf->authmode;
	} elseif (!empty($conf->file->main_authentication)) {
		$authmode = explode(',', $conf->file->main_authentication);
	} else {
		$authmode = array('dolibarr');
	}
	// Password login only in v1 (no OIDC/oauth modes)
	$authmode = array_values(array_filter(array_map('trim', $authmode), function ($m) {
		return $m !== '' && strpos($m, 'openid') === false && strpos($m, 'oauth') === false && $m !== 'http' && $m !== 'forceuser';
	}));
	if (!$authmode) {
		$authmode = array('dolibarr');
	}

	$login = checkLoginPassEntity($username, $password, $entity, $authmode);
	if ($login === '--bad-login-validity--') {
		$login = '';
	}
	if (!$login) {
		$msg = !empty($_SESSION['dol_loginmesg']) ? (string) $_SESSION['dol_loginmesg'] : 'BAD_LOGIN';
		dolinova_auth_exit(array('success' => false, 'error' => 'BAD_LOGIN', 'message' => $msg), 401);
	}

	$resultFetchUser = $user->fetch(0, $login, '', 1, ($entity > 0 ? $entity : -1));
	if ($resultFetchUser <= 0 || (method_exists($user, 'isNotIntoValidityDateRange') && $user->isNotIntoValidityDateRange())) {
		dolinova_auth_exit(array('success' => false, 'error' => 'USER_INVALID'), 401);
	}
	if (isset($user->statut) && (int) $user->statut === 0) {
		dolinova_auth_exit(array('success' => false, 'error' => 'USER_DISABLED'), 401);
	}

	if ($entity > 0) {
		// Bound users may only open their own entity; entity=0 (super) may open any.
		$userEntity = (int) $user->entity;
		if ($userEntity > 0 && $userEntity !== $entity) {
			dolinova_auth_exit(array('success' => false, 'error' => 'BAD_ENTITY'), 403);
		}
		$conf->entity = $entity;
	}
	$user->loadRights();

	$_SESSION['dol_login'] = $user->login;
	$_SESSION['dol_logindate'] = dol_now('gmt');
	$_SESSION['dol_authmode'] = implode(',', $authmode);
	$_SESSION['dol_entity'] = $conf->entity;
	$_SESSION['dol_company'] = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
	unset($_SESSION['dol_loginmesg'], $_SESSION['dol_antispam_value']);

	if (method_exists($user, 'update_last_login_date')) {
		$user->update_last_login_date();
	}

	dolinova_auth_exit(array(
		'success' => true,
		'login' => $user->login,
		'entity' => (int) $conf->entity,
	));
}

dolinova_auth_exit(array('success' => false, 'error' => 'UNKNOWN_ACTION'), 400);
