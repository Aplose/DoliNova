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
 *             - DOLINOVA_REDIRECT_LEGACY = 1 → classic third-party list/card (MOD-21, ADR-0005)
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

$root = defined('DOL_URL_ROOT') ? rtrim((string) DOL_URL_ROOT, '/') : '';
$app = dol_buildpath('/dolinova/index.php', 1);

$js = '(function(){'
	// Not inside an iframe/popup (classic view embedded in DoliNova, pickers) nor when printing
	.'if(window.top!==window.self||window.opener){return;}'
	.'var q=location.search;if(/[?&](optioncss=print|print=1|dol_openinpopup=)/.test(q)){return;}'
	.'var root='.json_encode($root).',app='.json_encode($app).',p=location.pathname;'
	.'var defaultUi='.($defaultUi ? 'true' : 'false')
	.',legacyPages='.(($redirectLegacy && !$allowClassic) ? 'true' : 'false').';'
	.'function qs(n){var m=q.match(new RegExp("[?&]"+n+"=([^&]*)"));return m?decodeURIComponent(m[1]):"";}'
	// Home / dashboard → DoliNova (MOD-20); not skipped by legacy right
	.'if(defaultUi){'
	.'var home=(p===root+"/"||p===root+"/index.php"||p===root);'
	.'if(home){location.replace(app+"#/home");return;}'
	.'}'
	// Classic third-party pages → DoliNova (MOD-21), unless user has dolinova.legacy
	.'if(legacyPages){'
	.'if(p===root+"/societe/list.php"){location.replace(app+"#/societe");return;}'
	.'if(p===root+"/societe/card.php"){'
	.'var action=qs("action"),id=parseInt(qs("socid")||qs("id"),10);'
	.'if(action==="create"){location.replace(app+"#/societe/new");return;}'
	.'if((action===""||action==="view")&&id>0){location.replace(app+"#/societe/"+id);return;}'
	.'}'
	.'if(p===root+"/contact/list.php"||p===root+"/societe/contact/list.php"){location.replace(app+"#/contact");return;}'
	.'if(p===root+"/contact/card.php"){'
	.'var caction=qs("action"),cid=parseInt(qs("id"),10);'
	.'if(caction==="create"){location.replace(app+"#/contact/new");return;}'
	.'if((caction===""||caction==="view")&&cid>0){location.replace(app+"#/contact/"+cid);return;}'
	.'}'
	.'if(p===root+"/user/list.php"){location.replace(app+"#/users");return;}'
	.'if(p===root+"/user/card.php"){'
	.'var uaction=qs("action"),uid=parseInt(qs("id"),10);'
	.'if(uaction==="create"){location.replace(app+"#/users/new");return;}'
	.'if((uaction===""||uaction==="view")&&uid>0){location.replace(app+"#/users/"+uid);return;}'
	.'}'
	.'if(p===root+"/user/group/list.php"){location.replace(app+"#/groups");return;}'
	.'if(p===root+"/user/group/card.php"){'
	.'var gaction=qs("action"),gid=parseInt(qs("id"),10);'
	.'if(gaction==="create"){location.replace(app+"#/groups/new");return;}'
	.'if((gaction===""||gaction==="view")&&gid>0){location.replace(app+"#/groups/"+gid);return;}'
	.'}'
	.'if(p===root+"/product/list.php"){location.replace(app+"#/product");return;}'
	.'if(p===root+"/product/card.php"){'
	.'var paction=qs("action"),pid=parseInt(qs("id"),10);'
	.'if(paction==="create"||paction==="add"){location.replace(app+"#/product/new");return;}'
	.'if((paction===""||paction==="view")&&pid>0){location.replace(app+"#/product/"+pid);return;}'
	.'}'
	.'if(p===root+"/comm/propal/list.php"){location.replace(app+"#/propal");return;}'
	.'if(p===root+"/comm/propal/card.php"){'
	.'var praction=qs("action"),prid=parseInt(qs("id"),10);'
	.'if(praction==="create"){location.replace(app+"#/propal/new");return;}'
	.'if((praction===""||praction==="view")&&prid>0){location.replace(app+"#/propal/"+prid);return;}'
	.'}'
	.'if(p===root+"/commande/list.php"){location.replace(app+"#/commande");return;}'
	.'if(p===root+"/commande/card.php"){'
	.'var oaction=qs("action"),oid=parseInt(qs("id"),10);'
	.'if(oaction==="create"){location.replace(app+"#/commande/new");return;}'
	.'if((oaction===""||oaction==="view")&&oid>0){location.replace(app+"#/commande/"+oid);return;}'
	.'}'
	.'if(p===root+"/compta/facture/list.php"){location.replace(app+"#/facture");return;}'
	.'if(p===root+"/compta/facture/card.php"){'
	.'var faction=qs("action"),fid=parseInt(qs("id"),10);'
	.'if(faction==="create"){location.replace(app+"#/facture/new");return;}'
	.'if((faction===""||faction==="view")&&fid>0){location.replace(app+"#/facture/"+fid);return;}'
	.'}'
	.'if(p===root+"/comm/action/list.php"||p===root+"/comm/action/index.php"){location.replace(app+"#/action");return;}'
	.'if(p===root+"/comm/action/card.php"){'
	.'var aaction=qs("action"),aid=parseInt(qs("id"),10);'
	.'if(aaction==="create"){location.replace(app+"#/action/new");return;}'
	.'if((aaction===""||aaction==="view")&&aid>0){location.replace(app+"#/action/"+aid);return;}'
	.'}'
	.'}'
	.'})();';
print $js;
