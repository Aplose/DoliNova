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
 * \file       public/activate.php
 * \ingroup    dolinova
 * \brief      Landing page of an invitation link (public, no session). Shows who the device will be attached to and
 *             opens the application on the pairing screen. The 6 digit code is never displayed here.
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
	http_response_code(403);
	print 'Module not enabled';
	exit;
}

$k = GETPOST('k', 'alphanohtml');
$valid = false;
$accountLabel = '';
$expireTs = 0;
$ip = dolinova_client_ip();

if (preg_match('/^[a-f0-9]{32}$/', (string) $k) && DoliNovaInvite::rateLimitRetryAfter($ip) === 0) {
	$invite = new DoliNovaInvite($db);
	if ($invite->fetchByToken($k) > 0 && $invite->isUsable()) {
		require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
		$target = new User($db);
		if ($target->fetch((int) $invite->fk_user) > 0 && (int) $target->statut === 1) {
			$valid = true;
			$accountLabel = trim($target->getFullName($langs));
			if ($accountLabel === '') {
				$accountLabel = (string) $target->login;
			}
			$expireTs = (int) $db->jdate($invite->date_expire);
		}
	}
	if (!$valid) {
		DoliNovaInvite::registerFailure($ip);
	}
}

$moduleUrl = dolinova_url();
$openUrl = $moduleUrl.'/public/app.php'.($valid ? '?k='.$k : '');

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$lang = substr((string) $langs->defaultlang, 0, 2);
?>
<!doctype html>
<html lang="<?php echo dol_escape_htmltag($lang); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#1565c0">
<meta name="referrer" content="no-referrer">
<title><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateTitle')); ?></title>
<link rel="icon" href="<?php echo dol_escape_htmltag($moduleUrl.'/img/icon-192.png'); ?>">
<style>
body{font-family:system-ui,-apple-system,Roboto,sans-serif;margin:0;background:#f4f6fb;color:#1c1b1f;display:flex;min-height:100vh;align-items:center;justify-content:center}
.card{background:#fff;border-radius:16px;box-shadow:0 2px 12px rgba(0,0,0,.12);max-width:440px;margin:16px;padding:28px}
h1{font-size:1.4rem;margin:.2em 0 .6em}
p{line-height:1.5}
.btn{display:block;text-align:center;background:#1565c0;color:#fff;text-decoration:none;border-radius:24px;padding:14px 20px;font-weight:600;margin:20px 0}
.muted{color:#5f6368;font-size:.9rem}
img{width:64px;height:64px;border-radius:14px}
</style>
</head>
<body>
<div class="card">
	<img src="<?php echo dol_escape_htmltag($moduleUrl.'/img/icon-192.png'); ?>" alt="DoliNova">
<?php if ($valid) { ?>
	<h1><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateTitle')); ?></h1>
	<p><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateAccount', $accountLabel)); ?></p>
	<a class="btn" href="<?php echo dol_escape_htmltag($openUrl); ?>"><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateOpen')); ?></a>
	<p class="muted"><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateExpires', dol_print_date($expireTs, 'dayhour'))); ?></p>
	<p class="muted"><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateIosHelp')); ?></p>
	<p class="muted"><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateAndroidHelp')); ?></p>
	<p class="muted"><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateDesktopHelp')); ?></p>
<?php } else { ?>
	<h1><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateInvalid')); ?></h1>
	<p><?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaActivateInvalidHelp')); ?></p>
<?php } ?>
</div>
</body>
</html>
<?php
$db->close();
