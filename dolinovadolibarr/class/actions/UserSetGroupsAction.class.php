<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/userservice.class.php');

class DoliNovaUserSetGroupsAction implements DoliNovaActionInterface
{
	public static function name() { return 'user.setGroups'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaUserService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$id = isset($params['id']) ? (int) $params['id'] : 0;
		$groups = isset($params['groupIds']) && is_array($params['groupIds']) ? $params['groupIds'] : array();
		return array('user' => $svc->setGroups($id, $groups));
	}
}
