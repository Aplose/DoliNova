<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/actions/EntityListAction.class.php
 * \ingroup    dolinova
 * \brief      Action entity.list
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/entityservice.class.php');

class DoliNovaEntityListAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'entity.list';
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
		$svc = new DoliNovaEntityService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$activeOnly = !array_key_exists('activeOnly', $params) || !empty($params['activeOnly']);
		// Superadmin may request inactive entities too
		if (!$svc->isSuperAdmin()) {
			$activeOnly = true;
		}
		global $conf;

		$items = $svc->listEntities($activeOnly);
		$current = (int) $conf->entity;
		foreach ($items as $e) {
			if (!empty($e['isCurrent'])) {
				$current = (int) $e['id'];
				break;
			}
		}
		return array(
			'items' => $items,
			'current' => $current,
			'canManage' => $svc->isSuperAdmin() && !isModEnabled('multicompany'),
			'multiCompany' => isModEnabled('multicompany'),
		);
	}
}
