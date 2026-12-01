<?php
/* Copyright (C) 2026 Aplose */
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/extrafieldsservice.class.php');

class DoliNovaExtrafieldCreateAction implements DoliNovaActionInterface
{
	public static function name() { return 'extrafield.create'; }
	public static function isWrite() { return 1 ? true : false; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaExtraFieldsService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$element = isset($params['element']) ? (string) $params['element'] : '';
		return $svc->create($element, $params);
	}
}
