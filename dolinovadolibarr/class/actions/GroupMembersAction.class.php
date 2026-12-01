<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/groupservice.class.php');

class DoliNovaGroupMembersAction implements DoliNovaActionInterface
{
	public static function name() { return 'group.members'; }
	public static function isWrite() { return false; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaGroupService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$id = isset($params['id']) ? (int) $params['id'] : 0;
		return array('members' => $svc->listMembers($id));
	}
}
