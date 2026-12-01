<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/actions/WorkflowConvertAction.class.php
 * \ingroup    dolinova
 * \brief      Action workflow.convert
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/workflowservice.class.php');

class DoliNovaWorkflowConvertAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'workflow.convert';
	}

	public static function isWrite()
	{
		return true;
	}

	public static function modes()
	{
		return array('session', 'device');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaWorkflowService($db, $user, $langs);
		$descriptor = $svc->requireDocumentDescriptor($req);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		if (empty($params['id']) || empty($params['target'])) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), empty($params['id']) ? 'id' : 'target');
		}
		$id = $svc->svc->resolveId($descriptor['element'], $params['id']);
		return $svc->convert($descriptor, $id, (string) $params['target']);
	}
}
