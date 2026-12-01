<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/groupservice.class.php');

class DoliNovaGroupSetMembersAction implements DoliNovaActionInterface
{
	public static function name() { return 'group.setMembers'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaGroupService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$id = isset($params['id']) ? (int) $params['id'] : 0;
		$userIds = isset($params['userIds']) && is_array($params['userIds']) ? $params['userIds'] : array();
		return array('group' => $svc->setMembers($id, $userIds));
	}
}
