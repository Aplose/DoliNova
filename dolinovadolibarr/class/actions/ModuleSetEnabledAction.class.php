<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/moduleservice.class.php');

class DoliNovaModuleSetEnabledAction implements DoliNovaActionInterface
{
	public static function name() { return 'module.setEnabled'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaModuleService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$modName = isset($params['modName']) ? (string) $params['modName'] : (isset($params['id']) ? (string) $params['id'] : '');
		$enable = !empty($params['enabled']);
		$force = !empty($params['force']);
		return $svc->setEnabled($modName, $enable, $force);
	}
}
