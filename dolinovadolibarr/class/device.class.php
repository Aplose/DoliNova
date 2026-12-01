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
 * \file       class/device.class.php
 * \ingroup    dolinova
 * \brief      Paired device (table llx_dolinova_device). The device token is stored hashed only.
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');

/**
 * Paired device.
 */
class DoliNovaDevice
{
	/** @var DoliDB */
	public $db;

	/** @var string Last error */
	public $error = '';

	public $id = 0;
	public $entity;
	public $device_uid;
	public $fk_user;
	public $fk_invite;
	public $label;
	public $platform;
	public $user_agent;
	public $token_hash;
	public $app_version;
	public $last_ip;
	public $date_pairing;
	public $date_last_seen;
	public $date_last_sync;
	public $status;
	public $date_revoked;
	public $fk_user_revoke;
	public $wipe_pending;

	/** @var string Plain device token, only available right after createDevice() (never stored) */
	public $token_plain = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Load a device by SQL condition.
	 *
	 * @param string $where SQL condition (already escaped)
	 * @return int          1 if found, 0 if not found, -1 on error
	 */
	protected function fetchWhere($where)
	{
		$sql = "SELECT * FROM ".$this->db->prefix()."dolinova_device WHERE ".$where." LIMIT 1";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		if ($this->db->num_rows($res) === 0) {
			return 0;
		}
		$obj = $this->db->fetch_object($res);
		$this->id = (int) $obj->rowid;
		foreach (array('entity', 'device_uid', 'fk_user', 'fk_invite', 'label', 'platform', 'user_agent', 'token_hash', 'app_version', 'last_ip', 'date_pairing', 'date_last_seen', 'date_last_sync', 'status', 'date_revoked', 'fk_user_revoke', 'wipe_pending') as $f) {
			$this->$f = $obj->$f;
		}
		return 1;
	}

	/**
	 * @param int $id Row id
	 * @return int
	 */
	public function fetch($id)
	{
		return $this->fetchWhere("rowid = ".((int) $id));
	}

	/**
	 * Load a device from its plain token, whatever its status (so that a revoked device can be told apart from an unknown one).
	 *
	 * @param string $tokenPlain Plain device token
	 * @return int               1 if found, 0 if unknown
	 */
	public function fetchByToken($tokenPlain)
	{
		$tokenPlain = (string) $tokenPlain;
		if ($tokenPlain === '' || strlen($tokenPlain) > 256) {
			return 0;
		}
		return $this->fetchWhere("token_hash = '".$this->db->escape(dolinova_hash_token($tokenPlain))."'");
	}

	/**
	 * @return bool
	 */
	public function isActive()
	{
		return $this->id > 0 && $this->status === 'active';
	}

	/**
	 * Create a device and generate its token (available in $this->token_plain only now).
	 *
	 * @param int    $fk_user   Owner user id
	 * @param string $label     Device label
	 * @param string $platform  Platform
	 * @param string $userAgent User agent
	 * @param int    $fk_invite Invitation id
	 * @return int              Device id (>0) or <0 on error
	 */
	public function createDevice($fk_user, $label, $platform = '', $userAgent = '', $fk_invite = 0)
	{
		global $conf;

		$token = dolinova_random_token(32);
		$now = dol_now();
		$uid = $this->generateUid((int) $conf->entity);
		if ($uid === '') {
			$this->error = 'DEVICE_UID_GENERATION_FAILED';
			return -1;
		}

		$label = trim((string) $label);
		$sql = "INSERT INTO ".$this->db->prefix()."dolinova_device";
		$sql .= " (entity, device_uid, fk_user, fk_invite, label, platform, user_agent, token_hash, last_ip, date_pairing, date_last_seen, status, wipe_pending)";
		$sql .= " VALUES (";
		$sql .= ((int) $conf->entity).",";
		$sql .= "'".$this->db->escape($uid)."',";
		$sql .= ((int) $fk_user).",";
		$sql .= ($fk_invite > 0 ? ((int) $fk_invite) : "NULL").",";
		$sql .= "'".$this->db->escape(dol_trunc($label !== '' ? $label : 'Device', 120, 'right', 'UTF-8', 1))."',";
		$sql .= "'".$this->db->escape(dol_trunc((string) $platform, 60, 'right', 'UTF-8', 1))."',";
		$sql .= "'".$this->db->escape(dol_trunc((string) $userAgent, 250, 'right', 'UTF-8', 1))."',";
		$sql .= "'".$this->db->escape(dolinova_hash_token($token))."',";
		$sql .= "'".$this->db->escape(dolinova_client_ip())."',";
		$sql .= "'".$this->db->idate($now)."',";
		$sql .= "'".$this->db->idate($now)."',";
		$sql .= "'active', 0)";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$id = (int) $this->db->last_insert_id($this->db->prefix().'dolinova_device');
		$this->fetch($id);
		$this->token_plain = $token;
		return $id;
	}

