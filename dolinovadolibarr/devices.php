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
 * \file       devices.php
 * \ingroup    dolinova
 * \brief      Devices and pairing invitations. The 6 digit code and the link are shown ONCE, right after creation;
 *             only hashes are stored (SEC-14).
 */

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
 * @var Conf      $conf
 * @var DoliDB    $db
 * @var Translate $langs
 * @var User      $user
 */

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/device.class.php');
dol_include_once('/dolinova/class/invite.class.php');

$langs->loadLangs(array('main', 'users', 'dolinova@dolinova'));

if (!isModEnabled('dolinova')) {
	accessforbidden('ModuleNotEnabled');
}
if (!dolinova_user_can_pair($user)) {
	accessforbidden();
}
$canManage = dolinova_user_can_manage_devices($user);

$action = GETPOST('action', 'aZ09');
$rowid = GETPOSTINT('rowid');
$created = null; // plain code and link of the invitation just created (never stored)

if ($action === 'createinvite') {
	// Dolibarr checks the anti-CSRF token of this POST page itself
	$targetId = $canManage ? GETPOSTINT('fk_user') : (int) $user->id;
	if ($targetId <= 0) {
		$targetId = (int) $user->id;
	}
	$target = new User($db);
	if ($target->fetch($targetId) <= 0 || (int) $target->statut !== 1) {
		setEventMessages($langs->trans('DoliNovaPairingNotAllowedForUser'), null, 'errors');
	} else {
		dolinova_compat()->loadRights($target);
		if (!$target->hasRight('dolinova', 'use') || !dolinova_user_in_pairing_groups($db, (int) $target->id)) {
			setEventMessages($langs->trans('DoliNovaPairingNotAllowedForUser'), null, 'errors');
		} else {
			$invite = new DoliNovaInvite($db);
			if ($invite->createInvite($user, (int) $target->id) > 0) {
				$created = array(
					'user' => $target->login,
					'code' => $invite->pairing_code,
					'url' => $invite->getActivationUrl(),
					'expire' => (int) $db->jdate($invite->date_expire),
				);
			} else {
				setEventMessages($invite->error, null, 'errors');
			}
		}
	}
}

if ($action === 'revokedevice' && $rowid > 0) {
	$device = new DoliNovaDevice($db);
	if ($device->fetch($rowid) > 0 && (int) $device->entity === (int) $conf->entity && ($canManage || (int) $device->fk_user === (int) $user->id)) {
		if ($device->revoke($user) > 0) {
			setEventMessages($langs->trans('DoliNovaDeviceRevoked'), null, 'mesgs');
		}
	} else {
		accessforbidden();
	}
}

if ($action === 'revokeinvite' && $rowid > 0) {
	$invite = new DoliNovaInvite($db);
	if ($invite->fetch($rowid) > 0 && (int) $invite->entity === (int) $conf->entity && ($canManage || (int) $invite->fk_user === (int) $user->id || (int) $invite->fk_user_creat === (int) $user->id)) {
		if ($invite->revoke() > 0) {
			setEventMessages($langs->trans('DoliNovaInviteRevoked'), null, 'mesgs');
		}
	} else {
		accessforbidden();
	}
}

$filters = $canManage ? array() : array('fk_user' => (int) $user->id);
$devices = DoliNovaDevice::listDevices($db, $conf->entity, $filters + array('include_revoked' => 1));
$invites = DoliNovaInvite::listInvites($db, $conf->entity, $filters);

llxHeader('', $langs->trans('DoliNovaDevicesAndInvites'));
print load_fiche_titre($langs->trans('DoliNovaDevicesAndInvites'), '', 'title_setup');

// Invitation just created: shown once
if ($created !== null) {
	print '<div class="ok" style="padding:1em">';
	print '<strong>'.$langs->trans('DoliNovaInviteCreated').'</strong> ('.dol_escape_htmltag($created['user']).') - '.dol_escape_htmltag($langs->trans('DoliNovaInviteExpiresOn', dol_print_date($created['expire'], 'dayhour'))).'<br>';
	print '<span class="opacitymedium">'.$langs->trans('DoliNovaInviteShownOnce').'</span><br><br>';
	print $langs->trans('DoliNovaPairingCode').' : <span style="font-size:2em;letter-spacing:.2em;font-weight:bold">'.dol_escape_htmltag(substr($created['code'], 0, 3).' '.substr($created['code'], 3)).'</span><br><br>';
	print $langs->trans('DoliNovaPairingLink').' : <input type="text" readonly class="flat minwidth500" value="'.dol_escape_htmltag($created['url']).'" onclick="this.select();"><br>';
	print '</div><br>';
}

