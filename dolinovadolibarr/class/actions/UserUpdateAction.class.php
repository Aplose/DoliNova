<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/userservice.class.php');

class DoliNovaUserUpdateAction implements DoliNovaActionInterface
{
	public static function name() { return 'user.update'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaUserService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$id = isset($params['id']) ? (int) $params['id'] : 0;
		unset($params['id'], $params['password'], $params['pass']);
		return array('user' => $svc->update($id, $params));
	}
}
