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
 * \file       class/actions/ObjectDeleteAction.class.php
 * \ingroup    dolinova
 * \brief      Action object.delete (contract 01 §4.6-4.8)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Delete an object (the tombstone is written by the DoliNova trigger).
 */
class DoliNovaObjectDeleteAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'object.delete';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function isWrite()
	{
		return true;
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
		$handler = DoliNovaObjectHandler::forDescriptor($svc, $descriptor);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		if (!isset($params['id'])) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}
		$id = $svc->resolveId($descriptor['element'], $params['id']);
		return $handler->delete($id, $req);
	}
}
