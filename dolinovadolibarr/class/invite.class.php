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
 * \file       class/invite.class.php
 * \ingroup    dolinova
 * \brief      Pairing invitation (table llx_dolinova_invite). Token and 6 digit code are stored hashed only (SEC-14).
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');

/**
 * Pairing invitation.
 */
class DoliNovaInvite
{
	/** @var DoliDB */
	public $db;

	/** @var string Last error */
	public $error = '';

	public $id = 0;
	public $entity;
	public $fk_user;
	public $token_hash;
	public $pairing_code_hash;
	public $date_expire;
	public $date_used;
	public $status;
	public $fk_user_creat;
	public $date_creation;

	/** @var string Plain link token, only available right after createInvite() */
	public $token_plain = '';

	/** @var string Plain pairing code, only available right after createInvite() */
	public $pairing_code = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param string $where SQL condition (already escaped)
	 * @return int          1 if found, 0 if not found, -1 on error
	 */
	protected function fetchWhere($where)
	{
		$sql = "SELECT * FROM ".$this->db->prefix()."dolinova_invite WHERE ".$where." ORDER BY rowid DESC LIMIT 1";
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
		foreach (array('entity', 'fk_user', 'token_hash', 'pairing_code_hash', 'date_expire', 'date_used', 'status', 'fk_user_creat', 'date_creation') as $f) {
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
	 * @param string $tokenPlain Plain link token
	 * @return int               1 if found
	 */
	public function fetchByToken($tokenPlain)
	{
		$tokenPlain = (string) $tokenPlain;
		if ($tokenPlain === '' || strlen($tokenPlain) > 128) {
			return 0;
		}
		return $this->fetchWhere("token_hash = '".$this->db->escape(dolinova_hash_token($tokenPlain))."'");
	}

	/**
	 * Find the active, non expired invitation matching a 6 digit code.
	 *
	 * @param string $code 6 digit code
	 * @return int         1 if found
	 */
	public function fetchByPairingCode($code)
	{
		$code = trim((string) $code);
		if (!preg_match('/^\d{6}$/', $code)) {
			return 0;
		}
		return $this->fetchWhere("pairing_code_hash = '".$this->db->escape(dolinova_hash_code($code))."' AND status = 'active' AND date_expire >= '".$this->db->idate(dol_now())."'");
	}

	/**
	 * Create an invitation. Plain token and code are returned once, in $this->token_plain / $this->pairing_code.
	 *
	 * @param User     $creator      Creator
	 * @param int      $fk_user      Target user (the device will be attached to him)
	 * @param int|null $validityDays Validity in days (default DOLINOVA_INVITE_VALIDITY_DAYS)
	 * @return int                   Invitation id (>0) or <0 on error
	 */
	public function createInvite($creator, $fk_user, $validityDays = null)
	{
		global $conf;

		$fk_user = (int) $fk_user;
		if ($fk_user <= 0) {
			$this->error = 'BAD_USER';
			return -1;
		}
		if ($validityDays === null) {
			$validityDays = max(1, getDolGlobalInt('DOLINOVA_INVITE_VALIDITY_DAYS', 7));
		}

		$token = dolinova_random_token(16); // 32 chars
		$now = dol_now();
		$expire = $now + ((int) $validityDays * 86400);

		// Code must be unambiguous among active invitations
		$code = '';
		$codeHash = '';
		for ($i = 0; $i < 20; $i++) {
			$code = dolinova_random_pairing_code();
			$codeHash = dolinova_hash_code($code);
			$res = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."dolinova_invite WHERE pairing_code_hash = '".$this->db->escape($codeHash)."' AND status = 'active' AND date_expire >= '".$this->db->idate($now)."'");
			if ($res && $this->db->num_rows($res) === 0) {
				break;
			}
			$code = '';
		}
		if ($code === '') {
			$this->error = 'PAIRING_CODE_GENERATION_FAILED';
			return -1;
		}

		$sql = "INSERT INTO ".$this->db->prefix()."dolinova_invite";
		$sql .= " (entity, fk_user, token_hash, pairing_code_hash, date_expire, status, fk_user_creat, date_creation)";
		$sql .= " VALUES (".((int) $conf->entity).", ".$fk_user.",";
		$sql .= " '".$this->db->escape(dolinova_hash_token($token))."',";
		$sql .= " '".$this->db->escape($codeHash)."',";
		$sql .= " '".$this->db->idate($expire)."', 'active', ".((int) $creator->id).", '".$this->db->idate($now)."')";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$id = (int) $this->db->last_insert_id($this->db->prefix().'dolinova_invite');
		$this->fetch($id);
		$this->token_plain = $token;
		$this->pairing_code = $code;
		return $id;
	}

	/**
	 * @return bool True if active, not used and not expired
	 */
	public function isUsable()
	{
		if ($this->id <= 0 || $this->status !== 'active' || !empty($this->date_used)) {
			return false;
		}
		return (int) $this->db->jdate($this->date_expire) >= dol_now();
	}

	/**
	 * Mark as used (single use). Atomic: returns 0 if somebody else consumed it first.
	 *
	 * @return int 1 if consumed by this call, 0 if already consumed, -1 on error
	 */
	public function markUsed()
	{
		$sql = "UPDATE ".$this->db->prefix()."dolinova_invite SET status = 'used', date_used = '".$this->db->idate(dol_now())."'";
		$sql .= " WHERE rowid = ".((int) $this->id)." AND status = 'active'";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		if ((int) $this->db->affected_rows($res) < 1) {
			return 0;
		}
		$this->status = 'used';
		return 1;
	}

	/**
	 * Revoke an active invitation.
	 *
	 * @return int
	 */
	public function revoke()
	{
		$sql = "UPDATE ".$this->db->prefix()."dolinova_invite SET status = 'revoked' WHERE rowid = ".((int) $this->id)." AND status = 'active'";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->status = 'revoked';
		return 1;
	}

	/**
	 * Public activation URL (needs the plain token: only available after createInvite()).
	 *
	 * @return string
	 */
	public function getActivationUrl()
	{
		if ($this->token_plain === '') {
			return '';
		}
		return dolinova_public_url('/public/activate.php').'?k='.rawurlencode($this->token_plain);
	}

	/**
	 * List invitations of an entity (never exposes token or code).
	 *
	 * @param DoliDB $db      Database handler
	 * @param int    $entity  Entity
	 * @param array  $filters fk_user, include_revoked
	 * @return array[]
	 */
	public static function listInvites($db, $entity, $filters = array())
	{
		$rows = array();
		$sql = "SELECT i.rowid, i.fk_user, i.date_creation, i.date_expire, i.date_used, i.status, u.login as user_login";
		$sql .= " FROM ".$db->prefix()."dolinova_invite i";
		$sql .= " LEFT JOIN ".$db->prefix()."user u ON u.rowid = i.fk_user";
		$sql .= " WHERE i.entity = ".((int) $entity);
		if (!empty($filters['fk_user'])) {
			$sql .= " AND i.fk_user = ".((int) $filters['fk_user']);
		}
		if (empty($filters['include_revoked'])) {
			$sql .= " AND i.status <> 'revoked'";
		}
		$sql .= " ORDER BY i.rowid DESC";
		$res = $db->query($sql);
		if (!$res) {
			return $rows;
		}
		$now = dol_now();
		while ($obj = $db->fetch_object($res)) {
			$status = (string) $obj->status;
			$expire = (int) $db->jdate($obj->date_expire);
			if ($status === 'active' && $expire < $now) {
				$status = 'expired';
			}
			$rows[] = array(
				'rowid' => (int) $obj->rowid,
				'fk_user' => (int) $obj->fk_user,
				'user_login' => (string) $obj->user_login,
				'date_creation' => $db->jdate($obj->date_creation),
				'date_expire' => $expire,
				'date_used' => $obj->date_used ? $db->jdate($obj->date_used) : null,
				'status' => $status,
			);
		}
		return $rows;
	}

	/**
	 * Delete expired invitations (and used ones older than 30 days).
	 *
	 * @param DoliDB $db Database handler
	 * @return int       Number of rows deleted
	 */
	public static function purgeExpired($db)
	{
		$now = dol_now();
		$sql = "DELETE FROM ".$db->prefix()."dolinova_invite";
		$sql .= " WHERE (status <> 'used' AND date_expire < '".$db->idate($now)."')";
		$sql .= " OR (status = 'used' AND date_used < '".$db->idate($now - 30 * 86400)."')";
		$res = $db->query($sql);
		return $res ? (int) $db->affected_rows($res) : 0;
	}

	/**
	 * Pairing rate limit (SEC-16): seconds to wait before a new attempt, 0 if allowed.
	 * Only failed attempts are counted (see registerFailure()).
	 *
	 * @param string $ip Client IP
	 * @return int
	 */
	public static function rateLimitRetryAfter($ip)
	{
		$max = max(1, getDolGlobalInt('DOLINOVA_PAIRING_MAX_ATTEMPTS', 10));
		$window = max(1, getDolGlobalInt('DOLINOVA_PAIRING_ATTEMPT_WINDOW', 900));
		$times = self::rateLimitLoad($ip, $window);
		if (count($times) < $max) {
			return 0;
		}
		sort($times);
		$oldestRelevant = $times[count($times) - $max];
		return max(1, ($oldestRelevant + $window) - time());
	}

	/**
	 * Record a failed pairing attempt for an IP.
	 *
	 * @param string $ip Client IP
	 * @return void
	 */
	public static function registerFailure($ip)
	{
		$window = max(1, getDolGlobalInt('DOLINOVA_PAIRING_ATTEMPT_WINDOW', 900));
		$file = self::rateLimitFile($ip);
		$fp = @fopen($file, 'c+');
		if (!$fp) {
			return;
		}
		if (flock($fp, LOCK_EX)) {
			$raw = stream_get_contents($fp);
			$data = json_decode((string) $raw, true);
			$times = (is_array($data) && isset($data['t']) && is_array($data['t'])) ? $data['t'] : array();
			$now = time();
			$times = array_values(array_filter($times, function ($t) use ($now, $window) {
				return is_int($t) && ($now - $t) < $window;
			}));
			$times[] = $now;
			ftruncate($fp, 0);
			rewind($fp);
			fwrite($fp, json_encode(array('t' => $times)));
			fflush($fp);
			flock($fp, LOCK_UN);
		}
		fclose($fp);
	}

	/**
	 * @param string $ip     Client IP
	 * @param int    $window Window in seconds
	 * @return int[]         Timestamps of failures inside window
	 */
	protected static function rateLimitLoad($ip, $window)
	{
		$file = self::rateLimitFile($ip);
		if (!is_readable($file)) {
			return array();
		}
		$data = json_decode((string) @file_get_contents($file), true);
		$times = (is_array($data) && isset($data['t']) && is_array($data['t'])) ? $data['t'] : array();
		$now = time();
		return array_values(array_filter($times, function ($t) use ($now, $window) {
			return is_int($t) && ($now - $t) < $window;
		}));
	}

	/**
	 * @param string $ip Client IP
	 * @return string
	 */
	protected static function rateLimitFile($ip)
	{
		return dolinova_temp_dir().'/rl_pair_'.sha1((string) $ip).'.json';
	}
}
