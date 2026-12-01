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
 * \file       class/actions/DevicePingAction.class.php
 * \ingroup    dolinova
 * \brief      Action device.ping (contract 01 §4.12)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');

/**
 * Heartbeat of a paired device: updates last seen date, IP and application version.
 * A revoked or unknown device never reaches this action (public/gateway.php answers DEVICE_REVOKED / DEVICE_UNKNOWN).
 */
class DoliNovaDevicePingAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'device.ping';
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
		if (empty($req['_device']) || !$req['_device']->isActive()) {
			throw new DoliNovaException('DEVICE_UNKNOWN', $langs->transnoentitiesnoconv('DoliNovaErrDeviceUnknown'));
		}
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$appVersion = isset($params['appVersion']) && is_scalar($params['appVersion']) ? (string) $params['appVersion'] : null;
		$req['_device']->touch($appVersion, true);

		return array('ok' => true, 'wipe' => !empty($req['_device']->wipe_pending));
	}
}
