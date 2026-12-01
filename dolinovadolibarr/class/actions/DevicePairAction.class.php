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
 * \file       class/actions/DevicePairAction.class.php
 * \ingroup    dolinova
 * \brief      Action device.pair (contract 01 §4.11): public, device mode only
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/invite.class.php');
dol_include_once('/dolinova/class/device.class.php');

/**
 * Pairs a device with an invitation (link token or 6 digit code) and returns the device token once.
 */
class DoliNovaDevicePairAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'device.pair';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function isWrite()
	{
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function modes()
	{
		return array('device');
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		global $conf;

		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$ip = dolinova_client_ip();

		$retryAfter = DoliNovaInvite::rateLimitRetryAfter($ip);
		if ($retryAfter > 0) {
			throw new DoliNovaException('RATE_LIMITED', $langs->transnoentitiesnoconv('DoliNovaErrRateLimited'), null, null, array('retryAfter' => $retryAfter));
		}

		$code = isset($params['code']) && is_scalar($params['code']) ? trim((string) $params['code']) : '';
		$inviteToken = isset($params['inviteToken']) && is_scalar($params['inviteToken']) ? trim((string) $params['inviteToken']) : '';
		if ($code === '' && $inviteToken === '') {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'code');
		}

		$invite = new DoliNovaInvite($db);
		$found = ($inviteToken !== '') ? $invite->fetchByToken($inviteToken) : $invite->fetchByPairingCode($code);
		if ($found <= 0 || !$invite->isUsable()) {
			DoliNovaInvite::registerFailure($ip);
			throw new DoliNovaException('NOT_FOUND', $langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}

		// The device belongs to the entity of the invitation
		$conf->entity = (int) $invite->entity;

		require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
		$target = new User($db);
		if ($target->fetch((int) $invite->fk_user) <= 0 || (int) $target->statut !== 1) {
			DoliNovaInvite::registerFailure($ip);
			throw new DoliNovaException('NOT_FOUND', $langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		dolinova_compat()->loadRights($target);
		if (!$target->hasRight('dolinova', 'use') || !dolinova_user_in_pairing_groups($db, (int) $target->id)) {
			throw new DoliNovaException('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$label = isset($params['label']) && is_scalar($params['label']) ? trim((string) $params['label']) : '';
		$platform = isset($params['platform']) && is_scalar($params['platform']) ? (string) $params['platform'] : '';
		$userAgent = isset($params['userAgent']) && is_scalar($params['userAgent']) ? (string) $params['userAgent'] : (isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '');

		$db->begin();
		$consumed = $invite->markUsed();
		if ($consumed <= 0) {
			$db->rollback();
			DoliNovaInvite::registerFailure($ip);
			throw new DoliNovaException('NOT_FOUND', $langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		$device = new DoliNovaDevice($db);
		if ($device->createDevice((int) $target->id, $label, $platform, $userAgent, (int) $invite->id) <= 0) {
			$db->rollback();
			throw new DoliNovaException('INTERNAL_ERROR', $langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		$db->commit();

		return array(
			'deviceToken' => $device->token_plain,
			'deviceId' => $device->device_uid,
			'deviceLabel' => $device->label,
			'user' => array('id' => (int) $target->id, 'login' => (string) $target->login),
		);
	}
}
