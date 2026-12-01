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
 * \file       class/actions/ObjectReadAction.class.php
 * \ingroup    dolinova
 * \brief      Action object.read (contract 01 §4.5)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Read one object by id (or ref) through the Dolibarr class: fetch() then fetch_optionals().
 */
class DoliNovaObjectReadAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'object.read';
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
		$svc = new DoliNovaObjectService($db, $user, $langs);
		$descriptor = $svc->requireDescriptor($req);
		$svc->requireRight($descriptor, 'read');
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();

		if (isset($params['id'])) {
			$id = $svc->resolveId($descriptor['element'], $params['id']);
		} elseif (isset($params['ref']) && is_string($params['ref']) && $params['ref'] !== '') {
			$id = $this->findByRef($svc, $descriptor, $params['ref']);
		} else {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}

		$object = $svc->fetchVisible($descriptor, $id);
		list($serialized, $readonly) = $svc->serializeObject($descriptor, $object);

		return array('object' => $serialized, 'readonly' => $readonly);
	}

	/**
	 * @param DoliNovaObjectService $svc        Service
	 * @param array                 $descriptor Descriptor
	 * @param string                $ref        Reference
	 * @return int                              Row id
	 * @throws DoliNovaException NOT_FOUND
	 */
	protected function findByRef($svc, array $descriptor, $ref)
	{
		$object = $svc->newObject($descriptor);
		$table = $svc->compat->getTableName($object);
		$columns = $svc->selectableColumns($object);
		$parts = array();
		$lookup = isset($descriptor['refLookup']) ? $descriptor['refLookup'] : (isset($descriptor['refField']) ? array($descriptor['refField']) : array());
		foreach ($lookup as $col) {
			if (in_array($col, $columns, true)) {
				$parts[] = "s.".$svc->safeColumn($col)." = '".$svc->db->escape($ref)."'";
			}
		}
		if (empty($parts)) {
			throw new DoliNovaException('BAD_REQUEST', $svc->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'ref');
		}
		$sql = "SELECT s.rowid FROM ".$svc->db->prefix().$table." as s WHERE (".implode(' OR ', $parts).")".$svc->visibilityWhere($descriptor, 's')." ORDER BY s.rowid ASC".$svc->db->plimit(1);
		$res = $svc->db->query($sql);
		if ($res && ($obj = $svc->db->fetch_object($res))) {
			return (int) $obj->rowid;
		}
		throw new DoliNovaException('NOT_FOUND', $svc->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
	}
}
