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
 * \file       class/maintenance.class.php
 * \ingroup    dolinova
 * \brief      Scheduled jobs of DoliNova (purges, inactive devices). Declared in modDoliNova::$cronjobs.
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/device.class.php');
dol_include_once('/dolinova/class/invite.class.php');

/**
 * Maintenance jobs. Cron methods return 0 on success, <>0 on failure, and set $this->output.
 */
class DoliNovaMaintenance
{
	/** @var DoliDB */
	public $db;

	/** @var string Message returned to the cron manager */
	public $output = '';

	/** @var string Last error */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Purge the idempotency journal (oplog), the deletion journal (tombstone), stale idmap rows and rate limit files.
	 *
	 * @return int 0 if OK
	 */
	public function purge()
	{
		$oplogDays = max(1, getDolGlobalInt('DOLINOVA_OPLOG_RETENTION_DAYS', 90));
		$tombDays = max(1, getDolGlobalInt('DOLINOVA_TOMBSTONE_RETENTION_DAYS', 180));
		$now = dol_now();

		$nbOplog = $this->deleteOlder('dolinova_oplog', 'date_creation', $now - $oplogDays * 86400);
		$nbTomb = $this->deleteOlder('dolinova_tombstone', 'date_delete', $now - $tombDays * 86400);
		// A temporary id is only useful while an operation can still be replayed
		$nbIdmap = $this->deleteOlder('dolinova_idmap', 'date_creation', $now - $oplogDays * 86400);
		$nbFiles = $this->purgeRateLimitFiles();

		if ($nbOplog < 0 || $nbTomb < 0 || $nbIdmap < 0) {
			$this->output = 'DoliNova purge failed: '.$this->error;
			return 1;
		}
		$this->output = 'DoliNova purge: oplog='.$nbOplog.' tombstone='.$nbTomb.' idmap='.$nbIdmap.' ratelimit files='.$nbFiles;
		return 0;
	}

	/**
	 * Revoke inactive devices (SEC-12) and purge expired invitations.
	 *
	 * @return int 0 if OK
	 */
	public function devices()
	{
		$nbDevices = DoliNovaDevice::expireInactive($this->db);
		$nbInvites = DoliNovaInvite::purgeExpired($this->db);
		$this->output = 'DoliNova devices: revoked='.$nbDevices.' invitations purged='.$nbInvites;
		return 0;
	}

	/**
	 * @param string $table Table name without prefix
	 * @param string $field Date column
	 * @param int    $limit Unix timestamp: older rows are deleted
	 * @return int          Number of rows deleted, <0 on error
	 */
	protected function deleteOlder($table, $field, $limit)
	{
		$sql = "DELETE FROM ".$this->db->prefix().$table." WHERE ".$field." < '".$this->db->idate($limit)."'";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return (int) $this->db->affected_rows($res);
	}

	/**
	 * Remove stale rate limit counters.
	 *
	 * @return int Number of files deleted
	 */
	protected function purgeRateLimitFiles()
	{
		$dir = DOL_DATA_ROOT.'/dolinova/temp';
		if (!is_dir($dir)) {
			return 0;
		}
		$nb = 0;
		$limit = time() - max(3600, getDolGlobalInt('DOLINOVA_PAIRING_ATTEMPT_WINDOW', 900) * 2);
		foreach (glob($dir.'/rl_pair_*.json') ?: array() as $file) {
			if (@filemtime($file) < $limit && @unlink($file)) {
				$nb++;
			}
		}
		return $nb;
	}
}
