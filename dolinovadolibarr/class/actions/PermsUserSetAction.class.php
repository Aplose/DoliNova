<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/permsservice.class.php');

class DoliNovaPermsUserSetAction implements DoliNovaActionInterface
{
	public static function name() { return 'perms.userSet'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaPermsService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$id = isset($params['id']) ? (int) $params['id'] : (isset($params['userId']) ? (int) $params['userId'] : 0);
		$grant = !empty($params['grant']);
		$rightId = isset($params['rightId']) ? (int) $params['rightId'] : null;
		$module = isset($params['module']) ? (string) $params['module'] : null;
		return $svc->setUserRight($id, $grant, $rightId, $module);
	}
}
