<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/actions/EntitySwitchAction.class.php
 * \ingroup    dolinova
 * \brief      Action entity.switch — change current session entity
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/entityservice.class.php');

class DoliNovaEntitySwitchAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'entity.switch';
	}

	public static function isWrite()
	{
		// Mutates session / conf but not business rows — treat as write for CSRF/opId safety in session mode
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
		$switched = $svc->switchTo($id);
		return array('entity' => $switched);
	}
}
