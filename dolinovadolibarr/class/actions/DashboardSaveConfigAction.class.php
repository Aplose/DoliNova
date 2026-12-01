<?php
/* Copyright (C) 2026 Aplose */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/dashboardservice.class.php');

class DoliNovaDashboardSaveConfigAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'dashboard.saveConfig';
	}

	public static function isWrite()
	{
		return true;
	}

	public static function modes()
	{
		return array('session');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaDashboardService($db, $user, $langs);
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$config = $svc->saveConfig($params);
		return array('config' => $config);
	}
}
