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
 * \file       class/actions/ObjectListAction.class.php
 * \ingroup    dolinova
 * \brief      Action object.list (contract 01 §4.4): read-only SQL with columns taken from $fields only
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Paginated list of objects with filters and sort, same visibility rules as Dolibarr list pages.
 */
class DoliNovaObjectListAction implements DoliNovaActionInterface
{
	/** @var string[] Allowed filter operators */
	protected static $operators = array('eq', 'neq', 'in', 'like', 'gt', 'gte', 'lt', 'lte', 'null', 'notnull');

	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'object.list';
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
		$object = $svc->newObject($descriptor);
		$table = $svc->compat->getTableName($object);
		$selectable = $svc->selectableColumns($object);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();

		$page = max(0, isset($params['page']) ? (int) $params['page'] : 0);
		$limit = isset($params['limit']) ? (int) $params['limit'] : 50;
		$limit = max(1, min(500, $limit));

		// Columns to return (normalize PK as rowid for the client contract)
		$idCol = $svc->idColumn($descriptor);
		$defaults = isset($descriptor['listDefaults']['columns']) ? $descriptor['listDefaults']['columns'] : array();
		$wanted = (isset($params['fields']) && is_array($params['fields']) && !empty($params['fields'])) ? $params['fields'] : $defaults;
		$columns = array($idCol);
		foreach ($wanted as $field) {
			if (!is_string($field) || !in_array($field, $selectable, true)) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrUnknownField', is_string($field) ? $field : '?'), 'fields');
			}
			if (!in_array($field, $columns, true)) {
				$columns[] = $field;
			}
		}
		if (in_array('tms', $selectable, true) && !in_array('tms', $columns, true)) {
			$columns[] = 'tms';
		}

		$where = " WHERE 1 = 1".$svc->visibilityWhere($descriptor, 's');

		// Free text search
		if (isset($params['search']) && is_string($params['search']) && trim($params['search']) !== '') {
			$like = $db->escape($db->escapeforlike(trim($params['search'])));
			$parts = array();
			$searchFields = isset($descriptor['searchFields']) ? $descriptor['searchFields'] : array();
			foreach ($searchFields as $field) {
				if (in_array($field, $selectable, true)) {
					$parts[] = "s.".$svc->safeColumn($field)." LIKE '%".$like."%'";
				}
			}
			if (!empty($parts)) {
				$where .= " AND (".implode(' OR ', $parts).")";
			}
		}

		// Filters
		if (isset($params['filters'])) {
			if (!is_array($params['filters'])) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'filters');
			}
			foreach ($params['filters'] as $filter) {
				$where .= " AND ".$this->buildCondition($svc, $object, $selectable, $filter);
			}
		}

		// Sort
		$sort = (isset($params['sort']) && is_array($params['sort']) && !empty($params['sort'])) ? $params['sort'] : array();
		if (empty($sort) && !empty($descriptor['listDefaults']['sort'])) {
			$sort = array(array('field' => $descriptor['listDefaults']['sort'][0], 'dir' => isset($descriptor['listDefaults']['sort'][1]) ? $descriptor['listDefaults']['sort'][1] : 'asc'));
		}
		$orders = array();
		foreach ($sort as $item) {
			if (!is_array($item) || empty($item['field']) || !in_array($item['field'], $selectable, true)) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'sort');
			}
			$dir = (isset($item['dir']) && strtolower((string) $item['dir']) === 'desc') ? 'DESC' : 'ASC';
			$orders[] = "s.".$svc->safeColumn($item['field'])." ".$dir;
		}
		$orders[] = "s.".$svc->safeColumn($idCol)." ASC";

		// Total
		$total = 0;
		$res = $db->query("SELECT COUNT(*) as nb FROM ".$db->prefix().$table." as s".$where);
		if ($res && ($obj = $db->fetch_object($res))) {
			$total = (int) $obj->nb;
		}

		// Page
		$selectParts = array();
		foreach ($columns as $column) {
			$col = $svc->safeColumn($column);
			if ($column === $idCol && $idCol !== 'rowid') {
				$selectParts[] = "s.".$col." as rowid";
			} else {
				$selectParts[] = "s.".$col;
			}
		}
		if ($idCol !== 'rowid' && !in_array('rowid', $columns, true)) {
			// already aliased above
		}
		$sql = "SELECT ".implode(', ', $selectParts);
		$sql .= " FROM ".$db->prefix().$table." as s".$where;
		$sql .= " ORDER BY ".implode(', ', $orders);
		$sql .= $db->plimit($limit, $page * $limit);
		$res = $db->query($sql);
		if (!$res) {
			dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
			throw new DoliNovaException('INTERNAL_ERROR', $langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		$items = array();
		while ($row = $db->fetch_object($res)) {
			$item = array();
			foreach ($columns as $column) {
				$prop = ($column === $idCol && $idCol !== 'rowid') ? 'rowid' : $column;
				$item[$column === $idCol ? 'rowid' : $column] = $svc->castValue($svc->columnType($object, $column), $row->$prop);
				if ($column === $idCol && $idCol !== 'rowid') {
					$item[$idCol] = $item['rowid'];
				}
			}
			$items[] = $item;
		}

		return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
	}

	/**
	 * One SQL condition from a filter. Column names never come from the client without a whitelist check.
	 *
	 * @param DoliNovaObjectService $svc        Service
	 * @param CommonObject          $object     Object
	 * @param string[]              $selectable Allowed columns
	 * @param mixed                 $filter     Filter {field, op, value}
	 * @return string
	 * @throws DoliNovaException
	 */
	protected function buildCondition($svc, $object, array $selectable, $filter)
	{
		$db = $svc->db;
		$langs = $svc->langs;
		if (!is_array($filter) || empty($filter['field']) || !is_string($filter['field']) || !in_array($filter['field'], $selectable, true)) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'filters');
		}
		$op = isset($filter['op']) ? (string) $filter['op'] : 'eq';
		if (!in_array($op, self::$operators, true)) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'filters');
		}
		$col = "s.".$svc->safeColumn($filter['field']);
		$type = $svc->columnType($object, $filter['field']);
		$value = isset($filter['value']) ? $filter['value'] : null;

		if ($op === 'null') {
			return $col." IS NULL";
		}
		if ($op === 'notnull') {
			return $col." IS NOT NULL";
		}
		if ($op === 'in') {
			if (!is_array($value) || empty($value) || count($value) > 500) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'filters');
			}
			$list = array();
			foreach ($value as $v) {
				$list[] = $this->literal($db, $type, $v);
			}
			return $col." IN (".implode(', ', $list).")";
		}
		if ($op === 'like') {
			if (!is_scalar($value)) {
				throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'filters');
			}
			return $col." LIKE '%".$db->escape($db->escapeforlike((string) $value))."%'";
		}
		$literal = $this->literal($db, $type, $value);
		switch ($op) {
			case 'eq':
				return $col." = ".$literal;
			case 'neq':
				return "(".$col." <> ".$literal." OR ".$col." IS NULL)";
			case 'gt':
				return $col." > ".$literal;
			case 'gte':
				return $col." >= ".$literal;
			case 'lt':
				return $col." < ".$literal;
			default:
				return $col." <= ".$literal;
		}
	}

	/**
	 * SQL literal of a value according to the column type.
	 *
	 * @param DoliDB $db    Database handler
	 * @param string $type  Base column type
	 * @param mixed  $value Value
	 * @return string
	 * @throws DoliNovaException
	 */
	protected function literal($db, $type, $value)
	{
		if (!is_scalar($value) && $value !== null) {
			throw new DoliNovaException('BAD_REQUEST', '', 'filters');
		}
		switch ($type) {
			case 'integer':
			case 'boolean':
				return (string) ((int) (is_bool($value) ? ($value ? 1 : 0) : $value));
			case 'double':
				return (string) ((float) $value);
			case 'date':
			case 'datetime':
			case 'timestamp':
				$ts = dolinova_parse_iso((string) $value);
				if ($ts === null) {
					throw new DoliNovaException('BAD_REQUEST', '', 'filters');
				}
				return "'".$db->idate($ts)."'";
			default:
				return "'".$db->escape((string) $value)."'";
		}
	}
}
