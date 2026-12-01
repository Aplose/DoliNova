<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/permsservice.class.php');

class DoliNovaPermsGetAdvancedAction implements DoliNovaActionInterface
{
	public static function name() { return 'perms.getAdvanced'; }
	public static function isWrite() { return false; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaPermsService($db, $user, $langs);
		return $svc->getAdvanced();
	}
}
