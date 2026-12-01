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
 * \file       class/actions/SyncPullAction.class.php
 * \ingroup    dolinova
 * \brief      Action sync.pull (contract 01 §4.9)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');
dol_include_once('/dolinova/lib/dolinova_sync_profile.lib.php');

/**
 * Differential download: objects changed since a date, deletions from the tombstone journal.
 *
 * Differences with the written contract, all in favour of safety:
 *  - "since" is compared with ">=" minus a 5 s margin (rows changed in the same second as the previous
 *    syncToken are never missed; the client applies changes idempotently);
 *  - a "since" older than the tombstone retention returns resync = true and behaves as a full synchronization.
 */
class DoliNovaSyncPullAction implements DoliNovaActionInterface
{
	/** Safety margin applied on "since", in seconds */
	const SINCE_MARGIN = 5;

	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'sync.pull';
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
		return array('session', 'device');
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		global $conf;

		$svc = new DoliNovaObjectService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();

		$profile = isset($params['profile']) ? (string) $params['profile'] : 'default';
		if ($profile !== 'default') {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'profile');
		}
		$limit = max(1, min(500, isset($params['limit']) ? (int) $params['limit'] : 200));

		$now = time();
		$since = null;
		$resync = false;
		if (isset($params['since']) && $params['since'] !== null && $params['since'] !== '') {
			$since = dolinova_parse_iso($params['since']);
			if ($since === null) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'since');
			}
			$retention = max(1, getDolGlobalInt('DOLINOVA_TOMBSTONE_RETENTION_DAYS', 180)) * 86400;
			if ($since < $now - $retention) {
				$since = null;
				$resync = true;
			}
		}

		// Cursor: fixes syncToken and since for the whole pagination
		$cursor = array('e' => 0, 't' => null, 'i' => 0, 'tok' => $now, 'since' => $since);
		$firstPage = true;
		if (isset($params['cursor']) && $params['cursor'] !== null && $params['cursor'] !== '') {
			$cursor = $this->decodeCursor($params['cursor']);
			if ($cursor === null) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'cursor');
			}
			$since = $cursor['since'];
			$firstPage = false;
		}

		// Elements exposed offline to this user, filtered by the default sync profile
		$elements = array();
		foreach ($svc->descriptors->listElements() as $element) {
			$d = $svc->descriptors->load($element);
			if ($d !== null && !empty($d['offline']['allowed']) && $svc->descriptors->isExposed($d)) {
				$elements[] = $d;
			}
		}
		$profileDef = dolinova_sync_profile_default();
		$elements = dolinova_sync_profile_filter_descriptors($profileDef, $elements);
		$monthsRecent = isset($profileDef['monthsRecent']) ? (int) $profileDef['monthsRecent'] : 12;

		$changes = array();
		$remaining = $limit;
		$nextCursor = null;
		for ($ei = (int) $cursor['e']; $ei < count($elements) && $remaining > 0; $ei++) {
			$d = $elements[$ei];
			$object = $svc->newObject($d);
			$table = $svc->compat->getTableName($object);
			$idCol = $svc->idColumn($d);
			$scope = dolinova_sync_profile_scope($profileDef, $d);
			$sql = "SELECT s.".$svc->safeColumn($idCol)." as rowid, s.tms FROM ".$db->prefix().$table." as s WHERE 1 = 1".$svc->visibilityWhere($d, 's');
			if (strpos($scope, 'active') !== false && isset($svc->compat->getFields($object)['status'])) {
				$sql .= " AND s.status = 1";
			}
			$sql .= dolinova_sync_profile_scope_sql($db, $d, $scope, $monthsRecent, 's');
			if ($since !== null) {
				$sql .= " AND s.tms >= '".$db->idate($since - self::SINCE_MARGIN)."'";
			}
			if ($ei === (int) $cursor['e'] && $cursor['t'] !== null) {
				$sql .= " AND (s.tms > '".$db->idate((int) $cursor['t'])."' OR (s.tms = '".$db->idate((int) $cursor['t'])."' AND s.".$svc->safeColumn($idCol)." > ".((int) $cursor['i'])."))";
			}
			$sql .= " ORDER BY s.tms ASC, s.".$svc->safeColumn($idCol)." ASC".$db->plimit($remaining + 1);
			$res = $db->query($sql);
			if (!$res) {
				dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
				throw new DoliNovaException('INTERNAL_ERROR', $langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
			}
			$rows = array();
			while ($row = $db->fetch_object($res)) {
				$rows[] = $row;
			}
			$more = count($rows) > $remaining;
			if ($more) {
				array_pop($rows);
			}
			$last = null;
			foreach ($rows as $row) {
				$obj = $svc->fetchRaw($d, (int) $row->rowid);
				list($serialized) = $svc->serializeObject($d, $obj);
				$changes[] = array('element' => $d['element'], 'id' => (int) $row->rowid, 'object' => $serialized);
				$last = $row;
			}
			$remaining -= count($rows);
			if ($more && $last !== null) {
				$nextCursor = $this->encodeCursor(array('e' => $ei, 't' => (int) $db->jdate($last->tms), 'i' => (int) $last->rowid, 'tok' => $cursor['tok'], 'since' => $since));
				break;
			}
			// Element exhausted: continue with the next one, from its beginning
			$cursor['t'] = null;
			$cursor['i'] = 0;
			if ($remaining <= 0 && $ei + 1 < count($elements)) {
				$nextCursor = $this->encodeCursor(array('e' => $ei + 1, 't' => null, 'i' => 0, 'tok' => $cursor['tok'], 'since' => $since));
				break;
			}
		}

		// Deletions, sent once (first page)
		$deleted = array();
		if ($firstPage && $since !== null) {
			$names = array();
			foreach ($elements as $d) {
				$names[] = "'".$db->escape($d['element'])."'";
			}
			if (!empty($names)) {
				$sql = "SELECT element, fk_object FROM ".$db->prefix()."dolinova_tombstone";
				$sql .= " WHERE entity = ".((int) $conf->entity)." AND element IN (".implode(',', $names).")";
				$sql .= " AND date_delete >= '".$db->idate($since - self::SINCE_MARGIN)."' ORDER BY date_delete ASC".$db->plimit(5000);
				$res = $db->query($sql);
				while ($res && ($row = $db->fetch_object($res))) {
					$deleted[] = array('element' => (string) $row->element, 'id' => (int) $row->fk_object);
				}
			}
		}

		if ($nextCursor === null && !empty($req['_device'])) {
			$req['_device']->touchSync();
		}

		return array(
			'changes' => $changes,
			'deleted' => $deleted,
			'nextCursor' => $nextCursor,
			'syncToken' => dolinova_iso((int) $cursor['tok']),
			'resync' => $resync,
		);
	}

	/**
	 * @param array $cursor Cursor data
	 * @return string
	 */
	protected function encodeCursor(array $cursor)
	{
		return rtrim(strtr(base64_encode(json_encode($cursor)), '+/', '-_'), '=');
	}

	/**
	 * @param mixed $raw Cursor received
	 * @return array|null
	 */
	protected function decodeCursor($raw)
	{
		if (!is_string($raw) || strlen($raw) > 512 || !preg_match('/^[A-Za-z0-9_\-]+$/', $raw)) {
			return null;
		}
		$data = json_decode((string) base64_decode(strtr($raw, '-_', '+/')), true);
		if (!is_array($data) || !isset($data['e'], $data['tok']) || !array_key_exists('t', $data) || !array_key_exists('i', $data) || !array_key_exists('since', $data)) {
			return null;
		}
		return array(
			'e' => (int) $data['e'],
			't' => $data['t'] === null ? null : (int) $data['t'],
			'i' => (int) $data['i'],
			'tok' => (int) $data['tok'],
			'since' => $data['since'] === null ? null : (int) $data['since'],
		);
	}
}
