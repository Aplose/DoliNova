<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Acknowledge remote wipe after the client erased its local replica.
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');

class DoliNovaDeviceWipeAckAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'device.wipeAck';
	}

	public static function isWrite()
	{
		return true;
	}

	public static function modes()
	{
		return array('device');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		if (empty($req['_device'])) {
			throw new DoliNovaException('DEVICE_UNKNOWN', $langs->transnoentitiesnoconv('DoliNovaErrDeviceUnknown'));
		}
		/** @var DoliNovaDevice $device */
		$device = $req['_device'];
		if ($device->clearWipePending() <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $device->error ?: $langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array('ok' => true, 'wipe' => false);
	}
}