	/**
	 * Generate a short public unique id, ex. dev_7F3A (extended if collisions).
	 *
	 * @param int $entity Entity
	 * @return string
	 */
	protected function generateUid($entity)
	{
		for ($i = 0; $i < 30; $i++) {
			$len = ($i < 20) ? 4 : 6;
			$uid = 'dev_'.strtoupper(substr(bin2hex(random_bytes(4)), 0, $len));
			$res = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."dolinova_device WHERE entity = ".((int) $entity)." AND device_uid = '".$this->db->escape($uid)."'");
			if ($res && $this->db->num_rows($res) === 0) {
				return $uid;
			}
		}
		return '';
	}

	/**
	 * Record a contact of the device.
	 *
	 * @param string|null $appVersion Application version
	 * @param bool        $force      Update even if last contact is recent (otherwise throttled to 60 s)
	 * @return int
	 */
	public function touch($appVersion = null, $force = false)
	{
		$now = dol_now();
		if (!$force && !empty($this->date_last_seen) && ($now - (int) $this->db->jdate($this->date_last_seen)) < 60) {
			return 0;
		}
		$sql = "UPDATE ".$this->db->prefix()."dolinova_device SET date_last_seen = '".$this->db->idate($now)."'";
		$sql .= ", last_ip = '".$this->db->escape(dolinova_client_ip())."'";
		if ($appVersion !== null && $appVersion !== '') {
			$sql .= ", app_version = '".$this->db->escape(dol_trunc((string) $appVersion, 30, 'right', 'UTF-8', 1))."'";
		}
		$sql .= " WHERE rowid = ".((int) $this->id);
		return $this->db->query($sql) ? 1 : -1;
	}

	/**
	 * Record a synchronization of the device.
	 *
	 * @return int
	 */
	public function touchSync()
	{
		$sql = "UPDATE ".$this->db->prefix()."dolinova_device SET date_last_sync = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $this->id);
		return $this->db->query($sql) ? 1 : -1;
	}

	/**
	 * Revoke the device (wipe of local data requested at next contact).
	 *
	 * @param User|null $byUser User revoking
	 * @return int
	 */
	public function revoke($byUser = null)
	{
		$sql = "UPDATE ".$this->db->prefix()."dolinova_device SET status = 'revoked', wipe_pending = 1,";
		$sql .= " date_revoked = '".$this->db->idate(dol_now())."', fk_user_revoke = ".(!empty($byUser->id) ? ((int) $byUser->id) : "NULL");
		$sql .= " WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->status = 'revoked';
		$this->wipe_pending = 1;
		return 1;
	}

	/**
	 * Request remote wipe of local data without revoking the pairing (OFF Lot 3).
	 *
	 * @return int
	 */
	public function requestWipe()
	{
		$sql = "UPDATE ".$this->db->prefix()."dolinova_device SET wipe_pending = 1 WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->wipe_pending = 1;
		return 1;
	}

	/**
	 * Acknowledge that the client wiped its local replica.
	 *
	 * @return int
	 */
	public function clearWipePending()
	{
		$sql = "UPDATE ".$this->db->prefix()."dolinova_device SET wipe_pending = 0 WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->wipe_pending = 0;
		return 1;
	}

	/**
	 * Load the Dolibarr user linked to the device, with rights. Null if user missing or disabled.
	 *
	 * @return User|null
	 */
	public function loadUser()
	{
		require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
		$u = new User($this->db);
		if ($u->fetch((int) $this->fk_user) <= 0) {
			return null;
		}
		if ((int) $u->statut !== 1) {
			return null;
		}
		if (method_exists($u, 'loadRights')) {
			$u->loadRights();
		} else {
			$u->getrights();
		}
		return $u;
	}

	/**
	 * List devices of an entity.
	 *
	 * @param DoliDB $db      Database handler
	 * @param int    $entity  Entity
	 * @param array  $filters fk_user, include_revoked
	 * @return array[]
	 */
	public static function listDevices($db, $entity, $filters = array())
	{
		$rows = array();
		$sql = "SELECT d.rowid, d.device_uid, d.fk_user, d.label, d.platform, d.app_version, d.last_ip, d.date_pairing, d.date_last_seen, d.date_last_sync, d.status, u.login as user_login";
		$sql .= " FROM ".$db->prefix()."dolinova_device d";
		$sql .= " LEFT JOIN ".$db->prefix()."user u ON u.rowid = d.fk_user";
		$sql .= " WHERE d.entity = ".((int) $entity);
		if (!empty($filters['fk_user'])) {
			$sql .= " AND d.fk_user = ".((int) $filters['fk_user']);
		}
		if (empty($filters['include_revoked'])) {
			$sql .= " AND d.status <> 'revoked'";
		}
		$sql .= " ORDER BY CASE WHEN d.status = 'active' THEN 0 ELSE 1 END, d.rowid DESC";
		$res = $db->query($sql);
		if (!$res) {
			return $rows;
		}
		while ($obj = $db->fetch_object($res)) {
			$rows[] = array(
				'rowid' => (int) $obj->rowid,
				'device_uid' => (string) $obj->device_uid,
				'fk_user' => (int) $obj->fk_user,
				'user_login' => (string) $obj->user_login,
				'label' => (string) $obj->label,
				'platform' => (string) $obj->platform,
				'app_version' => (string) $obj->app_version,
				'last_ip' => (string) $obj->last_ip,
				'date_pairing' => $db->jdate($obj->date_pairing),
				'date_last_seen' => $obj->date_last_seen ? $db->jdate($obj->date_last_seen) : null,
				'date_last_sync' => $obj->date_last_sync ? $db->jdate($obj->date_last_sync) : null,
				'status' => (string) $obj->status,
			);
		}
		return $rows;
	}

	/**
	 * Revoke devices inactive since DOLINOVA_DEVICE_INACTIVITY_DAYS (SEC-12).
	 *
	 * @param DoliDB $db Database handler
	 * @return int       Number of devices revoked
	 */
	public static function expireInactive($db)
	{
		$days = max(1, getDolGlobalInt('DOLINOVA_DEVICE_INACTIVITY_DAYS', 90));
		$limit = dol_now() - ($days * 86400);
		$sql = "UPDATE ".$db->prefix()."dolinova_device SET status = 'revoked', wipe_pending = 1, date_revoked = '".$db->idate(dol_now())."'";
		$sql .= " WHERE status = 'active' AND COALESCE(date_last_seen, date_pairing) < '".$db->idate($limit)."'";
		$res = $db->query($sql);
		return $res ? (int) $db->affected_rows($res) : 0;
	}
}
