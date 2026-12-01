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
 * \file       class/actions/SearchQueryAction.class.php
 * \ingroup    dolinova
 * \brief      Action search.query — global search across exposed objects (Ctrl+K).
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Global search.
 */
class DoliNovaSearchQueryAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'search.query';
	}

	public static function isWrite()
	{
		return false;
	}

	public static function modes()
	{
		return array('session', 'device');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$q = isset($params['q']) ? trim((string) $params['q']) : '';
		if ($q === '' || dol_strlen($q) < 2) {
			return array('q' => $q, 'groups' => array());
		}
		$limit = isset($params['limit']) ? max(1, min(20, (int) $params['limit'])) : 8;
		$elementsFilter = isset($params['elements']) && is_array($params['elements']) ? $params['elements'] : null;

		$svc = new DoliNovaObjectService($db, $user, $langs);
		$like = $db->escape($db->escapeforlike($q));
		$groups = array();

		foreach ($svc->descriptors->listElements() as $element) {
			if ($elementsFilter !== null && !in_array($element, $elementsFilter, true)) {
				continue;
			}
			$descriptor = $svc->descriptors->load($element);
			if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
				continue;
			}
			if (array_key_exists('exposeAsObject', $descriptor) && $descriptor['exposeAsObject'] === false) {
				continue;
			}

			$object = $svc->newObject($descriptor);
			if (!$object) {
				continue;
			}
			$table = $svc->compat->getTableName($object);
			$selectable = $svc->selectableColumns($object);
			$searchFields = isset($descriptor['searchFields']) ? $descriptor['searchFields'] : array();
			$parts = array();
			foreach ($searchFields as $field) {
				if (in_array($field, $selectable, true)) {
					$parts[] = "s.".$svc->safeColumn($field)." LIKE '%".$like."%'";
				}
			}
			$refField = isset($descriptor['refField']) ? $descriptor['refField'] : null;
			if ($refField && in_array($refField, $selectable, true) && !in_array($refField, $searchFields, true)) {
				$parts[] = "s.".$svc->safeColumn($refField)." LIKE '%".$like."%'";
			}
			if (empty($parts)) {
				continue;
			}

			$idCol = $svc->idColumn($descriptor);
			$selectCols = array('s.'.$svc->safeColumn($idCol).' as rowid');
			$titleFields = isset($descriptor['titleFields']) && is_array($descriptor['titleFields']) ? $descriptor['titleFields'] : array();
			foreach ($titleFields as $tf) {
				if (in_array($tf, $selectable, true)) {
					$selectCols[] = 's.'.$svc->safeColumn($tf);
				}
			}
			if ($refField && in_array($refField, $selectable, true) && !in_array('s.'.$svc->safeColumn($refField), $selectCols, true)) {
				$selectCols[] = 's.'.$svc->safeColumn($refField);
			}

			$sql = "SELECT ".implode(', ', $selectCols)." FROM ".$db->prefix().$table." as s";
			$sql .= " WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
			$sql .= " AND (".implode(' OR ', $parts).")";
			$sql .= $db->plimit($limit, 0);

			$res = $db->query($sql);
			if (!$res) {
				continue;
			}
			$items = array();
			while ($obj = $db->fetch_object($res)) {
				$id = (int) $obj->rowid;
				$labelParts = array();
				foreach ($titleFields as $tf) {
					if (isset($obj->$tf) && (string) $obj->$tf !== '') {
						$labelParts[] = (string) $obj->$tf;
					}
				}
				$label = implode(' ', $labelParts);
				$ref = ($refField && isset($obj->$refField)) ? (string) $obj->$refField : '';
				if ($label === '') {
					$label = $ref !== '' ? $ref : '#'.$id;
				}
				$items[] = array(
					'id' => $id,
					'label' => $label,
					'ref' => $ref,
					'route' => '/'.$element.'/'.$id,
				);
			}
			if (!empty($items)) {
				$groups[] = array(
					'element' => $element,
					'label' => $svc->descriptors->tr(isset($descriptor['labelPlural']) ? $descriptor['labelPlural'] : $descriptor['label']),
					'icon' => isset($descriptor['icon']) ? $descriptor['icon'] : 'folder',
					'items' => $items,
				);
			}
		}

		return array('q' => $q, 'groups' => $groups);
	}
}
