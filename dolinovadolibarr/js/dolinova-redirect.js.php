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
 * \file       js/dolinova-redirect.js.php
 * \ingroup    dolinova
 * \brief      Redirects Dolibarr chrome pages to DoliNova when:
 *             - DOLINOVA_DEFAULT_UI = 1 → home / index.php (MOD-20)
 *             - DOLINOVA_REDIRECT_LEGACY = 1 → mapped pages + unmapped → #/classic (MOD-21/22, ADR-0005)
 *             Users with dolinova.legacy keep the classic UI. Loaded via module_parts['js'].
 */

foreach (array('NOCSRFCHECK', 'NOTOKENRENEWAL', 'NOREQUIREMENU', 'NOREQUIREHTML', 'NOREQUIREAJAX') as $dolinovaConst) {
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
 * @var User $user
 */

header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: no-store');

if (empty($user->id) || !isModEnabled('dolinova') || !$user->hasRight('dolinova', 'use')) {
	print '/* dolinova: no redirection */';
	exit;
}

$defaultUi = (bool) getDolGlobalInt('DOLINOVA_DEFAULT_UI');
$redirectLegacy = (bool) getDolGlobalInt('DOLINOVA_REDIRECT_LEGACY');
$allowClassic = (bool) $user->hasRight('dolinova', 'legacy');
if (!$defaultUi && !$redirectLegacy) {
	print '/* dolinova: redirection disabled */';
	exit;
}

dol_include_once('/dolinova/lib/dolinova_redirect_map.lib.php');

$root = defined('DOL_URL_ROOT') ? rtrim((string) DOL_URL_ROOT, '/') : '';
$app = dol_buildpath('/dolinova/index.php', 1);
$legacyPages = ($redirectLegacy && !$allowClassic);

$js = '(function(){'
	.'if(window.top!==window.self||window.opener){return;}'
	.'var q=location.search;if(/[?&](optioncss=print|print=1|dol_openinpopup=)/.test(q)){return;}'
	.dolinova_redirect_js_body($root, $app, $defaultUi, $legacyPages)
	.'})();';
print $js;
