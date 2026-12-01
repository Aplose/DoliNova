<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/deviceadminservice.class.php
 * \ingroup    dolinova
 * \brief      Admin list/invite/revoke for paired devices (session).
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/device.class.php');
dol_include_once('/dolinova/class/invite.class.php');
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';

/**
 * Device administration for the current entity.
 */
class DoliNovaDeviceAdminService
{
	/** @var DoliDB */
	public $db;

	/** @var User */
	public $user;

	/** @var Translate */
	public $langs;

	/**
	 * @param DoliDB    $db
	 * @param User      $user
	 * @param Translate $langs
	 */
	public function __construct($db, $user, $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
		$this->langs->loadLangs(array('main', 'users', 'dolinova@dolinova'));
	}

	/**
	 * @return bool
	 */
	public function canAccess()
	{
		return dolinova_user_can_pair($this->user);
	}

	/**
	 * @return bool
	 */
	public function canManageAll()
	{
		return dolinova_user_can_manage_devices($this->user) || dolinova_is_any_admin($this->user);
	}

	/**
	 * @return array
	 * @throws DoliNovaException
	 */
	public function overview()
	{
		global $conf;

		if (!$this->canAccess()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$filters = array();
		if (!$this->canManageAll()) {
			$filters['fk_user'] = (int) $this->user->id;
		}
		$devices = DoliNovaDevice::listDevices($this->db, (int) $conf->entity, $filters);
		$invites = DoliNovaInvite::listInvites($this->db, (int) $conf->entity, $filters);
		foreach ($devices as &$d) {
			$d['date_pairing_iso'] = !empty($d['date_pairing']) ? dolinova_iso($d['date_pairing']) : null;
			$d['date_last_seen_iso'] = !empty($d['date_last_seen']) ? dolinova_iso($d['date_last_seen']) : null;
		}
		unset($d);
		foreach ($invites as &$i) {
			$i['date_creation_iso'] = !empty($i['date_creation']) ? dolinova_iso($i['date_creation']) : null;
			$i['date_expire_iso'] = !empty($i['date_expire']) ? dolinova_iso($i['date_expire']) : null;
		}
		unset($i);

		return array(
			'entity' => (int) $conf->entity,
			'canManageAll' => $this->canManageAll(),
			'devices' => $devices,
			'invites' => $invites,
		);
	}

	/**
	 * @param int $fk_user
	 * @return array Plain code/url once
	 * @throws DoliNovaException
	 */
	public function createInvite($fk_user = 0)
	{
		global $conf;

		if (!$this->canAccess()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$targetId = $this->canManageAll() && $fk_user > 0 ? (int) $fk_user : (int) $this->user->id;
		$target = new User($this->db);
		if ($target->fetch($targetId) <= 0 || (int) $target->statut !== 1) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaPairingNotAllowedForUser'));
		}
		// Invite only users of the current entity (or global entity=0 users).
		$targetEntity = (int) $target->entity;
		if ($targetEntity !== 0 && $targetEntity !== (int) $conf->entity) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaPairingNotAllowedForUser'));
		}
		dolinova_compat()->loadRights($target);
		if (!$target->hasRight('dolinova', 'use') || !dolinova_user_in_pairing_groups($this->db, (int) $target->id)) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaPairingNotAllowedForUser'));
		}
		$invite = new DoliNovaInvite($this->db);
		if ($invite->createInvite($this->user, (int) $target->id) <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $invite->error ?: $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array(
			'rowid' => (int) $invite->id,
			'fk_user' => (int) $target->id,
			'user_login' => (string) $target->login,
			'code' => (string) $invite->pairing_code,
			'url' => (string) $invite->getActivationUrl(),
			'date_expire_iso' => dolinova_iso((int) $this->db->jdate($invite->date_expire)),
		);
	}

	/**
	 * @param int $rowid
	 * @return array
	 * @throws DoliNovaException
	 */
	public function revokeDevice($rowid)
	{
		global $conf;

		if (!$this->canAccess()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$device = new DoliNovaDevice($this->db);
		if ($device->fetch((int) $rowid) <= 0 || (int) $device->entity !== (int) $conf->entity) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if (!$this->canManageAll() && (int) $device->fk_user !== (int) $this->user->id) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ($device->revoke($this->user) <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $device->error ?: $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array('rowid' => (int) $rowid, 'revoked' => true);
	}

	/**
	 * Remote wipe request (keeps pairing; device must erase IndexedDB on next contact).
	 *
	 * @param int $rowid
	 * @return array
	 * @throws DoliNovaException
	 */
	public function wipeDevice($rowid)
	{
		global $conf;

		if (!$this->canAccess()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$device = new DoliNovaDevice($this->db);
		if ($device->fetch((int) $rowid) <= 0 || (int) $device->entity !== (int) $conf->entity) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if (!$this->canManageAll() && (int) $device->fk_user !== (int) $this->user->id) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ($device->requestWipe() <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $device->error ?: $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array('rowid' => (int) $rowid, 'wipe_pending' => true);
	}

	/**
	 * @param int $rowid
	 * @return array
	 * @throws DoliNovaException
	 */
	public function revokeInvite($rowid)
	{
		global $conf;

		if (!$this->canAccess()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$invite = new DoliNovaInvite($this->db);
		if ($invite->fetch((int) $rowid) <= 0 || (int) $invite->entity !== (int) $conf->entity) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if (!$this->canManageAll() && (int) $invite->fk_user !== (int) $this->user->id) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ($invite->revoke() <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $invite->error ?: $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array('rowid' => (int) $rowid, 'revoked' => true);
	}
}
