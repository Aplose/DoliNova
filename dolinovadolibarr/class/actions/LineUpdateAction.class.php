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
 * \file       class/actions/LineUpdateAction.class.php
 * \ingroup    dolinova
 * \brief      Action line.update
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/lineservice.class.php');

/**
 * Update a line on a draft commercial document.
 */
class DoliNovaLineUpdateAction implements DoliNovaActionInterface
{
	/** {@inheritDoc} */
	public static function name()
	{
		return 'line.update';
	}

	/** {@inheritDoc} */
	public static function isWrite()
	{
		return true;
	}

	/** {@inheritDoc} */
	public static function modes()
	{
		return array('session', 'device');
	}

	/** {@inheritDoc} */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaLineService($db, $user, $langs);
		$descriptor = $svc->requireDocumentDescriptor($req);
		$svc->svc->requireRight($descriptor, 'update');

		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		if (empty($params['id']) || empty($params['lineId'])) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), empty($params['id']) ? 'id' : 'lineId');
		}
		$id = $svc->svc->resolveId($descriptor['element'], $params['id']);
		$lineId = (int) $params['lineId'];
		$line = isset($params['line']) && is_array($params['line']) ? $params['line'] : $params;
		return $svc->updateLine($descriptor, $id, $lineId, $line);
	}
}