// New invitation
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="createinvite">';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('DoliNovaNewInvite').'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('DoliNovaInviteFor').'</td><td>';
if ($canManage) {
	$form = new Form($db);
	print $form->select_dolusers($user->id, 'fk_user', 0, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200');
} else {
	print dol_escape_htmltag($user->login);
}
print '</td></tr>';
print '</table></div>';
print '<div class="center"><input type="submit" class="button button-add" value="'.dol_escape_htmltag($langs->trans('DoliNovaCreateInvite')).'"></div>';
print '</form><br>';

// Devices
print load_fiche_titre($langs->trans('DoliNovaDevice'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DoliNovaDeviceLabel').'</td><td>'.$langs->trans('DoliNovaDeviceUser').'</td><td>'.$langs->trans('DoliNovaDevicePlatform').'</td>';
print '<td>'.$langs->trans('DoliNovaDevicePairedOn').'</td><td>'.$langs->trans('DoliNovaDeviceLastSeen').'</td><td>'.$langs->trans('DoliNovaStatus').'</td><td></td></tr>';
if (empty($devices)) {
	print '<tr class="oddeven"><td colspan="7" class="opacitymedium">'.$langs->trans('DoliNovaNoDevices').'</td></tr>';
}
foreach ($devices as $d) {
	$active = ($d['status'] === 'active');
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($d['label']).' <span class="opacitymedium">'.dol_escape_htmltag($d['device_uid']).'</span></td>';
	print '<td>'.dol_escape_htmltag($d['user_login']).'</td>';
	print '<td>'.dol_escape_htmltag($d['platform']).'</td>';
	print '<td>'.dol_print_date($d['date_pairing'], 'dayhour').'</td>';
	print '<td>'.($d['date_last_seen'] ? dol_print_date($d['date_last_seen'], 'dayhour') : '').'</td>';
	print '<td>'.$langs->trans($active ? 'DoliNovaDeviceStatusActive' : 'DoliNovaDeviceStatusRevoked').'</td>';
	print '<td class="right">';
	if ($active) {
		print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline" onsubmit="return confirm('.dol_escape_htmltag(json_encode($langs->transnoentitiesnoconv('DoliNovaConfirmRevokeDevice'))).');">';
		print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="revokedevice"><input type="hidden" name="rowid" value="'.((int) $d['rowid']).'">';
		print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('DoliNovaRevokeDevice')).'"></form>';
	}
	print '</td></tr>';
}
print '</table></div><br>';

// Invitations
print load_fiche_titre($langs->trans('DoliNovaInvitations'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DoliNovaDeviceUser').'</td><td>'.$langs->trans('DoliNovaDevicePairedOn').'</td><td>'.$langs->trans('DoliNovaInviteExpiresOn', '').'</td><td>'.$langs->trans('DoliNovaStatus').'</td><td></td></tr>';
if (empty($invites)) {
	print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans('DoliNovaNoInvites').'</td></tr>';
}
$statusKeys = array('active' => 'DoliNovaInviteStatusActive', 'used' => 'DoliNovaInviteStatusUsed', 'expired' => 'DoliNovaInviteStatusExpired', 'revoked' => 'DoliNovaInviteStatusRevoked');
foreach ($invites as $i) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($i['user_login']).'</td>';
	print '<td>'.dol_print_date($i['date_creation'], 'dayhour').'</td>';
	print '<td>'.dol_print_date($i['date_expire'], 'dayhour').'</td>';
	print '<td>'.$langs->trans(isset($statusKeys[$i['status']]) ? $statusKeys[$i['status']] : 'DoliNovaStatus').'</td>';
	print '<td class="right">';
	if ($i['status'] === 'active') {
		print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline" onsubmit="return confirm('.dol_escape_htmltag(json_encode($langs->transnoentitiesnoconv('DoliNovaConfirmRevokeInvite'))).');">';
		print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="revokeinvite"><input type="hidden" name="rowid" value="'.((int) $i['rowid']).'">';
		print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('DoliNovaRevokeInvite')).'"></form>';
	}
	print '</td></tr>';
}
print '</table></div>';

llxFooter();
$db->close();
