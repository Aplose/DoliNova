<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/moduleservice.class.php');

class DoliNovaModuleSetConfigAction implements DoliNovaActionInterface
{
	public static function name() { return 'module.setConfig'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaModuleService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$modName = isset($params['modName']) ? (string) $params['modName'] : (isset($params['id']) ? (string) $params['id'] : '');
		$values = isset($params['values']) && is_array($params['values']) ? $params['values'] : array();
		return $svc->setConfig($modName, $values);
	}
}
