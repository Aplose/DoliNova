<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/actions/EntityCreateAction.class.php
 * \ingroup    dolinova
 * \brief      Action entity.create — superadmin only
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/entityservice.class.php');

class DoliNovaEntityCreateAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'entity.create';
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
		$label = isset($params['label']) ? (string) $params['label'] : '';
		$description = isset($params['description']) ? (string) $params['description'] : '';
		$source = isset($params['sourceEntity']) ? (int) $params['sourceEntity'] : 1;
		$created = $svc->create($label, $description, $source);
		return array('entity' => $created);
	}
}
