<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/actions/EntityUpdateAction.class.php
 * \ingroup    dolinova
 * \brief      Action entity.update — superadmin only
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/entityservice.class.php');

class DoliNovaEntityUpdateAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'entity.update';
	}

	public static function isWrite()
	{
		return true;
	}

	public static function modes()
	{
		return array('session');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaEntityService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$id = isset($params['id']) ? (int) $params['id'] : 0;
		if ($id <= 0) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}
		$fields = array();
		foreach (array('label', 'description', 'active') as $k) {
			if (array_key_exists($k, $params)) {
				$fields[$k] = $params[$k];
			}
		}
		return array('entity' => $svc->update($id, $fields));
	}
}
